<?php

namespace App\Service;

use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;

final class ReservationExpirationService
{
    public function __construct(
        private readonly ReservationRepository $reservationRepository,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    public function expirerReservationsExpirees(?\DateTimeImmutable $maintenant = null): int
    {
        $reservations = $this->reservationRepository->findExpirees($maintenant ?? new \DateTimeImmutable());

        foreach ($reservations as $reservation) {
            $reservation->expirer();
        }

        if ([] !== $reservations) {
            $this->entityManager->flush();
        }

        return count($reservations);
    }
}
