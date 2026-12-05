<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\TaillePressOn;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\NumberField;

/**
 * Tailles des capsules : la largeur sert au guide des tailles à l'échelle réelle.
 *
 * @extends AbstractCrudController<TaillePressOn>
 */
final class TaillePressOnCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return TaillePressOn::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Taille')
            ->setEntityLabelInPlural('Tailles des capsules')
            ->setDefaultSort(['largeurDixiemesMm' => 'DESC'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Tailles des capsules')
            ->setHelp(Crud::PAGE_INDEX, 'Mesurez chaque capsule de votre boîte à plat, d\'un bord à l\'autre, à l\'endroit le plus large (au pied à coulisse si possible), et reportez sa largeur ici : le guide des tailles l\'affiche à l\'échelle réelle sur l\'écran des clientes. Les valeurs de départ sont des tailles courantes, à vérifier avec vos capsules.');
    }

    public function configureFields(string $pageName): iterable
    {
        yield IntegerField::new('numero', 'Numéro')->setHelp('Numéro inscrit dans votre boîte de capsules (0 = la plus large en général).');
        yield NumberField::new('largeurMm', 'Largeur (mm)')->setNumDecimals(1)->setHelp('Exemple : 14,5.');
        yield BooleanField::new('active', 'Proposée');
    }
}
