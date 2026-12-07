<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail, Textfassung: Zeilenumbruch nach der ersten Zeile (Ersatzlieferung bzw. „ist unterwegs“), Fund aus dem
 * Shop-Test kern/reklamation (Bestellung 10366). Gleiche Regel wie Migration1796601600ShipmentMailPositions: nur
 * unveränderte Vorlagen (`ShipmentMailContent::PREVIOUS_VERSIONS`).
 */
class Migration1797465600ShipmentMailReplacementLineBreak extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1797465600;
    }
}
