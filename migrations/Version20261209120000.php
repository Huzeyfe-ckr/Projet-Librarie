<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Migration de données : le statut d'annonce « cancelled » a été supprimé de AnnouncementStatus.
 * Une ligne restée à 'cancelled' ferait planter Doctrine (ValueError) au chargement de l'annonce.
 */
final class Version20261209120000 extends AbstractMigration
{
    // MySQL valide automatiquement chaque CREATE/ALTER TABLE (commit implicite) : une transaction
    // autour de la migration resterait ouverte pour Doctrine et casserait foundry:load-fixtures.
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Les annonces au statut "cancelled" (supprimé) redeviennent "available"';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("UPDATE announcement SET status = 'available' WHERE status = 'cancelled'");
    }

    public function down(Schema $schema): void
    {
        // On ne sait plus quelles annonces étaient « cancelled » : retour en arrière impossible
        $this->throwIrreversibleMigrationException();
    }
}
