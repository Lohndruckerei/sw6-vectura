<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Station;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use Lohndruckerei\Vectura\Service\Dispatch\OutboxService;
use Lohndruckerei\Vectura\Service\Returns\ReturnInboxService;
use Shopware\Core\Framework\Context;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, 5.16.4): Vecturas Kacheln für `ordo.home_tiles.collect`. Regeln in HomeTileRules.
 * Vectura hört nur auf den Namen (Typ-Hinweis `object`, keine Ordo-Klasse) und liefert nur Kacheln, wenn die Startseite eigene Stationen
 * hat und der Benutzer `ld_vectura.viewer` hat. **Eine** Positionsabfrage für beide Bereiche und alle Stationen, eine Zählung für
 * „Paketscheine heute“ (DispatchLoader::homeData).
 */
class HomeTileService
{
    public function __construct(
        private readonly DispatchLoader $loader,
        private readonly OutboxService $outbox,
        private readonly ?ReturnInboxService $returns = null,
    ) {
    }

    public function collect(object $event): void
    {
        if (!method_exists($event, 'getStations') || !method_exists($event, 'addTile') || !method_exists($event, 'getContext')) {
            return;
        }
        $own = HomeTileRules::ownStations((array) $event->getStations());
        if ($own === []) {
            return;
        }
        $context = $event->getContext();
        if (!$context instanceof Context || !$context->isAllowed(HomeTileRules::PRIVILEGE)) {
            return;
        }
        $zone = method_exists($event, 'getTimeZone') && $event->getTimeZone() instanceof \DateTimeZone
            ? $event->getTimeZone() : new \DateTimeZone(DispatchLoader::TIMEZONE);
        $today = (new \DateTimeImmutable('now', $zone))->format('Y-m-d');

        $data = $this->loader->homeData($today, $this->outbox->isActive());
        $tally = HomeTileRules::tally($data['ship'], $data['pickup']);
        foreach (HomeTileRules::tiles($tally, $data['shippedToday']) as ['tile' => $tile, 'section' => $section]) {
            $event->addTile($tile, null, $section);
        }
        foreach (HomeTileRules::stationTiles($own, $tally) as ['stationId' => $stationId, 'tile' => $tile]) {
            $event->addTile($tile, $stationId);
        }
        // Stufe 6: „Retouren erwartet“ an der Station „Retouren-Eingang“, eine Zählung
        if ($this->returns !== null && HomeTileRules::hasReturnStation($own)) {
            foreach (HomeTileRules::returnTiles($own, $this->returns->countExpected()) as ['stationId' => $stationId, 'tile' => $tile]) {
                $event->addTile($tile, $stationId);
            }
        }
    }
}
