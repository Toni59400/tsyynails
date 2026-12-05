<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\OptionPressOn;
use App\Enum\TypeOptionPressOn;
use App\Service\Boutique\CatalogueCreation;
use App\Service\Media\OptimiseurPhoto;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ColorField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Choix du créateur de press-on : couleurs, motifs (images), longueurs, et les formes, nail arts,
 * finitions et motifs dessinés par le créateur (renommables, tarifables, masquables).
 *
 * @extends AbstractCrudController<OptionPressOn>
 */
final class OptionPressOnCrudController extends AbstractCrudController
{
    public const DOSSIER_UPLOAD = 'public/'.CatalogueCreation::DOSSIER_MOTIFS;

    public function __construct(private readonly OptimiseurPhoto $optimiseur)
    {
    }

    public static function getEntityFqcn(): string
    {
        return OptionPressOn::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Option du créateur')
            ->setEntityLabelInPlural('Options du créateur')
            ->setDefaultSort(['type' => 'ASC', 'ordre' => 'ASC', 'id' => 'ASC'])
            ->setSearchFields(['nom'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Options du créateur de press-on')
            ->setHelp(Crud::PAGE_INDEX, 'Le supplément s\'ajoute au prix du kit pour chaque ongle qui utilise ce choix (0 € = compris). Ajoutez librement des couleurs, des motifs (image) et des longueurs ; les formes, nail arts et finitions sont dessinés par le créateur : vous pouvez les renommer, les tarifer ou les masquer. Une commande déjà passée garde ses prix.');
    }

    public function configureActions(Actions $actions): Actions
    {
        // Un dessin intégré (forme, nail art, finition, motif fourni) se masque, il ne se supprime pas.
        return $actions->update(Crud::PAGE_INDEX, Action::DELETE, static fn (Action $action): Action => $action->displayIf(static fn (OptionPressOn $option): bool => !$option->estIntegree()));
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add(ChoiceFilter::new('type')->setChoices(self::types()));
    }

    public function configureFields(string $pageName): iterable
    {
        $creation = Crud::PAGE_NEW === $pageName;
        $type = ChoiceField::new('type')->setChoices(self::types());
        if ($creation) {
            $type->setChoices(['Couleur' => TypeOptionPressOn::COULEUR, 'Motif (image)' => TypeOptionPressOn::MOTIF, 'Longueur' => TypeOptionPressOn::LONGUEUR])
                ->setHelp('Les formes, nail arts et finitions existent déjà : modifiez-les depuis la liste.');
        } else {
            $type->setDisabled(true);
        }
        yield $type;
        yield TextField::new('nom')->setHelp('Affiché à la cliente. Exemple : « Rose poudré », « Amande », « Coeurs ».');
        yield ColorField::new('couleurHex', 'Couleur')->setRequired(false)->setHelp('Couleurs uniquement.');
        yield IntegerField::new('longueurMm', 'Longueur (mm)')->setRequired(false)->hideOnIndex()
            ->setHelp('Longueurs uniquement : ce qui dépasse du bout du doigt. Repères : courte 3, moyenne 7, longue 12, extra-longue 17.');
        // Dossier hors du dépôt (public/uploads est ignoré par Git) : créé au premier passage, EasyAdmin l'exige.
        $dossier = $this->getParameter('kernel.project_dir').'/'.self::DOSSIER_UPLOAD;
        if (!is_dir($dossier)) {
            (new Filesystem())->mkdir($dossier);
        }
        yield ImageField::new('image', 'Image du motif')
            ->setBasePath(CatalogueCreation::DOSSIER_MOTIFS)
            ->setUploadDir(self::DOSSIER_UPLOAD)
            ->setUploadedFileNamePattern('[randomhash].[extension]')
            ->setFileConstraints(new Image(
                maxSize: '3M',
                mimeTypes: ['image/png', 'image/webp', 'image/jpeg'],
                mimeTypesMessage: 'Formats acceptés : PNG ou WebP (fond transparent conseillé), ou JPEG.',
            ))
            ->setFormTypeOption('upload_new', $this->enregistrer(...))
            ->setFormTypeOption('allow_delete', false)
            ->setRequired(false)
            ->setHelp('Motifs importés uniquement. Image carrée, fond transparent : elle est répétée sur l\'ongle.');
        yield MoneyField::new('supplementCentimes', 'Supplément par ongle')->setCurrency('EUR')->setStoredAsCents();
        yield IntegerField::new('ordre', 'Ordre d\'affichage')->hideOnIndex();
        yield BooleanField::new('active', 'Proposée');
    }

    /** Déplace le fichier, puis retire ses métadonnées (et le redimensionne si besoin). */
    private function enregistrer(UploadedFile $fichier, string $dossier, string $nom): void
    {
        $destination = $fichier->move($dossier, basename($nom));

        try {
            $this->optimiseur->optimiser($destination->getPathname());
        } catch (\Throwable $erreur) {
            @unlink($destination->getPathname());

            throw $erreur;
        }
    }

    /**
     * @return array<string, TypeOptionPressOn>
     */
    private static function types(): array
    {
        $choix = [];
        foreach (TypeOptionPressOn::cases() as $type) {
            $choix[$type->libelle()] = $type;
        }

        return $choix;
    }
}
