<?php

declare(strict_types=1);

namespace App\Dto\Checkout;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire de checkout : adresse + empreinte du panier affiché (champ caché).
 * Classe mutable (hydratée par le composant Form).
 */
final class CheckoutData
{
    #[Assert\Valid]
    public ShippingAddressData $address;

    #[Assert\NotBlank(message: 'Le récapitulatif de commande a expiré, veuillez recommencer.')]
    public ?string $cartFingerprint = null;

    public function __construct()
    {
        $this->address = new ShippingAddressData();
    }
}
