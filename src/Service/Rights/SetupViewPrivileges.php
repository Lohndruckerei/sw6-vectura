<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Rights;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * Leserechte hinter `ld_vectura.setup_view` (Ordo-Vertrag 1.50.1, admin-api.md 5.29.2 Punkt 6): Die Administration trägt sie beim
 * Speichern einer Rolle selbst ein; vergibt Ordo (Arbeitsplatz-Rollen) oder ein Skript nur den Schlüssel, ergänzt Vectura sie hier,
 * damit die Einrichtung nicht mit 403 lädt. Nur hinzufügen, nie entfernen. Die Liste gleicht `setup_view` in `module/ld-vectura/acl/index.js`.
 */
final class SetupViewPrivileges
{
    public const KEY = 'ld_vectura.setup_view';

    private const ENTITIES = [
        'ld_vectura_zone', 'ld_vectura_carrier', 'ld_vectura_source', 'ld_vectura_tariff', 'ld_vectura_calendar',
        'ld_vectura_zone_country', 'ld_vectura_source_carrier', 'ld_vectura_format_tier', 'ld_vectura_production_profile',
    ];

    /** @return list<string> */
    public static function privileges(): array
    {
        return [
            ...array_map(static fn (string $entity): string => $entity . ':read', self::ENTITIES),
            'country:read', 'shipping_method:read', 'ld_supplier:read', 'sales_channel:read',
            'user_config:read', 'user_config:create', 'user_config:update',
        ];
    }

    /**
     * @param list<mixed> $current
     *
     * @return list<string> fehlende Rechte; leer, wenn die Rolle den Schlüssel nicht hat oder alles da ist
     */
    public static function missing(array $current): array
    {
        if (!\in_array(self::KEY, $current, true)) {
            return [];
        }

        return array_values(array_diff(self::privileges(), $current));
    }

    /**
     * Ergänzt in allen (bzw. den genannten) Rollen mit dem Schlüssel die fehlenden Rechte, direkt per SQL (kein neues
     * `acl_role.written`). Gibt die Zahl geänderter Rollen zurück.
     *
     * @param list<string>|null $roleIds Hex-IDs; null = alle Rollen
     */
    public static function complete(Connection $connection, ?array $roleIds = null, ?\Psr\Log\LoggerInterface $logger = null): int
    {
        $sql = 'SELECT LOWER(HEX(`id`)), `privileges` FROM `acl_role` WHERE JSON_CONTAINS(`privileges`, :key)';
        $params = ['key' => json_encode(self::KEY, \JSON_THROW_ON_ERROR)];
        $types = [];
        if ($roleIds !== null) {
            $roleIds = array_values(array_filter($roleIds, static fn (string $id): bool => preg_match('/^[0-9a-f]{32}$/i', $id) === 1));
            if ($roleIds === []) {
                return 0;
            }
            $sql .= ' AND `id` IN (:ids)';
            $params['ids'] = array_map(static fn (string $id): string => (string) hex2bin($id), $roleIds);
            $types['ids'] = ArrayParameterType::BINARY;
        }

        $changed = 0;
        foreach ($connection->fetchAllKeyValue($sql, $params, $types) as $id => $json) {
            try {
                $current = json_decode((string) $json, true, 512, \JSON_THROW_ON_ERROR);
                if (!\is_array($current)) {
                    continue;
                }
                $missing = self::missing(array_values($current));
                if ($missing === []) {
                    continue;
                }
                $connection->executeStatement(
                    'UPDATE `acl_role` SET `privileges` = :privileges, `updated_at` = NOW(3) WHERE `id` = :id',
                    ['privileges' => json_encode([...array_values($current), ...$missing], \JSON_THROW_ON_ERROR), 'id' => hex2bin((string) $id)],
                );
                ++$changed;
            } catch (\Throwable $e) {
                // Ordo-Vertrag 5.29.2 Punkt 7: Fehler je Rolle abfangen und loggen, nie den Vorgang abbrechen
                $logger?->error('LdVectura: Leserechte der Rolle ' . $id . ' nicht ergänzt: ' . $e->getMessage());
            }
        }

        return $changed;
    }
}
