<?php

declare(strict_types=1);

namespace App\Entity\Embeddable;

use App\Enum\ShippingCountry;
use Doctrine\ORM\Mapping as ORM;

/**
 * Adresse de livraison copiée dans la commande (snapshot, sans setter).
 * Colonnes nullables : Doctrine instancie toujours l'embeddable et une commande en `cart` n'a pas d'adresse.
 */
#[ORM\Embeddable]
final class ShippingAddress
{
    #[ORM\Column(length: 100, nullable: true)]
    private ?string $fullName = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $line1 = null;

    #[ORM\Column(length: 150, nullable: true)]
    private ?string $line2 = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $postalCode = null;

    #[ORM\Column(length: 100, nullable: true)]
    private ?string $city = null;

    #[ORM\Column(type: 'string', length: 2, nullable: true, enumType: ShippingCountry::class, options: ['fixed' => true])]
    private ?ShippingCountry $country = null;

    public function __construct(
        string $fullName,
        string $line1,
        ?string $line2,
        string $postalCode,
        string $city,
        ShippingCountry $country,
    ) {
        $this->fullName = $fullName;
        $this->line1 = $line1;
        $this->line2 = $line2;
        $this->postalCode = $postalCode;
        $this->city = $city;
        $this->country = $country;
    }

    /**
     * Adresse « vide » d'une commande en `cart` : Doctrine exige un embeddable toujours instancié
     * (le constructeur public impose des valeurs, toutes les colonnes restent nulles ici).
     */
    public static function none(): self
    {
        return (new \ReflectionClass(self::class))->newInstanceWithoutConstructor();
    }

    public function getFullName(): ?string
    {
        return $this->fullName;
    }

    public function getLine1(): ?string
    {
        return $this->line1;
    }

    public function getLine2(): ?string
    {
        return $this->line2;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function getCountry(): ?ShippingCountry
    {
        return $this->country;
    }
}
