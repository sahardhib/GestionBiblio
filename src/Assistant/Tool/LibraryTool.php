<?php

namespace App\Assistant\Tool;

use App\Assistant\LibraryCatalogService;
use Symfony\AI\Agent\Toolbox\Attribute\AsTool;

/**
 * Outils mis à disposition du LLM (function calling).
 */
#[AsTool(
    name: 'rechercher_livres',
    description: 'Recherche des livres dans le catalogue de la bibliothèque par titre, auteur, ISBN, catégorie ou éditeur. Retourne la liste des livres trouvés avec leurs informations et leur disponibilité.',
    method: 'rechercherLivres',
)]
#[AsTool(
    name: 'verifier_disponibilite',
    description: 'Vérifie la disponibilité des exemplaires d\'un livre à partir de son titre ou du nom de son auteur. Retourne le nombre d\'exemplaires disponibles, empruntés et réservés.',
    method: 'verifierDisponibilite',
)]
#[AsTool(
    name: 'reglement_bibliotheque',
    description: 'Retourne le règlement et les conditions d\'emprunt de la bibliothèque : durée, réservation, retards, limites.',
    method: 'reglementBibliotheque',
)]
final class LibraryTool
{
    public function __construct(
        private readonly LibraryCatalogService $catalog,
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function rechercherLivres(string $recherche): array
    {
        return $this->catalog->rechercher($recherche, 10);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function verifierDisponibilite(string $titre): array
    {
        return $this->catalog->disponibilite($titre, 10);
    }

    public function reglementBibliotheque(): string
    {
        return $this->catalog->regles();
    }
}
