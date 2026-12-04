<?php

declare(strict_types=1);

namespace App\Twig\Components;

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

    #[LiveProp]
    public ?string $message = null;

    #[LiveProp]
    public bool $messageIsError = false;

    #[LiveAction]
    public function add(CartService $cart): void
    {
        $this->message = null;
        $this->validate();

        $update = $cart->add($this->product->getId()->toRfc4122(), $this->quantity);

        [$this->message, $this->messageIsError] = match ($update->status) {
            CartUpdateStatus::Capped => [\sprintf('Quantité limitée au stock disponible (%d).', $update->quantity), false],
            CartUpdateStatus::Unavailable => ['Produit indisponible.', true],
            default => ['Ajouté au panier.', false],
        };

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
}
