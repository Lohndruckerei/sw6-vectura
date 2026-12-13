<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

use Lohndruckerei\Vectura\Event\PickupChangedEvent;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\DataAbstractionLayer\Write\Command\ChangeSet;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Rechenteil zum Wechsel der Versandart im Admin (PickupChangeSubscriber), reine PHP-Klasse:
 * Wechsel erkennen (ChangeSet von `order_delivery.shipping_method_id`), Vertrags-Inhalt von `ld_vectura.pickup.changed`
 * und den Vermerk `order.customFields.ld_vectura_pickup_changed` für die Administration bilden.
 */
final class PickupChange
{
    /** Vermerk für die Administration: Wechsel nach Sendungen bzw. „Abholbereit“, bitte prüfen */
    public const NOTE_FIELD = 'ld_vectura_pickup_changed';

    /** Merker, dass Vectura „Abholbereit“ ausgelöst hat (PickupReadySubscriber) */
    public const READY_FIELD = 'ld_vectura_pickup_ready';

    public const NOTE_SCHEMA = 1;

    /**
     * Versandart vorher/nachher aus dem ChangeSet einer Lieferung, null = Versandart nicht geändert.
     *
     * @return array{before: ?string, after: ?string}|null IDs als Hex
     */
    public static function fromChangeSet(?ChangeSet $changeSet): ?array
    {
        if ($changeSet === null || !$changeSet->hasChanged('shipping_method_id')) {
            return null;
        }

        return [
            'before' => self::hex($changeSet->getBefore('shipping_method_id')),
            'after' => self::hex($changeSet->getAfter('shipping_method_id')),
        ];
    }

    /**
     * Echter Wechsel zwischen „Abholung“ und Versand? Wechsel zwischen zwei Versandarten (DHL → UPS) zählt nicht.
     */
    public static function isSwitch(?string $before, ?string $after): bool
    {
        return PickupSnapshot::isPickupMethod($before) !== PickupSnapshot::isPickupMethod($after);
    }

    /**
     * Vermerk für die Administration, null = nichts zu prüfen (keine nicht stornierten Sendungen, kein „Abholbereit“).
     *
     * @return array{schema: int, at: string, pickup: bool, previous: bool, hadShipments: bool, pickupReady: bool}|null
     */
    public static function note(\DateTimeInterface $at, bool $pickup, bool $previous, bool $hadShipments, bool $pickupReady): ?array
    {
        if (!$hadShipments && !$pickupReady) {
            return null;
        }

        return [
            'schema' => self::NOTE_SCHEMA,
            'at' => $at->format(\DATE_ATOM),
            'pickup' => $pickup,
            'previous' => $previous,
            'hadShipments' => $hadShipments,
            'pickupReady' => $pickupReady,
        ];
    }

    /**
     * Inhalt von `ld_vectura.pickup.changed` (Vertrag, schema 1).
     *
     * @param array<string, mixed>|null $pickupData neuer Inhalt von `ld_vectura_pickup`, null = weg von Abholung
     *
     * @return array<string, mixed>
     */
    public static function payload(string $eventId, OrderEntity $order, string $orderDeliveryId, bool $pickup, bool $previous, ?array $pickupData, \DateTimeInterface $occurredAt): array
    {
        $orderNumber = $order->getVars()['orderNumber'] ?? null;

        return [
            'schema' => PickupChangedEvent::SCHEMA,
            'eventId' => $eventId,
            'orderId' => $order->getId(),
            'orderNumber' => \is_string($orderNumber) ? $orderNumber : null,
            'orderDeliveryId' => $orderDeliveryId,
            'pickup' => $pickup,
            'previous' => $previous,
            'pickupData' => $pickup ? $pickupData : null,
            'occurredAt' => $occurredAt->format(\DATE_ATOM),
        ];
    }

    /**
     * Merker „Abholbereit ausgelöst“: Zeitpunkt der letzten Meldung und die gemeldeten Gruppen.
     *
     * @param array<string, mixed>|null $current bisheriger Wert
     * @param list<string>|null $lineItemIds gemeldete Positionen aus dem Ausgangskorb (Stufe 4), null = ganze Gruppe (Opus)
     *
     * @return array{at: string, groupKeys: list<string>, lineItemIds?: list<string>}
     */
    public static function readyMarker(?array $current, ?string $groupKey, \DateTimeInterface $at, ?array $lineItemIds = null): array
    {
        $groupKeys = [];
        foreach (\is_array($current['groupKeys'] ?? null) ? $current['groupKeys'] : [] as $key) {
            if (\is_string($key)) {
                $groupKeys[] = $key;
            }
        }
        if ($groupKey !== null && !\in_array($groupKey, $groupKeys, true)) {
            $groupKeys[] = $groupKey;
        }

        $marker = ['at' => $at->format(\DATE_ATOM), 'groupKeys' => $groupKeys];
        // Ausgangskorb (Stufe 4): gemeldete Positionen sammeln. Ein Merker ohne Liste (aus Opus) gilt für die ganze Bestellung
        // und bleibt so; erst eine Meldung aus dem Korb an einem neuen Merker führt die Liste.
        if ($lineItemIds !== null && ($current === null || \is_array($current['lineItemIds'] ?? null))) {
            $known = \is_array($current['lineItemIds'] ?? null) ? $current['lineItemIds'] : [];
            $marker['lineItemIds'] = array_values(array_unique(array_merge(
                array_filter($known, 'is_string'),
                array_map('strtolower', array_filter($lineItemIds, 'is_string'))
            )));
        } elseif (\is_array($current['lineItemIds'] ?? null)) {
            $marker['lineItemIds'] = $current['lineItemIds'];
        }

        return $marker;
    }

    private static function hex(mixed $value): ?string
    {
        if (!\is_string($value) || $value === '') {
            return null;
        }
        if (\strlen($value) === 16) {
            return Uuid::fromBytesToHex($value);
        }

        return Uuid::isValid($value) ? strtolower($value) : null;
    }
}
