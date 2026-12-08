<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Paramètres de la page catalogue (query string) : pagination, filtres de prix, disponibilité et tri.
 *
 * Les prix sont saisis en euros entiers par le visiteur et convertis en centimes pour la requête.
 * Un paramètre trafiqué fait échouer la validation (404 via #[MapQueryString]), jamais une 500.
 */
final readonly class CatalogueQuery
{
    /** Borne haute : évite les débordements d'entier dans le calcul du décalage SQL. */
    public const MAX_PAGE = 10_000;

    /** Prix maximal acceptable pour un filtre, en euros entiers. */
    public const MAX_PRICE_IN_EUROS = 100_000;

    /**
     * Prix saisi en euros entiers (chaîne : un champ vide est accepté, une saisie décimale ou
     * absurde est refusée avant toute conversion en entier).
     */
    private const PRICE_PATTERN = '/^\d{0,6}$/';

    public const SORT_RELEVANCE = 'pertinence';
    public const SORT_PRICE_ASC = 'prix_asc';
    public const SORT_PRICE_DESC = 'prix_desc';
    public const SORT_NEWEST = 'nouveautes';

    /** Libellés des tris proposés, dans l'ordre d'affichage. */
    public const SORTS = [
        self::SORT_RELEVANCE => 'Pertinence',
        self::SORT_PRICE_ASC => 'Prix croissant',
        self::SORT_PRICE_DESC => 'Prix décroissant',
        self::SORT_NEWEST => 'Nouveautés',
    ];

    public function __construct(
        #[Assert\Positive]
        #[Assert\LessThanOrEqual(self::MAX_PAGE)]
        public int $page = 1,
        #[SerializedName('prix_min')]
        #[Assert\Regex(pattern: self::PRICE_PATTERN, message: 'Le prix minimum doit être un nombre entier d\'euros.')]
        public ?string $priceMin = null,
        #[SerializedName('prix_max')]
        #[Assert\Regex(pattern: self::PRICE_PATTERN, message: 'Le prix maximum doit être un nombre entier d\'euros.')]
        public ?string $priceMax = null,
        #[SerializedName('dispo')]
        public bool $inStockOnly = false,
        #[SerializedName('tri')]
        #[Assert\Choice(choices: [self::SORT_RELEVANCE, self::SORT_PRICE_ASC, self::SORT_PRICE_DESC, self::SORT_NEWEST])]
        public string $sort = self::SORT_RELEVANCE,
    ) {
    }

    #[Assert\Callback]
    public function validatePriceRange(ExecutionContextInterface $context): void
    {
        foreach (['priceMin' => $this->minPriceInEuros(), 'priceMax' => $this->maxPriceInEuros()] as $path => $value) {
            if (null !== $value && $value > self::MAX_PRICE_IN_EUROS) {
                $context->buildViolation('Le prix ne peut pas dépasser {{ max }} €.')
                    ->setParameter('{{ max }}', (string) self::MAX_PRICE_IN_EUROS)
                    ->atPath($path)
                    ->addViolation();
            }
        }
    }

    /**
     * Fourchette inversée (min > max) : saisie honnête, non rejetée par la validation ;
     * la page s'affiche avec un message et aucun résultat.
     */
    public function hasInvertedPriceRange(): bool
    {
        $min = $this->minPriceInEuros();
        $max = $this->maxPriceInEuros();

        return null !== $min && null !== $max && $min > $max;
    }

    /** Prix minimum en euros entiers, ou null s'il est absent ou vide. */
    public function minPriceInEuros(): ?int
    {
        return self::toEuros($this->priceMin);
    }

    /** Prix maximum en euros entiers, ou null s'il est absent ou vide. */
    public function maxPriceInEuros(): ?int
    {
        return self::toEuros($this->priceMax);
    }

    public function minPriceInCents(): ?int
    {
        $euros = $this->minPriceInEuros();

        return null === $euros ? null : $euros * 100;
    }

    public function maxPriceInCents(): ?int
    {
        $euros = $this->maxPriceInEuros();

        return null === $euros ? null : $euros * 100;
    }

    private static function toEuros(?string $value): ?int
    {
        return null === $value || '' === $value ? null : (int) $value;
    }

    /** Vrai si au moins un filtre (prix, disponibilité, tri) s'écarte des valeurs par défaut. */
    public function hasActiveFilters(): bool
    {
        return [] !== $this->toQueryParams();
    }

    /**
     * Paramètres d'URL des filtres actifs (hors page), sous leurs noms publics : les valeurs
     * par défaut sont omises pour garder des liens courts.
     *
     * @return array<string, int|string>
     */
    public function toQueryParams(): array
    {
        $params = [];
        if (null !== $this->minPriceInEuros()) {
            $params['prix_min'] = $this->minPriceInEuros();
        }
        if (null !== $this->maxPriceInEuros()) {
            $params['prix_max'] = $this->maxPriceInEuros();
        }
        if ($this->inStockOnly) {
            $params['dispo'] = 1;
        }
        if (self::SORT_RELEVANCE !== $this->sort) {
            $params['tri'] = $this->sort;
        }

        return $params;
    }
}
