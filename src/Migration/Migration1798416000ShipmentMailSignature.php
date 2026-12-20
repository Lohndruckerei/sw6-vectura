<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Versandmail: Gruß „Lohndruckerei.eu“ wie in den übrigen Mails des Shops (Testtag, Ersatzmail) und Begrüßung ohne Herr/Frau bei Firmen.
 * Aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung entsprechen (`PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1798416000ShipmentMailSignature extends Migration1796601600ShipmentMailPositions
{
    public function getCreationTimestamp(): int
    {
        return 1798416000;
    }
}
