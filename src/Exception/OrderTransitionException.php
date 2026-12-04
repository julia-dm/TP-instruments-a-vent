<?php

declare(strict_types=1);

namespace App\Exception;

final class OrderTransitionException extends \RuntimeException
{
    public static function forTransition(string $transition, string $reference): self
    {
        return new self(\sprintf('La transition « %s » est impossible pour la commande %s.', $transition, $reference));
    }
}
