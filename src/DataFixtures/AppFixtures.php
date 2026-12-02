<?php

declare(strict_types=1);

namespace App\DataFixtures;

use App\Story\AppStory;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Point d'entrée de `doctrine:fixtures:load` : délègue à la story Foundry, qui reste l'unique
 * source des données de démo (également utilisable via `foundry:load-stories main`).
 */
final class AppFixtures extends Fixture
{
    public function load(ObjectManager $manager): void
    {
        AppStory::load();
    }
}
