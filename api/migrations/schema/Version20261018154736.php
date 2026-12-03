<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261018154736 extends AbstractMigration {
    #[\Override]
    public function getDescription(): string {
        return 'Add comment threads and resolving, link comment authors to camp collaborations instead of users';
    }

    public function up(Schema $schema): void {
        // PfadiMH fork: our own comment threads (Version20260611151346) already added
        // parentId / resolvedAt / resolvedById (FK to "user") and the same index names.
        // This version of the upstream migration works on both a fresh database and
        // our existing one, and maps every user reference to the camp collaboration.
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT IF EXISTS fk_9474526ca196f9fd');
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT IF EXISTS FK_9474526C10EE4CEE');
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT IF EXISTS FK_9474526C31AD1E75');
        $this->addSql('ALTER TABLE comment ADD COLUMN IF NOT EXISTS parentId VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE comment ADD COLUMN IF NOT EXISTS resolvedAt TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE comment ADD COLUMN IF NOT EXISTS resolvedById VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE comment ADD COLUMN IF NOT EXISTS authorDisplayName TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE comment ALTER authorId DROP NOT NULL');

        // Keep the name of authors who are not (or no longer) collaborators of the
        // camp, so no comment loses its author information.
        $this->addSql(<<<'SQL'
            UPDATE comment c
            SET authorDisplayName = COALESCE(NULLIF(p.nickname, ''), TRIM(CONCAT(p.firstname, ' ', p.surname)), p.email)
            FROM "user" u
            JOIN profile p ON p.id = u.profileId
            WHERE u.id = c.authorId
              AND NOT EXISTS (SELECT 1 FROM camp_collaboration cc WHERE cc.campId = c.campId AND cc.userId = c.authorId)
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE comment c
            SET authorId = NULL
            WHERE c.authorId IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM camp_collaboration cc WHERE cc.campId = c.campId AND cc.userId = c.authorId)
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE comment c
            SET authorId = cc.id
            FROM camp_collaboration cc
            WHERE cc.campId = c.campId AND cc.userId = c.authorId
            SQL);

        // resolvedById pointed to "user" in the fork: map it as well (no-op on a fresh database)
        $this->addSql(<<<'SQL'
            UPDATE comment c
            SET resolvedById = cc.id
            FROM camp_collaboration cc
            WHERE cc.campId = c.campId AND cc.userId = c.resolvedById
            SQL);
        $this->addSql(<<<'SQL'
            UPDATE comment c
            SET resolvedById = NULL
            WHERE c.resolvedById IS NOT NULL
              AND NOT EXISTS (SELECT 1 FROM camp_collaboration cc WHERE cc.id = c.resolvedById)
            SQL);

        $this->addSql('ALTER TABLE comment ADD CONSTRAINT FK_9474526C10EE4CEE FOREIGN KEY (parentId) REFERENCES comment (id) NOT DEFERRABLE');
        $this->addSql('ALTER TABLE comment ADD CONSTRAINT FK_9474526C31AD1E75 FOREIGN KEY (resolvedById) REFERENCES camp_collaboration (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE comment ADD CONSTRAINT FK_9474526CA196F9FD FOREIGN KEY (authorId) REFERENCES camp_collaboration (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_9474526C10EE4CEE ON comment (parentId)');
        $this->addSql('CREATE INDEX IF NOT EXISTS IDX_9474526C31AD1E75 ON comment (resolvedById)');
    }

    public function down(Schema $schema): void {
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT FK_9474526CA196F9FD');
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT FK_9474526C31AD1E75');
        $this->addSql('ALTER TABLE comment DROP CONSTRAINT FK_9474526C10EE4CEE');
        $this->addSql('DROP INDEX IDX_9474526C10EE4CEE');
        $this->addSql('DROP INDEX IDX_9474526C31AD1E75');
        $this->addSql(<<<'SQL'
            UPDATE comment c
            SET authorId = cc.userId
            FROM camp_collaboration cc
            WHERE cc.id = c.authorId
            SQL);
        $this->addSql('ALTER TABLE comment DROP parentId');
        $this->addSql('ALTER TABLE comment DROP resolvedAt');
        $this->addSql('ALTER TABLE comment DROP resolvedById');
        $this->addSql('ALTER TABLE comment DROP authorDisplayName');
        $this->addSql('ALTER TABLE comment ALTER authorid SET NOT NULL');
        $this->addSql('ALTER TABLE comment ADD CONSTRAINT fk_9474526ca196f9fd FOREIGN KEY (authorid) REFERENCES "user" (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
    }
}
