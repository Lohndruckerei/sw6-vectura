<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Reklamation „Transportschaden“ (docs/contract/sendungen.md 7, Benutzer vec-25-1 a): Schadensfrist und Link zum
 * Schadensformular am Versanddienstleister, Reklamationsbezug der Ersatzsendung und Tabelle der Schadensfälle
 * (Bestellung, Sendung und Reklamation nur als IDs, ohne Fremdschlüssel).
 */
class Migration1797379200DamageReport extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797379200;
    }

    public function update(Connection $connection): void
    {
        $this->addColumnOnce($connection, 'ld_vectura_carrier', 'damage_claim_days', 'INT NULL');
        $this->addColumnOnce($connection, 'ld_vectura_carrier', 'damage_claim_url', 'VARCHAR(500) NULL');
        $this->addColumnOnce($connection, 'ld_vectura_shipment', 'complaint_id', 'VARCHAR(64) NULL');
        $this->addColumnOnce($connection, 'ld_vectura_shipment', 'complaint_number', 'VARCHAR(100) NULL');

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_damage_report` (
                `id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `shipment_id` BINARY(16) NULL,
                `complaint_id` VARCHAR(64) NOT NULL,
                `complaint_number` VARCHAR(100) NULL,
                `problem_type` VARCHAR(32) NOT NULL,
                `positions` JSON NOT NULL,
                `received_at` DATE NULL,
                `carrier_key` VARCHAR(32) NULL,
                `deadline_at` DATE NULL,
                `reported_at` DATE NULL,
                `carrier_reference` VARCHAR(100) NULL,
                `reported_by` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.ld_vectura_damage_report.order` (`order_id`),
                KEY `idx.ld_vectura_damage_report.complaint` (`complaint_id`),
                CONSTRAINT `json.ld_vectura_damage_report.positions` CHECK (JSON_VALID(`positions`)),
                CONSTRAINT `json.ld_vectura_damage_report.reported_by` CHECK (JSON_VALID(`reported_by`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function addColumnOnce(Connection $connection, string $table, string $column, string $type): void
    {
        $exists = (int) $connection->fetchOne(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c',
            ['t' => $table, 'c' => $column],
        );
        if ($exists === 0) {
            $connection->executeStatement(\sprintf('ALTER TABLE `%s` ADD COLUMN `%s` %s', $table, $column, $type));
        }
    }
}
