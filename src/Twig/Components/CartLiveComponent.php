<?php

declare(strict_types=1);

namespace App\Twig\Components;

use App\Dto\Cart\CartSummary;
use App\Service\CartService;
use Symfony\UX\LiveComponent\Attribute\AsLiveComponent;
use Symfony\UX\LiveComponent\Attribute\LiveAction;
use Symfony\UX\LiveComponent\Attribute\LiveArg;
use Symfony\UX\LiveComponent\ComponentToolsTrait;
use Symfony\UX\LiveComponent\DefaultActionTrait;

#[AsLiveComponent]
final class CartLiveComponent
{
    use ComponentToolsTrait;
    use DefaultActionTrait;

    public function __construct(private readonly CartService $cart)
    {
    }

    public function getCart(): CartSummary
    {
        return $this->cart->getCart();
    }

    #[LiveAction]
    public function increment(#[LiveArg] string $productId): void
    {
        $this->change($productId, 1);
    }

    #[LiveAction]
    public function decrement(#[LiveArg] string $productId): void
    {
        $this->change($productId, -1);
    }

    #[LiveAction]
    public function remove(#[LiveArg] string $productId): void
    {
        $this->cart->remove($productId);
        $this->emit('cart:updated');
    }

    #[LiveAction]
    public function clear(): void
    {
        $this->cart->clear();
        $this->emit('cart:updated');
    }

    private function change(string $productId, int $delta): void
    {
        foreach ($this->cart->getCart()->lines as $line) {
            if ($line->product->getId()->toRfc4122() === $productId) {
                $target = $line->quantity + $delta;
                if ($target >= 1) {
                    $this->cart->setQuantity($productId, $target);
                }
                break;
            }
        }
        $this->emit('cart:updated');
    }
}
