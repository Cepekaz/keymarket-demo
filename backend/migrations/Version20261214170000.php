<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Edit distance for typo-tolerant search (rules in ProductRepository).
 *
 * fuzzystrmatch adds levenshtein(): the number of single-letter edits that turn one word
 * into another ("cyberpnk" -> "cyberpunk" = 1). Trigram similarity (pg_trgm, see the first
 * migration) was not precise enough for single words: it missed swapped letters ("wticher"
 * shares too few 3-letter chunks with "witcher") and matched games we don't sell ("mario"
 * looks like "marine").
 */
final class Version20261214170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Search: fuzzystrmatch extension (Levenshtein edit distance) for typo matching';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE EXTENSION IF NOT EXISTS fuzzystrmatch');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP EXTENSION IF EXISTS fuzzystrmatch');
    }
}
