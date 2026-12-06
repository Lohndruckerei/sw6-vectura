<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Mail „Abholbereit“, Fassung 3: jede Position mit Positionsnummer „Best.-Nr. - Pos.“ vorweg (Vertrag sendungen.md 5.5,
 * Benutzer vec-24-1 b). Gleiche Regel wie Migration1797120000PickupReadyMailOrderNumber: aktualisiert werden nur
 * Übersetzungen, die genau einer ausgelieferten Fassung entsprechen (`PickupReadyMailContent::PREVIOUS_VERSIONS`).
 */
class Migration1797292860PickupReadyMailPositionNumber extends Migration1797120000PickupReadyMailOrderNumber
{
    public function getCreationTimestamp(): int
    {
        return 1797292860;
    }
}
