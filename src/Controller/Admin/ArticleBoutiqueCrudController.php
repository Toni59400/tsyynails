<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Entity\ArticleBoutique;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Articles et tarifs de la boutique (liste fixe) : pack, compléments, modes de livraison.
 *
 * @extends AbstractCrudController<ArticleBoutique>
 */
final class ArticleBoutiqueCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return ArticleBoutique::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('Article')
            ->setEntityLabelInPlural('Articles et tarifs')
            ->setDefaultSort(['id' => 'ASC'])
            ->setPageTitle(Crud::PAGE_INDEX, 'Articles et tarifs de la boutique')
            ->setHelp(Crud::PAGE_INDEX, 'Prix du pack (10 press-on, pads, boîte, kit de pose), des compléments que la cliente peut ajouter, et de chaque mode de livraison. Désactiver un mode de livraison le retire de la boutique. Les suppléments des options (forme, nail art…) se règlent dans « Options du créateur ».');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW, Action::DELETE, Action::BATCH_DELETE);
    }

    public function configureFields(string $pageName): iterable
    {
        yield TextField::new('nom')->setHelp('Affiché à la cliente.');
        yield TextareaField::new('description', 'Contenu')->hideOnIndex()
            ->setHelp('Pack : ce qu\'il contient (10 press-on sur mesure, 24 pads adhésifs, boîte de transport, lingette désinfectante, lime, bâtonnet…). Complément : contenu d\'une unité.');
        yield MoneyField::new('prixCentimes', 'Prix')->setCurrency('EUR')->setStoredAsCents();
        yield IntegerField::new('quantiteMax', 'Quantité maximale')->hideOnIndex()
            ->setHelp('Compléments (pads, kit de pose) : nombre maximum ajouté à une commande.');
        yield TextField::new('codeTransport', 'Option de transport Sendcloud')->hideOnIndex()->setRequired(false)
            ->setHelp('Livraisons uniquement : code de l\'option à utiliser pour l\'étiquette (Réglages → Vérifier Sendcloud donne la liste). Exemple : mondial_relay:… pour le point relais, colissimo:… pour le domicile. Inutile pour le retrait au salon.');
        yield BooleanField::new('actif', 'Proposé');
    }
}
