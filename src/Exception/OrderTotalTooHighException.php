<?php

declare(strict_types=1);

namespace App\Exception;

use App\Service\OrderPlacer;

/** Le total du panier dépasse le plafond métier d'une commande. */
final class OrderTotalTooHighException extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct(\sprintf(
            'Le montant de la commande dépasse le maximum autorisé (%s €). Réduisez les quantités ou retirez des articles.',
            number_format(OrderPlacer::MAX_ORDER_TOTAL_IN_CENTS / 100, 0, ',', ' '),
        ));
    }
}
