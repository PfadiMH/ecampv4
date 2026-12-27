<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * PfadiMH fork: comments now follow upstream (they cannot be edited after posting),
 * so the fork's editedAt column is no longer used.
 */
final class Version20261203190000 extends AbstractMigration {
    public function getDescription(): string {
        return 'Drop the unused comment.editedAt column of the fork';
    }

    public function up(Schema $schema): void {
        $this->addSql('ALTER TABLE comment DROP COLUMN IF EXISTS editedAt');
    }

    public function down(Schema $schema): void {
        $this->addSql('ALTER TABLE comment ADD editedAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }
}
