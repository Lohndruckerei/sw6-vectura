<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Beträge nach KONZEPT 9.2 (Entscheidung 03.12.2026):
 *
 * - neue Felder im Kundentarif: Überlänge (ab mm, Betrag, nie versandfrei), Gewichtsstufe (ab kg, Grundpreis),
 *   Zuschlag je weiterem Paket der Sendungsgruppe, höchstes Gewicht je Paket (für die Paketzahl);
 * - Zone „DE-Inseln“ (DPD-PLZ-Liste aus RECHERCHE-CARRIER 1, ohne Rügen, Usedom und Fehmarn) mit Tarif
 *   11,90 € + 17,50 € Inselpauschale, ab dem 2. Paket +15 € je Paket, Staffel und Überlänge wie Deutschland;
 * - Deutschland: Überlänge ab 1.200 mm +15 €; Österreich: Überlänge über 1.200 mm (ab 1.201 mm) +27 €, ab 20 kg 29,90 €.
 *
 * Startwerte werden nur gesetzt, wo das Feld noch leer ist bzw. Zone/Tarif noch nicht existieren – Änderungen im Admin
 * bleiben erhalten.
 */
class Migration1796256000TariffSurchargesAndIslands extends MigrationStep
{
    public const ZONE_ISLANDS = 'vectura.zone.de-islands';

    public const TARIFF_ISLANDS = 'vectura.tariff.de-islands-standard';

    /** DPD-Inselzuschlag national 2026/10 (RECHERCHE-CARRIER 1); Rügen, Usedom und Fehmarn bewusst nicht enthalten */
    public const ISLAND_ZIPS = [
        '18565',                                   // Hiddensee
        '25846-25847', '25849',                    // Pellworm
        '25859',                                   // Hooge
        '25863',                                   // Langeneß
        '25869',                                   // Gröde
        '25929-25933', '25938-25942',              // Föhr
        '25946-25949', '25952-25955',              // Amrum
        '25961-25970', '25980', '25985-25986', '25988-25990', '25992-25994', '25996-25999', // Sylt
        '26465',                                   // Langeoog
        '26474',                                   // Spiekeroog
        '26486',                                   // Wangerooge
        '26548',                                   // Norderney
        '26571',                                   // Juist
        '26579',                                   // Baltrum
        '26757',                                   // Borkum
        '27498',                                   // Helgoland
        '27499',                                   // Neuwerk
        '83256',                                   // Chiemsee (Frauen-/Herreninsel)
    ];

    private const COLUMNS = [
        'oversize_from_mm' => 'INT NULL',
        'oversize_price' => 'DOUBLE NULL',
        'weight_from_kg' => 'DOUBLE NULL',
        'weight_base_price' => 'DOUBLE NULL',
        'per_additional_package' => 'DOUBLE NULL',
        'package_max_weight' => 'DOUBLE NULL',
    ];

    public function getCreationTimestamp(): int
    {
        return 1796256000;
    }

    public function update(Connection $connection): void
    {
        $existing = array_map('strtolower', array_column(
            $connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_vectura_tariff`'),
            'Field',
        ));
        foreach (self::COLUMNS as $column => $type) {
            if (!\in_array($column, $existing, true)) {
                $connection->executeStatement(\sprintf('ALTER TABLE `ld_vectura_tariff` ADD COLUMN `%s` %s', $column, $type));
            }
        }

        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        // Deutschland: Überlänge ab 1.200 mm +15 € (nur Platten)
        $this->setIfEmpty($connection, 'vectura.tariff.de-standard', ['oversize_from_mm' => 1200, 'oversize_price' => 15.00]);
        // Österreich: Überlänge über 120 cm (ab 1.201 mm) +27 €, ab 20 kg 29,90 €, nie versandfrei (free_from bleibt leer)
        $this->setIfEmpty($connection, 'vectura.tariff.at-standard', [
            'oversize_from_mm' => 1201,
            'oversize_price' => 27.00,
            'weight_from_kg' => 20.0,
            'weight_base_price' => 29.90,
        ]);

        $this->seedIslands($connection, $now);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * @param array<string, int|float> $values
     */
    private function setIfEmpty(Connection $connection, string $key, array $values): void
    {
        $id = Uuid::fromHexToBytes(Uuid::fromStringToHex($key));
        foreach ($values as $column => $value) {
            $connection->executeStatement(
                \sprintf('UPDATE `ld_vectura_tariff` SET `%1$s` = :value WHERE `id` = :id AND `%1$s` IS NULL', $column),
                ['value' => $value, 'id' => $id],
            );
        }
    }

    private function seedIslands(Connection $connection, string $now): void
    {
        $countryId = $connection->fetchOne('SELECT `id` FROM `country` WHERE `iso` = :iso LIMIT 1', ['iso' => 'DE']);
        if ($countryId === false) {
            return;
        }

        $zoneId = Uuid::fromHexToBytes(Uuid::fromStringToHex(self::ZONE_ISLANDS));
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `ld_vectura_zone` (`id`, `name`, `priority`, `zip_patterns`, `active`, `notes`, `created_at`)
             VALUES (:id, :name, 20, :zips, 1, :notes, :now)',
            [
                'id' => $zoneId,
                'name' => 'DE-Inseln',
                'zips' => json_encode(self::ISLAND_ZIPS, \JSON_THROW_ON_ERROR),
                'notes' => 'PLZ-Liste DPD-Inselzuschlag (myDPD national 2026/10), ohne Rügen, Usedom und Fehmarn. '
                    . 'Priorität 20 vor der Zone Deutschland (10). Entschieden am 03.12.2026 (KONZEPT 9.2).',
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

        $tariffId = Uuid::fromHexToBytes(Uuid::fromStringToHex(self::TARIFF_ISLANDS));
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `ld_vectura_tariff`
                (`id`, `name`, `zone_id`, `shipping_method_id`, `base_price`, `per_additional_source`, `free_from`, `format_scope`,
                 `oversize_from_mm`, `oversize_price`, `per_additional_package`, `active`, `notes`, `created_at`)
             VALUES (:id, :name, :zone, :method, 29.40, 0, NULL, :scope, 1200, 15.00, 15.00, 1, :notes, :now)',
            [
                'id' => $tariffId,
                'name' => 'DE-Inseln · Standard',
                'zone' => $zoneId,
                'method' => $shippingMethodId,
                'scope' => 'order',
                'notes' => '29,40 € = 11,90 € Versand Deutschland + 17,50 € Inselpauschale je Sendung; ab dem 2. Paket +15 € je Paket. '
                    . 'Verpackungs-Staffel und Überlänge wie Deutschland, nie versandfrei (KONZEPT 9.2).',
                'now' => $now,
            ],
        );
        if ($inserted === 0) {
            return;
        }

        foreach (Migration1796169600CreateTariffTables::DE_TIERS as $fromMm => $price) {
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_format_tier` (`id`, `tariff_id`, `from_mm`, `price`, `label`, `created_at`)
                 VALUES (:id, :tariff, :from, :price, NULL, :now)',
                ['id' => Uuid::randomBytes(), 'tariff' => $tariffId, 'from' => $fromMm, 'price' => $price, 'now' => $now],
            );
        }
    }
}
