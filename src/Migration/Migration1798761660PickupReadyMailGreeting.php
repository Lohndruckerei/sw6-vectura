<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Abholmail: Begrüßung „Guten Tag Vorname Nachname,“ wie in allen Ordo-Mails (Benutzer 22.12.2026, vec-ANREDE/F17).
 * Aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung entsprechen (`PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1798761660PickupReadyMailGreeting extends Migration1797120000PickupReadyMailOrderNumber
{
    public function getCreationTimestamp(): int
    {
        return 1798761660;
    }
}
