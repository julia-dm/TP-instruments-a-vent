<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Controller\Admin\AdminFlashTrait;
use PHPUnit\Framework\TestCase;

/** EasyAdmin affiche les flashs avec `|raw` : le trait doit échapper le HTML. */
final class AdminFlashTraitTest extends TestCase
{
    public function testUnMessageContenantUnScriptEstEchappe(): void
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

        $controleur->ajouter('danger', 'Commande <script>alert("x")</script> & \'test\'');

        self::assertSame('danger', $controleur->flashs[0][0]);
        self::assertStringNotContainsString('<script>', $controleur->flashs[0][1], 'Le HTML doit être échappé.');
        self::assertSame('Commande &lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt; &amp; &#039;test&#039;', $controleur->flashs[0][1]);
    }
}
