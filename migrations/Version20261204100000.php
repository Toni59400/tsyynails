<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stratégie SEO/GEO : questions fréquentes formulées comme les clientes (et les IA) les posent.
 * Ajoutées NON publiées : la prothésiste relit et ajuste les réponses (tarifs au 4 décembre 2026) avant publication.
 */
final class Version20261204100000 extends AbstractMigration
{
    private const QUESTIONS = [
        [
            'Où trouver une prothésiste ongulaire à Arras ?',
            'TsyyArt (anciennement TsyyNails) est une prothésiste ongulaire installée au 16 rue du Roussillon, à Arras (62000). Je vous reçois uniquement sur rendez-vous, à réserver en ligne sur ce site : pose gel, Gel-X, gainage, semi-permanent mains et pieds, remplissage et nail art.',
            20,
        ],
        [
            'Quel est le prix d\'une pose de gel à Arras ?',
            'Chez TsyyArt, une pose en gel (demi-capsules) ou en Gel-X coûte 40 €. Avec la dépose de l\'ancienne pose, comptez 60 €. Le remplissage est à 37 €. Tous les tarifs à jour sont sur la page Prestations et tarifs.',
            21,
        ],
        [
            'Combien coûte un semi-permanent ?',
            'Le semi-permanent coûte 30 € pour les mains comme pour les pieds, et 50 € avec la dépose de l\'ancienne pose. La formule mains + pieds est à 45 €.',
            22,
        ],
        [
            'Quelle est la différence entre le gel et le gainage ?',
            'Le gainage renforce l\'ongle naturel avec une fine couche de gel, sans le rallonger : idéal pour des ongles fragiles qui cassent. La pose en gel (demi-capsules ou Gel-X) rallonge l\'ongle et permet de choisir la forme et la longueur. Dans les deux cas, la tenue est de plusieurs semaines, avec un remplissage régulier.',
            23,
        ],
    ];

    public function getDescription(): string
    {
        return 'Questions fréquentes de la stratégie SEO/GEO, en brouillon';
    }

    public function up(Schema $schema): void
    {
        foreach (self::QUESTIONS as [$question, $reponse, $ordre]) {
            $this->addSql(
                'INSERT INTO question_frequente (question, reponse, ordre, publiee) SELECT ?, ?, ?, 0 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM question_frequente WHERE question = ?)',
                [$question, $reponse, $ordre, $question],
            );
        }
    }

    public function down(Schema $schema): void
    {
        foreach (self::QUESTIONS as [$question]) {
            $this->addSql('DELETE FROM question_frequente WHERE question = ? AND publiee = 0', [$question]);
        }
    }
}
