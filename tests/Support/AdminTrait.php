<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entity\User;
use App\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FileFormField;

/**
 * Aides pour les tests fonctionnels du back-office. À utiliser avec ConnexionTrait et Factories.
 * Les formulaires EasyAdmin portent un jeton CSRF stateless : `Sec-Fetch-Site: same-origin` et `Origin`
 * suffisent à valider la requête.
 */
trait AdminTrait
{
    private const ADMIN_EMAIL = 'admin@test.local';
    private const ADMIN_MOT_DE_PASSE = 'admin-secret-1';

    /** Crée un administrateur et connecte le client (le client doit avoir été créé avant). */
    private function connecterAdmin(KernelBrowser $client, string $email = self::ADMIN_EMAIL): User
    {
        $admin = UserFactory::new()->admin()->create(['email' => $email, 'plainPassword' => self::ADMIN_MOT_DE_PASSE]);
        $this->seConnecter($client, $email, self::ADMIN_MOT_DE_PASSE);

        return $admin;
    }

    private function urlAdmin(string $crud, string $action = 'index', ?string $id = null): string
    {
        return match ($action) {
            'index' => '/admin/'.$crud,
            'new' => '/admin/'.$crud.'/new',
            default => '/admin/'.$crud.'/'.$id.('detail' === $action ? '' : '/'.$action),
        };
    }

    /**
     * POST « même origine » (jeton CSRF stateless) avec en-tête Origin.
     *
     * @param array<string, mixed> $champs
     * @param array<string, mixed> $fichiers
     */
    private function posterFormulaire(KernelBrowser $client, string $url, array $champs = [], array $fichiers = []): void
    {
        $client->request('POST', $url, $champs, $fichiers, [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_ORIGIN' => 'http://localhost',
        ]);
    }

    /**
     * Soumet le formulaire contenant le bouton donné, en forçant les en-têtes de même origine.
     *
     * @param array<string, mixed>  $valeurs
     * @param array<string, string> $fichiers
     */
    private function soumettre(KernelBrowser $client, Crawler $crawler, string $bouton, array $valeurs = [], array $fichiers = []): Crawler
    {
        $formulaire = $crawler->selectButton($bouton)->form($valeurs);
        foreach ($fichiers as $nom => $chemin) {
            $champ = $formulaire[$nom];
            \assert($champ instanceof FileFormField);
            $champ->upload($chemin);
        }

        return $client->submit($formulaire, [], [
            'HTTP_SEC_FETCH_SITE' => 'same-origin',
            'HTTP_ORIGIN' => 'http://localhost',
        ]);
    }

    /** Jeton CSRF d'une action de workflow, lu sur la page de détail de la commande. */
    private function jetonTransition(KernelBrowser $client, string $orderId, string $transition): string
    {
        $crawler = $client->request('GET', $this->urlAdmin('order', 'detail', $orderId));
        $champ = $crawler->filter(\sprintf('form[action$="/%s"] input[name=_token]', $transition));
        self::assertCount(1, $champ, \sprintf('Le formulaire « %s » doit être présent sur le détail.', $transition));

        return (string) $champ->attr('value');
    }

    /** Texte de tous les messages flash affichés sur la page courante. */
    private function messagesFlash(KernelBrowser $client): string
    {
        return $client->getCrawler()->filter('body')->text();
    }

    /** Jeton de suppression natif (`ea-delete-<contrôleur>`), lu dans le formulaire caché de la page de liste. */
    private function jetonSuppression(KernelBrowser $client, string $crud = 'product'): string
    {
        $champ = $client->request('GET', $this->urlAdmin($crud))->filter('#action-confirmation-form input[name=token]');
        self::assertCount(1, $champ, 'Le jeton de suppression doit figurer sur la page de liste.');

        return (string) $champ->attr('value');
    }
}
