<?php

declare(strict_types=1);

namespace App\Form;

use App\Service\Boutique\SaisieDemandeDevis;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Demande de devis press-on d'après une photo d'inspiration.
 *
 * @extends AbstractType<SaisieDemandeDevis>
 */
final class DemandeDevisType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('photos', FileType::class, [
                'label' => 'Vos photos d\'inspiration (1 à 3)',
                'multiple' => true,
                'help' => 'Capture d\'écran Instagram, Pinterest, photo… JPEG, PNG ou WebP, 8 Mo au plus chacune.',
                'attr' => ['accept' => 'image/jpeg,image/png,image/webp'],
            ])
            ->add('description', TextareaType::class, [
                'empty_data' => '',
                'label' => 'Ce que vous aimeriez',
                'help' => 'Forme et longueur souhaitées, couleurs à garder ou à changer, occasion, date souhaitée…',
                'attr' => ['rows' => 5, 'maxlength' => 1500],
            ])
            ->add('prenom', TextType::class, ['empty_data' => '', 'label' => 'Prénom', 'attr' => ['autocomplete' => 'given-name']])
            ->add('nom', TextType::class, ['empty_data' => '', 'label' => 'Nom', 'attr' => ['autocomplete' => 'family-name']])
            ->add('email', EmailType::class, [
                'empty_data' => '',
                'label' => 'Email',
                'help' => 'Ma réponse (faisabilité et prix) vous y est envoyée.',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('telephone', TelType::class, [
                'empty_data' => '',
                'required' => false,
                'label' => 'Téléphone (facultatif)',
                'attr' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'placeholder' => '06 12 34 56 78'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => SaisieDemandeDevis::class,
            'csrf_token_id' => 'demande_devis_press_on',
        ]);
    }
}
