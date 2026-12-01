<?php

namespace App\Assistant;

use App\Entity\Livre;
use App\Repository\EmpruntRepository;
use App\Repository\LivreRepository;
use App\Repository\ReservationRepository;

/**
 * Accès en lecture seule au catalogue et aux règles de la bibliothèque.
 * Partagé entre le moteur à règles et les outils exposés au LLM.
 */
final class LibraryCatalogService
{
    public function __construct(
        private readonly LivreRepository $livreRepository,
        private readonly EmpruntRepository $empruntRepository,
        private readonly ReservationRepository $reservationRepository,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rechercher(string $terme, int $limite = 10): array
    {
        $terme = trim($terme);

        if ('' === $terme) {
            return [];
        }

        return $this->serialiser($this->livreRepository->rechercher($terme, $limite));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function disponibilite(string $terme, int $limite = 10): array
    {
        return $this->rechercher($terme, $limite);
    }

    /**
     * @param list<Livre> $livres
     *
     * @return list<array<string, mixed>>
     */
    private function serialiser(array $livres): array
    {
        if ([] === $livres) {
            return [];
        }

        $compteurs = $this->empruntRepository->countEnCoursParLivre();
        $resultats = [];
        $vus = [];

        foreach ($livres as $livre) {
            $id = $livre->getId();

            if (null !== $id && isset($vus[$id])) {
                continue;
            }

            if (null !== $id) {
                $vus[$id] = true;
            }

            $enCours = $compteurs[$id] ?? 0;
            $reserves = $this->reservationRepository->countActivesPourLivre($livre);
            $exemplaires = max(0, (int) $livre->getNbExemplaires());
            $disponibles = max(0, $exemplaires - $enCours - $reserves);

            $auteurs = [];
            foreach ($livre->getAuteurs() as $auteur) {
                $nomComplet = trim(sprintf('%s %s', (string) $auteur->getPrenom(), (string) $auteur->getNom()));

                if ('' !== $nomComplet) {
                    $auteurs[] = $nomComplet;
                }
            }

            $resultats[] = [
                'id' => $id,
                'titre' => $livre->getTitre(),
                'auteurs' => $auteurs,
                'categorie' => $livre->getCategorie()?->getDesignation(),
                'editeur' => $livre->getEditeur()?->getNom(),
                'exemplaires' => $exemplaires,
                'enCours' => $enCours,
                'reserves' => $reserves,
                'disponibles' => $disponibles,
                'disponible' => $disponibles > 0,
            ];
        }

        return $resultats;
    }

    public function nombreLivres(): int
    {
        return $this->livreRepository->count([]);
    }

    public function nombreExemplaires(): int
    {
        $total = $this->livreRepository->createQueryBuilder('l')
            ->select('COALESCE(SUM(l.nbExemplaires), 0)')
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $total;
    }

    public function infosPratiques(): string
    {
        return <<<'TXT'
            La bibliothèque est ouverte du lundi au vendredi de 8h30 à 18h00, et le samedi de 9h00 à 13h00.
            Elle est fermée le dimanche et les jours fériés.
            Pour l'adresse, le téléphone ou toute autre information, adressez-vous à l'accueil de la bibliothèque.
            TXT;
    }

    public function regles(): string
    {
        return <<<'TXT'
            Règlement et conditions d'emprunt de la bibliothèque :

            • Réservation : depuis la fiche d'un livre, un étudiant peut le réserver s'il reste au moins un exemplaire libre. Une réservation est valable 24 heures ; passé ce délai, elle expire automatiquement.
            • Enregistrement de l'emprunt : l'emprunt est enregistré par un agent à partir d'une réservation active. La réservation est alors honorée.
            • Durée : la durée d'emprunt est fixée par l'agent (14 jours par défaut), entre 1 et 90 jours.
            • Limites : un étudiant ne peut pas avoir deux emprunts en cours du même livre.
            • Disponibilité : un exemplaire est disponible si le nombre d'exemplaires moins les emprunts en cours et les réservations actives est supérieur à zéro.
            • Retour : un emprunt est signalé « en retard » dès que la date de retour prévue est dépassée.
            • Annulation : une réservation peut être annulée tant qu'elle est active.
            TXT;
    }

    /**
     * @return list<string>
     */
    public function suggestions(): array
    {
        return [
            'Quels livres sont disponibles ?',
            'Le livre « Le Petit Prince » est-il disponible ?',
            "Quelles sont les conditions d'emprunt ?",
            'Combien de temps dure une réservation ?',
            'Comment réserver un livre ?',
            "Quels sont les horaires d'ouverture ?",
            'Combien de livres compte la bibliothèque ?',
            'Qui a écrit Les Misérables ?',
        ];
    }
}
