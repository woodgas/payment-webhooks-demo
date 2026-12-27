<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Initial schema.
 */
final class Version20261227103142 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Payments, refunds and the webhook inbox.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE inbox_event (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(20) NOT NULL, attempts INT NOT NULL, next_attempt_at DATETIME NOT NULL, last_error LONGTEXT DEFAULT NULL, provider VARCHAR(30) NOT NULL, event_id VARCHAR(100) NOT NULL, payload LONGTEXT NOT NULL, received_at DATETIME NOT NULL, INDEX idx_inbox_due (status, next_attempt_at), UNIQUE INDEX uniq_inbox_event (provider, event_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_bin`');
        $this->addSql('CREATE TABLE payment (id INT AUTO_INCREMENT NOT NULL, status VARCHAR(30) NOT NULL, amount INT NOT NULL, currency VARCHAR(3) NOT NULL, refunded_amount INT NOT NULL, provider VARCHAR(30) NOT NULL, reference VARCHAR(100) NOT NULL, UNIQUE INDEX uniq_payment_reference (provider, reference), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_bin`');
        $this->addSql('CREATE TABLE refund (id INT AUTO_INCREMENT NOT NULL, reference VARCHAR(100) NOT NULL, amount INT NOT NULL, created_at DATETIME NOT NULL, payment_id INT NOT NULL, UNIQUE INDEX uniq_refund_reference (payment_id, reference), INDEX IDX_5B2C14584C3A3BB (payment_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_bin`');
        $this->addSql('ALTER TABLE refund ADD CONSTRAINT FK_5B2C14584C3A3BB FOREIGN KEY (payment_id) REFERENCES payment (id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE refund DROP FOREIGN KEY FK_5B2C14584C3A3BB');
        $this->addSql('DROP TABLE inbox_event');
        $this->addSql('DROP TABLE payment');
        $this->addSql('DROP TABLE refund');
    }
}
