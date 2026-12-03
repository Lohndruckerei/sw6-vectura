<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Antworten Runde 4 (03.12.2026, KONZEPT 9.2):
 *
 * - Zone „Helgoland“ (PLZ 27498, Priorität 30 vor DE-Inseln 20) mit Tarif 11,90 € + 39,00 € = 50,90 €,
 *   ab dem 2. Paket +15 € je Paket, Staffel und Überlänge wie Deutschland; 27498 fällt aus der Zone DE-Inseln heraus;
 * - Österreich bekommt die Format-Staffel von Deutschland (11 Stufen, nur Platten).
 *
 * Startwerte nur, wo noch nichts gepflegt ist: Zone/Tarif nur neu, AT-Staffel nur, wenn der Tarif noch keine Stufen hat,
 * 27498 wird nur aus der Liste entfernt, wenn es noch darin steht.
 */
class Migration1796342400HelgolandAndAustriaTiers extends MigrationStep
{
    public const ZONE_HELGOLAND = 'vectura.zone.de-helgoland';

    public const TARIFF_HELGOLAND = 'vectura.tariff.de-helgoland-standard';

    public const HELGOLAND_ZIP = '27498';

    public function getCreationTimestamp(): int
    {
        return 1796342400;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $this->seedHelgoland($connection, $now);
        $this->removeFromIslands($connection);
        $this->seedAustriaTiers($connection, $now);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function seedHelgoland(Connection $connection, string $now): void
    {
        $countryId = $connection->fetchOne('SELECT `id` FROM `country` WHERE `iso` = :iso LIMIT 1', ['iso' => 'DE']);
        if ($countryId === false) {
            return;
        }

        $zoneId = Uuid::fromHexToBytes(Uuid::fromStringToHex(self::ZONE_HELGOLAND));
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `ld_vectura_zone` (`id`, `name`, `priority`, `zip_patterns`, `active`, `notes`, `created_at`)
             VALUES (:id, :name, 30, :zips, 1, :notes, :now)',
            [
                'id' => $zoneId,
                'name' => 'Helgoland',
                'zips' => json_encode([self::HELGOLAND_ZIP], \JSON_THROW_ON_ERROR),
                'notes' => 'Helgoland mit eigenem Zuschlag (39,00 € statt Inselpauschale 17,50 €). Priorität 30 vor DE-Inseln (20) '
                    . 'und Deutschland (10). Entschieden am 03.12.2026 (KONZEPT 9.2).',
                'now' => $now,
            ],
        );
        if ($inserted > 0) {
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_zone_country` (`zone_id`, `country_id`) VALUES (:zone, :country)',
                ['zone' => $zoneId, 'country' => $countryId],
            );
        }

        $shippingMethodId = $connection->fetchOne(
            'SELECT `id` FROM `shipping_method` WHERE `technical_name` = :name LIMIT 1',
            ['name' => 'shipping_standard'],
        );
        if ($shippingMethodId === false
            || $connection->fetchOne('SELECT 1 FROM `ld_vectura_zone` WHERE `id` = :id', ['id' => $zoneId]) === false) {
            return;
        }

        $tariffId = Uuid::fromHexToBytes(Uuid::fromStringToHex(self::TARIFF_HELGOLAND));
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `ld_vectura_tariff`
                (`id`, `name`, `zone_id`, `shipping_method_id`, `base_price`, `per_additional_source`, `free_from`, `format_scope`,
                 `oversize_from_mm`, `oversize_price`, `per_additional_package`, `active`, `notes`, `created_at`)
             VALUES (:id, :name, :zone, :method, 50.90, 0, NULL, :scope, 1200, 15.00, 15.00, 1, :notes, :now)',
            [
                'id' => $tariffId,
                'name' => 'Helgoland · Standard',
                'zone' => $zoneId,
                'method' => $shippingMethodId,
                'scope' => 'order',
                'notes' => '50,90 € = 11,90 € Versand Deutschland + 39,00 € Helgoland-Zuschlag je Sendung; ab dem 2. Paket +15 € je Paket. '
                    . 'Verpackungs-Staffel und Überlänge wie Deutschland, nie versandfrei (KONZEPT 9.2).',
                'now' => $now,
            ],
        );
        if ($inserted > 0) {
            $this->insertDeTiers($connection, $tariffId, $now);
        }
    }

    private function removeFromIslands(Connection $connection): void
    {
        $zoneId = Uuid::fromHexToBytes(Uuid::fromStringToHex(Migration1796256000TariffSurchargesAndIslands::ZONE_ISLANDS));
        $raw = $connection->fetchOne('SELECT `zip_patterns` FROM `ld_vectura_zone` WHERE `id` = :id', ['id' => $zoneId]);
        if (!\is_string($raw)) {
            return;
        }
        $zips = json_decode($raw, true);
        if (!\is_array($zips) || !\in_array(self::HELGOLAND_ZIP, $zips, true)) {
            return;
        }

        $zips = array_values(array_filter($zips, static fn (mixed $zip): bool => $zip !== self::HELGOLAND_ZIP));
        $connection->executeStatement(
            'UPDATE `ld_vectura_zone` SET `zip_patterns` = :zips, `updated_at` = :now WHERE `id` = :id',
            [
                'zips' => json_encode($zips, \JSON_THROW_ON_ERROR),
                'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                'id' => $zoneId,
            ],
        );
    }

    private function seedAustriaTiers(Connection $connection, string $now): void
    {
        $tariffId = Uuid::fromHexToBytes(Uuid::fromStringToHex('vectura.tariff.at-standard'));
        if ($connection->fetchOne('SELECT 1 FROM `ld_vectura_tariff` WHERE `id` = :id', ['id' => $tariffId]) === false
            || $connection->fetchOne('SELECT 1 FROM `ld_vectura_format_tier` WHERE `tariff_id` = :id LIMIT 1', ['id' => $tariffId]) !== false) {
            return;
        }

        $this->insertDeTiers($connection, $tariffId, $now);
    }

    private function insertDeTiers(Connection $connection, string $tariffId, string $now): void
    {
        foreach (Migration1796169600CreateTariffTables::DE_TIERS as $fromMm => $price) {
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_format_tier` (`id`, `tariff_id`, `from_mm`, `price`, `label`, `created_at`)
                 VALUES (:id, :tariff, :from, :price, NULL, :now)',
                ['id' => Uuid::randomBytes(), 'tariff' => $tariffId, 'from' => $fromMm, 'price' => $price, 'now' => $now],
            );
        }
    }
}
