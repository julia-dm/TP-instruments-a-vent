<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Story\AppStory;
use PHPUnit\Framework\TestCase;

/** Hors test, la story refuse de créer des comptes sans mot de passe fourni. */
final class AppStoryMotsDePasseTest extends TestCase
{
    public function testLaStoryRefuseUnMotDePasseAdminVideEnProduction(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('DEMO_ADMIN_PASSWORD');

        $methode = new \ReflectionMethod(AppStory::class, 'motDePasse');
        $methode->invoke(new AppStory('prod', '', 'x'), 'DEMO_ADMIN_PASSWORD', '', AppStory::ADMIN_PASSWORD);
    }

    public function testLaStoryRefuseUnMotDePasseClientVideEnPreprod(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('DEMO_CLIENT_PASSWORD');

        $methode = new \ReflectionMethod(AppStory::class, 'motDePasse');
        $methode->invoke(new AppStory('staging', 'x', ''), 'DEMO_CLIENT_PASSWORD', '', AppStory::CLIENT_PASSWORD);
    }

    public function testLaStoryRefuseUnMotDePasseVideEnDev(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('DEMO_ADMIN_PASSWORD');

        $methode = new \ReflectionMethod(AppStory::class, 'motDePasse');
        $methode->invoke(new AppStory('dev'), 'DEMO_ADMIN_PASSWORD', '', AppStory::ADMIN_PASSWORD);
    }

    public function testSeuleLEnvironnementDeTestUtiliseLesValeursParDefaut(): void
    {
        $methode = new \ReflectionMethod(AppStory::class, 'motDePasse');

        self::assertSame(AppStory::ADMIN_PASSWORD, $methode->invoke(new AppStory('test'), 'DEMO_ADMIN_PASSWORD', '', AppStory::ADMIN_PASSWORD));
        self::assertSame('fourni', $methode->invoke(new AppStory('prod'), 'DEMO_ADMIN_PASSWORD', 'fourni', AppStory::ADMIN_PASSWORD));
    }
}
