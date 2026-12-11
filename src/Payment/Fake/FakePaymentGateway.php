<?php

declare(strict_types=1);

namespace App\Payment\Fake;

use App\Entity\Order;
use App\Payment\PaymentGatewayInterface;
use App\Payment\PaymentGatewayUnavailableException;
use App\Payment\PaymentRedirect;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Uid\Uuid;

/** Passerelle factice : redirige vers la fausse page bancaire interne (FakePaymentController). */
#[AsTaggedItem('fake')]
final class FakePaymentGateway implements PaymentGatewayInterface
{
    public const NAME = 'fake';

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        #[Autowire('%env(PAYMENT_GATEWAY)%')]
        private readonly string $activeGateway,
        /** Garde-fou : en prod, la passerelle factice exige PAYMENT_FAKE_ALLOWED=1 (0 par défaut, voir .env). */
        #[Autowire('%env(bool:PAYMENT_FAKE_ALLOWED)%')]
        private readonly bool $allowed,
    ) {
    }

    public function getName(): string
    {
        return self::NAME;
    }

    public function start(Order $order): PaymentRedirect
    {
        if (!$this->allowed) {
            throw new PaymentGatewayUnavailableException('La passerelle factice est interdite dans cet environnement (PAYMENT_FAKE_ALLOWED=0).');
        }

        return new PaymentRedirect($this->urlGenerator->generate('app_fake_payment_show', [
            'id' => $order->getId()->toRfc4122(),
        ]));
    }

    /** Vrai si la passerelle configurée est la passerelle factice ET qu'elle est autorisée (PAYMENT_FAKE_ALLOWED). */
    public function isActive(): bool
    {
        return $this->allowed && self::NAME === $this->activeGateway;
    }

    public function newTransactionId(): string
    {
        return 'FAKE-'.Uuid::v7()->toRfc4122();
    }
}
