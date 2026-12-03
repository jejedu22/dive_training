<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261203090000 extends AbstractMigration
{
    public function getDescription(): string { return 'Case DP des encadrants, DP affectés automatiquement'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user ADD dp BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE dive_director ADD auto BOOLEAN DEFAULT false NOT NULL');
        // les encadrants déjà inscrits comme DP gardent la possibilité de l'être
        $this->addSql('UPDATE app_user SET dp = true WHERE id IN (SELECT DISTINCT user_id FROM dive_director)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE app_user DROP dp');
        $this->addSql('ALTER TABLE dive_director DROP auto');
    }
}
