<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\User;
use App\Factory\UserFactory;
use App\Tests\Support\AdminTrait;
use App\Tests\Support\ConnexionTrait;
use App\Tests\Support\PaiementTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/** CRUD des utilisateurs : hachage du mot de passe et garde-fous de l'administrateur sur lui-même. */
final class UtilisateursAdminTest extends WebTestCase
{
    use AdminTrait;
    use ConnexionTrait;
    use Factories;
    use PaiementTrait;
    use ResetDatabase;

    /** @return array<string, mixed>|null */
    private function ligneUtilisateur(string $email): ?array
    {
        $ligne = $this->connexion()->fetchAssociative('SELECT id, email, roles, password FROM `user` WHERE email = ?', [$email]);

        return false === $ligne ? null : $ligne;
    }

    private function nombreUtilisateurs(): int
    {
        return (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM `user`');
    }

    private function idRfc(User $user): string
    {
        return $user->getId()->toRfc4122();
    }

    // --- Création

    public function testLaCreationHacheLeMotDePasseEtPermetLaConnexion(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $crawler = $client->request('GET', $this->urlAdmin('user', 'new'));
        self::assertResponseIsSuccessful();
        $this->soumettre($client, $crawler, 'Créer', [
            'User[email]' => 'nouveau@test.local',
            'User[plainPassword][first]' => 'mot-de-passe-9',
            'User[plainPassword][second]' => 'mot-de-passe-9',
        ]);

        $ligne = $this->ligneUtilisateur('nouveau@test.local');
        self::assertNotNull($ligne, 'L\'utilisateur doit être créé.');
        self::assertNotSame('mot-de-passe-9', $ligne['password'], 'Le mot de passe ne doit pas être stocké en clair.');
        self::assertStringStartsWith('$', $ligne['password'], 'Le mot de passe doit être un hash.');

        // Connexion avec ce mot de passe, après remise à zéro de la session du navigateur
        $client->restart();
        $this->seConnecter($client, 'nouveau@test.local', 'mot-de-passe-9');
        $client->request('GET', '/compte/commandes');
        self::assertResponseIsSuccessful('La connexion avec le mot de passe saisi doit fonctionner.');
    }

    public function testUnMotDePasseVideEstRefuseALaCreation(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $crawler = $client->request('GET', $this->urlAdmin('user', 'new'));
        $this->soumettre($client, $crawler, 'Créer', ['User[email]' => 'vide@test.local']);

        self::assertNull($this->ligneUtilisateur('vide@test.local'), 'Sans mot de passe, aucun utilisateur.');
        self::assertResponseStatusCodeSame(422);
    }

    public function testUnMotDePasseDeMoinsDeHuitCaracteresEstRefuse(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $crawler = $client->request('GET', $this->urlAdmin('user', 'new'));
        $this->soumettre($client, $crawler, 'Créer', [
            'User[email]' => 'court@test.local',
            'User[plainPassword][first]' => '1234567',
            'User[plainPassword][second]' => '1234567',
        ]);

        self::assertNull($this->ligneUtilisateur('court@test.local'), 'Un mot de passe de 7 caractères doit être refusé.');
        self::assertResponseStatusCodeSame(422);
    }

    // --- Édition

    public function testUneEditionSansMotDePasseLaisseLeHashInchange(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $cible = UserFactory::createOne(['email' => 'cible@test.local', 'plainPassword' => 'ancien-secret']);
        $hashAvant = $this->ligneUtilisateur('cible@test.local')['password'] ?? null;

        $crawler = $client->request('GET', $this->urlAdmin('user', 'edit', $this->idRfc($cible)));
        $this->soumettre($client, $crawler, 'Sauvegarder', ['User[email]' => 'cible-modifiee@test.local']);

        $ligne = $this->ligneUtilisateur('cible-modifiee@test.local');
        self::assertNotNull($ligne, 'L\'e-mail doit être modifié.');
        self::assertSame($hashAvant, $ligne['password'], 'Le hash ne doit pas changer sans nouveau mot de passe.');
    }

    public function testUneEditionAvecMotDePasseLeRehache(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $cible = UserFactory::createOne(['email' => 'cible@test.local', 'plainPassword' => 'ancien-secret']);
        $hashAvant = $this->ligneUtilisateur('cible@test.local')['password'] ?? null;

        $crawler = $client->request('GET', $this->urlAdmin('user', 'edit', $this->idRfc($cible)));
        $this->soumettre($client, $crawler, 'Sauvegarder', [
            'User[plainPassword][first]' => 'nouveau-secret',
            'User[plainPassword][second]' => 'nouveau-secret',
        ]);

        $hashApres = $this->ligneUtilisateur('cible@test.local')['password'] ?? null;
        self::assertNotSame($hashAvant, $hashApres, 'Le hash doit changer.');
        self::assertNotSame('nouveau-secret', $hashApres);
    }

    public function testLAdminNePeutPasSeRetirerLeRoleAdministrateur(): void
    {
        $client = $this->creerClient();
        $admin = $this->connecterAdmin($client);

        $crawler = $client->request('GET', $this->urlAdmin('user', 'edit', $this->idRfc($admin)));
        $cases = $crawler->filter('input[name="User[roles][]"]');
        self::assertGreaterThan(0, $cases->count(), 'La case du rôle doit être affichée.');
        self::assertNotNull($cases->first()->attr('disabled'), 'La case doit être désactivée pour soi-même.');
    }

    public function testUnPostForgeRetirantLeRoleAdminDeSoiEstRefuse(): void
    {
        $client = $this->creerClient();
        $admin = $this->connecterAdmin($client);

        // Formulaire valide lu sur la page d'édition, puis POST forgé sans le rôle
        $crawler = $client->request('GET', $this->urlAdmin('user', 'edit', $this->idRfc($admin)));
        $formulaire = $crawler->selectButton('Sauvegarder')->form();
        $champs = $formulaire->getPhpValues();
        unset($champs['User']['roles']);
        $champs['User']['email'] = self::ADMIN_EMAIL;
        $this->posterFormulaire($client, $formulaire->getUri(), $champs);

        $ligne = $this->ligneUtilisateur(self::ADMIN_EMAIL);
        self::assertStringContainsString('ROLE_ADMIN', (string) ($ligne['roles'] ?? ''), 'Le rôle administrateur doit être conservé.');
        $client->followRedirect();
        self::assertStringContainsString('vous retirer le rôle administrateur', $this->messagesFlash($client), 'Le refus serveur doit être signalé (et non un simple échec de formulaire).');
    }

    // --- Rôles forgés, autres administrateurs, origine

    public function testUnPostForgeAvecUnRoleInconnuEstRefuseAvecUn422(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $cible = UserFactory::createOne(['email' => 'cible@test.local']);

        $crawler = $client->request('GET', $this->urlAdmin('user', 'edit', $this->idRfc($cible)));
        $champs = $crawler->selectButton('Sauvegarder')->form()->getPhpValues();
        $champs['User']['roles'] = ['ROLE_SUPER_ADMIN'];
        $this->posterFormulaire($client, $this->urlAdmin('user', 'edit', $this->idRfc($cible)), $champs);

        self::assertResponseStatusCodeSame(422);
        self::assertStringNotContainsString('ROLE_SUPER_ADMIN', (string) ($this->ligneUtilisateur('cible@test.local')['roles'] ?? ''), 'Le rôle forgé ne doit pas être enregistré.');
    }

    public function testUnAdminPeutRetirerLeRoleAdminAUnAutreAdminQuandIlEnResteUn(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $autre = UserFactory::new()->admin()->create(['email' => 'autre-admin@test.local']);

        $crawler = $client->request('GET', $this->urlAdmin('user', 'edit', $this->idRfc($autre)));
        $champs = $crawler->selectButton('Sauvegarder')->form()->getPhpValues();
        unset($champs['User']['roles']);
        $this->posterFormulaire($client, $this->urlAdmin('user', 'edit', $this->idRfc($autre)), $champs);

        self::assertStringNotContainsString('ROLE_ADMIN', (string) ($this->ligneUtilisateur('autre-admin@test.local')['roles'] ?? ''), 'Le rôle doit être retiré : un autre administrateur subsiste.');
    }

    public function testUnFormulaireAdminPosteDepuisUneAutreOrigineSansJetonValideEstRejete(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);

        $crawler = $client->request('GET', $this->urlAdmin('user', 'new'));
        $champs = $crawler->selectButton('Créer')->form([
            'User[email]' => 'pirate@test.local',
            'User[plainPassword][first]' => 'mot-de-passe-9',
            'User[plainPassword][second]' => 'mot-de-passe-9',
        ])->getPhpValues();
        // Un site tiers ne connaît pas le jeton du formulaire (jeton de session d'EasyAdmin, pas stateless)
        $champs['User']['_token'] = 'jeton-devine-par-un-site-tiers';
        $client->request('POST', $this->urlAdmin('user', 'new'), $champs, [], [
            'HTTP_ORIGIN' => 'http://site-pirate.example',
        ]);

        self::assertNull($this->ligneUtilisateur('pirate@test.local'), 'Une requête d\'une autre origine ne doit rien créer.');
        self::assertSame(1, $this->nombreUtilisateurs(), 'Seul l\'administrateur existe.');
    }

    // --- Suppression

    public function testLAdminNePeutPasSeSupprimer(): void
    {
        $client = $this->creerClient();
        $admin = $this->connecterAdmin($client);
        UserFactory::createOne(['email' => 'autre@test.local']);

        $client->request('GET', $this->urlAdmin('user', 'detail', $this->idRfc($admin)));
        self::assertSelectorNotExists('a.action-delete', 'Pas de bouton Supprimer sur son propre compte.');

        // POST forgé avec un jeton valide
        $jeton = $this->jetonSuppression($client, 'user');
        $this->posterFormulaire($client, $this->urlAdmin('user', 'delete', $this->idRfc($admin)), ['token' => $jeton]);

        self::assertNotNull($this->ligneUtilisateur(self::ADMIN_EMAIL), 'L\'administrateur ne doit pas être supprimé.');
        $client->followRedirect();
        self::assertStringContainsString('propre compte', $this->messagesFlash($client), 'Un message explicite est attendu.');
    }

    public function testUnUtilisateurAvecDesCommandesNePeutPasEtreSupprime(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $client_ = UserFactory::createOne(['email' => 'acheteur@test.local']);
        $this->commande([[$this->produit(), 1]], ['checkout'], $client_);

        $client->request('GET', $this->urlAdmin('user', 'detail', $this->idRfc($client_)));
        self::assertSelectorNotExists('a.action-delete', 'Pas de bouton Supprimer pour un utilisateur ayant des commandes.');

        $jeton = $this->jetonSuppression($client, 'user');
        $this->posterFormulaire($client, $this->urlAdmin('user', 'delete', $this->idRfc($client_)), ['token' => $jeton]);

        self::assertNotNull($this->ligneUtilisateur('acheteur@test.local'), 'L\'utilisateur ayant des commandes doit subsister.');
        self::assertSame(1, (int) $this->connexion()->fetchOne('SELECT COUNT(*) FROM `order`'), 'La commande doit subsister.');
    }

    public function testUnUtilisateurSansCommandePeutEtreSupprime(): void
    {
        $client = $this->creerClient();
        $this->connecterAdmin($client);
        $cible = UserFactory::createOne(['email' => 'partant@test.local']);

        $jeton = $this->jetonSuppression($client, 'user');
        $this->posterFormulaire($client, $this->urlAdmin('user', 'delete', $this->idRfc($cible)), ['token' => $jeton]);

        self::assertNull($this->ligneUtilisateur('partant@test.local'), 'Un utilisateur sans commande peut être supprimé.');
        self::assertSame(1, $this->nombreUtilisateurs(), 'Seul l\'administrateur reste.');
    }
}
