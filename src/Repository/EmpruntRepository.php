<?php

namespace App\Repository;

use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Emprunt>
 */
class EmpruntRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Emprunt::class);
    }

    /**
     * @return list<Emprunt>
     */
    public function findAllAvecRelations(): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('l', 'u', 'a')
            ->leftJoin('e.livre', 'l')
            ->leftJoin('e.emprunteur', 'u')
            ->leftJoin('e.agent', 'a')
            ->orderBy('e.dateEmprunt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Emprunt>
     */
    public function findEnCoursAvecRelations(): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('l', 'u', 'a')
            ->leftJoin('e.livre', 'l')
            ->leftJoin('e.emprunteur', 'u')
            ->leftJoin('e.agent', 'a')
            ->andWhere('e.statut = :statut')
            ->setParameter('statut', Emprunt::STATUT_EN_COURS)
            ->orderBy('e.dateRetourPrevue', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Emprunt>
     */
    public function findParEmprunteur(User $emprunteur): array
    {
        return $this->createQueryBuilder('e')
            ->addSelect('l', 'a')
            ->leftJoin('e.livre', 'l')
            ->leftJoin('e.agent', 'a')
            ->andWhere('e.emprunteur = :emprunteur')
            ->setParameter('emprunteur', $emprunteur)
            ->orderBy('e.dateEmprunt', 'DESC')
            ->getQuery()
            ->getResult();
    }

    /**
     * Nombre d'emprunts en cours par livre.
     *
     * @return array<int, int>
     */
    public function countEnCoursParLivre(): array
    {
        $resultats = $this->createQueryBuilder('e')
            ->select('IDENTITY(e.livre) AS livreId, COUNT(e.id) AS total')
            ->andWhere('e.statut = :statut')
            ->setParameter('statut', Emprunt::STATUT_EN_COURS)
            ->groupBy('e.livre')
            ->getQuery()
            ->getScalarResult();

        $compteurs = [];

        foreach ($resultats as $resultat) {
            $compteurs[(int) $resultat['livreId']] = (int) $resultat['total'];
        }

        return $compteurs;
    }

    public function countEnCours(): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.statut = :statut')
            ->setParameter('statut', Emprunt::STATUT_EN_COURS)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function countEnCoursPourLivre(Livre $livre): int
    {
        return (int) $this->createQueryBuilder('e')
            ->select('COUNT(e.id)')
            ->andWhere('e.livre = :livre')
            ->andWhere('e.statut = :statut')
            ->setParameter('livre', $livre)
            ->setParameter('statut', Emprunt::STATUT_EN_COURS)
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function findDernierEmpruntPourLivreEtEmprunteur(Livre $livre, User $emprunteur): ?Emprunt
    {
        return $this->createQueryBuilder('e')
            ->andWhere('e.livre = :livre')
            ->andWhere('e.emprunteur = :emprunteur')
            ->andWhere('e.statut = :statut')
            ->setParameter('livre', $livre)
            ->setParameter('emprunteur', $emprunteur)
            ->setParameter('statut', Emprunt::STATUT_EN_COURS)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
