<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

/**
 * Abholmail: Gruß „Lohndruckerei.eu“ wie in den übrigen Mails des Shops (Testtag, Ersatzmail) und Begrüßung ohne Herr/Frau bei Firmen.
 * Aktualisiert werden nur Übersetzungen, die genau einer ausgelieferten Fassung entsprechen (`PREVIOUS_VERSIONS`); angepasste bleiben.
 */
class Migration1798416060PickupReadyMailSignature extends Migration1797120000PickupReadyMailOrderNumber
{
    public function getCreationTimestamp(): int
    {
        return 1798416060;
    }
}
