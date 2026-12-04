<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Controller\Admin\AdminFlashTrait;
use PHPUnit\Framework\TestCase;

/** L'échappement est fait par le gabarit surchargé (voir FlashAdminEchappeTest) : le trait ne pré-échappe pas (double échappement). */
final class AdminFlashTraitTest extends TestCase
{
    public function testLeMessageEstTransmisTelQuelSansDoubleEchappement(): void
    {
        $controleur = new class {
            use AdminFlashTrait;

            /** @var list<array{string, string}> */
            public array $flashs = [];

            public function addFlash(string $type, mixed $message): void
            {
                $this->flashs[] = [$type, $message];
            }

            public function ajouter(string $type, string $message): void
            {
                $this->addSafeFlash($type, $message);
            }
        };

        $controleur->ajouter('danger', 'L\'action <b>a échoué</b> & test');

        self::assertSame([['danger', 'L\'action <b>a échoué</b> & test']], $controleur->flashs);
    }
}
