<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Sendungen, schlank (docs/contract/sendungen.md, schema 1): Bestellung, Lieferung, Sendungsgruppe, Versandquelle,
 * Positionen mit Menge, Carrier, Sendungsnummern, Status `shipped` bzw. `cancelled`. `external_id` ist eindeutig
 * (Idempotenz für `registerExternal`). Die Bestellung hängt per Fremdschlüssel an (Shopware-Kern, löschen = Sendungen
 * weg); Lieferung und Positionen nur als IDs.
 */
class Migration1796342500CreateShipmentTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796342500;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_shipment` (
                `id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `order_version_id` BINARY(16) NOT NULL,
                `order_delivery_id` BINARY(16) NULL,
                `group_key` VARCHAR(255) NOT NULL,
                `source_key` VARCHAR(255) NULL,
                `origin` VARCHAR(32) NOT NULL,
                `external_id` VARCHAR(255) NULL,
                `status` VARCHAR(32) NOT NULL,
                `line_items` JSON NOT NULL,
                `carrier_key` VARCHAR(32) NULL,
                `tracking_codes` JSON NULL,
                `shipped_at` DATETIME(3) NOT NULL,
                `shipped_event_id` BINARY(16) NOT NULL,
                `cancelled_at` DATETIME(3) NULL,
                `cancelled_event_id` BINARY(16) NULL,
                `reason_code` VARCHAR(64) NULL,
                `reason` LONGTEXT NULL,
                `customer_action_required` TINYINT(1) NULL,
                `actor` JSON NULL,
                `cancel_actor` JSON NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_vectura_shipment.external_id` (`external_id`),
                KEY `idx.ld_vectura_shipment.order` (`order_id`, `order_version_id`),
                CONSTRAINT `fk.ld_vectura_shipment.order_id` FOREIGN KEY (`order_id`, `order_version_id`)
                    REFERENCES `order` (`id`, `version_id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `json.ld_vectura_shipment.line_items` CHECK (JSON_VALID(`line_items`)),
                CONSTRAINT `json.ld_vectura_shipment.tracking_codes` CHECK (JSON_VALID(`tracking_codes`)),
                CONSTRAINT `json.ld_vectura_shipment.actor` CHECK (JSON_VALID(`actor`)),
                CONSTRAINT `json.ld_vectura_shipment.cancel_actor` CHECK (JSON_VALID(`cancel_actor`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
