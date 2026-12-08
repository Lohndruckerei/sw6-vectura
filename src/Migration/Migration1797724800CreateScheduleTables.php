<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Modul „Termine“ Schritt 3 (docs/contract/termine.md 3): Kalender, Produktionsprofile, Kalender an der Versandquelle.
 *
 * Startwerte (Beispiele, feste IDs, nur wenn noch nicht vorhanden; im Admin änderbar, TERMINE.md 8):
 * - Kalender „Bayern (Nürnberg)“ (DE-BY) an der Quelle „Interne Produktion“, Kalender „Nordrhein-Westfalen“ (DE-NW)
 *   an der Quelle „Comdatek“ (neu, Typ Lieferant, mit dem LieferLotse-Lieferanten verknüpft, falls es ihn gibt).
 * - Profile intern 0,5 (Annahmeschluss 11:00)/1/2/3/5/10 AT, Comdatek 1/2/3/5 AT mit Service 24h/48h/Eil/Standard;
 *   ohne Grenzen und ohne Kosten. Annahmeschluss leer = Quelle bzw. Mensura (11:30).
 */
class Migration1797724800CreateScheduleTables extends MigrationStep
{
    public const CALENDAR_BY = 'vectura.calendar.de-by';
    public const CALENDAR_NW = 'vectura.calendar.de-nw';
    public const SOURCE_COMDATEK = 'vectura.source.comdatek';

    /**
     * Schlüssel => [Name, Produktionstage, Annahmeschluss, Service, Mensura-Werte (technicalName der Gruppe vom Typ
     * delivery, Stand LD-DEV 08.12.2026; abgeglichen wird nur exakt über diese Liste)]
     */
    private const PROFILES_INTERNAL = [
        '0.5' => ['0,5 Arbeitstage', 0.5, '11:00', null, ['at-05']],
        '1' => ['1 Arbeitstag', 1, null, null, ['at-1']],
        '2' => ['2 Arbeitstage', 2, null, null, ['at-2']],
        '3' => ['3 Arbeitstage', 3, null, null, ['at-3']],
        '5' => ['5 Arbeitstage', 5, null, null, ['at-5']],
        '10' => ['10 Arbeitstage', 10, null, null, []],
    ];

    private const PROFILES_COMDATEK = [
        '1' => ['1 Arbeitstag', 1, null, '24h', ['at-1']],
        '2' => ['2 Arbeitstage', 2, null, '48h', ['at-2']],
        '3' => ['3 Arbeitstage', 3, null, 'Eil', ['at-3']],
        '5' => ['5 Arbeitstage', 5, null, 'Standard', ['at-5']],
    ];

    public function getCreationTimestamp(): int
    {
        return 1797724800;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_calendar` (
                `id` BINARY(16) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `region` VARCHAR(8) NULL,
                `working_days` JSON NULL,
                `holidays` JSON NULL,
                `notes` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                CONSTRAINT `json.ld_vectura_calendar.working_days` CHECK (JSON_VALID(`working_days`)),
                CONSTRAINT `json.ld_vectura_calendar.holidays` CHECK (JSON_VALID(`holidays`))
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
            SQL);

        $hasColumn = $connection->fetchOne(
            'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column',
            ['table' => 'ld_vectura_source', 'column' => 'calendar_id'],
        );
        if ($hasColumn === false) {
            $connection->executeStatement(<<<'SQL'
                ALTER TABLE `ld_vectura_source`
                    ADD COLUMN `calendar_id` BINARY(16) NULL AFTER `notes`,
                    ADD CONSTRAINT `fk.ld_vectura_source.calendar_id` FOREIGN KEY (`calendar_id`)
                        REFERENCES `ld_vectura_calendar` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
                SQL);
        }

        $connection->executeStatement(<<<'SQL'
            CREATE TABLE IF NOT EXISTS `ld_vectura_production_profile` (
                `id` BINARY(16) NOT NULL,
                `source_id` BINARY(16) NOT NULL,
                `key` VARCHAR(8) NOT NULL,
                `name` VARCHAR(255) NOT NULL,
                `production_days` DOUBLE NOT NULL,
                `cutoff` VARCHAR(5) NULL,
                `dispatch_cutoff` VARCHAR(5) NULL,
                `service_code` VARCHAR(64) NULL,
                `delivery_keys` JSON NULL,
                `limits` JSON NULL,
                `position` INT NOT NULL DEFAULT 0,
                `active` TINYINT(1) NOT NULL DEFAULT 1,
                `notes` LONGTEXT NULL,
                `created_at` DATETIME(3) NOT NULL,
                `updated_at` DATETIME(3) NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq.ld_vectura_production_profile.source_key` (`source_id`, `key`),
                CONSTRAINT `fk.ld_vectura_production_profile.source_id` FOREIGN KEY (`source_id`)
                    REFERENCES `ld_vectura_source` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `json.ld_vectura_production_profile.delivery_keys` CHECK (JSON_VALID(`delivery_keys`)),
                CONSTRAINT `json.ld_vectura_production_profile.limits` CHECK (JSON_VALID(`limits`))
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
        $by = self::id(self::CALENDAR_BY);
        $nw = self::id(self::CALENDAR_NW);

        foreach ([[$by, 'Bayern (Nürnberg)', 'DE-BY', 'Landesweite Feiertage Bayerns. Mariä Himmelfahrt (15.08.) gilt in Nürnberg nicht; bei Bedarf als freien Tag ergänzen.'], [$nw, 'Nordrhein-Westfalen', 'DE-NW', null]] as [$id, $name, $region, $notes]) {
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_calendar` (`id`, `name`, `region`, `working_days`, `holidays`, `notes`, `created_at`)
                 VALUES (:id, :name, :region, :days, :holidays, :notes, :now)',
                ['id' => $id, 'name' => $name, 'region' => $region, 'days' => '[1,2,3,4,5]', 'holidays' => '[]', 'notes' => $notes, 'now' => $now],
            );
        }

        // Interne Produktion: Startquelle aus Schritt 1, sonst die Standardquelle vom Typ intern
        $internal = $connection->fetchOne('SELECT `id` FROM `ld_vectura_source` WHERE `id` = :id', ['id' => self::id(Migration1796083200CreateZoneCarrierSourceTables::SOURCE_INTERNAL)])
            ?: $connection->fetchOne("SELECT `id` FROM `ld_vectura_source` WHERE `type` = 'internal' ORDER BY `is_default` DESC, `created_at` LIMIT 1");
        if (\is_string($internal)) {
            $connection->executeStatement('UPDATE `ld_vectura_source` SET `calendar_id` = :calendar WHERE `id` = :id AND `calendar_id` IS NULL', ['calendar' => $by, 'id' => $internal]);
            $this->seedProfiles($connection, $internal, self::PROFILES_INTERNAL, $now);
        }

        $comdatek = $this->comdatekSource($connection, $nw, $now);
        if ($comdatek !== null) {
            $this->seedProfiles($connection, $comdatek, self::PROFILES_COMDATEK, $now);
        }
    }

    private function comdatekSource(Connection $connection, string $calendar, string $now): ?string
    {
        $existing = $connection->fetchOne("SELECT `id` FROM `ld_vectura_source` WHERE `name` LIKE 'Comdatek%' ORDER BY `created_at` LIMIT 1");
        if (\is_string($existing)) {
            $connection->executeStatement('UPDATE `ld_vectura_source` SET `calendar_id` = :calendar WHERE `id` = :id AND `calendar_id` IS NULL', ['calendar' => $calendar, 'id' => $existing]);

            return $existing;
        }

        $supplierId = null;
        $hasSuppliers = $connection->fetchOne("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_supplier'");
        if ($hasSuppliers !== false) {
            $supplierId = $connection->fetchOne("SELECT `id` FROM `ld_supplier` WHERE `name` LIKE 'Comdatek%' ORDER BY `name` LIMIT 1") ?: null;
        }

        $id = self::id(self::SOURCE_COMDATEK);
        $transit = json_encode([Uuid::fromStringToHex(Migration1796083200CreateZoneCarrierSourceTables::ZONE_DE) => ['min' => 1, 'max' => 1]], \JSON_THROW_ON_ERROR);
        $connection->executeStatement(
            "INSERT IGNORE INTO `ld_vectura_source` (`id`, `name`, `type`, `supplier_id`, `is_default`, `transit_days`, `active`, `notes`, `calendar_id`, `created_at`)
             VALUES (:id, 'Comdatek', 'supplier', :supplier, 0, :transit, 1, :notes, :calendar, :now)",
            [
                'id' => $id,
                'supplier' => $supplierId,
                'transit' => $transit,
                'notes' => 'Beispiel aus dem Modul „Termine“: Laufzeit, Annahmeschluss und Profile bitte prüfen.',
                'calendar' => $calendar,
                'now' => $now,
            ],
        );

        return $id;
    }

    /**
     * @param array<string, array{string, int|float, ?string, ?string, list<string>}> $profiles
     */
    private function seedProfiles(Connection $connection, string $sourceId, array $profiles, string $now): void
    {
        $hasProfiles = $connection->fetchOne('SELECT 1 FROM `ld_vectura_production_profile` WHERE `source_id` = :id LIMIT 1', ['id' => $sourceId]);
        if ($hasProfiles !== false) {
            return;
        }

        $position = 0;
        foreach ($profiles as $key => [$name, $days, $cutoff, $service, $deliveryKeys]) {
            $position += 10;
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_production_profile` (`id`, `source_id`, `key`, `name`, `production_days`, `cutoff`, `service_code`, `delivery_keys`, `position`, `active`, `created_at`)
                 VALUES (:id, :source, :key, :name, :days, :cutoff, :service, :keys, :position, 1, :now)',
                [
                    'id' => Uuid::randomBytes(),
                    'source' => $sourceId,
                    'key' => (string) $key,
                    'name' => $name,
                    'days' => (float) $days,
                    'cutoff' => $cutoff,
                    'service' => $service,
                    'keys' => json_encode($deliveryKeys, \JSON_THROW_ON_ERROR),
                    'position' => $position,
                    'now' => $now,
                ],
            );
        }
    }

    private static function id(string $name): string
    {
        return Uuid::fromHexToBytes(Uuid::fromStringToHex($name));
    }
}
