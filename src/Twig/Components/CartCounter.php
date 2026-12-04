<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveListener;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class CartCounter
{
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    /** Déclenche simplement un nouveau rendu à la réception de l'événement. */
    #[LiveListener('cart:updated')]
    public function refresh(): void
    {
    }

    public function getCount(): int
    {
        return $this->cart->count();
    }
}
