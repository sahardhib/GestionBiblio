<?php

namespace App\Tests\Controller;

use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Livre;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class AssistantControllerTest extends WebTestCase
{
    private static bool $schemaInitialise = false;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->initialiserSchema();
        $this->nettoyerBase();
    }

    public function testLaPageAssistantEstAccessibleAuxUtilisateursConnectes(): void
    {
        $this->client->loginUser($this->creerUtilisateur());

        $this->client->request('GET', '/assistant');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h5, .card-header', 'Assistant de la bibliothèque');
    }

    public function testLePointDentreeRepondEnJsonAvecLeMoteurDeRegles(): void
    {
        $this->creerLivre('Le Petit Prince', 2);
        $this->client->loginUser($this->creerUtilisateur());

        $crawler = $this->client->request('GET', '/assistant');
        $token = $crawler->filter('#assistant-form input[name="_token"]')->attr('value');

        $this->client->request(
            'POST',
            '/assistant/message',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token],
            json_encode([
                'message' => 'Le Petit Prince est-il disponible ?',
                'history' => [],
            ], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();

        $data = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        self::assertSame('regles', $data['source']);
        self::assertNotEmpty($data['books']);
        self::assertSame('Le Petit Prince', $data['books'][0]['titre']);
        self::assertTrue($data['books'][0]['disponible']);
    }

    public function testLePointDentreeRefuseUnJetonCsrfInvalide(): void
    {
        $this->client->loginUser($this->creerUtilisateur());

        $this->client->request(
            'POST',
            '/assistant/message',
            [],
            [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'invalide'],
            json_encode(['message' => 'Bonjour'], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(403);
    }

    private function creerLivre(string $titre, int $exemplaires): Livre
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
            ->setTitre($titre)
            ->setNbPages(96)
            ->setDateEdition(new \DateTime('1943-04-06'))
            ->setNbExemplaires($exemplaires)
            ->setPrix(8.5)
            ->setIsbn('9782070612758')
            ->setCategorie($categorie)
            ->setEditeur($editeur);

        $em = $this->em();
        $em->persist($categorie);
        $em->persist($editeur);
        $em->persist($livre);
        $em->flush();

        return $livre;
    }

    private function creerUtilisateur(): User
    {
        $user = (new User())
            ->setEmail('lecteur@test.fr')
            ->setRoles(['ROLE_ETUDIANT'])
            ->setPassword('motdepasse')
            ->setNom('Lecteur')
            ->setPrenom('Jeanne');

        $em = $this->em();
        $em->persist($user);
        $em->flush();

        return $user;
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
