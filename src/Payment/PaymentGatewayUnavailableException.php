<?php

declare(strict_types=1);

namespace App\Payment;

/** Passerelle active absente, vide ou inconnue : le paiement est indisponible (jamais de repli sur la fausse banque). */
final class PaymentGatewayUnavailableException extends \LogicException
{
}
