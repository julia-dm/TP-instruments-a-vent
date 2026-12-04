<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/** Le gabarit surchargé des flashs EasyAdmin échappe le HTML (l'original utilise |raw). */
final class FlashAdminEchappeTest extends KernelTestCase
{
    public function testUnFlashContenantDuHtmlEstEchappe(): void
    {
        self::bootKernel();
        $conteneur = static::getContainer();
        $session = new Session(new MockArraySessionStorage());
        $requete = new Request();
        $requete->setSession($session);
        $conteneur->get('request_stack')->push($requete);
        $session->getFlashBag()->add('danger', '<img src=x onerror=alert(1)>');

        $html = $conteneur->get('twig')->render('@EasyAdmin/flash_messages.html.twig');

        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertStringNotContainsString('<img src=x', $html);
    }
}
