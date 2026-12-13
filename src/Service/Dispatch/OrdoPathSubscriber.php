<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Auftragsweg (Ordo-Vertrag 1.22, 5.13.2; Stufe 4): Vectura meldet im Abschnitt `shipping` den letzten Schritt „Paketschein“ bzw.
 * „Abholung“ (Verpackung meldet Opus). Hört nur auf den Ereignisnamen `ordo.position_path.collect` (keine Ordo-Klassen).
 *
 * Zustand aus dem Ordo-Status der Position: `ready_to_ship` → current (liegt im Ausgangskorb), `shipped`/`delivered` → done,
 * sonst planned; storniert → kein Schritt. Keine Aktionen (Paketschein und Teillieferung laufen im Ausgangskorb).
 */
final class OrdoPathSubscriber implements EventSubscriberInterface
{
    public const EVENT = 'ordo.position_path.collect';
    public const TYPE_SHIP = 'list:ld.vectura.dispatch/ship';
    public const TYPE_PICKUP = 'list:ld.vectura.dispatch/pickup';

    public function __construct(
        private readonly DispatchLoader $loader,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [self::EVENT => 'onCollect'];
    }

    public function onCollect(object $event): void
    {
        if (!method_exists($event, 'getPositions') || !method_exists($event, 'addSteps') || !method_exists($event, 'getOrderId')) {
            return;
        }
        try {
            $orderId = $event->getOrderId();
            $pickup = \is_string($orderId) && $this->loader->isPickupOrder($orderId);
            $type = $pickup ? self::TYPE_PICKUP : self::TYPE_SHIP;
            $stations = method_exists($event, 'getStations') ? (array) $event->getStations($type) : [];
            $stationIds = array_values(array_filter(array_map(static fn ($s): ?string => \is_array($s) && \is_string($s['id'] ?? null) ? $s['id'] : null, $stations)));
            foreach ($event->getPositions() as $position) {
                $step = self::step(\is_array($position) ? $position : [], $pickup, $stationIds);
                if ($step !== null) {
                    $event->addSteps('vectura', 'shipping', (string) $position['positionId'], [$step]);
                }
            }
        } catch (\Throwable $e) {
            // Ein Fehler hier darf den Weg nicht abbrechen; Ordo nimmt dann seinen Rückfall
            $this->logger->warning('LdVectura: Auftragsweg nicht gemeldet: ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $position `{positionId, state, …}` aus Ordo
     * @param list<string> $stationIds
     *
     * @return array<string, mixed>|null
     */
    public static function step(array $position, bool $pickup, array $stationIds): ?array
    {
        $state = \is_string($position['state'] ?? null) ? $position['state'] : '';
        if (!\is_string($position['positionId'] ?? null) || $state === 'cancelled') {
            return null;
        }
        $stepState = match ($state) {
            'ready_to_ship' => 'current',
            'shipped', 'delivered' => 'done',
            default => 'planned',
        };

        return [
            'key' => $pickup ? 'vectura:pickup' : 'vectura:label',
            'label' => $pickup ? ['de-DE' => 'Abholung', 'en-GB' => 'Pickup'] : ['de-DE' => 'Paketschein', 'en-GB' => 'Shipping label'],
            'state' => $stepState,
            'stationTypeKey' => $pickup ? self::TYPE_PICKUP : self::TYPE_SHIP,
            'stationIds' => $stationIds,
            'actions' => [],
            'skippable' => false,
        ];
    }
}
