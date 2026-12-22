<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail: Begrüßung „Guten Tag Vorname Nachname,“ wie in allen Ordo-Mails (Benutzer 22.12.2026, vec-ANREDE/F17), ohne „Sehr geehrter Herr …“.
 * Aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung entsprechen (`PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1798761600ShipmentMailGreeting extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1798761600;
    }
}
