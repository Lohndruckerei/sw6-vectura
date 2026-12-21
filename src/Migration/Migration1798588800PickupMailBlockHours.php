<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Abholungs-Block der Bestellbestätigung, Fassung 4 (Gesamttest G-22): zusätzlich die Zeile „Öffnungszeiten“ aus dem Schnappschuss
 * `ld_vectura_pickup.hours` (Plugin-Konfiguration `pickupHours`, beim Bestellabschluss festgehalten).
 *
 * Gleiche Regeln wie Migration1796774400 (nur nie bearbeitete Übersetzungen, nur unveränderte ältere Blöcke).
 */
class Migration1798588800PickupMailBlockHours extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798588800;
    }

    public function update(Connection $connection): void
    {
        (new Migration1796774400PickupMailBlockVersion2())->update($connection);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
