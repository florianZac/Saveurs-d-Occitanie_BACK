<?php

namespace App\Repository;

use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository pour l'entité Product.
 * Hérite de ServiceEntityRepository qui fournit les méthodes
 * de base : find(), findAll(), findBy(), findOneBy()...
 */
class ProductRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Product::class);
    }

    /**
     * Recherche les produits d'une catégorie donnée, triés par nom.
     * Méthode personnalisée que tu peux exposer dans un controller dédié
     * si tu veux un endpoint /api/products/by-category/{categorie}.
     *
     * @return Product[]
     */
    public function findByCategorieOrdered(string $categorie): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('p.categorie = :cat')
            ->setParameter('cat', $categorie)
            ->orderBy('p.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Recherche textuelle dans le nom et la description.
     * @return Product[]
     */
    public function searchByText(string $texte): array
    {
        return $this->createQueryBuilder('p')
            ->andWhere('LOWER(p.nom) LIKE :texte OR LOWER(p.description) LIKE :texte')
            ->setParameter('texte', '%' . strtolower($texte) . '%')
            ->orderBy('p.nom', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
