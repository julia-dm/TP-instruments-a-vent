<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Cart\CartLine;
use App\Dto\Cart\CartSummary;
use App\Dto\Cart\CartUpdate;
use App\Entity\Product;
use App\Enum\CartUpdateStatus;
use App\Repository\ProductRepository;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Panier en session : uniquement des paires [uuid RFC 4122 => quantité].
 */
final class CartService
{
    public const SESSION_KEY = 'cart';
    public const MAX_QUANTITY_PER_LINE = 10;
    public const MAX_LINES = 50;

    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly ProductRepository $products,
    ) {
    }

    public function add(string $productId, int $quantity = 1): CartUpdate
    {
        if ($quantity < 1) {
            throw new \InvalidArgumentException('La quantité à ajouter doit être au moins 1.');
        }

        $id = $this->normalize($productId);
        $product = null === $id ? null : ($this->products->findByIds([$id])[$id] ?? null);
        if (null === $id || null === $product || !$this->isAvailable($product)) {
            return new CartUpdate(CartUpdateStatus::Unavailable, 0);
        }

        $items = $this->read();
        if (!isset($items[$id]) && \count($items) >= self::MAX_LINES) {
            return new CartUpdate(CartUpdateStatus::Unavailable, 0);
        }

        $max = $this->maxFor($product);
        $wanted = ($items[$id] ?? 0) + $quantity;
        $before = $items[$id] ?? 0;
        $final = min($wanted, $max);
        $items[$id] = $final;
        $this->write($items);

        return new CartUpdate($final < $wanted ? CartUpdateStatus::Capped : CartUpdateStatus::Added, $final, max(0, $final - $before));
    }

    public function setQuantity(string $productId, int $quantity): CartUpdate
    {
        if ($quantity < 0) {
            throw new \InvalidArgumentException('La quantité ne peut pas être négative.');
        }
        if (0 === $quantity) {
            $this->remove($productId);

            return new CartUpdate(CartUpdateStatus::Removed, 0);
        }

        $id = $this->normalize($productId);
        $items = $this->read();
        if (null === $id || !isset($items[$id])) {
            return new CartUpdate(CartUpdateStatus::Unavailable, 0);
        }

        $product = $this->products->findByIds([$id])[$id] ?? null;
        if (null === $product || !$this->isAvailable($product)) {
            return new CartUpdate(CartUpdateStatus::Unavailable, 0);
        }

        $final = min($quantity, $this->maxFor($product));
        $items[$id] = $final;
        $this->write($items);

        return new CartUpdate($final < $quantity ? CartUpdateStatus::Capped : CartUpdateStatus::Updated, $final);
    }

    public function remove(string $productId): void
    {
        $id = $this->normalize($productId);
        $items = $this->read();
        if (null !== $id && isset($items[$id])) {
            unset($items[$id]);
            $this->write($items);
        }
    }

    public function clear(): void
    {
        $this->requestStack->getSession()->remove(self::SESSION_KEY);
    }

    /**
     * Panier réconcilié avec le catalogue (peut réécrire la session).
     */
    public function getCart(): CartSummary
    {
        $items = $this->read();
        if ([] === $items) {
            return new CartSummary([], 0, 0);
        }

        $found = $this->products->findByIds(array_keys($items));
        $lines = [];
        $notices = [];
        $clean = [];
        $total = 0;
        $count = 0;

        foreach ($items as $id => $quantity) {
            $product = $found[$id] ?? null;
            if (null === $product) {
                $notices[] = 'Un produit n\'existe plus et a été retiré de votre panier.';
                continue;
            }
            if (!$this->isAvailable($product)) {
                $notices[] = \sprintf('« %s » n\'est plus disponible et a été retiré de votre panier.', $product->getName());
                continue;
            }

            $max = $this->maxFor($product);
            if ($quantity > $max) {
                $notices[] = \sprintf('La quantité de « %s » a été réduite à %d (stock disponible).', $product->getName(), $max);
                $quantity = $max;
            }

            $unit = $product->getPriceInCents();
            $subtotal = $unit * $quantity;
            $lines[] = new CartLine($product, $quantity, $unit, $subtotal, $max);
            $clean[$id] = $quantity;
            $total += $subtotal;
            $count += $quantity;
        }

        if ($clean !== $items) {
            $this->write($clean);
        }

        return new CartSummary($lines, $total, $count, $notices);
    }

    /**
     * Nombre d'articles (somme des quantités), sans SQL ni ouverture de session inutile.
     */
    public function count(): int
    {
        $request = $this->requestStack->getCurrentRequest();
        $session = $this->requestStack->getSession();
        if (!$session->isStarted() && !($request?->hasPreviousSession() ?? false)) {
            return 0;
        }

        return array_sum($this->read());
    }

    /**
     * Quantité déjà présente dans le panier pour un produit (0 si absent), sans SQL.
     */
    public function getQuantityOf(string $productId): int
    {
        $id = $this->normalize($productId);
        if (null === $id) {
            return 0;
        }
        $request = $this->requestStack->getCurrentRequest();
        $session = $this->requestStack->getSession();
        if (!$session->isStarted() && !($request?->hasPreviousSession() ?? false)) {
            return 0;
        }

        return $this->read()[$id] ?? 0;
    }

    public function isEmpty(): bool
    {
        return 0 === $this->count();
    }

    private function isAvailable(Product $product): bool
    {
        return $product->isActive() && $product->getStock() > 0;
    }

    private function maxFor(Product $product): int
    {
        return min($product->getStock(), self::MAX_QUANTITY_PER_LINE);
    }

    private function normalize(string $productId): ?string
    {
        return Uuid::isValid($productId) ? Uuid::fromString($productId)->toRfc4122() : null;
    }

    /**
     * Lecture défensive : ignore les clés non UUID et les valeurs non entières ou < 1.
     *
     * @return array<string, int>
     */
    private function read(): array
    {
        $raw = $this->session()->get(self::SESSION_KEY, []);
        if (!\is_array($raw)) {
            return [];
        }

        $items = [];
        foreach ($raw as $id => $quantity) {
            if (\is_string($id) && Uuid::isValid($id) && \is_int($quantity) && $quantity >= 1) {
                $items[Uuid::fromString($id)->toRfc4122()] = $quantity;
            }
        }

        return $items;
    }

    /**
     * @param array<string, int> $items
     */
    private function write(array $items): void
    {
        if ([] === $items) {
            $this->clear();

            return;
        }
        $this->session()->set(self::SESSION_KEY, $items);
    }

    private function session(): SessionInterface
    {
        return $this->requestStack->getSession();
    }
}
