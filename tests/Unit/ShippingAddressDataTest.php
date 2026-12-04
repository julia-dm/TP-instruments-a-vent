<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Dto\Checkout\ShippingAddressData;
use App\Enum\ShippingCountry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class ShippingAddressDataTest extends TestCase
{
    private ValidatorInterface $validateur;

    protected function setUp(): void
    {
        $this->validateur = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    private function adresseValide(ShippingCountry $pays = ShippingCountry::France, string $codePostal = '75001'): ShippingAddressData
    {
        $a = new ShippingAddressData();
        $a->fullName = 'Jean Dupont';
        $a->line1 = '12 rue des Flûtes';
        $a->postalCode = $codePostal;
        $a->city = 'Paris';
        $a->country = $pays;

        return $a;
    }

    /** @return list<string> chemins des violations */
    private function chemins(ShippingAddressData $a): array
    {
        $chemins = [];
        foreach ($this->validateur->validate($a) as $v) {
            $chemins[] = $v->getPropertyPath();
        }

        return $chemins;
    }

    /** @return iterable<string, array{ShippingCountry, string, bool}> */
    public static function codesPostaux(): iterable
    {
        yield 'FR 5 chiffres' => [ShippingCountry::France, '75001', true];
        yield 'FR 4 chiffres' => [ShippingCountry::France, '1000', false];
        yield 'FR 6 chiffres' => [ShippingCountry::France, '750011', false];
        yield 'FR lettres' => [ShippingCountry::France, '7500A', false];
        yield 'BE 4 chiffres' => [ShippingCountry::Belgique, '1000', true];
        yield 'BE 5 chiffres' => [ShippingCountry::Belgique, '10000', false];
        yield 'LU 4 chiffres' => [ShippingCountry::Luxembourg, '1111', true];
        yield 'LU 5 chiffres' => [ShippingCountry::Luxembourg, '75001', false];
        yield 'CH 4 chiffres' => [ShippingCountry::Suisse, '8001', true];
        yield 'CH lettres' => [ShippingCountry::Suisse, 'ABCD', false];
        yield 'CH format britannique' => [ShippingCountry::Suisse, 'SW1A', false];
    }

    #[DataProvider('codesPostaux')]
    public function testCodePostalSelonLePays(ShippingCountry $pays, string $codePostal, bool $attenduValide): void
    {
        $chemins = $this->chemins($this->adresseValide($pays, $codePostal));

        if ($attenduValide) {
            self::assertSame([], $chemins, 'Aucune violation attendue.');
        } else {
            self::assertContains('postalCode', $chemins, \sprintf('Le code postal %s doit être refusé pour %s.', $codePostal, $pays->value));
        }
    }

    public function testMessageDuCodePostalIndiqueLeNombreDeChiffres(): void
    {
        $violations = $this->validateur->validate($this->adresseValide(ShippingCountry::Belgique, '75001'));

        self::assertCount(1, $violations);
        self::assertSame('Le code postal doit comporter 4 chiffres pour ce pays.', $violations->get(0)->getMessage());
    }

    public function testEspacesAutourDesChampsSontSupprimes(): void
    {
        $a = $this->adresseValide();
        $a->postalCode = ' 75001 ';
        $a->fullName = '  Jean Dupont ';
        $a->line2 = '   ';

        self::assertSame('75001', $a->postalCode);
        self::assertSame('Jean Dupont', $a->fullName);
        self::assertNull($a->line2, 'Un complément d\'adresse blanc doit devenir null.');
        self::assertSame([], $this->chemins($a));
    }

    public function testChampsObligatoiresVidesSontRefuses(): void
    {
        $chemins = $this->chemins(new ShippingAddressData());

        foreach (['fullName', 'line1', 'postalCode', 'city'] as $champ) {
            self::assertContains($champ, $chemins, \sprintf('Le champ %s est obligatoire.', $champ));
        }
        self::assertNotContains('country', $chemins, 'Le pays vaut France par défaut.');
    }

    public function testPaysNulEstRefuse(): void
    {
        $a = $this->adresseValide();
        $a->country = null;

        self::assertContains('country', $this->chemins($a));
    }

    /** @return iterable<string, array{string, int}> */
    public static function longueursMaximales(): iterable
    {
        yield 'fullName' => ['fullName', 100];
        yield 'line1' => ['line1', 150];
        yield 'line2' => ['line2', 150];
        yield 'city' => ['city', 100];
    }

    #[DataProvider('longueursMaximales')]
    public function testLongueurMaximaleDesChamps(string $champ, int $max): void
    {
        $a = $this->adresseValide();
        $a->$champ = str_repeat('a', $max);
        self::assertNotContains($champ, $this->chemins($a), \sprintf('%d caractères doivent être acceptés pour %s.', $max, $champ));

        $a->$champ = str_repeat('a', $max + 1);
        self::assertContains($champ, $this->chemins($a), \sprintf('%d caractères doivent être refusés pour %s.', $max + 1, $champ));
    }

    public function testCodePostalDepassantDixCaracteresEstRefuse(): void
    {
        $a = $this->adresseValide();
        $a->postalCode = '12345678901';

        self::assertContains('postalCode', $this->chemins($a));
    }

    public function testConversionVersEmbeddableEtRetour(): void
    {
        $a = $this->adresseValide(ShippingCountry::Suisse, '8001');
        $a->line2 = 'Bât. B';

        $embeddable = $a->toEmbeddable();
        $retour = ShippingAddressData::fromEmbeddable($embeddable);

        self::assertSame('Jean Dupont', $embeddable->getFullName());
        self::assertSame('Bât. B', $embeddable->getLine2());
        self::assertSame(ShippingCountry::Suisse, $embeddable->getCountry());
        self::assertSame('8001', $retour->postalCode);
        self::assertSame(ShippingCountry::Suisse, $retour->country);
    }

    public function testConversionDUneAdresseIncompleteLeveUneException(): void
    {
        $this->expectException(\LogicException::class);

        (new ShippingAddressData())->toEmbeddable();
    }

    /** @return iterable<string, array{string}> */
    public static function textesAvecCaracteresDeControle(): iterable
    {
        yield 'retour chariot' => ["Jean\rDupont"];
        yield 'saut de ligne' => ["Jean\nDupont"];
        yield 'tabulation' => ["Jean\tDupont"];
        yield 'échappement ESC' => ["Jean\x1bDupont"];
        yield 'inversion de sens U+202E' => ["Jean\u{202E}Dupont"];
        yield 'espace de largeur nulle U+200B' => ["Jean\u{200B}Dupont"];
    }

    #[DataProvider('textesAvecCaracteresDeControle')]
    public function testCaracteresDeControleEtInvisiblesSontRefusesSurLesChampsTexte(string $texte): void
    {
        foreach (['fullName', 'line1', 'line2', 'city'] as $champ) {
            $a = $this->adresseValide();
            $a->$champ = $texte;
            self::assertContains($champ, $this->chemins($a), \sprintf('Le champ %s doit refuser ce texte.', $champ));
        }

        $a = $this->adresseValide();
        $a->postalCode = "75\u{200B}001";
        self::assertContains('postalCode', $this->chemins($a));
    }

    /** @return iterable<string, array{string}> */
    public static function textesLegitimes(): iterable
    {
        yield 'accents et apostrophe typographique' => ['Jean-Éloi d’Aubigné'];
        yield 'virgule et apostrophe droite' => ['12 bis, rue de l\'Église'];
        yield 'cédille et ligature' => ['Françoise Œuvre'];
    }

    #[DataProvider('textesLegitimes')]
    public function testTextesLegitimesAvecAccentsSontAcceptes(string $texte): void
    {
        $a = $this->adresseValide();
        $a->fullName = $texte;
        $a->line1 = $texte;
        $a->line2 = $texte;
        $a->city = $texte;

        self::assertSame([], $this->chemins($a));
    }
}
