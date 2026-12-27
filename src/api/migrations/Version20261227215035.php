<?php

declare(strict_types=1);

namespace Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * No-op migration that proves the deploy path in dev: the migrate Job (consumption-gitops) finds a
 * pending migration, takes a premigrate backup, migrates and then the new API rolls out.
 */
final class Version20261227215035 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'No-op: verify the migrate Job path (pending -> premigrate backup -> migrate)';
    }

    public function up(Schema $schema): void
    {
        // Intentionally empty: no schema or data change.
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException();
    }

    public function isTransactional(): bool
    {
        return false;
    }
}
