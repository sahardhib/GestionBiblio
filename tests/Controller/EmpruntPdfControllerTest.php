<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class EmpruntPdfControllerTest extends WebTestCase
{
    private static bool $schemaInitialise = false;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->initialiserSchema();
        $this->nettoyerBase();
    }

    public function testUnAgentPeutTelechargerLePdfDeNimporteQuelEmprunt(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT'], 'Jeanne', 'Lecteur');
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT'], 'Marc', 'Agent');
        $emprunt = $this->creerEmprunt($etudiant, $agent);

        $this->client->loginUser($agent);
        $this->client->request('GET', '/emprunt/'.$emprunt->getId().'/pdf');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString(
            'attachment; filename=emprunt-'.$emprunt->getId().'-',
            (string) $this->client->getResponse()->headers->get('Content-Disposition'),
        );
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());
    }

    public function testUnEtudiantPeutTelechargerLePdfDeSonPropreEmprunt(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT'], 'Jeanne', 'Lecteur');
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT'], 'Marc', 'Agent');
        $emprunt = $this->creerEmprunt($etudiant, $agent);

        $this->client->loginUser($etudiant);
        $this->client->request('GET', '/emprunt/'.$emprunt->getId().'/pdf');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());
    }

    public function testUnAutreEtudiantNePeutPasTelechargerLePdf(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT'], 'Jeanne', 'Lecteur');
        $autreEtudiant = $this->creerUtilisateur('autre@test.fr', ['ROLE_ETUDIANT'], 'Paul', 'Autre');
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT'], 'Marc', 'Agent');
        $emprunt = $this->creerEmprunt($etudiant, $agent);

        $this->client->loginUser($autreEtudiant);
        $this->client->request('GET', '/emprunt/'.$emprunt->getId().'/pdf');

        self::assertResponseStatusCodeSame(403);
    }

    public function testLaPageMesEmpruntsProposeLeTelechargementDuPdf(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT'], 'Jeanne', 'Lecteur');
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT'], 'Marc', 'Agent');
        $emprunt = $this->creerEmprunt($etudiant, $agent);

        $this->client->loginUser($etudiant);
        $this->client->request('GET', '/mes-emprunts');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/emprunt/'.$emprunt->getId().'/pdf"]');
    }

    private function creerUtilisateur(string $email, array $roles, string $prenom, string $nom): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setRoles($roles)
            ->setPassword('motdepasse')
            ->setNom($nom)
            ->setPrenom($prenom);

        $em = $this->em();
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function creerEmprunt(User $etudiant, User $agent): Emprunt
    {
        $categorie = (new Categorie())
            ->setDesignation('Conte')
            ->setDescription('Contes et récits');

        $editeur = (new Editeur())
            ->setNom('Éditions Test')
            ->setPays('France')
            ->setAdresse('1 rue de Test')
            ->setTelephone('0102030405');

        $livre = (new Livre())
            ->setTitre('Le Petit Prince')
            ->setNbPages(96)
            ->setDateEdition(new \DateTime('1943-04-06'))
            ->setNbExemplaires(2)
            ->setPrix(8.5)
            ->setIsbn('9782070612758')
            ->setCategorie($categorie)
            ->setEditeur($editeur);

        $maintenant = new \DateTimeImmutable();
        $emprunt = (new Emprunt())
            ->setLivre($livre)
            ->setEmprunteur($etudiant)
            ->setAgent($agent)
            ->setDateEmprunt($maintenant)
            ->setDateRetourPrevue($maintenant->modify('+14 days'));

        $em = $this->em();
        $em->persist($categorie);
        $em->persist($editeur);
        $em->persist($livre);
        $em->persist($emprunt);
        $em->flush();

        return $emprunt;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function initialiserSchema(): void
    {
        if (self::$schemaInitialise) {
            return;
        }

        $em = $this->em();
        $schemaTool = new SchemaTool($em);
        $metadata = $em->getMetadataFactory()->getAllMetadata();

        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        self::$schemaInitialise = true;
    }

    private function nettoyerBase(): void
    {
        $connection = $this->em()->getConnection();

        foreach (['emprunt', 'reservation', 'livre_auteur', 'livre', 'app_user', 'auteur', 'categorie', 'editeur'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        $this->em()->clear();
    }
}
