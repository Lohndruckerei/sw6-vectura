<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail: jede Position mit Positionsnummer „Best.-Nr. - Pos.“ vorweg, z. B. „269453 - 1: 2 × Aluverbund“
 * (Vertrag sendungen.md 5.5, Benutzer vec-24-1 b). Gleiche Regel wie Migration1796601600ShipmentMailPositions:
 * aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung entsprechen
 * (`ShipmentMailContent::PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1797292800ShipmentMailPositionNumber extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1797292800;
    }
}
