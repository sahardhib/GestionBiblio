<?php

namespace App\Assistant;

/**
 * Moteur conversationnel déterministe (hors-ligne).
 * Il sert de socle fiable et de repli lorsque le LLM n'est pas disponible.
 */
final class RuleBasedAssistant
{
    public function __construct(
        private readonly LibraryCatalogService $catalog,
    ) {
    }

    /**
     * @return list<string>
     */
    public function suggestions(): array
    {
        return $this->catalog->suggestions();
    }

    public function answer(string $question): AssistantReply
    {
        $normalise = $this->normaliser($question);

        if ('' === $normalise) {
            return $this->accueil();
        }

        if ($this->contientUn($normalise, ['bonjour', 'salut', 'bonsoir', 'hello', 'coucou', 'hey'])) {
            return new AssistantReply(
                "Bonjour ! Je suis l'assistant de la bibliothèque. Je peux vous aider à trouver un livre, vérifier sa disponibilité ou vous expliquer les conditions d'emprunt. Que souhaitez-vous savoir ?",
                $this->catalog->suggestions(),
            );
        }

        if ($this->contientUn($normalise, ['horaire', 'horaires', 'ouverture', 'fermeture', 'adresse', 'telephone', 'contact', 'localisation', 'ou se trouve'])) {
            return $this->repondreInfosPratiques();
        }

        if ($this->contientUn($normalise, ['disponib', 'en stock', 'exemplaire', 'il reste', 'reste t il', 'puis je emprunter', 'peut on emprunter', 'est ce disponible'])) {
            return $this->repondreDisponibilite($question);
        }

        if ($this->contientUn($normalise, ['reservation', 'reserver', 'expire', 'expiration', 'annuler'])) {
            return new AssistantReply($this->catalog->regles(), $this->catalog->suggestions());
        }

        if ($this->contientUn($normalise, ['regle', 'reglement', 'condition', 'duree', 'combien de temps', 'combien de jours', 'retard', 'sanction', 'penalite', 'maximum', 'limite'])) {
            return new AssistantReply($this->catalog->regles(), $this->catalog->suggestions());
        }

        if ($this->contientUn($normalise, ['combien de livres', 'combien de livre', 'nombre de livres', 'nombre de livre', 'combien de titres', 'combien d ouvrages', 'combien d ouvrage', 'taille du catalogue'])) {
            return $this->repondreStatistiques();
        }

        if ($this->contientUn($normalise, ['qui a ecrit', 'qui a redige', 'auteur de', 'auteur du', 'auteur des', 'auteur d ', 'ecrit par', 'ecrite par', 'redige par', 'de quel auteur', 'quel auteur', 'quels auteurs', 'quelle auteure'])) {
            return $this->repondreAuteur($question);
        }

        if ($this->contientUn($normalise, ['catalogue', 'cherche', 'recherche', 'livre', 'ouvrage', 'auteur', 'titre', 'isbn', 'categorie', 'editeur', 'trouve', 'montre'])) {
            return $this->repondreCatalogue($question);
        }

        if ($this->contientUn($normalise, ['aide', 'help', 'que peux tu', 'comment ca marche', 'comment fonctionne'])) {
            return $this->accueil();
        }

        // Dernier recours : on tente une recherche avec les mots restants.
        $terme = $this->extraireTerme($question);

        if ('' !== $terme) {
            $livres = $this->catalog->rechercher($terme, 10);

            if ([] !== $livres) {
                return $this->construireReponseCatalogue($terme, $livres);
            }
        }

        return $this->accueil("Je n'ai pas bien compris votre demande. Voici ce que je sais faire :");
    }

    private function accueil(string $intro = 'Bonjour ! Je suis l\'assistant de la bibliothèque. Posez-moi une question sur le catalogue, la disponibilité d\'un livre ou les conditions d\'emprunt.'): AssistantReply
    {
        return new AssistantReply($intro, $this->catalog->suggestions());
    }

    private function repondreCatalogue(string $question): AssistantReply
    {
        $terme = $this->extraireTerme($question);

        if ('' === $terme) {
            return new AssistantReply(
                'Précisez un titre, un auteur, une catégorie ou un ISBN et je chercherai dans le catalogue.',
                $this->catalog->suggestions(),
            );
        }

        $livres = $this->catalog->rechercher($terme, 10);

        if ([] === $livres) {
            return new AssistantReply(
                sprintf('Je n\'ai trouvé aucun livre correspondant à « %s » dans le catalogue. Essayez avec un autre titre, auteur ou mot-clé.', $terme),
                $this->catalog->suggestions(),
            );
        }

        return $this->construireReponseCatalogue($terme, $livres);
    }

    /**
     * @param list<array<string, mixed>> $livres
     */
    private function construireReponseCatalogue(string $terme, array $livres): AssistantReply
    {
        $message = sprintf(
            '%d résultat(s) pour « %s » :',
            \count($livres),
            $terme,
        );

        return new AssistantReply($message, $this->catalog->suggestions(), $livres);
    }

    private function repondreInfosPratiques(): AssistantReply
    {
        return new AssistantReply($this->catalog->infosPratiques(), $this->catalog->suggestions());
    }

    private function repondreStatistiques(): AssistantReply
    {
        return new AssistantReply(
            sprintf(
                'Le catalogue compte %d livre(s) pour un total de %d exemplaire(s).',
                $this->catalog->nombreLivres(),
                $this->catalog->nombreExemplaires(),
            ),
            $this->catalog->suggestions(),
        );
    }

    private function repondreAuteur(string $question): AssistantReply
    {
        $terme = $this->extraireTerme($question);

        if ('' === $terme) {
            return new AssistantReply(
                'Indiquez le titre du livre (ou le nom de l\'auteur) et je vous dirai qui l\'a écrit.',
                $this->catalog->suggestions(),
            );
        }

        $livres = $this->catalog->rechercher($terme, 5);

        if ([] === $livres) {
            return new AssistantReply(
                sprintf('Je ne trouve aucun livre correspondant à « %s » dans le catalogue.', $terme),
                $this->catalog->suggestions(),
            );
        }

        $lignes = [];
        foreach ($livres as $livre) {
            $auteurs = $livre['auteurs'];
            $lignes[] = [] === $auteurs
                ? sprintf('« %s » : auteur non renseigné.', $livre['titre'])
                : sprintf('« %s » a été écrit par %s.', $livre['titre'], implode(', ', $auteurs));
        }

        return new AssistantReply(implode("\n", $lignes), $this->catalog->suggestions(), $livres);
    }

    private function repondreDisponibilite(string $question): AssistantReply
    {
        $terme = $this->extraireTerme($question);

        if ('' === $terme) {
            return new AssistantReply(
                'Indiquez le titre (ou l\'auteur) du livre dont vous voulez connaître la disponibilité.',
                $this->catalog->suggestions(),
            );
        }

        $livres = $this->catalog->disponibilite($terme, 10);

        if ([] === $livres) {
            return new AssistantReply(
                sprintf('Je ne trouve aucun livre correspondant à « %s » dans le catalogue.', $terme),
                $this->catalog->suggestions(),
            );
        }

        $disponibles = array_values(array_filter($livres, static fn (array $livre): bool => true === $livre['disponible']));

        if ([] !== $disponibles) {
            $total = (int) array_sum(array_column($disponibles, 'disponibles'));
            $message = sprintf(
                'Oui, %d exemplaire(s) %s disponible(s) pour « %s » :',
                $total,
                $total > 1 ? 'sont' : 'est',
                $terme,
            );
        } else {
            $message = sprintf(
                'Pour le moment, aucun exemplaire de « %s » n\'est disponible : tous les exemplaires sont empruntés ou réservés. Vous pouvez consulter les autres résultats ci-dessous.',
                $terme,
            );
        }

        return new AssistantReply($message, $this->catalog->suggestions(), $livres);
    }

    /**
     * @param list<string> $aiguilles
     */
    private function contientUn(string $texte, array $aiguilles): bool
    {
        foreach ($aiguilles as $aiguille) {
            if (str_contains($texte, $aiguille)) {
                return true;
            }
        }

        return false;
    }

    private function normaliser(string $texte): string
    {
        $texte = mb_strtolower($texte, 'UTF-8');
        $texte = strtr($texte, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ã' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'õ' => 'o',
            'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u',
            'ç' => 'c', 'ñ' => 'n',
            'œ' => 'oe', 'æ' => 'ae',
            '’' => ' ', "'" => ' ', '–' => '-', '—' => '-',
        ]);

        return trim(preg_replace('/\s+/', ' ', $texte) ?? $texte);
    }

    private function extraireTerme(string $question): string
    {
        // On remplace toute ponctuation (apostrophes, traits d'union…) par des espaces
        // afin de traiter « est-il » ou « d'emprunter » comme des mots séparés.
        $nettoye = preg_replace('/[^\p{L}\p{N}\s]+/u', ' ', $question) ?? $question;
        $mots = preg_split('/\s+/u', mb_strtolower($nettoye, 'UTF-8')) ?: [];

        $motsVides = [
            'bonjour', 'salut', 'bonsoir', 'hello', 'coucou', 'hey', 'svp', 'merci', 'stp',
            'le', 'la', 'les', 'un', 'une', 'des', 'du', 'de', 'd', 'l', 'au', 'aux', 'en', 'et', 'ou',
            'ce', 'cet', 'cette', 'ces', 'mon', 'ma', 'mes', 'ton', 'ta', 'tes', 'son', 'sa', 'ses',
            'votre', 'vos', 'notre', 'nos', 'leur', 'leurs',
            'je', 'j', 'tu', 'nous', 'vous', 'il', 'elle', 'ils', 'elles', 'on', 'me', 'moi', 'te', 'toi', 'se', 'lui', 'y',
            'est', 'sont', 'etait', 'etaient', 'etre', 'ai', 'as', 'a', 'avons', 'avez', 'ont', 'avoir',
            'peux', 'peut', 'puis', 'pouvoir', 'veux', 'veut', 'vouloir', 'voudrais', 'souhaite',
            'cherche', 'chercher', 'recherche', 'rechercher', 'trouve', 'trouver', 'montre', 'montrer', 'voir',
            'ecrit', 'ecrite', 'ecrits', 'ecrites', 'redige', 'redigee', 'rediges', 'redigees',
            'livre', 'livres', 'ouvrage', 'ouvrages', 'document', 'documents',
            'disponible', 'disponibles', 'disponibilite', 'dispo', 'stock', 'reste', 'restent', 'exemplaire', 'exemplaires',
            'emprunter', 'emprunt', 'emprunts', 'reserver', 'reservation', 'reservations',
            'auteur', 'auteurs', 'titre', 'titres', 'isbn', 'categorie', 'categories', 'editeur', 'editeurs', 'catalogue',
            'quel', 'quelle', 'quels', 'quelles', 'combien', 'comment', 'pourquoi', 'quand', 'qui', 'que', 'quoi',
            'dans', 'pour', 'avec', 'sur', 'sous', 'chez', 'par', 'sans', 'vers',
            'regle', 'reglement', 'condition', 'conditions', 'duree', 'retard', 'sanction', 'penalite', 'maximum', 'limite',
            's', 't', 'ca', 'cela', 'info', 'infos', 'information', 'informations', 'savoir', 'connaitre',
        ];

        $termes = [];

        foreach ($mots as $mot) {
            $mot = trim($mot, "-'");

            if ('' === $mot) {
                continue;
            }

            $comparaison = $this->normaliser($mot);

            if ('' === $comparaison || \in_array($comparaison, $motsVides, true)) {
                continue;
            }

            $termes[] = $mot;
        }

        return trim(implode(' ', $termes), " -'");
    }
}
