<?php

declare(strict_types=1);

namespace App\Story;

use App\Entity\Category;
use App\Entity\Product;
use App\Factory\CategoryFactory;
use App\Factory\OrderFactory;
use App\Factory\ProductFactory;
use App\Factory\UserFactory;
use Symfony\Component\Clock\Clock;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Données de démo : instruments à vent, sous-famille des bois (ADR 0001).
 * Montants en centimes (int). Comptes : admin@instruments.test et client@instruments.test ; leurs mots de passe viennent
 * de DEMO_ADMIN_PASSWORD / DEMO_CLIENT_PASSWORD (non vides partout sauf en `test` ; valeurs de démo dans .env.dev).
 *
 * Commandes de démo : aucune en `cart`. Chaque état du workflow `order_process` est couvert, notamment
 * pour le client de démo (pending_payment, paid, shipped, cancelled, refunded). Les statuts sont obtenus
 * uniquement par les transitions du workflow (jamais de setStatus()) ; les commandes sont datées dans le
 * passé grâce à un MockClock temporaire, restauré à la fin.
 */
#[AsFixture(name: 'main')]
final class AppStory extends Story
{
    public const ADMIN_EMAIL = 'admin@instruments.test';
    public const ADMIN_PASSWORD = 'admin1234';
    public const CLIENT_EMAIL = 'client@instruments.test';
    public const CLIENT_PASSWORD = 'motdepasse';

    /**
     * slug => [nom, description, produits]. Produit : [nom, description, prix TTC en centimes, stock, image].
     */
    private const CATALOGUE = [
        'flutes-traversieres' => [
            'Flûtes traversières',
            'Flûtes en ut, du modèle d\'étude à l\'instrument de concert en argent massif.',
            [
                ['Yamaha YFL-222', 'Flûte d\'étude en maillechort argenté, tête courbe ou droite, mécanisme en ligne. Idéale pour débuter.', 74900, 12, 'flute-traversiere.jpg'],
                ['Trevor James 10X', 'Flûte d\'étude à plateaux fermés, tête argentée, bonne projection. Livrée avec étui.', 67900, 8, 'flute-traversiere-5.jpg'],
                ['Pearl PF-505E', 'Flûte d\'étude avancée avec mécanisme de mi, embouchure ovale. Sonorité chaleureuse.', 116900, 5, 'flute-traversiere-6.jpg'],
                ['Yamaha YFL-372', 'Tête en argent massif, corps argenté, pieds en si. Pour l\'élève avancé.', 164900, 4, 'flute-traversiere-2.jpg'],
                ['Miyazawa PA-102', 'Flûte professionnelle à tête en argent massif, clés en ligne. Réponse précise.', 349000, 2, 'flute-traversiere-4.jpg'],
                ['Powell Sonare 801', 'Flûte professionnelle en argent massif, tube mince, réputée pour sa projection.', 589000, 1, 'flute-traversiere-3.jpg'],
            ],
        ],
        'flutes-a-bec' => [
            'Flûtes à bec',
            'Flûtes à bec soprano, alto et ténor, en plastique ou en bois de poirier et de buis.',
            [
                ['Yamaha YRS-24B soprano', 'Flûte à bec soprano en ABS, doigtés baroques. Robuste, parfaite pour l\'école.', 1290, 60, 'flute-a-bec-2.jpg'],
                ['Mollenhauer Prima alto', 'Flûte à bec alto en plastique de haute qualité, justesse remarquable.', 8900, 20, 'flute-a-bec.jpg'],
                ['Moeck Rondo alto', 'Flûte à bec alto en érable, doigtés baroques, timbre rond.', 18900, 15, 'flute-a-bec-3.jpg'],
                ['Küng Studio alto', 'Alto en poirier suisse, bec à fenêtre étroite, pour l\'élève avancé.', 31900, 9, 'flute-a-bec-4.jpg'],
                ['Mollenhauer Denner ténor', 'Ténor en buis d\'après Denner, doubles trous, pour l\'ensemble de flûtes.', 149000, 3, 'flute-a-bec-5.jpg'],
                ['Moeck Rottenburgh ténor', 'Ténor en érable d\'après Rottenburgh, doubles trous, étui rigide fourni.', 84900, 2, 'flute-a-bec-6.jpg'],
            ],
        ],
        'clarinettes' => [
            'Clarinettes',
            'Clarinettes en si bémol et en la, en ABS ou en grenadille, pour l\'orchestre comme pour le jazz.',
            [
                ['Yamaha YCL-255', 'Clarinette si bémol en ABS, 17 clés, 6 anneaux. Référence pour débuter.', 64900, 14, 'clarinette-5.jpg'],
                ['Buffet Crampon E11', 'Clarinette si bémol en grenadille, tradition française, timbre rond.', 104900, 7, 'clarinette-2.jpg'],
                ['Selmer Paris Signature', 'Clarinette si bémol en grenadille, justesse soignée, clétage argenté.', 339000, 4, 'clarinette.jpg'],
                ['Yamaha YCL-450', 'Clarinette si bémol en grenadille, perce affinée, pour l\'élève avancé.', 159000, 5, 'clarinette-6.jpg'],
                ['Buffet Crampon Tosca', 'Clarinette professionnelle en grenadille, réponse souple, projection ample.', 489000, 2, 'clarinette-3.jpg'],
                ['Buffet Crampon R13 en la', 'Clarinette en la, standard de l\'orchestre, grenadille sélectionnée.', 389000, 0, 'clarinette-4.jpg'],
            ],
        ],
        'hautbois' => [
            'Hautbois',
            'Hautbois d\'étude et de concert, systèmes conservatoire, à anches doubles.',
            [
                ['Yamaha YOB-241', 'Hautbois d\'étude en ABS, système conservatoire, mécanisme robuste.', 209000, 6, 'hautbois-6.jpg'],
                ['Buffet Crampon BC4052', 'Hautbois en grenadille, tradition française, 2e octave automatique.', 389000, 3, 'hautbois.jpg'],
                ['Loree Royal', 'Hautbois professionnel en grenadille, clétage argenté, grande finesse.', 1189000, 1, 'hautbois-3.jpg'],
                ['Howarth S10', 'Hautbois d\'étude supérieur en grenadille, sonorité claire.', 309000, 3, 'hautbois-5.jpg'],
                ['Marigaux M2', 'Hautbois semi-professionnel en grenadille, pour le conservatoire.', 579000, 2, 'hautbois-4.jpg'],
                ['Fox 333', 'Hautbois d\'étude en résine, excellent rapport qualité-prix.', 169000, 6, 'hautbois-2.jpg'],
            ],
        ],
        'bassons' => [
            'Bassons',
            'Bassons et contrebassons du modèle d\'étude au modèle de concert, en érable.',
            [
                ['Fox Renard 220', 'Basson d\'étude en érable, 24 clés, bocal inclus. Pour débuter.', 569000, 4, 'basson-6.jpg'],
                ['Schreiber WS 5016', 'Basson en érable flammé, système allemand, justesse soignée.', 1490000, 2, 'basson.jpg'],
                ['Heckel 9000', 'Basson de concert, érable de choix, sonorité profonde.', 4290000, 1, 'basson-3.jpg'],
                ['Moosmann 222', 'Basson pour l\'élève avancé, finition vernie, clés argentées.', 1189000, 2, 'basson-4.jpg'],
                ['Fox Renard 240', 'Basson semi-professionnel en érable, mécanisme révisé en atelier.', 949000, 3, 'basson-5.jpg'],
                ['Yamaha YFG-811', 'Basson professionnel, construction raffinée, réponse équilibrée.', 1749000, 1, 'basson-2.jpg'],
            ],
        ],
        'saxophones' => [
            'Saxophones',
            'Saxophones soprano, alto, ténor et baryton, des modèles d\'étude aux instruments de scène.',
            [
                ['Yamaha YAS-280 alto', 'Saxophone alto verni or, léger et ergonomique. Le plus vendu pour débuter.', 124900, 15, 'saxophone.jpg'],
                ['Selmer Paris Axos alto', 'Alto à corps en laiton, gravure soignée, sonorité riche pour le jazz.', 329000, 5, 'saxophone-2.jpg'],
                ['Yamaha YTS-480 ténor', 'Ténor verni or, perce étudiée, grave puissant et souple.', 259000, 6, 'saxophone-5.jpg'],
                ['Yanagisawa A-WO1 alto', 'Alto de conservatoire en laiton verni, mécanique précise.', 309000, 4, 'saxophone-3.jpg'],
                ['Selmer Paris Supreme alto', 'Alto professionnel, gravure à la main, polyvalence totale.', 649000, 2, 'saxophone-4.jpg'],
                ['Keilwerth SX90R baryton', 'Baryton en laiton, grave jusqu\'au la, pour le big band.', 949000, 1, 'saxophone-6.jpg'],
            ],
        ],
    ];

    public function __construct(
        #[Autowire('%kernel.environment%')]
        private readonly string $environment = 'dev',
        #[Autowire(env: 'DEMO_ADMIN_PASSWORD')]
        private readonly string $demoAdminPassword = '',
        #[Autowire(env: 'DEMO_CLIENT_PASSWORD')]
        private readonly string $demoClientPassword = '',
    ) {
    }

    public function build(): void
    {
        // Comptes de démo : mots de passe exigés par variable d'environnement (valeurs par défaut en test seulement).
        UserFactory::new()->admin()->create([
            'email' => self::ADMIN_EMAIL,
            'plainPassword' => $this->motDePasse('DEMO_ADMIN_PASSWORD', $this->demoAdminPassword, self::ADMIN_PASSWORD),
        ]);
        $client = UserFactory::createOne([
            'email' => self::CLIENT_EMAIL,
            'plainPassword' => $this->motDePasse('DEMO_CLIENT_PASSWORD', $this->demoClientPassword, self::CLIENT_PASSWORD),
        ]);

        // Catégories (fixes, ADR 0001) et produits.
        $produits = [];
        $position = 1;
        foreach (self::CATALOGUE as $slug => [$nom, $description, $liste]) {
            /** @var Category $categorie */
            $categorie = CategoryFactory::createOne([
                'name' => $nom,
                'slug' => $slug,
                'description' => $description,
                'position' => $position++,
            ]);

            foreach ($liste as $i => [$nomProduit, $descriptionProduit, $prix, $stock, $image]) {
                /** @var Product $produit */
                $produit = ProductFactory::createOne([
                    'category' => $categorie,
                    'name' => $nomProduit,
                    'description' => $descriptionProduit,
                    'priceInCents' => $prix,
                    'stock' => $stock,
                    // Une photo distincte par produit (public/uploads/products/, crédits dans docs/credits-images.md).
                    'imageFilename' => $image,
                    // Un produit sur 18 retiré du catalogue, pour la démo du back-office.
                    'isActive' => !('hautbois' === $slug && 5 === $i),
                ]);
                $produits[] = $produit;
            }
        }

        // Clients aléatoires.
        $clients = UserFactory::createMany(5);
        $clients[] = $client;

        // Commandes de démo : lignes snapshot, total recalculé en centimes, statut par le workflow.
        $actifs = array_values(array_filter($produits, static fn (Product $p): bool => $p->isActive()));
        $parcours = [
            ['checkout'],
            ['checkout', 'pay'],
            ['checkout', 'pay', 'ship'],
            ['checkout', 'cancel'],
            ['checkout', 'pay', 'refund'],
        ];

        // Le client de démo a une commande dans chaque état ; les autres clients, des états variés.
        $plan = [];
        foreach ($parcours as $transitions) {
            $plan[] = [$client, $transitions];
        }
        foreach (\array_slice($clients, 0, 5) as $i => $acheteur) {
            $plan[] = [$acheteur, $parcours[$i % \count($parcours)]];
            $plan[] = [$acheteur, $parcours[($i + 2) % \count($parcours)]];
        }

        $horlogeInitiale = Clock::get();
        try {
            foreach ($plan as $n => [$acheteur, $transitions]) {
                // Date passée entre 2 et 60 jours, plus ancienne pour les premières commandes.
                $jours = 2 + (($n * 7) % 59);
                Clock::set(new MockClock(new \DateTimeImmutable(\sprintf('-%d days 10:30', $jours))));

                $lignes = [];
                foreach (array_rand($actifs, 2 + $n % 2) as $cle) {
                    $lignes[] = [$actifs[$cle], 1 + ($cle % 2)];
                }
                OrderFactory::new()
                    ->withLines($lignes)
                    ->withShippingAddress()
                    ->withTransitions($transitions)
                    ->create(['customer' => $acheteur]);
            }
        } finally {
            Clock::set($horlogeInitiale);
        }
    }

    /**
     * En dev/test : la variable d'environnement si renseignée, sinon la valeur de démo connue.
     * Ailleurs : la variable est obligatoire, jamais de mot de passe par défaut.
     */
    private function motDePasse(string $variable, string $valeur, string $parDefaut): string
    {
        if ('' !== $valeur) {
            return $valeur;
        }
        if ('test' === $this->environment) {
            return $parDefaut;
        }

        throw new \LogicException(\sprintf('Fixtures de démo refusées en environnement « %s » : la variable %s doit être définie (non vide).', $this->environment, $variable));
    }
}
