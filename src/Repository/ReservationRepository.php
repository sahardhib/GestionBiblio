<?php

namespace App\Repository;

use App\Entity\Livre;
use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Reservation>
 */
class ReservationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Reservation::class);
    }

    /**
     * @return list<Reservation>
     */
    public function findAvecRelations(?User $etudiant = null, ?string $statut = null): array
    {
        $queryBuilder = $this->createQueryBuilder('r')
            ->addSelect('l', 'e')
            ->leftJoin('r.livre', 'l')
            ->leftJoin('r.etudiant', 'e')
            ->orderBy('r.dateReservation', 'DESC');

        if (null !== $etudiant) {
            $queryBuilder->andWhere('r.etudiant = :etudiant')->setParameter('etudiant', $etudiant);
        }

        if (null !== $statut) {
            $queryBuilder->andWhere('r.statut = :statut')->setParameter('statut', $statut);
        }

        return $queryBuilder->getQuery()->getResult();
    }

    /**
     * @return list<Reservation>
     */
    public function findActivesPourLivre(Livre $livre): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e')
            ->leftJoin('r.etudiant', 'e')
            ->andWhere('r.livre = :livre')
            ->andWhere('r.statut = :statut')
            ->setParameter('livre', $livre)
            ->setParameter('statut', Reservation::STATUT_ACTIVE)
            ->orderBy('r.dateReservation', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /**
     * @return list<Reservation>
     */
    public function findActivesPourEtudiant(User $etudiant): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('l')
            ->leftJoin('r.livre', 'l')
            ->andWhere('r.etudiant = :etudiant')
            ->andWhere('r.statut = :statut')
            ->setParameter('etudiant', $etudiant)
            ->setParameter('statut', Reservation::STATUT_ACTIVE)
            ->orderBy('r.dateExpiration', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function findActivePourLivreEtEtudiant(Livre $livre, User $etudiant): ?Reservation
    {
        return $this->createQueryBuilder('r')
            ->andWhere('r.livre = :livre')
            ->andWhere('r.etudiant = :etudiant')
            ->andWhere('r.statut = :statut')
            ->setParameter('livre', $livre)
            ->setParameter('etudiant', $etudiant)
            ->setParameter('statut', Reservation::STATUT_ACTIVE)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    public function countActivesPourLivre(Livre $livre): int
    {
        return (int) $this->createQueryBuilder('r')
            ->select('COUNT(r.id)')
            ->andWhere('r.livre = :livre')
            ->andWhere('r.statut = :statut')
            ->setParameter('livre', $livre)
            ->setParameter('statut', Reservation::STATUT_ACTIVE)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Réservations actives dont la date d expiration est dépassée.
     *
     * @return list<Reservation>
     */
    public function findExpirees(\DateTimeImmutable $maintenant): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('l', 'e')
            ->leftJoin('r.livre', 'l')
            ->leftJoin('r.etudiant', 'e')
            ->andWhere('r.statut = :statut')
            ->andWhere('r.dateExpiration <= :maintenant')
            ->setParameter('statut', Reservation::STATUT_ACTIVE)
            ->setParameter('maintenant', $maintenant)
            ->getQuery()
            ->getResult();
    }
}
