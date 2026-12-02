<?php

namespace App\Controller\Admin;

use App\Entity\BookPage;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;

class BookPageCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return BookPage::class;
    }

    /**
     * Modération seulement (« Désactivé le »). Une photo s'ajoute en l'envoyant depuis le site (renommage, vérification du type et de la taille).
     */
    public function configureActions(Actions $actions): Actions
    {
        return $actions->disable(Action::NEW);
    }
}
