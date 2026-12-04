<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\Evenement;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;

/**
 * Événements annoncés sur l'accueil (marchés, salons, pop-up), comme les congés et fermetures.
 *
 * @extends AbstractCrudController<Evenement>
 */
final class EvenementCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Evenement::class;
    }

    public function createEntity(string $entityFqcn): Evenement
    {
        $jour = new \DateTimeImmutable('tomorrow');

        return new Evenement('', '', '', $jour->setTime(10, 0), $jour->setTime(18, 0));
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Événement')
            ->setEntityLabelInPlural('Événements')
            ->setDefaultSort(['debut' => 'DESC'])
            ->setHelp('index', 'Annoncés sur l\'accueil (« Prochain événement ») jusqu\'à leur fin, puis masqués automatiquement. Ils sont aussi signalés à Google.');
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('nom', 'Événement')->setHelp('Exemple : « Marché de Noël ».');
        yield TextField::new('lieu')->setHelp('Salle, place ou boutique. Exemple : « Place du marché ».');
        yield TextField::new('ville');
        yield TextField::new('adresse')->setRequired(false)->hideOnIndex()->setHelp('Facultatif : rue et code postal, pour Google.');
        yield DateTimeField::new('debut', 'Début')->setFormat('dd/MM/yyyy HH:mm');
        yield DateTimeField::new('fin', 'Fin')->setFormat('dd/MM/yyyy HH:mm');
        yield TextareaField::new('description')->setRequired(false)->hideOnIndex()->setHelp('Facultatif, 500 caractères : ce que vous y proposez (nail art, cartes cadeaux…).');
        yield UrlField::new('lien', 'Lien')->setRequired(false)->hideOnIndex()->setHelp('Facultatif : page de l\'événement ou publication Facebook.');
        yield BooleanField::new('publie', 'Visible sur le site');
    }
}
