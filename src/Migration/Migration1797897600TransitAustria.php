<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Laufzeit Österreich (Entscheidung des Benutzers vom 08.12.2026, vec-34-1 b): 3 Werktage an den Start-Versandquellen
 * „Interne Produktion“ und „Comdatek“, damit der Liefertermin auch für Lieferadressen in Österreich rechnet.
 *
 * Nur ergänzend: Fehlt die Zone Österreich oder eine Quelle (vom Benutzer gelöscht), passiert nichts; hat die Quelle
 * schon eine Laufzeit für Österreich (im Admin gepflegt), bleibt sie unverändert. Wiederholbar.
 */
class Migration1797897600TransitAustria extends MigrationStep
{
    private const ZONE_AT = 'vectura.zone.at';

    private const SOURCES = ['vectura.source.internal', 'vectura.source.comdatek'];

    private const DAYS = 3;

    public function getCreationTimestamp(): int
    {
        return 1797897600;
    }

    public function update(Connection $connection): void
    {
        $zoneHex = Uuid::fromStringToHex(self::ZONE_AT);
        $zoneExists = $connection->fetchOne('SELECT 1 FROM `ld_vectura_zone` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($zoneHex)]);
        if ($zoneExists === false) {
            return;
        }

        foreach (self::SOURCES as $key) {
            $sourceId = Uuid::fromHexToBytes(Uuid::fromStringToHex($key));
            $raw = $connection->fetchOne('SELECT `transit_days` FROM `ld_vectura_source` WHERE `id` = :id', ['id' => $sourceId]);
            if ($raw === false) {
                continue;
            }
            $transit = \is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
            if (!\is_array($transit)) {
                $transit = [];
            }
            if (\array_key_exists($zoneHex, $transit)) {
                continue;
            }
            $transit[$zoneHex] = ['min' => self::DAYS, 'max' => self::DAYS];
            $connection->executeStatement(
                'UPDATE `ld_vectura_source` SET `transit_days` = :transit WHERE `id` = :id',
                ['transit' => json_encode($transit, \JSON_THROW_ON_ERROR), 'id' => $sourceId],
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
