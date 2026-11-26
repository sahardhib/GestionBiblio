<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261126080937 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Création de la table app_user et du compte agent par défaut';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE app_user (id INT AUTO_INCREMENT NOT NULL, email VARCHAR(180) NOT NULL, roles JSON NOT NULL, password VARCHAR(255) NOT NULL, nom VARCHAR(100) NOT NULL, prenom VARCHAR(100) NOT NULL, UNIQUE INDEX UNIQ_IDENTIFIER_EMAIL (email), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');

        // Compte agent par défaut : agent@bibliotheque.com / agent123
        $this->addSql(
            'INSERT INTO app_user (email, roles, password, nom, prenom) VALUES (?, ?, ?, ?, ?)',
            [
                'agent@bibliotheque.com',
                '["ROLE_AGENT"]',
                '$2y$10$BFKbXq0Sxl2EFljP37FIw.9upxwPYHJ9u919cwXKNvT2FldfMQOZC',
                'Bibliothèque',
                'Agent',
            ],
        );
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP TABLE app_user');
    }
}
