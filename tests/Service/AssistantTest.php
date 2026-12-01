<?php

namespace App\Tests\Service;

use App\Assistant\LibraryChatService;
use App\Assistant\RuleBasedAssistant;
use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class AssistantTest extends KernelTestCase
{
    private static bool $schemaInitialise = false;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->initialiserSchema();
        $this->nettoyerBase();
    }

    public function testRechercheCatalogueParTitre(): void
    {
        $this->creerLivre('Le Petit Prince', 2);

        $reponse = $this->assistant()->answer('Je cherche le livre Le Petit Prince');

        self::assertNotEmpty($reponse->books);
        self::assertSame('Le Petit Prince', $reponse->books[0]['titre']);
        self::assertStringContainsString('petit prince', mb_strtolower($reponse->message));
    }

    public function testDisponibiliteLivre(): void
    {
        $this->creerLivre('Le Petit Prince', 2);

        $reponse = $this->assistant()->answer('Le Petit Prince est-il disponible ?');

        self::assertNotEmpty($reponse->books);
        self::assertTrue($reponse->books[0]['disponible']);
        self::assertSame(2, $reponse->books[0]['disponibles']);
        self::assertStringContainsString('disponible', $reponse->message);
    }

    public function testLivreIndisponibleQuandTousEmpruntes(): void
    {
        $livre = $this->creerLivre('Le Petit Prince', 1);
        $emprunteur = $this->creerUtilisateur();

        $emprunt = (new Emprunt())
            ->setLivre($livre)
            ->setEmprunteur($emprunteur)
            ->setDateEmprunt(new \DateTimeImmutable())
            ->setDateRetourPrevue((new \DateTimeImmutable())->modify('+14 days'));

        $this->em->persist($emprunt);
        $this->em->flush();

        $reponse = $this->assistant()->answer('Le Petit Prince est-il disponible ?');

        self::assertNotEmpty($reponse->books);
        self::assertFalse($reponse->books[0]['disponible']);
        self::assertSame(0, $reponse->books[0]['disponibles']);
        self::assertStringContainsString('aucun exemplaire', mb_strtolower($reponse->message));
    }

    public function testReglementEmprunt(): void
    {
        $reponse = $this->assistant()->answer("Quelles sont les conditions d'emprunt ?");

        self::assertStringContainsString('24 heures', $reponse->message);
        self::assertStringContainsString('14 jours', $reponse->message);
    }

    public function testInfosPratiques(): void
    {
        $reponse = $this->assistant()->answer("Quels sont les horaires d'ouverture ?");

        self::assertStringContainsString('lundi', $reponse->message);
        self::assertStringContainsString('samedi', $reponse->message);
    }

    public function testStatistiquesDuCatalogue(): void
    {
        $this->creerLivre('Le Petit Prince', 3);

        $reponse = $this->assistant()->answer('Combien de livres compte la bibliothèque ?');

        self::assertStringContainsString('1 livre', $reponse->message);
        self::assertStringContainsString('3 exemplaire', $reponse->message);
    }

    public function testQuiALEcritUnLivre(): void
    {
        $this->creerLivre('Le Petit Prince', 2);

        $reponse = $this->assistant()->answer('Qui a écrit Le Petit Prince ?');

        self::assertStringContainsString('Saint-Exupéry', $reponse->message);
        self::assertNotEmpty($reponse->books);
    }

    public function testChatServiceUtiliseLeRepliSansLlm(): void
    {
        $this->creerLivre('Le Petit Prince', 1);

        $reponse = static::getContainer()->get(LibraryChatService::class)->ask('Le Petit Prince est-il disponible ?');

        self::assertSame('regles', $reponse->source);
        self::assertNotEmpty($reponse->books);
    }

    public function testLesOutilsLlmExposentLeurSchema(): void
    {
        $factory = static::getContainer()->get('ai.tool_factory');
        $tools = iterator_to_array($factory->getTool(\App\Assistant\Tool\LibraryTool::class));

        $outils = [];
        foreach ($tools as $tool) {
            $outils[$tool->getName()] = $tool;
        }

        self::assertArrayHasKey('rechercher_livres', $outils);
        self::assertArrayHasKey('verifier_disponibilite', $outils);
        self::assertArrayHasKey('reglement_bibliotheque', $outils);

        foreach (['rechercher_livres', 'verifier_disponibilite'] as $nom) {
            $parametres = $outils[$nom]->getParameters();
            self::assertNotNull($parametres);
            self::assertArrayHasKey('properties', $parametres);
        }
    }

    private function assistant(): RuleBasedAssistant
    {
        return static::getContainer()->get(RuleBasedAssistant::class);
    }

    private function creerLivre(string $titre, int $exemplaires): Livre
    {
        $categorie = (new Categorie())
            ->setDesignation('Conte')
            ->setDescription('Contes et récits');

        $editeur = (new Editeur())
            ->setNom('Éditions du Test')
            ->setPays('France')
            ->setAdresse('1 rue de Test')
            ->setTelephone('0102030405');

        $auteur = (new Auteur())
            ->setPrenom('Antoine')
            ->setNom('de Saint-Exupéry')
            ->setBiographie('Auteur du Petit Prince');

        $livre = (new Livre())
            ->setTitre($titre)
            ->setNbPages(96)
            ->setDateEdition(new \DateTime('1943-04-06'))
            ->setNbExemplaires($exemplaires)
            ->setPrix(8.5)
            ->setIsbn('9782070612758')
            ->setCategorie($categorie)
            ->setEditeur($editeur)
            ->addAuteur($auteur);

        $this->em->persist($categorie);
        $this->em->persist($editeur);
        $this->em->persist($auteur);
        $this->em->persist($livre);
        $this->em->flush();

        return $livre;
    }

    private function creerUtilisateur(): User
    {
        $user = (new User())
            ->setEmail('lecteur@example.com')
            ->setPassword('password')
            ->setNom('Lecteur')
            ->setPrenom('Jeanne')
            ->setRoles(['ROLE_ETUDIANT']);

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function initialiserSchema(): void
    {
        if (self::$schemaInitialise) {
            return;
        }

        $schemaTool = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();

        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        self::$schemaInitialise = true;
    }

    private function nettoyerBase(): void
    {
        $connection = $this->em->getConnection();

        foreach (['emprunt', 'reservation', 'livre_auteur', 'livre', 'app_user', 'auteur', 'categorie', 'editeur'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        $this->em->clear();
    }
}
