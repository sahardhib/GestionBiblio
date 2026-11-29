<?php

namespace App\Tests\Controller;

use App\Entity\Auteur;
use App\Entity\Categorie;
use App\Entity\Editeur;
use App\Entity\Emprunt;
use App\Entity\Livre;
use App\Entity\Reservation;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class WorkflowTest extends WebTestCase
{
    private static bool $schemaInitialise = false;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->initialiserSchema();
        $this->nettoyerBase();
    }

    private function initialiserSchema(): void
    {
        if (self::$schemaInitialise) {
            return;
        }

        $entityManager = $this->em();
        $schemaTool = new SchemaTool($entityManager);
        $metadata = $entityManager->getMetadataFactory()->getAllMetadata();

        $schemaTool->dropSchema($metadata);
        $schemaTool->createSchema($metadata);

        self::$schemaInitialise = true;
    }

    private function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    private function nettoyerBase(): void
    {
        $connection = $this->em()->getConnection();

        foreach (['emprunt', 'reservation', 'livre_auteur', 'livre', 'app_user', 'auteur', 'categorie', 'editeur'] as $table) {
            $connection->executeStatement('DELETE FROM '.$table);
        }

        $this->em()->clear();
    }

    private function creerLivre(int $nbExemplaires = 1): Livre
    {
        $categorie = (new Categorie())
            ->setDesignation('Roman')
            ->setDescription('Catégorie de test');
        $editeur = (new Editeur())
            ->setNom('Éditions Test')
            ->setPays('France')
            ->setAdresse('1 rue de Test')
            ->setTelephone('0102030405');
        $livre = (new Livre())
            ->setTitre('Le Livre Test')
            ->setNbPages(120)
            ->setDateEdition(new \DateTime('2020-01-01'))
            ->setNbExemplaires($nbExemplaires)
            ->setPrix(12.5)
            ->setIsbn('978-0000000000')
            ->setCategorie($categorie)
            ->setEditeur($editeur);

        $em = $this->em();
        $em->persist($categorie);
        $em->persist($editeur);
        $em->persist($livre);
        $em->flush();

        return $livre;
    }

    private function creerUtilisateur(string $email, array $roles): User
    {
        $user = (new User())
            ->setEmail($email)
            ->setRoles($roles)
            ->setPassword('motdepasse')
            ->setNom('Dupont')
            ->setPrenom('Jean');

        $em = $this->em();
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function creerReservation(Livre $livre, User $etudiant, string $expiration = '+24 hours'): Reservation
    {
        $reservation = (new Reservation())
            ->setLivre($livre)
            ->setEtudiant($etudiant)
            ->setDateReservation(new \DateTimeImmutable())
            ->setDateExpiration(new \DateTimeImmutable($expiration));

        $em = $this->em();
        $em->persist($reservation);
        $em->flush();

        return $reservation;
    }

    public function testEtudiantPeutReserverUnLivre(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);
        $livre = $this->creerLivre();

        $this->client->loginUser($etudiant);
        $crawler = $this->client->request('GET', '/livre/'.$livre->getId());
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[action="/livre/'.$livre->getId().'/reserver"]')->form();
        $this->client->submit($form);

        self::assertResponseRedirects('/reservations');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Le Livre Test');

        $reservation = $this->em()->getRepository(Reservation::class)->findOneBy(['livre' => $livre]);
        self::assertInstanceOf(Reservation::class, $reservation);
        self::assertTrue($reservation->estActive());
        self::assertSame($etudiant->getId(), $reservation->getEtudiant()?->getId());
        self::assertGreaterThan(new \DateTimeImmutable('+23 hours'), $reservation->getDateExpiration());
    }

    public function testAgentPeutEnregistrerUnEmpruntDepuisUneReservation(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT']);
        $livre = $this->creerLivre();
        $reservation = $this->creerReservation($livre, $etudiant);

        $this->client->loginUser($agent);
        $crawler = $this->client->request('GET', '/emprunt/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="emprunt"]')->form();
        $form['emprunt[reservation]']->setValue((string) $reservation->getId());
        $form['emprunt[dureeJours]']->setValue('14');
        $this->client->submit($form);

        self::assertResponseRedirects('/emprunt');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Le Livre Test');

        $emprunt = $this->em()->getRepository(Emprunt::class)->findOneBy(['livre' => $livre]);
        self::assertInstanceOf(Emprunt::class, $emprunt);
        self::assertTrue($emprunt->estEnCours());
        self::assertSame($agent->getId(), $emprunt->getAgent()?->getId());
        self::assertSame($etudiant->getId(), $emprunt->getEmprunteur()?->getId());

        $reservationRelue = $this->em()->getRepository(Reservation::class)->find($reservation->getId());
        self::assertSame(Reservation::STATUT_HONOREE, $reservationRelue?->getStatut());
    }

    public function testEmpruntRefuseSansReservation(): void
    {
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT']);
        $this->creerLivre();

        $this->client->loginUser($agent);
        $crawler = $this->client->request('GET', '/emprunt/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="emprunt"]')->form();
        $form['emprunt[reservation]']->setValue('');
        $form['emprunt[dureeJours]']->setValue('14');
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Veuillez choisir une réservation');
        self::assertCount(0, $this->em()->getRepository(Emprunt::class)->findAll());
    }

    public function testAgentPeutEnregistrerLeRetour(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT']);
        $livre = $this->creerLivre();

        $emprunt = (new Emprunt())
            ->setLivre($livre)
            ->setEmprunteur($etudiant)
            ->setAgent($agent)
            ->setDateEmprunt(new \DateTimeImmutable('-2 days'))
            ->setDateRetourPrevue(new \DateTimeImmutable('+12 days'));

        $em = $this->em();
        $em->persist($emprunt);
        $em->flush();

        $this->client->loginUser($agent);
        $crawler = $this->client->request('GET', '/emprunt/en-cours');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[action="/emprunt/'.$emprunt->getId().'/retour"]')->form();
        $this->client->submit($form);

        self::assertResponseRedirects('/emprunt/en-cours');
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Tous les livres ont été retournés');

        $empruntRelu = $this->em()->getRepository(Emprunt::class)->find($emprunt->getId());
        self::assertTrue($empruntRelu?->estRetourne());
    }

    public function testLesReservationsExpireesSontMarqueesALAffichage(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);
        $livre = $this->creerLivre();
        $reservation = $this->creerReservation($livre, $etudiant, '-1 hour');

        $this->client->loginUser($etudiant);
        $this->client->request('GET', '/reservations');
        self::assertResponseIsSuccessful();

        $reservationRelue = $this->em()->getRepository(Reservation::class)->find($reservation->getId());
        self::assertSame(Reservation::STATUT_EXPIREE, $reservationRelue?->getStatut());
    }

    public function testRechercheDeLivresParCategorieAuteurEtEditeur(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);

        $editeur = (new Editeur())
            ->setNom('Éditions Test')
            ->setPays('France')
            ->setAdresse('1 rue de Test')
            ->setTelephone('0102030405');
        $roman = (new Categorie())->setDesignation('Roman')->setDescription('Romans');
        $science = (new Categorie())->setDesignation('Science')->setDescription('Sciences');
        $victorHugo = (new Auteur())->setPrenom('Victor')->setNom('Hugo')->setBiographie('Écrivain');
        $isaacAsimov = (new Auteur())->setPrenom('Isaac')->setNom('Asimov')->setBiographie('Écrivain');

        $livreRoman = (new Livre())
            ->setTitre('Les Misérables')
            ->setNbPages(500)
            ->setDateEdition(new \DateTime('1862-01-01'))
            ->setNbExemplaires(2)
            ->setPrix(15.0)
            ->setIsbn('978-1111111111')
            ->setCategorie($roman)
            ->setEditeur($editeur)
            ->addAuteur($victorHugo);

        $livreScience = (new Livre())
            ->setTitre('Fondation')
            ->setNbPages(300)
            ->setDateEdition(new \DateTime('1951-01-01'))
            ->setNbExemplaires(1)
            ->setPrix(10.0)
            ->setIsbn('978-2222222222')
            ->setCategorie($science)
            ->setEditeur($editeur)
            ->addAuteur($isaacAsimov);

        $em = $this->em();
        $em->persist($editeur);
        $em->persist($roman);
        $em->persist($science);
        $em->persist($victorHugo);
        $em->persist($isaacAsimov);
        $em->persist($livreRoman);
        $em->persist($livreScience);
        $em->flush();

        $this->client->loginUser($etudiant);

        $this->client->request('GET', '/livre?categorie='.$roman->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Les Misérables');
        self::assertSelectorTextNotContains('body', 'Fondation');

        $this->client->request('GET', '/livre?auteur='.$isaacAsimov->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Fondation');
        self::assertSelectorTextNotContains('body', 'Les Misérables');

        $this->client->request('GET', '/livre?editeur='.$editeur->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Les Misérables');
        self::assertSelectorTextContains('body', 'Fondation');

        $this->client->request('GET', '/livre?titre=Hugo');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Aucun livre trouvé');
    }

    public function testUnEtudiantNePeutPasAccederAuxEmprunts(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);

        $this->client->loginUser($etudiant);
        $this->client->request('GET', '/emprunt');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAgentPeutCreerUnNouvelAgent(): void
    {
        $agent = $this->creerUtilisateur('agent@test.fr', ['ROLE_AGENT']);

        $this->client->loginUser($agent);
        $crawler = $this->client->request('GET', '/utilisateur/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="user"]')->form();
        $form['user[prenom]']->setValue('Alice');
        $form['user[nom]']->setValue('Martin');
        $form['user[email]']->setValue('nouvel.agent@test.fr');
        $form['user[role]']->setValue('ROLE_AGENT');
        $form['user[plainPassword]']->setValue('motdepasse');
        $this->client->submit($form);

        self::assertResponseRedirects('/utilisateur');
        $this->client->followRedirect();

        $nouvelAgent = $this->em()->getRepository(User::class)->findOneBy(['email' => 'nouvel.agent@test.fr']);
        self::assertInstanceOf(User::class, $nouvelAgent);
        self::assertTrue($nouvelAgent->estAgent());
        self::assertNotSame('motdepasse', $nouvelAgent->getPassword());
    }

    public function testUnEtudiantNePeutPasCreerDutilisateur(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);

        $this->client->loginUser($etudiant);
        $this->client->request('GET', '/utilisateur/new');

        self::assertResponseStatusCodeSame(403);
    }

    public function testReservationRefuseeSiAucunExemplaireDisponible(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);
        $autreEtudiant = $this->creerUtilisateur('autre@test.fr', ['ROLE_ETUDIANT']);
        $livre = $this->creerLivre();

        $this->client->loginUser($etudiant);
        $token = $this->recupererTokenReservation($livre);

        $em = $this->em();
        $livreFrais = $em->find(Livre::class, $livre->getId());
        $autreEtudiantFrais = $em->find(User::class, $autreEtudiant->getId());
        self::assertNotNull($livreFrais);
        self::assertNotNull($autreEtudiantFrais);

        $emprunt = (new Emprunt())
            ->setLivre($livreFrais)
            ->setEmprunteur($autreEtudiantFrais)
            ->setDateEmprunt(new \DateTimeImmutable('-1 day'))
            ->setDateRetourPrevue(new \DateTimeImmutable('+13 days'));

        $em->persist($emprunt);
        $em->flush();

        $this->client->request('POST', '/livre/'.$livre->getId().'/reserver', ['_token' => $token]);

        self::assertResponseRedirects('/livre/'.$livre->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Aucun exemplaire de ce livre');
        self::assertCount(0, $this->em()->getRepository(Reservation::class)->findAll());
    }

    public function testReservationRefuseeSiTousLesExemplairesSontDejaReserves(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);
        $autreEtudiant = $this->creerUtilisateur('autre@test.fr', ['ROLE_ETUDIANT']);
        $livre = $this->creerLivre();

        $this->client->loginUser($etudiant);
        $token = $this->recupererTokenReservation($livre);

        $em = $this->em();
        $livreFrais = $em->find(Livre::class, $livre->getId());
        $autreEtudiantFrais = $em->find(User::class, $autreEtudiant->getId());
        self::assertNotNull($livreFrais);
        self::assertNotNull($autreEtudiantFrais);

        $reservation = (new Reservation())
            ->setLivre($livreFrais)
            ->setEtudiant($autreEtudiantFrais)
            ->setDateReservation(new \DateTimeImmutable())
            ->setDateExpiration(new \DateTimeImmutable('+24 hours'));

        $em->persist($reservation);
        $em->flush();

        $this->client->request('POST', '/livre/'.$livre->getId().'/reserver', ['_token' => $token]);

        self::assertResponseRedirects('/livre/'.$livre->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Aucun exemplaire de ce livre');
        self::assertCount(1, $this->em()->getRepository(Reservation::class)->findAll());
    }

    private function recupererTokenReservation(Livre $livre): string
    {
        $crawler = $this->client->request('GET', '/livre/'.$livre->getId());
        self::assertResponseIsSuccessful();

        $token = $crawler
            ->filter('form[action="/livre/'.$livre->getId().'/reserver"] input[name="_token"]')
            ->attr('value');

        self::assertNotNull($token);

        return $token;
    }

    public function testLesReservationsExpireesSontTraiteesSurToutesLesPages(): void
    {
        $etudiant = $this->creerUtilisateur('etudiant@test.fr', ['ROLE_ETUDIANT']);
        $livre = $this->creerLivre();
        $reservation = $this->creerReservation($livre, $etudiant, '-1 hour');

        $this->client->loginUser($etudiant);
        $this->client->request('GET', '/livre');
        self::assertResponseIsSuccessful();

        $reservationRelue = $this->em()->getRepository(Reservation::class)->find($reservation->getId());
        self::assertSame(Reservation::STATUT_EXPIREE, $reservationRelue?->getStatut());
    }
}
