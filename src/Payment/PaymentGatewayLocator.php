<?php

declare(strict_types=1);

namespace App\Payment;

use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;
use Symfony\Component\DependencyInjection\ServiceLocator;

/** Fabrique de l'alias PaymentGatewayInterface : choisit la passerelle selon PAYMENT_GATEWAY. */
final class PaymentGatewayLocator
{
    /** @param ServiceLocator<PaymentGatewayInterface> $gateways */
    public function __construct(
        #[AutowireLocator('app.payment_gateway')]
        private readonly ServiceLocator $gateways,
    ) {
    }

    public function get(string $name): PaymentGatewayInterface
    {
        if ('' === $name || !$this->gateways->has($name)) {
            throw new PaymentGatewayUnavailableException(\sprintf(
                'Passerelle de paiement « %s » inconnue ou non configurée (disponibles : %s).',
                $name,
                implode(', ', array_keys($this->gateways->getProvidedServices())),
            ));
        }

        return $this->gateways->get($name);
    }
}
