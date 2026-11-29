<?php

namespace App\Entity;

use App\Repository\EmpruntRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EmpruntRepository::class)]
#[ORM\Table(name: 'emprunt')]
class Emprunt
{
    public const STATUT_EN_COURS = 'EN_COURS';
    public const STATUT_RETOURNE = 'RETOURNE';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'emprunts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Livre $livre = null;

    #[ORM\ManyToOne(inversedBy: 'emprunts')]
    #[ORM\JoinColumn(nullable: false)]
    private ?User $emprunteur = null;

    #[ORM\ManyToOne(inversedBy: 'empruntsEnregistres')]
    #[ORM\JoinColumn(nullable: true)]
    private ?User $agent = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateEmprunt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $dateRetourPrevue = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $dateRetour = null;

    #[ORM\Column(length: 20)]
    private string $statut = self::STATUT_EN_COURS;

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

    public function getEmprunteur(): ?User
    {
        return $this->emprunteur;
    }

    public function setEmprunteur(User $emprunteur): static
    {
        $this->emprunteur = $emprunteur;

        return $this;
    }

    public function getAgent(): ?User
    {
        return $this->agent;
    }

    public function setAgent(?User $agent): static
    {
        $this->agent = $agent;

        return $this;
    }

    public function getDateEmprunt(): ?\DateTimeImmutable
    {
        return $this->dateEmprunt;
    }

    public function setDateEmprunt(\DateTimeImmutable $dateEmprunt): static
    {
        $this->dateEmprunt = $dateEmprunt;

        return $this;
    }

    public function getDateRetourPrevue(): ?\DateTimeImmutable
    {
        return $this->dateRetourPrevue;
    }

    public function setDateRetourPrevue(\DateTimeImmutable $dateRetourPrevue): static
    {
        $this->dateRetourPrevue = $dateRetourPrevue;

        return $this;
    }

    public function getDateRetour(): ?\DateTimeImmutable
    {
        return $this->dateRetour;
    }

    public function setDateRetour(?\DateTimeImmutable $dateRetour): static
    {
        $this->dateRetour = $dateRetour;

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

    public function estEnCours(): bool
    {
        return self::STATUT_EN_COURS === $this->statut;
    }

    public function estRetourne(): bool
    {
        return self::STATUT_RETOURNE === $this->statut;
    }

    public function estEnRetard(?\DateTimeImmutable $maintenant = null): bool
    {
        if (!$this->estEnCours() || null === $this->dateRetourPrevue) {
            return false;
        }

        return $this->dateRetourPrevue < ($maintenant ?? new \DateTimeImmutable());
    }

    public function getNombreJoursRetard(?\DateTimeImmutable $maintenant = null): int
    {
        if (!$this->estEnRetard($maintenant)) {
            return 0;
        }

        $reference = $maintenant ?? new \DateTimeImmutable();

        return (int) $reference->diff($this->dateRetourPrevue)->format('%a');
    }

    public function enregistrerRetour(?\DateTimeImmutable $dateRetour = null): static
    {
        $this->dateRetour = $dateRetour ?? new \DateTimeImmutable();
        $this->statut = self::STATUT_RETOURNE;

        return $this;
    }

    public function getStatutLabel(): string
    {
        return self::STATUT_EN_COURS === $this->statut ? 'En cours' : 'Retourné';
    }
}
