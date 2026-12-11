<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\Cart\CartUpdate;
use App\Entity\Product;
use App\Enum\CartUpdateStatus;
use App\Service\CartService;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveProp;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;
use Symfony\UX\LiveComponent\ValidatableComponentTrait;

#[AsLiveComponent]
final class AddToCartButtonComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;
    use ValidatableComponentTrait;

    #[LiveProp]
    public Product $product;

    #[LiveProp(writable: true)]
    #[Assert\Range(min: 1, max: CartService::MAX_QUANTITY_PER_LINE)]
    public int $quantity = 1;

    /** Variante compacte (cartes produit) : un seul bouton, quantité fixée à 1. */
    #[LiveProp]
    public bool $compact = false;

    /** Nombre d'ajouts réussis dans cette instance : sa parité alterne l'animation de confirmation. */
    #[LiveProp]
    public int $addedCount = 0;

    #[LiveProp]
    public ?string $message = null;

    #[LiveProp]
    public bool $messageIsError = false;

    /** Message d'information à afficher en clair sur la carte compacte (plafond atteint, ligne déjà au maximum). */
    #[LiveProp]
    public bool $messageIsNotice = false;

    #[LiveAction]
    public function increment(): void
    {
        $this->quantity = $this->clampQuantity($this->quantity + 1);
    }

    #[LiveAction]
    public function decrement(): void
    {
        $this->quantity = $this->clampQuantity($this->quantity - 1);
    }

    #[LiveAction]
    public function add(CartService $cart): void
    {
        $this->message = null;
        $this->messageIsNotice = false;
        $this->validate();

        if ($this->compact) {
            // Une valeur forcée au-delà de min(stock, plafond) est ramenée à la borne côté serveur.
            $this->quantity = $this->clampQuantity($this->quantity);
        }

        $update = $cart->add($this->product->getId()->toRfc4122(), $this->quantity);

        [$this->message, $this->messageIsError, $this->messageIsNotice] = match ($update->status) {
            CartUpdateStatus::Capped => $this->cappedMessage($update),
            CartUpdateStatus::Unavailable => ['Produit indisponible.', true, false],
            default => ['Ajouté au panier.', false, false],
        };

        if ($update->added > 0) {
            ++$this->addedCount;
        }

        $this->emit('cart:updated');
        $this->quantity = 1;
        $this->resetValidation();
    }

    public function isPurchasable(): bool
    {
        return $this->product->isActive() && $this->product->getStock() > 0;
    }

    public function getMaxQuantity(): int
    {
        return min($this->product->getStock(), CartService::MAX_QUANTITY_PER_LINE);
    }

    /**
     * Quantité affichée par le sélecteur, ramenée dans les bornes [1, min(stock, plafond)].
     */
    public function getSelectedQuantity(): int
    {
        return $this->clampQuantity($this->quantity);
    }

    /**
     * Classe de confirmation : `is-added-a` / `is-added-b` alternent pour relancer l'animation CSS à chaque ajout.
     */
    public function getConfirmationClass(): string
    {
        if (0 === $this->addedCount) {
            return '';
        }

        return 1 === $this->addedCount % 2 ? 'is-added is-added-a' : 'is-added is-added-b';
    }

    private function clampQuantity(int $quantity): int
    {
        return max(1, min($quantity, $this->getMaxQuantity()));
    }

    /**
     * Message exact selon la cause du plafonnement (stock ou limite par ligne) ou ligne déjà au maximum.
     *
     * @return array{string, bool, bool}
     */
    private function cappedMessage(CartUpdate $update): array
    {
        $limitedByStock = $this->product->getStock() < CartService::MAX_QUANTITY_PER_LINE;

        if (!$this->compact) {
            return [\sprintf('Quantité limitée au stock disponible (%d).', $update->quantity), false, false];
        }

        if (0 === $update->added) {
            return [\sprintf('Cet article est déjà au maximum dans votre panier (%d).', $update->quantity), false, true];
        }

        return [
            $limitedByStock
                ? \sprintf('Quantité limitée au stock disponible (%d).', $update->quantity)
                : \sprintf('Limite de %1$d par article atteinte : quantité ajustée à %1$d dans le panier.', CartService::MAX_QUANTITY_PER_LINE),
            false,
            true,
        ];
    }
}
