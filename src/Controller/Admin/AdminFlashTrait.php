<?php

declare(strict_types=1);

namespace App\Controller\Admin;

/**
 * Le gabarit `templates/bundles/EasyAdminBundle/flash_messages.html.twig` échappe les messages
 * (l'original d'EasyAdmin les affiche avec `|raw`) : ne jamais pré-échapper ici, sous peine de double échappement.
 *
 * À utiliser dans un contrôleur qui hérite d'`AbstractController` (méthode `addFlash()`).
 */
trait AdminFlashTrait
{
    /** Ajoute un message flash ; l'échappement HTML est assuré à l'affichage. */
    private function addSafeFlash(string $type, string $message): void
    {
        $this->addFlash($type, $message);
    }
}
