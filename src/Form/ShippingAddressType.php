<?php

declare(strict_types=1);

namespace App\Form;

use App\Dto\Checkout\ShippingAddressData;
use App\Enum\ShippingCountry;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<ShippingAddressData>
 */
final class ShippingAddressType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('fullName', TextType::class, ['label' => 'Nom du destinataire', 'attr' => ['autocomplete' => 'name', 'maxlength' => 100]])
            ->add('line1', TextType::class, ['label' => 'Adresse', 'attr' => ['autocomplete' => 'address-line1', 'maxlength' => 150]])
            ->add('line2', TextType::class, ['label' => 'Complément d\'adresse', 'required' => false, 'attr' => ['autocomplete' => 'address-line2', 'maxlength' => 150]])
            ->add('postalCode', TextType::class, ['label' => 'Code postal', 'attr' => ['autocomplete' => 'postal-code', 'maxlength' => 10]])
            ->add('city', TextType::class, ['label' => 'Ville', 'attr' => ['autocomplete' => 'address-level2', 'maxlength' => 100]])
            ->add('country', EnumType::class, [
                'label' => 'Pays',
                'class' => ShippingCountry::class,
                'choice_label' => static fn (ShippingCountry $country): string => $country->label(),
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => ShippingAddressData::class]);
    }
}
