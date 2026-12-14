<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Station;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Stationen Stufe 5 (Ordo-Vertrag 1.25, 5.16.4): Vectura hört lose auf Ordos `ordo.home_tiles.collect` (nur der Name, Typ-Hinweis
 * `object`). Ohne Ordo kommt das Ereignis nie. Fehler landen im Log; Ordos übrige Kacheln bleiben.
 */
class StationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly HomeTileService $homeTiles,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [HomeTileRules::EVENT => 'onHomeTiles'];
    }

    public function onHomeTiles(object $event): void
    {
        try {
            $this->homeTiles->collect($event);
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Kacheln der Startseite nicht geliefert', ['exception' => $e->getMessage()]);
        }
    }
}
