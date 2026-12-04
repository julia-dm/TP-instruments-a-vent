<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Dto\Checkout\ShippingAddressData;
use App\Enum\ShippingCountry;
use App\Form\ShippingAddressType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;

final class AdresseLivraisonFormulaireTest extends KernelTestCase
{
    /**
     * @param array<string, string> $surcharge
     *
     * @return FormInterface<ShippingAddressData>
     */
    private function soumettre(array $surcharge = []): FormInterface
    {
        $data = new ShippingAddressData();
        $form = static::getContainer()->get(FormFactoryInterface::class)->create(ShippingAddressType::class, $data, ['csrf_protection' => false]);
        $form->submit($surcharge + [
            'fullName' => 'Jean Dupont',
            'line1' => '12 rue des Flûtes',
            'line2' => '',
            'postalCode' => '75001',
            'city' => 'Paris',
            'country' => 'FR',
        ]);

        return $form;
    }

    public function testAdresseValideEstAcceptee(): void
    {
        $form = $this->soumettre();

        self::assertTrue($form->isValid());
        self::assertSame(ShippingCountry::France, $form->getData()->country);
        self::assertNull($form->getData()->line2);
    }

    public function testPaysHorsListeEstRefuse(): void
    {
        $form = $this->soumettre(['country' => 'US']);

        self::assertFalse($form->isValid(), 'Un pays hors FR/BE/LU/CH doit être refusé.');
        self::assertGreaterThan(0, \count($form->get('country')->getErrors()));
    }

    public function testCodePostalAQuatreChiffresEnFranceEstRefuse(): void
    {
        $form = $this->soumettre(['postalCode' => '1000']);

        self::assertFalse($form->isValid());
    }

    public function testCodePostalAQuatreChiffresEnBelgiqueEstAccepte(): void
    {
        $form = $this->soumettre(['postalCode' => '1000', 'country' => 'BE', 'city' => 'Bruxelles']);

        self::assertTrue($form->isValid());
        self::assertSame(ShippingCountry::Belgique, $form->getData()->country);
    }
}
