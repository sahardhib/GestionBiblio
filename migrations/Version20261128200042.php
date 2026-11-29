<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261128200042 extends AbstractMigration
{
    public function getDescription(): string
    {
        return '';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('CREATE TABLE emprunt (id INT AUTO_INCREMENT NOT NULL, date_emprunt DATETIME NOT NULL, date_retour_prevue DATETIME NOT NULL, date_retour DATETIME DEFAULT NULL, statut VARCHAR(20) NOT NULL, livre_id INT NOT NULL, emprunteur_id INT NOT NULL, agent_id INT DEFAULT NULL, INDEX IDX_364071D737D925CB (livre_id), INDEX IDX_364071D7F0840037 (emprunteur_id), INDEX IDX_364071D73414710B (agent_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('CREATE TABLE reservation (id INT AUTO_INCREMENT NOT NULL, date_reservation DATETIME NOT NULL, date_expiration DATETIME NOT NULL, statut VARCHAR(20) NOT NULL, livre_id INT NOT NULL, etudiant_id INT NOT NULL, INDEX IDX_42C8495537D925CB (livre_id), INDEX IDX_42C84955DDEAB1A3 (etudiant_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE emprunt ADD CONSTRAINT FK_364071D737D925CB FOREIGN KEY (livre_id) REFERENCES livre (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE emprunt ADD CONSTRAINT FK_364071D7F0840037 FOREIGN KEY (emprunteur_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE emprunt ADD CONSTRAINT FK_364071D73414710B FOREIGN KEY (agent_id) REFERENCES app_user (id)');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C8495537D925CB FOREIGN KEY (livre_id) REFERENCES livre (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE reservation ADD CONSTRAINT FK_42C84955DDEAB1A3 FOREIGN KEY (etudiant_id) REFERENCES app_user (id)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE emprunt DROP FOREIGN KEY FK_364071D737D925CB');
        $this->addSql('ALTER TABLE emprunt DROP FOREIGN KEY FK_364071D7F0840037');
        $this->addSql('ALTER TABLE emprunt DROP FOREIGN KEY FK_364071D73414710B');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C8495537D925CB');
        $this->addSql('ALTER TABLE reservation DROP FOREIGN KEY FK_42C84955DDEAB1A3');
        $this->addSql('DROP TABLE emprunt');
        $this->addSql('DROP TABLE reservation');
    }
}
