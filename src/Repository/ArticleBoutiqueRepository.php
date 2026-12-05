<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ArticleBoutique;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ArticleBoutique>
 */
class ArticleBoutiqueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ArticleBoutique::class);
    }

    /** Article de la liste fixe (créée par la migration) ; une absence est une erreur d'installation. */
    public function article(string $code): ArticleBoutique
    {
        return $this->findOneBy(['code' => $code])
            ?? throw new \LogicException(\sprintf('Article de boutique manquant : %s (migrations à lancer).', $code));
    }

    /**
     * @return array<string, ArticleBoutique> indexés par code
     */
    public function parCode(): array
    {
        $articles = [];
        foreach ($this->findAll() as $article) {
            $articles[$article->getCode()] = $article;
        }

        return $articles;
    }
}
