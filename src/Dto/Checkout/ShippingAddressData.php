<?php

declare(strict_types=1);

namespace App\Dto\Checkout;

use App\Entity\Embeddable\ShippingAddress;
use App\Enum\ShippingCountry;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Adresse saisie au checkout. Classe mutable (hydratée par le composant Form) ; valeurs nullables
 * (champ vide : le Form écrit null, NotBlank répond).
 */
final class ShippingAddressData
{
    #[Assert\NotBlank(message: 'Veuillez saisir le nom du destinataire.')]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/[\p{Cc}\p{Cf}]/u', match: false, message: 'Caractères non autorisés.')]
    public ?string $fullName = null {
        set => null === $value ? null : trim($value);
    }

    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse.')]
    #[Assert\Length(max: 150)]
    #[Assert\Regex(pattern: '/[\p{Cc}\p{Cf}]/u', match: false, message: 'Caractères non autorisés.')]
    public ?string $line1 = null {
        set => null === $value ? null : trim($value);
    }

    #[Assert\Length(max: 150)]
    #[Assert\Regex(pattern: '/[\p{Cc}\p{Cf}]/u', match: false, message: 'Caractères non autorisés.')]
    public ?string $line2 = null {
        set => null === $value || '' === trim($value) ? null : trim($value);
    }

    #[Assert\NotBlank(message: 'Veuillez saisir le code postal.')]
    #[Assert\Length(max: 10)]
    #[Assert\Regex(pattern: '/[\p{Cc}\p{Cf}]/u', match: false, message: 'Caractères non autorisés.')]
    public ?string $postalCode = null {
        set => null === $value ? null : trim($value);
    }

    #[Assert\NotBlank(message: 'Veuillez saisir la ville.')]
    #[Assert\Length(max: 100)]
    #[Assert\Regex(pattern: '/[\p{Cc}\p{Cf}]/u', match: false, message: 'Caractères non autorisés.')]
    public ?string $city = null {
        set => null === $value ? null : trim($value);
    }

    #[Assert\NotNull(message: 'Veuillez choisir un pays.')]
    public ?ShippingCountry $country = ShippingCountry::France;

    #[Assert\Callback]
    public function validatePostalCode(ExecutionContextInterface $context): void
    {
        if (null === $this->country || null === $this->postalCode || '' === $this->postalCode) {
            return;
        }

        if (!$this->country->isValidPostalCode($this->postalCode)) {
            $context->buildViolation('Le code postal doit comporter {{ n }} chiffres pour ce pays.')
                ->setParameter('{{ n }}', (string) $this->country->postalCodeLength())
                ->atPath('postalCode')
                ->addViolation();
        }
    }

    /** À appeler uniquement après validation réussie. */
    public function toEmbeddable(): ShippingAddress
    {
        if (null === $this->fullName || null === $this->line1 || null === $this->postalCode || null === $this->city || null === $this->country) {
            throw new \LogicException('Adresse incomplète : la validation doit précéder la conversion.');
        }

        return new ShippingAddress($this->fullName, $this->line1, $this->line2, $this->postalCode, $this->city, $this->country);
    }

    public static function fromEmbeddable(ShippingAddress $address): self
    {
        $data = new self();
        $data->fullName = $address->getFullName();
        $data->line1 = $address->getLine1();
        $data->line2 = $address->getLine2();
        $data->postalCode = $address->getPostalCode();
        $data->city = $address->getCity();
        $data->country = $address->getCountry();

        return $data;
    }
}
