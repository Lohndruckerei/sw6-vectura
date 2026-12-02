<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Schritt 2 (Fahrplan): Kundentarife je Zone × Versandart und Format-/Verpackungsstaffel.
 *
 * Startwerte wie lohndruckerei.eu heute (KONZEPT 2.1), nur wenn die Versandart „shipping_standard“ existiert und noch
 * kein Tarif für die Zone angelegt ist:
 * - Deutschland × Standard: 11,90 € je Bestellung, Verpackung als ab-Tabelle nach der längsten Seite
 * - Österreich × Standard: 17,90 € je Bestellung, ohne Staffel (Überlänge 69 € – Schwelle offen, KONZEPT 9.6)
 */
class Migration1796169600CreateTariffTables extends MigrationStep
{
    /** längste Seite ab (mm) => Betrag netto (KONZEPT 2.1, als ab-Tabelle gelesen) */
    public const DE_TIERS = [
        500 => 7.00,
        900 => 15.00,
        1000 => 17.00,
        1100 => 21.00,
        1200 => 21.90,
        1300 => 23.00,
        1400 => 24.00,
        1500 => 27.00,
        2000 => 31.90,
        2500 => 36.00,
        3000 => 40.00,
    ];

    public function getCreationTimestamp(): int
    {
        return 1796169600;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_tariff` (
                `id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `zone_id` BINARY(16) NOT NULL,
                `shipping_method_id` BINARY(16) NOT NULL,
                `base_price` DOUBLE NOT NULL DEFAULT 0,
                `per_additional_source` DOUBLE NULL,
                `free_from` DOUBLE NULL,
                `format_scope` VARCHAR(16) NOT NULL DEFAULT 'order',
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `notes` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_vectura_tariff.zone_shipping_method` (`zone_id`, `shipping_method_id`),
                CONSTRAINT `fk.ld_vectura_tariff.zone_id` FOREIGN KEY (`zone_id`)
                    REFERENCES `ld_vectura_zone` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.ld_vectura_tariff.shipping_method_id` FOREIGN KEY (`shipping_method_id`)
                    REFERENCES `shipping_method` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_format_tier` (
                `id` BINARY(16) NOT NULL,
                `tariff_id` BINARY(16) NOT NULL,
                `from_mm` INT NOT NULL,
                `price` DOUBLE NOT NULL,
                `label` VARCHAR(255) NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_vectura_format_tier.tariff_from` (`tariff_id`, `from_mm`),
                CONSTRAINT `fk.ld_vectura_format_tier.tariff_id` FOREIGN KEY (`tariff_id`)
                    REFERENCES `ld_vectura_tariff` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $this->seed($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function seed(Connection $connection): void
    {
        $shippingMethodId = $connection->fetchOne(
            'SELECT `id` FROM `shipping_method` WHERE `technical_name` = :name LIMIT 1',
            ['name' => 'shipping_standard'],
        );
        if ($shippingMethodId === false) {
            return;
        }

        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $tariffs = [
            ['vectura.tariff.de-standard', Migration1796083200CreateZoneCarrierSourceTables::ZONE_DE, 'Deutschland · Standard', 11.90, self::DE_TIERS],
            ['vectura.tariff.at-standard', Migration1796083200CreateZoneCarrierSourceTables::ZONE_AT, 'Österreich · Standard', 17.90, []],
        ];

        foreach ($tariffs as [$key, $zoneKey, $name, $base, $tiers]) {
            $zoneId = Uuid::fromHexToBytes(Uuid::fromStringToHex($zoneKey));
            if ($connection->fetchOne('SELECT 1 FROM `ld_vectura_zone` WHERE `id` = :id', ['id' => $zoneId]) === false) {
                continue;
            }
            $tariffId = Uuid::fromHexToBytes(Uuid::fromStringToHex($key));

            $inserted = $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_tariff` (`id`, `name`, `zone_id`, `shipping_method_id`, `base_price`, `per_additional_source`, `format_scope`, `active`, `created_at`)
                 VALUES (:id, :name, :zone, :method, :base, 0, :scope, 1, :now)',
                ['id' => $tariffId, 'name' => $name, 'zone' => $zoneId, 'method' => $shippingMethodId, 'base' => $base, 'scope' => 'order', 'now' => $now],
            );
            if ($inserted === 0) {
                continue;
            }

            foreach ($tiers as $fromMm => $price) {
                $connection->executeStatement(
                    'INSERT IGNORE INTO `ld_vectura_format_tier` (`id`, `tariff_id`, `from_mm`, `price`, `label`, `created_at`)
                     VALUES (:id, :tariff, :from, :price, NULL, :now)',
                    ['id' => Uuid::randomBytes(), 'tariff' => $tariffId, 'from' => $fromMm, 'price' => $price, 'now' => $now],
                );
            }
        }
    }
}
