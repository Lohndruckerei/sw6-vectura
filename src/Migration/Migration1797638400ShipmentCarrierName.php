<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Freier Name des Versanddienstleisters an der Sendung (docs/contract/sendungen.md 1.1, Benutzer 08.12.2026), z. B.
 * „Spedition Müller“ aus einer Lieferantenmeldung. Nur Anzeige; vorhandene Sendungen behalten `NULL`.
 */
class Migration1797638400ShipmentCarrierName extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797638400;
    }

    public function update(Connection $connection): void
    {
        $exists = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column',
            ['table' => 'ld_vectura_shipment', 'column' => 'carrier_name'],
        );
        if ($exists !== false) {
            return;
        }

        $connection->executeStatement('ALTER TABLE `ld_vectura_shipment` ADD COLUMN `carrier_name` VARCHAR(100) NULL AFTER `carrier_key`');
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
