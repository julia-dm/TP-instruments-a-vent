<?php

declare(strict_types=1);

namespace App\Exception;

/** Le panier a changé depuis l'affichage du récapitulatif (prix, stock, quantité, onglet parallèle). */
final class CartChangedException extends \RuntimeException
{
    /**
     * @param list<string> $notices messages de correction à présenter au client
     */
    public function __construct(private readonly array $notices = [])
    {
        parent::__construct('Votre panier a été modifié : veuillez le vérifier avant de commander.');
    }

    /** @return list<string> */
    public function getNotices(): array
    {
        return $this->notices;
    }
}
