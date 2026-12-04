<?php

declare(strict_types=1);

namespace App\Controller\Admin;

/**
 * EasyAdmin affiche les messages flash avec `|raw` : toute donnée variable doit être échappée.
 *
 * À utiliser dans un contrôleur qui hérite d'`AbstractController` (méthode `addFlash()`).
 */
trait AdminFlashTrait
{
    /** Ajoute un message flash dont le contenu est échappé pour le HTML. */
    private function addSafeFlash(string $type, string $message): void
    {
        $this->addFlash($type, htmlspecialchars($message, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8'));
    }
}
