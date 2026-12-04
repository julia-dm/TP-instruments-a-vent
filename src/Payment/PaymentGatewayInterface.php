<?php

declare(strict_types=1);

namespace App\Payment;

use App\Entity\Order;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Passerelle de paiement. L'interface ne couvre que le démarrage ; la confirmation (formulaire interne
 * ou webhook signé) aboutit dans PaymentProcessor::confirm(), indépendant de la passerelle.
 * Chaque implémentation se déclare par #[AsTaggedItem('nom')].
 */
#[AutoconfigureTag('app.payment_gateway')]
interface PaymentGatewayInterface
{
    /** Identifiant court : « fake », plus tard « stripe ». */
    public function getName(): string;

    /** Prépare le paiement et renvoie l'URL vers laquelle rediriger le client. */
    public function start(Order $order): PaymentRedirect;
}
