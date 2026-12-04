<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Événements annoncés sur l'accueil (marchés, salons, pop-up).
 */
final class Version20261204120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Événements du salon';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE evenement (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(120) NOT NULL, lieu VARCHAR(120) NOT NULL, ville VARCHAR(80) NOT NULL, adresse VARCHAR(180) DEFAULT NULL, debut DATETIME NOT NULL, fin DATETIME NOT NULL, description LONGTEXT DEFAULT NULL, lien VARCHAR(255) DEFAULT NULL, publie TINYINT NOT NULL, INDEX idx_evenement_fin (fin), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE evenement');
    }
}
