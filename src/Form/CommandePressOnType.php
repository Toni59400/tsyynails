<?php

declare(strict_types=1);

namespace App\Form;

use App\Enum\ModeLivraison;
use App\Service\Boutique\CoordonneesCommande;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Récapitulatif de la commande de press-on : compléments, livraison, coordonnées, conditions.
 *
 * @extends AbstractType<CoordonneesCommande>
 */
final class CommandePressOnType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<ModeLivraison> $modes */
        $modes = $options['modes_livraison'];
        /** @var array<string, string> $prixModes */
        $prixModes = $options['prix_modes'];

        $builder
            ->add('padsSupplementaires', IntegerType::class, [
                'label' => $options['libelle_pads'],
                'attr' => ['min' => 0, 'max' => $options['max_pads'], 'inputmode' => 'numeric', 'data-action' => 'recap-commande#recalculer'],
                'help' => 'En plus des pads compris dans le pack.',
            ])
            ->add('kitsSupplementaires', IntegerType::class, [
                'label' => $options['libelle_kits'],
                'attr' => ['min' => 0, 'max' => $options['max_kits'], 'inputmode' => 'numeric', 'data-action' => 'recap-commande#recalculer'],
                'help' => 'En plus du kit compris dans le pack.',
            ])
            ->add('modeLivraison', EnumType::class, [
                'class' => ModeLivraison::class,
                'label' => 'Livraison',
                'expanded' => true,
                'choices' => $modes,
                'choice_label' => static fn (ModeLivraison $mode): string => $mode->libelle().' · '.($prixModes[$mode->value] ?? ''),
                'choice_attr' => static fn (ModeLivraison $mode): array => ['data-action' => 'recap-commande#recalculer'],
            ])
            ->add('pointRelaisId', HiddenType::class, ['attr' => ['data-points-relais-target' => 'choix']])
            ->add('adresseLigne1', TextType::class, ['required' => false, 'label' => 'Adresse', 'attr' => ['autocomplete' => 'address-line1']])
            ->add('adresseLigne2', TextType::class, ['required' => false, 'label' => 'Complément (bâtiment, étage…)', 'attr' => ['autocomplete' => 'address-line2']])
            ->add('codePostal', TextType::class, ['required' => false, 'label' => 'Code postal', 'attr' => ['autocomplete' => 'postal-code', 'inputmode' => 'numeric', 'maxlength' => 5]])
            ->add('ville', TextType::class, ['required' => false, 'label' => 'Ville', 'attr' => ['autocomplete' => 'address-level2']])
            ->add('prenom', TextType::class, ['empty_data' => '', 'label' => 'Prénom', 'attr' => ['autocomplete' => 'given-name']])
            ->add('nom', TextType::class, ['empty_data' => '', 'label' => 'Nom', 'attr' => ['autocomplete' => 'family-name']])
            ->add('telephone', TelType::class, ['empty_data' => '',
                'label' => 'Téléphone',
                'help' => 'Le transporteur vous prévient par SMS de l\'arrivée du colis.',
                'attr' => ['autocomplete' => 'tel', 'inputmode' => 'tel', 'placeholder' => '06 12 34 56 78'],
            ])
            ->add('email', EmailType::class, ['empty_data' => '',
                'label' => 'Email',
                'help' => 'Vous y recevrez la confirmation, puis le lien de suivi du colis.',
                'attr' => ['autocomplete' => 'email'],
            ])
            ->add('noteCliente', TextareaType::class, [
                'required' => false,
                'label' => 'Un mot pour moi (facultatif)',
                'help' => 'Une précision sur un motif, une couleur… 500 caractères au maximum.',
                'attr' => ['rows' => 3, 'maxlength' => 500],
            ])
            ->add('accepteSurMesure', CheckboxType::class, [
                'label' => 'J\'ai compris que mes press-on sont fabriqués sur mesure, à mes tailles : ils ne peuvent être ni repris ni échangés (pas de droit de rétractation).',
                'required' => true,
            ])
            ->add('accepteConditions', CheckboxType::class, [
                'label' => 'J\'accepte les conditions de vente.',
                'required' => true,
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CoordonneesCommande::class,
            'modes_livraison' => [],
            'prix_modes' => [],
            'libelle_pads' => 'Sachets de pads en plus',
            'libelle_kits' => 'Kits de pose en plus',
            'max_pads' => 5,
            'max_kits' => 5,
        ]);
        $resolver->setAllowedTypes('modes_livraison', 'array');
        $resolver->setAllowedTypes('prix_modes', 'array');
        $resolver->setAllowedTypes('max_pads', 'int');
        $resolver->setAllowedTypes('max_kits', 'int');
    }
}
