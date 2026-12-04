<?php

declare(strict_types=1);

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\KernelBrowser;

/**
 * Aide pour les tests fonctionnels : le CSRF est « stateless » (SameOriginCsrfTokenManager).
 * L'en-tête `Sec-Fetch-Site: same-origin` suffit à valider la requête, et la valeur du jeton
 * rendue dans le HTML est la valeur fixe `csrf-token`.
 */
trait ConnexionTrait
{
    private const JETON_CSRF = 'csrf-token';

    /**
     * Crée le client puis purge le pool des limiteurs (connexion, inscription), persistant sur disque :
     * évite les 429 parasites entre tests. À appeler AVANT toute création de factory.
     */
    private function creerClient(): KernelBrowser
    {
        $client = static::createClient();
        static::getContainer()->get('cache.rate_limiter')->clear();

        return $client;
    }

    /** @param array<string, mixed> $champs */
    private function posterAvecCsrf(KernelBrowser $client, string $url, array $champs): void
    {
        $client->request('POST', $url, $champs, [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    private function seConnecter(KernelBrowser $client, string $email, string $motDePasse): void
    {
        $this->posterAvecCsrf($client, '/connexion', [
            '_username' => $email,
            '_password' => $motDePasse,
            '_csrf_token' => self::JETON_CSRF,
        ]);
    }
}
