<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Abholungs-Block der Bestellbestätigung, Fassung 3 (Testbericht 04.12.2026, F7, zweite Runde): Der Hinweis entfällt,
 * sobald die Versandart eine Beschreibung hat; die Vorlage zeigt sie direkt darüber.
 *
 * Gleiche Regeln wie Migration1796774400 (nur nie bearbeitete Übersetzungen, nur unveränderte ältere Blöcke); nötig für
 * Shops, in denen jene schon mit Fassung 2 gelaufen ist. Sonst ist nichts zu tun.
 */
class Migration1796860800PickupMailBlockVersion3 extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796860800;
    }

    public function update(Connection $connection): void
    {
        (new Migration1796774400PickupMailBlockVersion2())->update($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
