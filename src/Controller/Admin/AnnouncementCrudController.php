<?php

namespace App\Controller\Admin;

use App\Entity\Announcement;
use App\Exception\AnnouncementException;
use App\Exception\ExchangeException;
use App\Service\AnnouncementPublisher;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IdField;
use EasyCorp\Bundle\EasyAdminBundle\Field\MoneyField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

class AnnouncementCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly AnnouncementPublisher $publisher,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Announcement::class;
    }

    public function configureFields(string $pageName): iterable
    {
        yield IdField::new('id')->hideOnForm();
        yield TextField::new('title', 'Titre');
        yield AssociationField::new('user', 'Publié par');

        yield ChoiceField::new('type', 'Type');
        // Le statut suit les échanges (ExchangeManager) : le modifier à la main casserait la cohérence
        yield ChoiceField::new('status', 'Statut')
            ->setFormTypeOption('disabled', true)
            ->setHelp('Géré automatiquement par les échanges (disponible → réservé → terminé).');

        yield MoneyField::new('price', 'Prix')
            ->setCurrency('EUR')
            ->setStoredAsCents(false);

        yield TextareaField::new('description', 'Description')->hideOnIndex();

        yield DateTimeField::new('createdAt', 'Publiée le')
            ->setFormTypeOption('disabled', true);
        yield DateTimeField::new('inactivatedAt', 'Désactivée le')
            ->setHelp('Renseigne une date pour retirer l\'annonce du site, vide pour la réactiver.');
    }

    /**
     * Retirer une annonce depuis l'admin (date dans « Désactivée le ») applique les mêmes règles que sur le site :
     * refusé si l'annonce est réservée, et les demandes en attente sont refusées (avec email aux demandeurs).
     */
    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        \assert($entityInstance instanceof Announcement);

        $wasOnline = null === ($entityManager->getUnitOfWork()->getOriginalEntityData($entityInstance)['inactivatedAt'] ?? null);
        $deactivate = $wasOnline && null !== $entityInstance->getInactivatedAt();

        if ($deactivate) {
            $entityInstance->setInactivatedAt(null); // c'est le service qui posera la date
        }

        // Enregistre d'abord les autres modifications du formulaire (titre, prix…)
        parent::updateEntity($entityManager, $entityInstance);

        if ($deactivate) {
            try {
                $this->publisher->deactivate($entityInstance);
            } catch (AnnouncementException|ExchangeException $e) {
                $this->addFlash('danger', $e->getMessage());
            }
        }
    }
}
