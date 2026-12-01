<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Schritt 1 (Fahrplan): Zonen, Carrier, Versandquellen mit Startwerten.
 *
 * Startwerte (feste IDs, nur wenn noch nicht vorhanden): Carrier GLS, DPD, DHL, UPS mit Kategorie-Farben
 * c1–c4 (KONZEPT 8), Zonen „Deutschland“ und „Österreich“, Quelle „Interne Produktion“ (Standard,
 * Annahmeschluss 11:30, Laufzeit DE 1 Arbeitstag, KONZEPT 2.2). Alles im Admin änderbar.
 */
class Migration1796083200CreateZoneCarrierSourceTables extends MigrationStep
{
    public const ZONE_DE = 'vectura.zone.de';
    public const ZONE_AT = 'vectura.zone.at';
    public const SOURCE_INTERNAL = 'vectura.source.internal';

    private const CARRIERS = [
        ['gls', 'GLS', 'c1', 'https://gls-group.com/DE/de/paketverfolgung?match={code}', null],
        ['dpd', 'DPD', 'c2', 'https://tracking.dpd.de/status/de_DE/parcel/{code}', null],
        ['dhl', 'DHL', 'c3', 'https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode={code}', null],
        ['ups', 'UPS', 'c4', 'https://www.ups.com/track?loc=de_DE&tracknum={code}', '^1Z[0-9A-Z]{16}$'],
    ];

    public function getCreationTimestamp(): int
    {
        return 1796083200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_zone` (
                `id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `priority` INT NOT NULL DEFAULT 10,
                `zip_patterns` JSON NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `notes` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `json.ld_vectura_zone.zip_patterns` CHECK (JSON_VALID(`zip_patterns`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_zone_country` (
                `zone_id` BINARY(16) NOT NULL,
                `country_id` BINARY(16) NOT NULL,
                PRIMARY KEY (`zone_id`, `country_id`),
                CONSTRAINT `fk.ld_vectura_zone_country.zone_id` FOREIGN KEY (`zone_id`)
                    REFERENCES `ld_vectura_zone` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.ld_vectura_zone_country.country_id` FOREIGN KEY (`country_id`)
                    REFERENCES `country` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_carrier` (
                `id` BINARY(16) NOT NULL,
                `code` VARCHAR(32) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `tracking_url` VARCHAR(500) NULL,
                `tracking_pattern` VARCHAR(255) NULL,
                `mail_senders` JSON NULL,
                `color` VARCHAR(4) NOT NULL DEFAULT 'c1',
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `notes` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_vectura_carrier.code` (`code`),
                CONSTRAINT `json.ld_vectura_carrier.mail_senders` CHECK (JSON_VALID(`mail_senders`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_source` (
                `id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `type` VARCHAR(16) NOT NULL DEFAULT 'internal',
                `supplier_id` BINARY(16) NULL,
                `is_default` TINYINT(1) NOT NULL DEFAULT 0,
                `cutoff` VARCHAR(5) NULL,
                `transit_days` JSON NULL,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `notes` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                KEY `idx.ld_vectura_source.supplier_id` (`supplier_id`),
                CONSTRAINT `json.ld_vectura_source.transit_days` CHECK (JSON_VALID(`transit_days`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_source_carrier` (
                `source_id` BINARY(16) NOT NULL,
                `carrier_id` BINARY(16) NOT NULL,
                PRIMARY KEY (`source_id`, `carrier_id`),
                CONSTRAINT `fk.ld_vectura_source_carrier.source_id` FOREIGN KEY (`source_id`)
                    REFERENCES `ld_vectura_source` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk.ld_vectura_source_carrier.carrier_id` FOREIGN KEY (`carrier_id`)
                    REFERENCES `ld_vectura_carrier` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $this->seed($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function seed(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        foreach (self::CARRIERS as [$code, $name, $color, $url, $pattern]) {
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_carrier` (`id`, `code`, `name`, `tracking_url`, `tracking_pattern`, `mail_senders`, `color`, `active`, `created_at`)
                 VALUES (:id, :code, :name, :url, :pattern, :senders, :color, 1, :now)',
                [
                    'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex('vectura.carrier.' . $code)),
                    'code' => $code,
                    'name' => $name,
                    'url' => $url,
                    'pattern' => $pattern,
                    'senders' => '[]',
                    'color' => $color,
                    'now' => $now,
                ],
            );
        }

        foreach ([self::ZONE_DE => ['Deutschland', 'DE'], self::ZONE_AT => ['Österreich', 'AT']] as $key => [$name, $iso]) {
            $countryId = $connection->fetchOne('SELECT `id` FROM `country` WHERE `iso` = :iso LIMIT 1', ['iso' => $iso]);
            $zoneId = Uuid::fromHexToBytes(Uuid::fromStringToHex($key));

            $inserted = $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_zone` (`id`, `name`, `priority`, `zip_patterns`, `active`, `created_at`)
                 VALUES (:id, :name, 10, :zips, 1, :now)',
                ['id' => $zoneId, 'name' => $name, 'zips' => '[]', 'now' => $now],
            );

            if ($inserted > 0 && $countryId !== false) {
                $connection->executeStatement(
                    'INSERT IGNORE INTO `ld_vectura_zone_country` (`zone_id`, `country_id`) VALUES (:zone, :country)',
                    ['zone' => $zoneId, 'country' => $countryId],
                );
            }
        }

        $sourceId = Uuid::fromHexToBytes(Uuid::fromStringToHex(self::SOURCE_INTERNAL));
        $hasDefault = (bool) $connection->fetchOne('SELECT 1 FROM `ld_vectura_source` WHERE `is_default` = 1 LIMIT 1');
        $transit = json_encode([Uuid::fromStringToHex(self::ZONE_DE) => ['min' => 1, 'max' => 1]], \JSON_THROW_ON_ERROR);

        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `ld_vectura_source` (`id`, `name`, `type`, `is_default`, `cutoff`, `transit_days`, `active`, `created_at`)
             VALUES (:id, :name, :type, :default, :cutoff, :transit, 1, :now)',
            [
                'id' => $sourceId,
                'name' => 'Interne Produktion',
                'type' => 'internal',
                'default' => $hasDefault ? 0 : 1,
                'cutoff' => '11:30',
                'transit' => $transit,
                'now' => $now,
            ],
        );

        if ($inserted > 0) {
            foreach (['gls', 'dpd'] as $code) {
                $connection->executeStatement(
                    'INSERT IGNORE INTO `ld_vectura_source_carrier` (`source_id`, `carrier_id`) VALUES (:source, :carrier)',
                    ['source' => $sourceId, 'carrier' => Uuid::fromHexToBytes(Uuid::fromStringToHex('vectura.carrier.' . $code))],
                );
            }
        }
    }
}
