<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Ajoute à la table order la date de passage, l'adresse de livraison embarquée et un index d'historique client.
 */
final class Version20261204105052 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Commande : date de passage (placed_at), adresse de livraison (shipping_*) et index (customer_id, created_at).';
    }

    public function up(Schema $schema): void
    {
        // this up() migration is auto-generated, please modify it to your needs
        $this->addSql('ALTER TABLE `order` ADD placed_at DATETIME DEFAULT NULL, ADD shipping_full_name VARCHAR(100) DEFAULT NULL, ADD shipping_line1 VARCHAR(150) DEFAULT NULL, ADD shipping_line2 VARCHAR(150) DEFAULT NULL, ADD shipping_postal_code VARCHAR(10) DEFAULT NULL, ADD shipping_city VARCHAR(100) DEFAULT NULL, ADD shipping_country CHAR(2) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_order_customer_created_at ON `order` (customer_id, created_at)');
    }

    public function down(Schema $schema): void
    {
        // this down() migration is auto-generated, please modify it to your needs
        $this->addSql('DROP INDEX idx_order_customer_created_at ON `order`');
        $this->addSql('ALTER TABLE `order` DROP placed_at, DROP shipping_full_name, DROP shipping_line1, DROP shipping_line2, DROP shipping_postal_code, DROP shipping_city, DROP shipping_country');
    }
}
