<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Ist-Kosten der Lieferanten (Versand und Service) je Bestellung bzw. Altauftrag, mit Kostenart, Herkunft und Rang
 * (LOGISTIKPAUSCHALE §4, docs/contract/logistik-vorschlaege.md Abschnitt 5). Ohne Fremdschlüssel: Bestellung,
 * Sendung, Lieferant und Quelle sind lose IDs bzw. Schlüssel. Nur Admin-API, Recht `ld_vectura.cost`.
 */
class Migration1796515200CreateShippingCostTable extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796515200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_shipping_cost` (
                `id` BINARY(16) NOT NULL,
                `order_id` BINARY(16) NULL,
                `external_reference` VARCHAR(64) NULL,
                `shipment_id` BINARY(16) NULL,
                `supplier_key` VARCHAR(64) NULL,
                `source_key` VARCHAR(64) NULL,
                `cost_type` VARCHAR(16) NOT NULL,
                `amount` DOUBLE NOT NULL,
                `origin` VARCHAR(16) NOT NULL,
                `cost_rank` TINYINT UNSIGNED NOT NULL,
                `order_date` DATE NOT NULL,
                `cause` JSON NULL,
                `document` VARCHAR(255) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.ld_vectura_shipping_cost.order_date` (`order_date`),
                KEY `idx.ld_vectura_shipping_cost.order` (`order_id`),
                KEY `idx.ld_vectura_shipping_cost.external` (`external_reference`),
                CONSTRAINT `json.ld_vectura_shipping_cost.cause` CHECK (JSON_VALID(`cause`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
