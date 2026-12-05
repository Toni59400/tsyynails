<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ModelePressOn;
use App\Service\Media\OptimiseurPhoto;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ImageField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use Psr\Clock\ClockInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\String\Slugger\AsciiSlugger;
use Symfony\Component\Validator\Constraints\Image;

/**
 * Modèles de la collection : chaque modèle actif avec une photo et un prix a sa page produit
 * (/press-on/modeles/{adresse}), visible par Google (fiches produits, onglet Shopping) et dans le flux Merchant Center.
 *
 * @extends AbstractCrudController<ModelePressOn>
 */
final class ModelePressOnCrudController extends AbstractCrudController
{
    public const DOSSIER_UPLOAD = 'public/'.ModelePressOn::DOSSIER_PHOTOS;

    public function __construct(
        private readonly OptimiseurPhoto $optimiseur,
        private readonly ClockInterface $clock,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return ModelePressOn::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Modèle de press-on')
            ->setEntityLabelInPlural('Modèles de la collection')
            ->setDefaultSort(['ordre' => 'ASC', 'id' => 'DESC'])
            ->setSearchFields(['nom', 'couleurs', 'style'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Collection de press-on')
            ->setHelp(Crud::PAGE_INDEX, 'Press-on au design déjà choisi : la cliente donne seulement ses tailles. Un modèle apparaît sur le site quand il est « En vente », avec une photo et un prix. Photos carrées, sur fond neutre, bien nettes : ce sont elles que Google montre dans ses résultats.');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->add(Crud::PAGE_INDEX, Action::new('voir', 'Voir la page', 'fa fa-eye')
            ->linkToUrl(fn (ModelePressOn $m): string => $this->generateUrl('app_boutique_modele', ['slug' => $m->getSlug()]))
            ->setHtmlAttributes(['target' => '_blank', 'rel' => 'noopener'])
            ->displayIf(static fn (ModelePressOn $m): bool => $m->estPublie()));
    }

    public function configureFields(string $pageName): iterable
    {
        // Dossier hors du dépôt (public/uploads est ignoré par Git) : créé au premier passage, EasyAdmin l'exige.
        $dossier = $this->getParameter('kernel.project_dir').'/'.self::DOSSIER_UPLOAD;
        if (!is_dir($dossier)) {
            (new Filesystem())->mkdir($dossier);
        }

        yield FormField::addColumn(7);
        yield TextField::new('nom')->setHelp('Exemple : « French rose poudré », « Chrome doré ».');
        yield TextField::new('slug', 'Adresse de la page')->hideOnIndex()->setRequired(false)
            ->setHelp('Remplie à partir du nom si vide. Ne la changez plus une fois le modèle en vente (Google la connaît).');
        yield TextField::new('accroche')->hideOnIndex()
            ->setHelp('Une phrase, 155 caractères au plus : sous la photo et dans les résultats Google. Exemple : « Une french amande rose poudré, discrète et lumineuse, pour tous les jours. »');
        yield TextareaField::new('description')->hideOnIndex()->setNumOfRows(6)
            ->setHelp('Facultatif : ambiance, occasions, conseils. Des phrases simples et précises, que Google et les assistants IA reprennent.');
        yield MoneyField::new('prixCentimes', 'Prix du kit')->setCurrency('EUR')->setStoredAsCents()
            ->setHelp('Kit complet : 10 press-on, pastilles, mini kit de pose, boîte.');
        yield TextField::new('forme')->hideOnIndex()->setRequired(false)->setHelp('Exemple : Amande.');
        yield TextField::new('longueur')->hideOnIndex()->setRequired(false)->setHelp('Exemple : Courte, Moyenne.');
        yield TextField::new('couleurs')->setRequired(false)->setHelp('Couleurs principales, séparées par des virgules : Rose poudré, Blanc.');
        yield TextField::new('style')->hideOnIndex()->setRequired(false)->setHelp('Exemple : French, paillettes, finition brillante.');
        yield IntegerField::new('ordre', 'Ordre d\'affichage')->hideOnIndex();
        yield BooleanField::new('actif', 'En vente');

        yield FormField::addColumn(5);
        foreach (['photo' => 'Photo principale', 'photo2' => 'Photo 2', 'photo3' => 'Photo 3'] as $champ => $libelle) {
            $image = ImageField::new($champ, $libelle)
                ->setBasePath(ModelePressOn::DOSSIER_PHOTOS)
                ->setUploadDir(self::DOSSIER_UPLOAD)
                ->setUploadedFileNamePattern('[slug]-[randomhash].[extension]')
                ->setFileConstraints(new Image(
                    maxSize: '8M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    mimeTypesMessage: 'Formats acceptés : JPEG, PNG ou WebP.',
                    minWidth: 600,
                    minHeight: 600,
                    minWidthMessage: 'Photo trop petite : 600 × 600 pixels au moins (Google demande des photos nettes).',
                    minHeightMessage: 'Photo trop petite : 600 × 600 pixels au moins (Google demande des photos nettes).',
                ))
                ->setFormTypeOption('upload_new', $this->enregistrer(...))
                ->setRequired(false);
            yield 'photo' === $champ ? $image->setHelp('Carrée de préférence, 1 200 px de côté idéalement, sans texte ni logo par-dessus.') : $image->hideOnIndex();
        }
        yield TextField::new('textePhoto', 'Description de la photo')->hideOnIndex()->setRequired(false)
            ->setHelp('Pour les malvoyantes et Google Images. Exemple : « Press-on amande rose poudré avec french blanche, sur une main ». Vide = nom et couleurs.');
    }

    /**
     * @param ModelePressOn $entityInstance
     */
    public function persistEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->completer($entityInstance);
        parent::persistEntity($entityManager, $entityInstance);
    }

    /**
     * @param ModelePressOn $entityInstance
     */
    public function updateEntity(EntityManagerInterface $entityManager, $entityInstance): void
    {
        $this->completer($entityInstance);
        parent::updateEntity($entityManager, $entityInstance);
    }

    private function completer(ModelePressOn $modele): void
    {
        if ('' === $modele->getSlug()) {
            $modele->setSlug((new AsciiSlugger('fr'))->slug($modele->getNom())->lower()->toString());
        }
        $modele->marquerModifie($this->clock->now());
    }

    /** Déplace le fichier, puis retire ses métadonnées et le redimensionne si besoin. */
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
}
