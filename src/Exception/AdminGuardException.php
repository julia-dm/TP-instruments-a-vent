<?php

declare(strict_types=1);

namespace App\Exception;

/** Opération d'administration refusée pour préserver la cohérence (message affichable à l'administrateur). */
final class AdminGuardException extends \RuntimeException
{
}
