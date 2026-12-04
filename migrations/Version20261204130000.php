<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Cartes cadeaux (code unique, activées à la vente) et leur utilisation sur les rendez-vous.
 */
final class Version20261204130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cartes cadeaux';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE carte_cadeau (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(16) NOT NULL, montant_centimes INT NOT NULL, lot VARCHAR(80) NOT NULL, cree_le DATETIME NOT NULL, vendue_le DATETIME DEFAULT NULL, expire_le DATETIME DEFAULT NULL, annulee_le DATETIME DEFAULT NULL, UNIQUE INDEX UNIQ_2BC5545177153098 (code), INDEX idx_carte_cadeau_lot (lot), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE reservation ADD carte_cadeau_centimes INT NOT NULL, ADD carte_cadeau_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C849553EE62FF3 FOREIGN KEY (carte_cadeau_id) REFERENCES carte_cadeau (id) ON DELETE RESTRICT');
        $this->addSql('CREATE INDEX IDX_42C849553EE62FF3 ON reservation (carte_cadeau_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C849553EE62FF3');
        $this->addSql('DROP INDEX IDX_42C849553EE62FF3 ON reservation');
        $this->addSql('ALTER TABLE reservation DROP carte_cadeau_centimes, DROP carte_cadeau_id');
        $this->addSql('DROP TABLE carte_cadeau');
    }
}
