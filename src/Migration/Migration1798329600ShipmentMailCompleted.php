<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail: Abschluss-Fassung bei der letzten Sendung („vollständig versandt“, Mail-Wert `orderCompleted`, Testtag B15),
 * „teilweise unterwegs“ bei Teilsendungen, „Nr.“ und Begrüßung ohne Herr/Frau bei Firmen. Gleiche Regel wie
 * Migration1796601600ShipmentMailPositions: aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung
 * entsprechen (`ShipmentMailContent::PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1798329600ShipmentMailCompleted extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1798329600;
    }
}
