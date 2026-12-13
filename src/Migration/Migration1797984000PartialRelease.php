<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Teillieferung im Ausgangskorb (Stationen Stufe 4, Konzept 4.7, E13): Ordo gibt eine Teillieferung frei (Positionen, Grund),
 * Vectura merkt sich die Freigabe und lässt genau diese Positionen versenden. Die Freigabe ist mit der ersten Sendung
 * verbraucht (`shipment_id`). Keine Fremdschlüssel (lose Kopplung); `release_id` ist die Kennung von Ordo und eindeutig.
 */
class Migration1797984000PartialRelease extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797984000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_partial_release` (
                `id` BINARY(16) NOT NULL,
                `release_id` VARCHAR(64) NOT NULL,
                `order_id` BINARY(16) NOT NULL,
                `line_item_ids` JSON NOT NULL,
                `reason` VARCHAR(500) NOT NULL,
                `actor` JSON NULL,
                `shipment_id` BINARY(16) NULL,
                `used_at` DATETIME(3) NULL,
                `cancelled_at` DATETIME(3) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_vectura_partial_release.release_id` (`release_id`),
                KEY `idx.ld_vectura_partial_release.order_id` (`order_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
