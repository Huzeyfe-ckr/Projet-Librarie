<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use App\Model\SearchText;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261213173625 extends AbstractMigration
{
    // MySQL valide automatiquement chaque CREATE/ALTER TABLE (commit implicite) : une transaction
    // autour de la migration resterait ouverte pour Doctrine et casserait foundry:load-fixtures.
    public function isTransactional(): bool
    {
        return false;
    }

    public function getDescription(): string
    {
        return 'Recherche : colonne book.search_text (titre, auteur et ISBN normalisés), remplie pour les livres existants';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE book ADD search_text VARCHAR(800) DEFAULT \'\' NOT NULL');
    }

    public function postUp(Schema $schema): void
    {
        // La normalisation (accents, ponctuation) se fait en PHP : même règle que Book::refreshSearchText()
        $books = $this->connection->fetchAllAssociative('SELECT id, title, author, isbn FROM book');
        foreach ($books as $book) {
            $this->connection->update(
                'book',
                ['search_text' => SearchText::normalize($book['title'], $book['author'], $book['isbn'])],
                ['id' => $book['id']],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE book DROP search_text');
    }
}
