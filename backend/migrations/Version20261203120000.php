<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203120000 extends AbstractMigration
{
    public function getDescription(): string { return 'Créneaux : besoin d\'un directeur de plongée'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE club_slot ADD needs_director BOOLEAN DEFAULT true NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE club_slot DROP needs_director');
    }
}
