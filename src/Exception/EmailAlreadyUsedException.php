<?php

declare(strict_types=1);

namespace App\Exception;

/**
 * Levée lorsqu'un compte existe déjà avec l'adresse e-mail fournie
 * (cas d'inscriptions simultanées qui passent la validation avant l'écriture).
 */
final class EmailAlreadyUsedException extends \RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('Un compte existe déjà avec cette adresse e-mail.', 0, $previous);
    }
}
