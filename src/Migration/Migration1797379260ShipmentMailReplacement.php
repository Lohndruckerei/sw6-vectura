<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail: Ersatzsendung zu einer Reklamation (`shipment.complaintId`, Vertrag sendungen.md 7.5, Benutzer vec-25-1 a)
 * mit Betreff und Zeile „Ersatzlieferung zu Reklamation …“. Gleiche Regel wie Migration1796601600ShipmentMailPositions:
 * aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung entsprechen
 * (`ShipmentMailContent::PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1797379260ShipmentMailReplacement extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1797379260;
    }
}
