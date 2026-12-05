<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Boutique press-on : modèles de la collection, demandes de devis (photo d'inspiration) et type de produit des commandes.
 */
final class Version20261205124817 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Press-on : modèles de la collection, demandes de devis, type de produit des commandes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE demande_devis (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(12) NOT NULL, jeton VARCHAR(22) NOT NULL, statut VARCHAR(20) NOT NULL, prenom VARCHAR(100) NOT NULL, nom VARCHAR(100) NOT NULL, email VARCHAR(180) DEFAULT NULL, telephone VARCHAR(20) DEFAULT NULL, description LONGTEXT DEFAULT NULL, photos JSON NOT NULL, prix_centimes INT DEFAULT NULL, reponse LONGTEXT DEFAULT NULL, cree_le DATETIME NOT NULL, repondu_le DATETIME DEFAULT NULL, commandee_le DATETIME DEFAULT NULL, anonymisee_le DATETIME DEFAULT NULL, client_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_7DF94602AEA34913 (reference), UNIQUE INDEX UNIQ_7DF946022CF647B (jeton), INDEX idx_demande_devis_statut (statut, cree_le), INDEX IDX_7DF9460219EB6921 (client_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE modele_press_on (id INT AUTO_INCREMENT NOT NULL, nom VARCHAR(80) NOT NULL, slug VARCHAR(100) NOT NULL, accroche VARCHAR(155) NOT NULL, description LONGTEXT DEFAULT NULL, prix_centimes INT NOT NULL, forme VARCHAR(60) DEFAULT NULL, longueur VARCHAR(60) DEFAULT NULL, couleurs VARCHAR(120) DEFAULT NULL, style VARCHAR(120) DEFAULT NULL, photo VARCHAR(255) DEFAULT NULL, photo2 VARCHAR(255) DEFAULT NULL, photo3 VARCHAR(255) DEFAULT NULL, texte_photo VARCHAR(160) DEFAULT NULL, actif TINYINT NOT NULL, ordre INT NOT NULL, cree_le DATETIME NOT NULL, modifie_le DATETIME NOT NULL, UNIQUE INDEX UNIQ_6A13E8C7989D9B62 (slug), INDEX idx_modele_press_on_actif (actif, ordre), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE demande_devis ADD CONSTRAINT FK_7DF9460219EB6921 FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE commande ADD type_produit VARCHAR(20) DEFAULT \'sur_mesure\' NOT NULL, ADD demande_devis_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE commande ADD CONSTRAINT FK_6EEAA67D787B318 FOREIGN KEY (demande_devis_id) REFERENCES demande_devis (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX IDX_6EEAA67D787B318 ON commande (demande_devis_id)');
    }

    public function down(Schema $schema): void
    {
        // La clé étrangère de commande vers demande_devis tombe avant la table.
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67D787B318');
        $this->addSql('DROP INDEX IDX_6EEAA67D787B318 ON commande');
        $this->addSql('ALTER TABLE commande DROP type_produit, DROP demande_devis_id');
        $this->addSql('ALTER TABLE demande_devis DROP FOREIGN KEY FK_7DF9460219EB6921');
        $this->addSql('DROP TABLE demande_devis');
        $this->addSql('DROP TABLE modele_press_on');
    }
}
