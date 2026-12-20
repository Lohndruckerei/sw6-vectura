<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Abholmail: Zeile „Öffnungszeiten“ unter der Abholadresse (Wert aus der Plugin-Konfiguration `pickupHours`, Vorgabe Mo–Fr 9–16 Uhr).
 * Aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung entsprechen (`PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1798502400PickupReadyMailHours extends Migration1797120000PickupReadyMailOrderNumber
{
    public function getCreationTimestamp(): int
    {
        return 1798502400;
    }
}
