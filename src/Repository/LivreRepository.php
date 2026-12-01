<?php

namespace App\Repository;

use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Livre;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Livre>
 */
class LivreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Livre::class);
    }

    /**
     * Recherche de livres par titre, ISBN, catégorie, auteur ou éditeur.
     *
     * @return list<Livre>
     */
    public function findAvecFiltres(?string $titre = null, ?Categorie $categorie = null, ?Auteur $auteur = null, ?Editeur $editeur = null): array
    {
        $queryBuilder = $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'a')
            ->leftJoin('l.categorie', 'c')
            ->leftJoin('l.editeur', 'e')
            ->leftJoin('l.auteurs', 'a')
            ->orderBy('l.titre', 'ASC');

        if (null !== $titre && '' !== trim($titre)) {
            $queryBuilder
                ->andWhere('l.titre LIKE :titre OR l.isbn LIKE :isbn')
                ->setParameter('titre', '%'.trim($titre).'%')
                ->setParameter('isbn', '%'.trim($titre).'%');
        }

        if (null !== $categorie) {
            $queryBuilder
                ->andWhere('l.categorie = :categorie')
                ->setParameter('categorie', $categorie);
        }

        if (null !== $auteur) {
            $queryBuilder
                ->andWhere('a.id = :auteur')
                ->setParameter('auteur', $auteur);
        }

        if (null !== $editeur) {
            $queryBuilder
                ->andWhere('l.editeur = :editeur')
                ->setParameter('editeur', $editeur);
        }

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Recherche libre dans le catalogue (titre, ISBN, auteur, catégorie, éditeur).
     * Chaque mot saisi doit correspondre à au moins un de ces champs.
     *
     * @return list<Livre>
     */
    public function rechercher(string $terme, int $limite = 20): array
    {
        $mots = array_values(array_filter(
            preg_split('/\s+/u', trim($terme)) ?: [],
            static fn (string $mot): bool => '' !== $mot,
        ));

        if ([] === $mots) {
            return [];
        }

        $queryBuilder = $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'a')
            ->leftJoin('l.categorie', 'c')
            ->leftJoin('l.editeur', 'e')
            ->leftJoin('l.auteurs', 'a')
            ->distinct()
            ->orderBy('l.titre', 'ASC')
            ->setMaxResults($limite);

        foreach ($mots as $index => $mot) {
            $champ = sprintf(
                '(l.titre LIKE :m%1$d OR l.isbn LIKE :m%1$d OR a.nom LIKE :m%1$d OR a.prenom LIKE :m%1$d OR c.designation LIKE :m%1$d OR e.nom LIKE :m%1$d)',
                $index,
            );

            $queryBuilder
                ->andWhere($champ)
                ->setParameter('m'.$index, '%'.$mot.'%');
        }

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * Tous les livres avec le nombre d'emprunts en cours (disponibilité calculée).
     *
     * @return list<Livre>
     */
    public function findTousAvecDisponibilite(array $compteursEmprunts = []): array
    {
        $livres = $this->createQueryBuilder('l')
            ->addSelect('c', 'e', 'a')
            ->leftJoin('l.categorie', 'c')
            ->leftJoin('l.editeur', 'e')
            ->leftJoin('l.auteurs', 'a')
            ->orderBy('l.titre', 'ASC')
            ->getQuery()
            ->getResult();

        foreach ($livres as $livre) {
            $livre->setNbEmpruntsEnCours($compteursEmprunts[$livre->getId()] ?? 0);
        }

        return $livres;
    }
}
