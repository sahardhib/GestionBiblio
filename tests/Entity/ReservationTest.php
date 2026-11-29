<?php

namespace App\Tests\Entity;

use App\Entity\Reservation;
use PHPUnit\Framework\TestCase;

final class ReservationTest extends TestCase
{
    public function testUneReservationEstActiveParDefaut(): void
    {
        $reservation = new Reservation();

        self::assertTrue($reservation->estActive());
        self::assertFalse($reservation->estExpiree(new \DateTimeImmutable('+1 hour')));
        self::assertSame('Active', $reservation->getStatutLabel());
    }

    public function testReservationExpireApresSaDate(): void
    {
        $reservation = (new Reservation())
            ->setDateExpiration(new \DateTimeImmutable('2026-01-01 10:00:00'));

        self::assertFalse($reservation->estExpiree(new \DateTimeImmutable('2026-01-01 09:59:59')));
        self::assertTrue($reservation->estExpiree(new \DateTimeImmutable('2026-01-01 10:00:00')));
    }

    public function testTempsRestantAfficheHeuresEtMinutes(): void
    {
        $reservation = (new Reservation())
            ->setDateExpiration(new \DateTimeImmutable('2026-01-01 12:30:00'));

        self::assertSame('2 h 30 min', $reservation->getTempsRestant(new \DateTimeImmutable('2026-01-01 10:00:00')));
        self::assertSame('45 min', $reservation->getTempsRestant(new \DateTimeImmutable('2026-01-01 11:45:00')));
        self::assertSame('Expirée', $reservation->getTempsRestant(new \DateTimeImmutable('2026-01-01 13:00:00')));
    }

    public function testHonorerAnnulerEtExpirer(): void
    {
        $reservation = new Reservation();
        $reservation->honorer();
        self::assertSame(Reservation::STATUT_HONOREE, $reservation->getStatut());
        self::assertFalse($reservation->estActive());

        $reservation = new Reservation();
        $reservation->annuler();
        self::assertSame(Reservation::STATUT_ANNULEE, $reservation->getStatut());

        $reservation = new Reservation();
        $reservation->expirer();
        self::assertSame(Reservation::STATUT_EXPIREE, $reservation->getStatut());
        self::assertSame('Expirée', $reservation->getStatutLabel());
    }
}
