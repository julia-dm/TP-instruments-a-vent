<?php

declare(strict_types=1);

namespace App\Dto;

use App\Entity\User;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Données du formulaire d'inscription.
 *
 * Classe mutable (et non readonly) car le composant Form hydrate les propriétés ;
 * les valeurs peuvent être nulles (champ vide ou invalide : le Form écrit null, NotBlank répond) ;
 * l'e-mail est normalisé (espaces, minuscules) par un hook de propriété.
 */
#[UniqueEntity(fields: ['email'], entityClass: User::class, message: 'Un compte existe déjà avec cette adresse e-mail.')]
final class RegistrationData
{
    #[Assert\NotBlank(message: 'Veuillez saisir votre adresse e-mail.')]
    #[Assert\Email(message: 'Cette adresse e-mail n\'est pas valide.')]
    #[Assert\Length(max: 180)]
    public ?string $email = null {
        set => null === $value ? null : mb_strtolower(trim($value));
    }

    #[Assert\NotBlank(message: 'Veuillez saisir un mot de passe.')]
    #[Assert\Length(min: 8, minMessage: 'Le mot de passe doit contenir au moins {{ limit }} caractères.', max: 4096)]
    public ?string $plainPassword = null;
}
