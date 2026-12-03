<?php
declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261204090000 extends AbstractMigration
{
    public function getDescription(): string { return 'Droits Planning / Pédagogie / Administration / Consultation ; responsable de section'; }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE section ADD manager_id INT DEFAULT NULL');
        $this->addSql('CREATE INDEX IDX_2D737AEF783E3463 ON section (manager_id)');
        $this->addSql('ALTER TABLE section ADD CONSTRAINT FK_2D737AEF783E3463 FOREIGN KEY (manager_id) REFERENCES app_user (id) ON DELETE SET NULL NOT DEFERRABLE');
        // ancien rôle « référent » = Planning + Pédagogie (aucun droit perdu)
        foreach ($this->connection->fetchAllAssociative('SELECT id, roles FROM app_user') as $row) {
            $roles = json_decode((string) $row['roles'], true) ?: [];
            if (!in_array('ROLE_REFERENT', $roles, true)) continue;
            $roles = array_values(array_unique([...array_diff($roles, ['ROLE_REFERENT', 'ROLE_INSTRUCTOR']), 'ROLE_PLANNING', 'ROLE_TRAINING']));
            $this->addSql('UPDATE app_user SET roles = :roles WHERE id = :id', ['roles' => json_encode($roles), 'id' => $row['id']]);
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE section DROP CONSTRAINT FK_2D737AEF783E3463');
        $this->addSql('DROP INDEX IDX_2D737AEF783E3463');
        $this->addSql('ALTER TABLE section DROP manager_id');
        foreach ($this->connection->fetchAllAssociative('SELECT id, roles FROM app_user') as $row) {
            $roles = json_decode((string) $row['roles'], true) ?: [];
            if (!array_intersect($roles, ['ROLE_PLANNING', 'ROLE_TRAINING'])) continue;
            $roles = array_values(array_unique([...array_diff($roles, ['ROLE_PLANNING', 'ROLE_TRAINING', 'ROLE_VIEWER']), 'ROLE_REFERENT']));
            $this->addSql('UPDATE app_user SET roles = :roles WHERE id = :id', ['roles' => json_encode($roles), 'id' => $row['id']]);
        }
    }
}
