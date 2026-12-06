<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail: Positionen „weiteres Paket ohne Stückzahl“ (`quantityUnknown`, Benutzer vec-22-1 b, 06.12.2026) stehen
 * ohne Menge da („weiteres Paket zu: …“ / „additional parcel for: …“). Gleiche Regel wie
 * Migration1796601600ShipmentMailPositions: aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung
 * entsprechen (`ShipmentMailContent::PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1797206400ShipmentMailQuantityUnknown extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1797206400;
    }
}
