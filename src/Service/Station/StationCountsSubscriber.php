<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Station;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use Lohndruckerei\Vectura\Service\Dispatch\OutboxService;
use Lohndruckerei\Vectura\Service\Returns\ReturnInboxService;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Zählvertrag (Ordo-Vertrag 1.44, admin-api.md 5.27): Vectura hört lose auf Ordos `ordo.station_counts.collect` (nur der Name, Typ-Hinweis
 * `object`) und liefert je eigener Station „zu tun“ und „Info“ aus derselben Abfrage wie die Liste. Ohne Ordo kommt das Ereignis nie;
 * der Browser-`counts` der Leiste bleibt als Übergang. Zuordnung über das Ende des `typeKey` (`…/ship`, `…/pickup`, `…/done`, `…/returns`).
 *
 * Zählregel (Benutzer 22.12.2026, A-2): Zu versenden, Abholung und erwartete Retouren sind zu tun; „Heute versendet“ ist Info.
 */
class StationCountsSubscriber implements EventSubscriberInterface
{
    public const EVENT = 'ordo.station_counts.collect';

    public function __construct(
        private readonly DispatchLoader $loader,
        private readonly OutboxService $outbox,
        private readonly ReturnInboxService $returns,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'onCollect'];
    }

    public function onCollect(object $event): void
    {
        try {
            $mine = array_filter($event->getStations(), static fn (array $station): bool => ($station['plugin'] ?? null) === 'vectura');
            if ($mine === [] || !$event->getContext()->isAllowed('ld_vectura.viewer')) {
                return;
            }
            $areas = [];
            foreach ($mine as $station) {
                $area = self::areaOf((string) ($station['typeKey'] ?? ''));
                if ($area !== null) {
                    $areas[(string) $station['id']] = $area;
                }
            }
            $home = null;
            $cache = [];
            foreach ($areas as $id => $area) {
                $cache[$area] ??= $this->count($area, $home);
                [$todo, $info, $warn] = $cache[$area];
                $event->setCount($id, $todo, $info, $warn);
            }
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Stationszahlen nicht geliefert', ['exception' => $e->getMessage()]);
        }
    }

    public static function areaOf(string $typeKey): ?string
    {
        foreach (['ship', 'pickup', 'done', 'returns'] as $area) {
            if (str_ends_with($typeKey, '/' . $area)) {
                return $area;
            }
        }

        return null;
    }

    /**
     * @return array{0: ?int, 1: int, 2: int} zu tun, Info, davon dringend
     */
    private function count(string $area, ?array &$home): array
    {
        if ($area === 'done') {
            return [0, (int) ($this->loader->shippedToday()['count'] ?? 0), 0];
        }
        if ($area === 'returns') {
            return [(int) ($this->returns->inbox('')['counts']['expected'] ?? 0), 0, 0];
        }
        // „Zu versenden“ und „Abholung“ aus einer Abfrage (Ordo-Aufruf und Zahlungsprüfung je Bestellung nur einmal, nicht je Bereich)
        $home ??= $this->loader->homeData(DispatchLoader::today(), $this->outbox->isActive());
        $orders = $home[$area] ?? [];
        $overdue = $area === 'ship' ? \count(array_filter($orders, static fn (array $order): bool => ($order['urgency'] ?? null) === 'overdue')) : 0;

        return [\count($orders), 0, $overdue];
    }
}
