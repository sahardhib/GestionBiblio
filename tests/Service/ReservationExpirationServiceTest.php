<?php

namespace App\Tests\Service;

use App\Entity\Reservation;
use App\Repository\ReservationRepository;
use App\Service\ReservationExpirationService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class ReservationExpirationServiceTest extends TestCase
{
    public function testLesReservationsExpireesSontMarqueesEtSauvegardees(): void
    {
        $expiree = (new Reservation())->setDateExpiration(new \DateTimeImmutable('-1 hour'));
        $active = (new Reservation())->setDateExpiration(new \DateTimeImmutable('+1 hour'));

        $reservationRepository = $this->createMock(ReservationRepository::class);
        $reservationRepository->expects(self::once())
            ->method('findExpirees')
            ->willReturn([$expiree]);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::once())->method('flush');

        $service = new ReservationExpirationService($reservationRepository, $entityManager);

        self::assertSame(1, $service->expirerReservationsExpirees());
        self::assertSame(Reservation::STATUT_EXPIREE, $expiree->getStatut());
        self::assertSame(Reservation::STATUT_ACTIVE, $active->getStatut());
    }

    public function testAucuneSauvegardeSansReservationExpiree(): void
    {
        $reservationRepository = $this->createMock(ReservationRepository::class);
        $reservationRepository->expects(self::once())
            ->method('findExpirees')
            ->willReturn([]);

        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('flush');

        $service = new ReservationExpirationService($reservationRepository, $entityManager);

        self::assertSame(0, $service->expirerReservationsExpirees());
    }
}
