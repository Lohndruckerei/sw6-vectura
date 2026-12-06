<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail: Der Satz „Den aktuellen Stand sehen Sie über den Link beim Versanddienstleister“ steht nur noch, wenn es
 * mindestens einen Tracking-Link gibt (Fehler aus dem Opus-Test N6a, 06.12.2026: bei unbekanntem Carrier stand er ohne
 * Link da). Gleiche Regel wie Migration1796601600ShipmentMailPositions: aktualisiert werden nur Übersetzungen, die
 * genau einer ausgelieferten Fassung entsprechen (`ShipmentMailContent::PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1797033600ShipmentMailTrackingHint extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1797033600;
    }
}
