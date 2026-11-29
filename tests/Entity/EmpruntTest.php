<?php

namespace App\Tests\Entity;

use App\Entity\Emprunt;
use PHPUnit\Framework\TestCase;

final class EmpruntTest extends TestCase
{
    public function testUnEmpruntEstEnCoursParDefaut(): void
    {
        $emprunt = new Emprunt();

        self::assertTrue($emprunt->estEnCours());
        self::assertFalse($emprunt->estRetourne());
        self::assertSame('En cours', $emprunt->getStatutLabel());
    }

    public function testRetardEtNombreDeJours(): void
    {
        $emprunt = (new Emprunt())
            ->setDateRetourPrevue(new \DateTimeImmutable('2026-01-10'));

        self::assertFalse($emprunt->estEnRetard(new \DateTimeImmutable('2026-01-10')));
        self::assertSame(0, $emprunt->getNombreJoursRetard(new \DateTimeImmutable('2026-01-10')));

        self::assertTrue($emprunt->estEnRetard(new \DateTimeImmutable('2026-01-13')));
        self::assertSame(3, $emprunt->getNombreJoursRetard(new \DateTimeImmutable('2026-01-13')));
    }

    public function testEnregistrerRetour(): void
    {
        $emprunt = (new Emprunt())
            ->setDateRetourPrevue(new \DateTimeImmutable('2026-01-10'));

        $emprunt->enregistrerRetour(new \DateTimeImmutable('2026-01-09 15:00:00'));

        self::assertTrue($emprunt->estRetourne());
        self::assertFalse($emprunt->estEnCours());
        self::assertFalse($emprunt->estEnRetard(new \DateTimeImmutable('2026-02-01')));
        self::assertSame('Retourné', $emprunt->getStatutLabel());
        self::assertSame('2026-01-09', $emprunt->getDateRetour()?->format('Y-m-d'));
    }
}
