<?php

declare(strict_types=1);

namespace App\Twig;

use App\Payment\Fake\FakePaymentGateway;
use Twig\Attribute\AsTwigFunction;

/** Indique aux gabarits si la passerelle de paiement factice est active (bandeau « paiement simulé »). */
final class PaymentExtension
{
    public function __construct(private readonly FakePaymentGateway $fakeGateway)
    {
    }

    #[AsTwigFunction('fake_payment_active')]
    public function fakePaymentActive(): bool
    {
        return $this->fakeGateway->isActive();
    }
}
