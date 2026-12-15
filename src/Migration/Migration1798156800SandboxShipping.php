<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Versand-Sandbox S1 und Paketschein (sendungen.md Abschnitt 11, KONZEPT-SANDBOX):
 * - Sendung: Sendungsverfolgung (`tracking_status`, `tracking_events`, `tracking_next_at` für die Simulation) und
 *   Paketschein (`label_reference` = Idempotenz-Schlüssel von createLabel, `label_media_id` = PDF im privaten Medienordner).
 * - Versanddienstleister: `adapter` = Anbindung (null = keine, `sandbox` = Testversand).
 * - Versanddienstleister „Testversand (Sandbox)“ (`sandbox`), ab Werk inaktiv; Nummern `TEST-…`.
 */
class Migration1798156800SandboxShipping extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798156800;
    }

    public function update(Connection $connection): void
    {
        $shipmentColumns = array_map('strtolower', array_column(
            $connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_vectura_shipment`'),
            'Field',
        ));
        if (!\in_array('tracking_status', $shipmentColumns, true)) {
            $connection->executeStatement(<<<'SQL'
ALTER TABLE `ld_vectura_shipment`
    ADD COLUMN `tracking_status` VARCHAR(32) NULL AFTER `tracking_codes`,
    ADD COLUMN `tracking_events` JSON NULL AFTER `tracking_status`,
    ADD COLUMN `tracking_next_at` DATETIME(3) NULL AFTER `tracking_events`,
    ADD COLUMN `label_reference` VARCHAR(255) NULL AFTER `tracking_next_at`,
    ADD COLUMN `label_media_id` BINARY(16) NULL AFTER `label_reference`,
    ADD UNIQUE KEY `uniq.ld_vectura_shipment.label_reference` (`label_reference`),
    ADD KEY `idx.ld_vectura_shipment.tracking_next_at` (`tracking_next_at`)
SQL);
        }

        $carrierColumns = array_map('strtolower', array_column(
            $connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_vectura_carrier`'),
            'Field',
        ));
        if (!\in_array('adapter', $carrierColumns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_vectura_carrier` ADD COLUMN `adapter` VARCHAR(32) NULL AFTER `tracking_pattern`');
        }

        $exists = $connection->fetchOne("SELECT 1 FROM `ld_vectura_carrier` WHERE `code` = 'sandbox'");
        if ($exists === false) {
            $connection->insert('ld_vectura_carrier', [
                'id' => Uuid::randomBytes(),
                'code' => 'sandbox',
                'name' => 'Testversand (Sandbox)',
                'tracking_url' => null,
                'tracking_pattern' => '^TEST-',
                'adapter' => 'sandbox',
                'color' => 'c4',
                'mail_senders' => '[]',
                'active' => 0,
                'notes' => 'Nur für das Testsystem: erzeugt Sendungsnummern TEST-… und Muster-Paketscheine, ohne externe Verbindung. '
                    . 'Wirkt nur, wenn in der Plugin-Konfiguration „Sandbox aktiv“ eingeschaltet ist.',
                'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v'),
            ]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
