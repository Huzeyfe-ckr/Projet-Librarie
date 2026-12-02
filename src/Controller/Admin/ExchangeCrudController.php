<?php

namespace App\Controller\Admin;

use App\Entity\Exchange;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;

class ExchangeCrudController extends AbstractCrudController
{
    public static function getEntityFqcn(): string
    {
        return Exchange::class;
    }

    /**
     * Lecture seule : un échange change de statut uniquement via ExchangeManager (verrou, messages, emails,
     * statut de l'annonce). Le créer ou le modifier ici contournerait toutes ces règles.
     */
    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield AssociationField::new('announcement', 'Annonce');
        yield AssociationField::new('requester', 'Demandeur');

        // Les libellés viennent de ExchangeStatus::label()
        yield ChoiceField::new('status', 'Statut');

        yield DateTimeField::new('initiatedAt', 'Demandé le')
            ->setFormTypeOption('disabled', true);
        yield DateTimeField::new('completedAt', 'Terminé le');
    }
}
