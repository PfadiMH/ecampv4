<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * PfadiMH fork: deleting a block no longer deletes the inline comment threads
 * anchored in it; they stay as orphaned threads (contentNodeId set to NULL).
 */
final class Version20261204020000 extends AbstractMigration {
    public function getDescription(): string {
        return 'Inline comments survive the deletion of their content node (SET NULL)';
    }

    public function up(Schema $schema): void {
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT IF EXISTS FK_9474526C6F35AAFF');
        $this->addSql('ALTER TABLE comment ADD CONSTRAINT FK_9474526C6F35AAFF FOREIGN KEY (contentNodeId) REFERENCES content_node (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void {
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT IF EXISTS FK_9474526C6F35AAFF');
        $this->addSql('ALTER TABLE comment ADD CONSTRAINT FK_9474526C6F35AAFF FOREIGN KEY (contentNodeId) REFERENCES content_node (id) ON DELETE CASCADE NOT DEFERRABLE');
    }
}
