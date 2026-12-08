<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Modul „Termine“: Beispielprofile um die übrigen Mensura-Werte (Gruppe vom Typ delivery, LD-DEV 08.12.2026) ergänzen.
 * Nur ergänzend (docs/contract/termine.md 3):
 * - `at-0` (Same-Day) in das 0,5-AT-Profil (kein eigenes Profil, Entscheidung des Benutzers), `express` ins 3-AT-
 *   und `standard` ins 5-AT-Profil (Mensura-Demokatalog).
 * - Neue Profile 4/6/8 AT (`at-4`/`at-6`/`at-8`), Annahmeschluss leer (= Standard 11:30), ohne Grenzen, an der
 *   internen Produktion und an Comdatek. `at-7` bekommt nichts.
 *
 * Schutz der Daten des Benutzers: Ein Wert wird nur an ein Profil gehängt, dessen Schlüssel und Produktionstage noch
 * den Startwerten entsprechen. Kein Profil-Schlüssel und kein Mensura-Wert wird je Quelle doppelt angelegt. Quellen
 * ohne Profile (bewusst geleert) bleiben unberührt. Mehrfach ausführbar.
 */
class Migration1797811200CompleteProductionProfiles extends MigrationStep
{
    /** Profil-Schlüssel => [Produktionstage, zusätzliche Mensura-Werte] */
    public const EXTRA_KEYS = [
        '0.5' => [0.5, ['at-0']],
        '3' => [3, ['express']],
        '5' => [5, ['standard']],
    ];

    /** Neue Profile: Schlüssel => [Name, Produktionstage, Mensura-Werte] */
    public const NEW_PROFILES = [
        '4' => ['4 Arbeitstage', 4, ['at-4']],
        '6' => ['6 Arbeitstage', 6, ['at-6']],
        '8' => ['8 Arbeitstage', 8, ['at-8']],
    ];

    public function getCreationTimestamp(): int
    {
        return 1797811200;
    }

    public function update(Connection $connection): void
    {
        $hasTable = $connection->fetchOne("SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ld_vectura_production_profile'");
        if ($hasTable === false) {
            return;
        }

        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        foreach ($this->sources($connection) as $sourceId) {
            $rows = $connection->fetchAllAssociative(
                'SELECT `id`, `key`, `production_days`, `delivery_keys`, `position` FROM `ld_vectura_production_profile` WHERE `source_id` = :id',
                ['id' => $sourceId],
            );
            $existing = [];
            foreach ($rows as $row) {
                $keys = \is_string($row['delivery_keys']) ? json_decode($row['delivery_keys'], true) : [];
                $existing[] = [
                    'id' => $row['id'],
                    'key' => (string) $row['key'],
                    'productionDays' => (float) $row['production_days'],
                    'deliveryKeys' => \is_array($keys) ? array_values(array_filter($keys, 'is_string')) : [],
                    'position' => (int) $row['position'],
                ];
            }

            $plan = self::plan($existing);
            foreach ($plan['update'] as $update) {
                $connection->executeStatement(
                    'UPDATE `ld_vectura_production_profile` SET `delivery_keys` = :keys, `updated_at` = :now WHERE `id` = :id',
                    ['keys' => json_encode($update['deliveryKeys'], \JSON_THROW_ON_ERROR), 'now' => $now, 'id' => $update['id']],
                );
            }
            foreach ($plan['insert'] as $insert) {
                $connection->executeStatement(
                    'INSERT IGNORE INTO `ld_vectura_production_profile` (`id`, `source_id`, `key`, `name`, `production_days`, `delivery_keys`, `position`, `active`, `created_at`)
                     VALUES (:id, :source, :key, :name, :days, :keys, :position, 1, :now)',
                    [
                        'id' => Uuid::randomBytes(),
                        'source' => $sourceId,
                        'key' => $insert['key'],
                        'name' => $insert['name'],
                        'days' => $insert['productionDays'],
                        'keys' => json_encode($insert['deliveryKeys'], \JSON_THROW_ON_ERROR),
                        'position' => $insert['position'],
                        'now' => $now,
                    ],
                );
            }
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Was je Quelle zu ergänzen ist (reine Funktion, getestet in ProfileCompletionTest).
     *
     * @param list<array{id: string, key: string, productionDays: float, deliveryKeys: list<string>, position: int}> $existing
     *
     * @return array{update: list<array{id: string, deliveryKeys: list<string>}>, insert: list<array{key: string, name: string, productionDays: float, deliveryKeys: list<string>, position: int}>}
     */
    public static function plan(array $existing): array
    {
        $plan = ['update' => [], 'insert' => []];
        if ($existing === []) {
            return $plan;
        }

        $used = [];
        $keys = [];
        foreach ($existing as $profile) {
            $keys[$profile['key']] = true;
            foreach ($profile['deliveryKeys'] as $deliveryKey) {
                $used[trim($deliveryKey)] = true;
            }
        }

        foreach ($existing as $profile) {
            [$days, $extra] = self::EXTRA_KEYS[$profile['key']] ?? [null, []];
            if ($days === null || abs($profile['productionDays'] - $days) > 0.001) {
                continue;
            }
            $add = array_values(array_filter($extra, static fn (string $k): bool => !isset($used[$k])));
            if ($add === []) {
                continue;
            }
            foreach ($add as $k) {
                $used[$k] = true;
            }
            $plan['update'][] = ['id' => $profile['id'], 'deliveryKeys' => [...$profile['deliveryKeys'], ...$add]];
        }

        $all = $existing;
        foreach (self::NEW_PROFILES as $key => [$name, $days, $deliveryKeys]) {
            $key = (string) $key;
            $add = array_values(array_filter($deliveryKeys, static fn (string $k): bool => !isset($used[$k])));
            if (isset($keys[$key]) || $add === []) {
                continue;
            }
            $profile = ['key' => $key, 'name' => $name, 'productionDays' => (float) $days, 'deliveryKeys' => $add, 'position' => self::position($all, (float) $days)];
            $plan['insert'][] = $profile;
            $all[] = $profile;
            $keys[$key] = true;
            foreach ($add as $k) {
                $used[$k] = true;
            }
        }

        return $plan;
    }

    /**
     * Position zwischen den Profilen mit weniger und mehr Produktionstagen, sonst hinten.
     *
     * @param list<array{productionDays: float, position: int}> $profiles
     */
    private static function position(array $profiles, float $days): int
    {
        $before = null;
        $after = null;
        $max = 0;
        foreach ($profiles as $profile) {
            $max = max($max, $profile['position']);
            if ($profile['productionDays'] < $days) {
                $before = max($before ?? $profile['position'], $profile['position']);
            } elseif ($profile['productionDays'] > $days) {
                $after = min($after ?? $profile['position'], $profile['position']);
            }
        }

        if ($after === null) {
            return $max + 10;
        }
        $before ??= $after - 10;
        if ($after - $before > 1) {
            return intdiv($before + $after, 2);
        }

        return $before + 1;
    }

    /**
     * Interne Produktion (Startquelle bzw. Standardquelle vom Typ intern) und Comdatek, je einmal.
     *
     * @return list<string>
     */
    private function sources(Connection $connection): array
    {
        $internal = $connection->fetchOne('SELECT `id` FROM `ld_vectura_source` WHERE `id` = :id', ['id' => self::id(Migration1796083200CreateZoneCarrierSourceTables::SOURCE_INTERNAL)])
            ?: $connection->fetchOne("SELECT `id` FROM `ld_vectura_source` WHERE `type` = 'internal' ORDER BY `is_default` DESC, `created_at` LIMIT 1");
        // wie Migration1797724800: zuerst nach Name, sonst die dort angelegte Quelle
        $comdatek = $connection->fetchOne("SELECT `id` FROM `ld_vectura_source` WHERE `name` LIKE 'Comdatek%' ORDER BY `created_at` LIMIT 1")
            ?: $connection->fetchOne('SELECT `id` FROM `ld_vectura_source` WHERE `id` = :id', ['id' => self::id(Migration1797724800CreateScheduleTables::SOURCE_COMDATEK)]);

        return array_values(array_unique(array_filter([$internal, $comdatek], 'is_string')));
    }

    private static function id(string $name): string
    {
        return Uuid::fromHexToBytes(Uuid::fromStringToHex($name));
    }
}
