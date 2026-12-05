<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Boutique de press-on : articles et tarifs, options du créateur, tailles des capsules, commandes,
 * points de fidélité gagnés sur une commande. Données de départ : prix indicatifs à ajuster dans l'admin,
 * boutique fermée (réglage « boutique.active » à 0 par défaut).
 */
final class Version20261205101659 extends AbstractMigration
{
    /** [code, nom, description, prix en centimes, quantité max, actif] */
    private const ARTICLES = [
        ['pack', 'Kit 10 press-on sur mesure', 'Dix press-on faits main à vos tailles, pastilles adhésives, mini kit de pose (lingette, lime, bâtonnet) et boîte de rangement.', 3900, 1, 1],
        ['pads', 'Sachet de pastilles adhésives', 'Pastilles adhésives (gel pads) de rechange pour une nouvelle pose.', 300, 5, 1],
        ['kit_pose', 'Kit de pose', 'Lingette désinfectante, lime et bâtonnet.', 400, 5, 1],
        ['livraison_relais', 'Livraison en point relais', null, 490, 1, 1],
        ['livraison_domicile', 'Livraison à domicile', null, 690, 1, 1],
        ['retrait_salon', 'Retrait au salon', null, 0, 1, 1],
    ];

    /** Tailles courantes des capsules : numéro => largeur en dixièmes de mm (à mesurer sur vos capsules). */
    private const TAILLES = [0 => 180, 1 => 170, 2 => 160, 3 => 150, 4 => 140, 5 => 130, 6 => 120, 7 => 110, 8 => 100, 9 => 90, 10 => 80, 11 => 70];

    /** [type, code, nom, couleur, longueur en mm] */
    private const OPTIONS = [
        ['forme', 'amande', 'Amande', null, null],
        ['forme', 'squoval', 'Squoval', null, null],
        ['forme', 'carre', 'Carré', null, null],
        ['forme', 'rond', 'Rond', null, null],
        ['forme', 'ballerine', 'Ballerine', null, null],
        ['forme', 'stiletto', 'Stiletto', null, null],
        ['longueur', null, 'Courte', null, 3],
        ['longueur', null, 'Moyenne', null, 7],
        ['longueur', null, 'Longue', null, 12],
        ['longueur', null, 'Extra-longue', null, 17],
        ['couleur', null, 'Nude rosé', '#e8c2b0', null],
        ['couleur', null, 'Beige', '#e9d3bf', null],
        ['couleur', null, 'Rose poudré', '#d9a3a0', null],
        ['couleur', null, 'Vieux rose', '#c07c7f', null],
        ['couleur', null, 'Rouge cerise', '#b3263a', null],
        ['couleur', null, 'Bordeaux', '#6e2433', null],
        ['couleur', null, 'Blanc lait', '#f7f1ea', null],
        ['couleur', null, 'Blanc', '#ffffff', null],
        ['couleur', null, 'Noir', '#1c1715', null],
        ['couleur', null, 'Taupe', '#8b7768', null],
        ['couleur', null, 'Lilas', '#c4b0d6', null],
        ['couleur', null, 'Bleu ciel', '#a9c8e4', null],
        ['couleur', null, 'Vert sauge', '#a8b89a', null],
        ['couleur', null, 'Or', '#c9a46a', null],
        ['nail_art', 'uni', 'Uni', null, null],
        ['nail_art', 'french', 'French', null, null],
        ['nail_art', 'baby_boomer', 'Baby boomer', null, null],
        ['nail_art', 'degrade', 'Dégradé', null, null],
        ['nail_art', 'french_inversee', 'French inversée', null, null],
        ['motif', 'pois', 'Pois', null, null],
        ['motif', 'coeurs', 'Cœurs', null, null],
        ['motif', 'etoiles', 'Étoiles', null, null],
        ['motif', 'fleurs', 'Fleurs', null, null],
        ['motif', 'rayures', 'Rayures', null, null],
        ['motif', 'marbre', 'Marbre', null, null],
        ['finition', 'brillant', 'Brillant', null, null],
        ['finition', 'mat', 'Mat', null, null],
        ['finition', 'chrome', 'Chrome', null, null],
        ['finition', 'paillettes', 'Paillettes', null, null],
    ];

    public function getDescription(): string
    {
        return 'Boutique de press-on : articles, options du créateur, tailles, commandes et points gagnés sur une commande';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE article_boutique (id INT AUTO_INCREMENT NOT NULL, code VARCHAR(30) NOT NULL, nom VARCHAR(120) NOT NULL, description LONGTEXT DEFAULT NULL, prix_centimes INT NOT NULL, quantite_max INT NOT NULL, code_transport VARCHAR(150) DEFAULT NULL, actif TINYINT NOT NULL, UNIQUE INDEX UNIQ_F4CAC83F77153098 (code), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE commande (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(12) NOT NULL, jeton_suivi VARCHAR(22) NOT NULL, statut VARCHAR(20) NOT NULL, prenom VARCHAR(100) NOT NULL, nom VARCHAR(100) NOT NULL, email VARCHAR(180) DEFAULT NULL, telephone VARCHAR(20) DEFAULT NULL, mode_livraison VARCHAR(20) NOT NULL, adresse_ligne1 VARCHAR(150) DEFAULT NULL, adresse_ligne2 VARCHAR(150) DEFAULT NULL, code_postal VARCHAR(10) DEFAULT NULL, ville VARCHAR(100) DEFAULT NULL, pays VARCHAR(2) NOT NULL, point_relais_id INT DEFAULT NULL, point_relais JSON DEFAULT NULL, configuration JSON NOT NULL, lignes JSON NOT NULL, sous_total_centimes INT NOT NULL, frais_port_centimes INT NOT NULL, total_centimes INT NOT NULL, pads_supplementaires INT NOT NULL, kits_supplementaires INT NOT NULL, note_cliente LONGTEXT DEFAULT NULL, stripe_payment_intent_id VARCHAR(255) DEFAULT NULL, cree_le DATETIME NOT NULL, payee_le DATETIME DEFAULT NULL, expediee_le DATETIME DEFAULT NULL, livree_le DATETIME DEFAULT NULL, annulee_le DATETIME DEFAULT NULL, envoi_id VARCHAR(64) DEFAULT NULL, colis_id INT DEFAULT NULL, transporteur VARCHAR(60) DEFAULT NULL, numero_suivi VARCHAR(80) DEFAULT NULL, url_suivi VARCHAR(500) DEFAULT NULL, anonymisee_le DATETIME DEFAULT NULL, client_id INT DEFAULT NULL, UNIQUE INDEX UNIQ_6EEAA67DAEA34913 (reference), UNIQUE INDEX UNIQ_6EEAA67D847920A2 (jeton_suivi), UNIQUE INDEX UNIQ_6EEAA67DFC72F97E (stripe_payment_intent_id), INDEX idx_commande_statut (statut, cree_le), INDEX IDX_6EEAA67D19EB6921 (client_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE option_press_on (id INT AUTO_INCREMENT NOT NULL, type VARCHAR(20) NOT NULL, code VARCHAR(40) DEFAULT NULL, nom VARCHAR(80) NOT NULL, couleur_hex VARCHAR(7) DEFAULT NULL, longueur_mm INT DEFAULT NULL, image VARCHAR(255) DEFAULT NULL, supplement_centimes INT NOT NULL, active TINYINT NOT NULL, ordre INT NOT NULL, INDEX idx_option_press_on_type (type, active), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE taille_press_on (id INT AUTO_INCREMENT NOT NULL, numero INT NOT NULL, largeur_dixiemes_mm INT NOT NULL, active TINYINT NOT NULL, UNIQUE INDEX UNIQ_491D6F88F55AE19E (numero), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE commande ADD CONSTRAINT FK_6EEAA67D19EB6921 FOREIGN KEY (client_id) REFERENCES client (id) ON DELETE SET NULL');
        $this->addSql('ALTER TABLE mouvement_points ADD commande_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE mouvement_points ADD CONSTRAINT FK_5DFA001F82EA2E54 FOREIGN KEY (commande_id) REFERENCES commande (id) ON DELETE SET NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_mouvement_commande_motif ON mouvement_points (commande_id, motif)');
        $this->addSql('CREATE INDEX IDX_5DFA001F82EA2E54 ON mouvement_points (commande_id)');

        foreach (self::ARTICLES as [$code, $nom, $description, $prix, $quantiteMax, $actif]) {
            $this->addSql(
                'INSERT INTO article_boutique (code, nom, description, prix_centimes, quantite_max, code_transport, actif) VALUES (?, ?, ?, ?, ?, NULL, ?)',
                [$code, $nom, $description, $prix, $quantiteMax, $actif],
            );
        }
        foreach (self::TAILLES as $numero => $largeur) {
            $this->addSql('INSERT INTO taille_press_on (numero, largeur_dixiemes_mm, active) VALUES (?, ?, 1)', [$numero, $largeur]);
        }
        $ordres = [];
        foreach (self::OPTIONS as [$type, $code, $nom, $couleur, $longueur]) {
            $ordres[$type] = ($ordres[$type] ?? 0) + 1;
            $this->addSql(
                'INSERT INTO option_press_on (type, code, nom, couleur_hex, longueur_mm, image, supplement_centimes, active, ordre) VALUES (?, ?, ?, ?, ?, NULL, 0, 1, ?)',
                [$type, $code, $nom, $couleur, $longueur, $ordres[$type]],
            );
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE mouvement_points DROP FOREIGN KEY FK_5DFA001F82EA2E54');
        $this->addSql('DROP INDEX uniq_mouvement_commande_motif ON mouvement_points');
        $this->addSql('DROP INDEX IDX_5DFA001F82EA2E54 ON mouvement_points');
        $this->addSql('ALTER TABLE mouvement_points DROP commande_id');
        $this->addSql('ALTER TABLE commande DROP FOREIGN KEY FK_6EEAA67D19EB6921');
        $this->addSql('DROP TABLE article_boutique');
        $this->addSql('DROP TABLE commande');
        $this->addSql('DROP TABLE option_press_on');
        $this->addSql('DROP TABLE taille_press_on');
    }
}
