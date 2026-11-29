<?php

namespace App\Entity;

use App\Repository\ReservationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: ReservationRepository::class)]
#[ORM\Table(name: 'reservation')]
class Reservation
{
    public const STATUT_ACTIVE = 'ACTIVE';
    public const STATUT_HONOREE = 'HONOREE';
    public const STATUT_ANNULEE = 'ANNULEE';
    public const STATUT_EXPIREE = 'EXPIREE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Livre $livre = null;

    #[ORM\ManyToOne(inversedBy: 'reservations')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $etudiant = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateReservation = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateExpiration = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::STATUT_ACTIVE;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLivre(): ?Livre
    {
        return $this->livre;
    }

    public function setLivre(Livre $livre): static
    {
        $this->livre = $livre;

        return $this;
    }

    public function getEtudiant(): ?User
    {
        return $this->etudiant;
    }

    public function setEtudiant(User $etudiant): static
    {
        $this->etudiant = $etudiant;

        return $this;
    }

    public function getDateReservation(): ?\DateTimeImmutable
    {
        return $this->dateReservation;
    }

    public function setDateReservation(\DateTimeImmutable $dateReservation): static
    {
        $this->dateReservation = $dateReservation;

        return $this;
    }

    public function getDateExpiration(): ?\DateTimeImmutable
    {
        return $this->dateExpiration;
    }

    public function setDateExpiration(\DateTimeImmutable $dateExpiration): static
    {
        $this->dateExpiration = $dateExpiration;

        return $this;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function setStatut(string $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function estActive(): bool
    {
        return self::STATUT_ACTIVE === $this->statut;
    }

    public function estExpiree(?\DateTimeImmutable $maintenant = null): bool
    {
        if (!$this->estActive() || null === $this->dateExpiration) {
            return false;
        }

        return $this->dateExpiration <= ($maintenant ?? new \DateTimeImmutable());
    }

    public function getTempsRestant(?\DateTimeImmutable $maintenant = null): string
    {
        if (!$this->estActive() || null === $this->dateExpiration) {
            return '—';
        }

        $reference = $maintenant ?? new \DateTimeImmutable();

        if ($this->dateExpiration <= $reference) {
            return 'Expirée';
        }

        $secondes = $this->dateExpiration->getTimestamp() - $reference->getTimestamp();

        if ($secondes >= 3600) {
            return sprintf('%d h %02d min', intdiv($secondes, 3600), intdiv($secondes % 3600, 60));
        }

        return sprintf('%d min', max(0, intdiv($secondes, 60)));
    }

    public function honorer(): static
    {
        $this->statut = self::STATUT_HONOREE;

        return $this;
    }

    public function annuler(): static
    {
        $this->statut = self::STATUT_ANNULEE;

        return $this;
    }

    public function expirer(): static
    {
        $this->statut = self::STATUT_EXPIREE;

        return $this;
    }

    public function getStatutLabel(): string
    {
        return match ($this->statut) {
            self::STATUT_ACTIVE => 'Active',
            self::STATUT_HONOREE => 'Honorée',
            self::STATUT_ANNULEE => 'Annulée',
            self::STATUT_EXPIREE => 'Expirée',
            default => $this->statut,
        };
    }
}
