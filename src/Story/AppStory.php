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
 * Montants en centimes (int). Comptes : admin@instruments.test (admin1234) et client@instruments.test (motdepasse).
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
     * slug => [nom, description, image, produits]. Produit : [nom, description, prix en centimes, stock].
     */
    private const CATALOGUE = [
        'flutes-traversieres' => [
            'Flûtes traversières',
            'Flûtes en ut, du modèle d\'étude à l\'instrument de concert en argent massif.',
            'flute-traversiere.jpg',
            [
                ['Yamaha YFL-222', 'Flûte d\'étude en maillechort argenté, tête courbe ou droite, mécanisme en ligne. Idéale pour débuter.', 63000, 12],
                ['Trevor James 10X', 'Flûte d\'étude à plateaux fermés, tête argentée, bonne projection. Livrée avec étui.', 52000, 8],
                ['Pearl PF-505E', 'Flûte d\'étude avancée avec mécanisme de mi, embouchure ovale. Sonorité chaleureuse.', 98000, 5],
                ['Yamaha YFL-372', 'Tête en argent massif, corps argenté, pieds en si. Pour l\'élève avancé.', 134000, 4],
                ['Miyazawa PA-102', 'Flûte professionnelle à tête en argent massif, clés en ligne. Réponse précise.', 289000, 2],
                ['Powell Sonare 801', 'Flûte professionnelle en argent massif, tube mince, réputée pour sa projection.', 520000, 1],
            ],
        ],
        'flutes-a-bec' => [
            'Flûtes à bec',
            'Flûtes à bec soprano, alto, ténor et basse, en plastique ou en bois de poirier et de buis.',
            'flute-a-bec.jpg',
            [
                ['Yamaha YRS-24B soprano', 'Flûte à bec soprano en ABS, doigtés baroques. Robuste, parfaite pour l\'école.', 1290, 60],
                ['Mollenhauer Prima alto', 'Flûte à bec alto en plastique de haute qualité, justesse remarquable.', 8900, 20],
                ['Moeck Rondo soprano', 'Flûte à bec soprano en érable, doigtés baroques, timbre rond.', 12500, 15],
                ['Küng Studio alto', 'Alto en poirier suisse, bec à fenêtre étroite, pour l\'élève avancé.', 24900, 9],
                ['Mollenhauer Denner ténor', 'Ténor en buis d\'après Denner, doubles trous, pour l\'ensemble de flûtes.', 68000, 3],
                ['Moeck Rottenburgh basse', 'Basse en érable avec clé de fa, étui rigide fourni.', 94000, 2],
            ],
        ],
        'clarinettes' => [
            'Clarinettes',
            'Clarinettes en si bémol et en la, en ABS ou en grenadille, pour l\'orchestre comme pour le jazz.',
            'clarinette.jpg',
            [
                ['Yamaha YCL-255', 'Clarinette si bémol en ABS, 17 clés, 6 anneaux. Référence pour débuter.', 49000, 14],
                ['Buffet Crampon E11', 'Clarinette si bémol en grenadille, tradition française, timbre rond.', 112000, 7],
                ['Selmer Paris Signature', 'Clarinette si bémol en grenadille, justesse soignée, clétage argenté.', 198000, 4],
                ['Yamaha YCL-450', 'Clarinette si bémol en grenadille, perce affinée, pour l\'élève avancé.', 143000, 5],
                ['Buffet Crampon Tosca', 'Clarinette professionnelle en grenadille, réponse souple, projection ample.', 395000, 2],
                ['Buffet Crampon R13 en la', 'Clarinette en la, standard de l\'orchestre, grenadille sélectionnée.', 312000, 0],
            ],
        ],
        'hautbois' => [
            'Hautbois',
            'Hautbois d\'étude et de concert, systèmes conservatoire, à anches doubles.',
            'hautbois.jpg',
            [
                ['Yamaha YOB-241', 'Hautbois d\'étude en ABS, système conservatoire, mécanisme robuste.', 169000, 6],
                ['Buffet Crampon BC4052', 'Hautbois en grenadille, tradition française, 2e octave automatique.', 340000, 3],
                ['Loree Royal', 'Hautbois professionnel en grenadille, clétage argenté, grande finesse.', 780000, 1],
                ['Howarth S10', 'Hautbois d\'étude supérieur en grenadille, sonorité claire.', 295000, 3],
                ['Marigaux M2', 'Hautbois semi-professionnel en grenadille, pour le conservatoire.', 410000, 2],
                ['Fox 333', 'Hautbois d\'étude en résine, excellent rapport qualité-prix.', 120000, 6],
            ],
        ],
        'bassons' => [
            'Bassons',
            'Bassons et contrebassons du modèle d\'étude au modèle de concert, en érable.',
            'basson.jpg',
            [
                ['Fox Renard 220', 'Basson d\'étude en érable, 24 clés, bocal inclus. Pour débuter.', 390000, 4],
                ['Schreiber WS 5016', 'Basson en érable flammé, système allemand, justesse soignée.', 1250000, 2],
                ['Heckel 9000', 'Basson de concert, érable de choix, sonorité profonde.', 2890000, 1],
                ['Moosmann 222', 'Basson pour l\'élève avancé, finition vernie, clés argentées.', 1480000, 2],
                ['Fox Renard 240', 'Basson semi-professionnel en érable, mécanisme révisé en atelier.', 650000, 3],
                ['Yamaha YFG-811', 'Basson professionnel, construction raffinée, réponse équilibrée.', 1980000, 1],
            ],
        ],
        'saxophones' => [
            'Saxophones',
            'Saxophones soprano, alto, ténor et baryton, des modèles d\'étude aux instruments de scène.',
            'saxophone.jpg',
            [
                ['Yamaha YAS-280 alto', 'Saxophone alto verni or, léger et ergonomique. Le plus vendu pour débuter.', 119000, 15],
                ['Selmer Paris Axos alto', 'Alto à corps en laiton, gravure soignée, sonorité riche pour le jazz.', 360000, 5],
                ['Yamaha YTS-480 ténor', 'Ténor verni or, perce étudiée, grave puissant et souple.', 239000, 6],
                ['Yanagisawa A-WO1 alto', 'Alto de conservatoire en laiton verni, mécanique précise.', 295000, 4],
                ['Selmer Paris Supreme ténor', 'Ténor professionnel, gravure à la main, polyvalence totale.', 780000, 2],
                ['Keilwerth SX90R baryton', 'Baryton en laiton, grave jusqu\'au la, pour le big band.', 840000, 1],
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
        // Comptes aux identifiants connus (valeurs par défaut en dev/test seulement).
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
        foreach (self::CATALOGUE as $slug => [$nom, $description, $image, $liste]) {
            /** @var Category $categorie */
            $categorie = CategoryFactory::createOne([
                'name' => $nom,
                'slug' => $slug,
                'description' => $description,
                'position' => $position++,
            ]);

            foreach ($liste as $i => [$nomProduit, $descriptionProduit, $prix, $stock]) {
                /** @var Product $produit */
                $produit = ProductFactory::createOne([
                    'category' => $categorie,
                    'name' => $nomProduit,
                    'description' => $descriptionProduit,
                    'priceInCents' => $prix,
                    'stock' => $stock,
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
        if (\in_array($this->environment, ['dev', 'test'], true)) {
            return $parDefaut;
        }

        throw new \LogicException(\sprintf('Fixtures de démo refusées en environnement « %s » : la variable %s doit être définie (non vide).', $this->environment, $variable));
    }
}
