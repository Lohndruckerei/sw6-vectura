<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service;

use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportCollection;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportEntity;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\ShipmentFlowEvent;
use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;
use Lohndruckerei\Vectura\Service\Shipment\CarrierResolver;
use Lohndruckerei\Vectura\Service\Shipment\DeliveryStateUpdater;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPayload;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner;
use Lohndruckerei\Vectura\Service\Shipment\TrackingMerger;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Sendungen anlegen und stornieren (docs/contract/sendungen.md, schema 1). Öffentlich, Dienst-ID = Klassenname;
 * prüft keine Vectura-Rechte (das tut der Aufrufer). Schlank nach Benutzerentscheidung 03.12.2026: nur „Versendet“
 * mit Sendungsnummer(n) und Storno, kein Carrier-Status.
 */
class ShipmentService
{
    public const SOURCE_SUPPLIER = 'supplier';
    public const SOURCE_MANUAL = 'manual';
    /** Interne Produktion, Opus „Versand fertig“ (Vertrag Abschnitt 6); Opus erkennt die Erweiterung an dieser Konstante */
    public const SOURCE_INTERNAL = 'internal';

    public const SOURCES = [self::SOURCE_SUPPLIER, self::SOURCE_MANUAL, self::SOURCE_INTERNAL];

    /** Paketschein über LabelService (sendungen.md 11.2); nur intern über registerLabel(), nicht über registerExternal */
    public const SOURCE_LABEL = 'label';

    public const GROUP_KEY_MAX_LENGTH = 64;

    /** Sendungsgruppe ohne Versandquelle (bis die Sendungsgruppen aus KONZEPT 9.1 gebaut sind) */
    public const DEFAULT_GROUP = 'default';

    /**
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<OrderDeliveryCollection> $orderDeliveryRepository
     * @param EntityRepository<DamageReportCollection>|null $damageReportRepository Schadensfälle (sendungen.md 7)
     */
    public function __construct(
        private readonly EntityRepository $shipmentRepository,
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $orderDeliveryRepository,
        private readonly ShipmentStatusProvider $statusProvider,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly ?DeliveryStateUpdater $deliveryState = null,
        private readonly ?EntityRepository $damageReportRepository = null,
    ) {
    }

    /**
     * Sendung anlegen, die außerhalb von Vectura entstanden ist (Versandmeldung über Ordo, Eingabe von Hand).
     * Idempotent über `externalId`: derselbe Schlüssel liefert dieselbe Sendung mit `created = false`, ohne Ereignis.
     * Wiederholung (Vertrag 5.3): stecken alle gemeldeten Nummern schon in einer nicht stornierten Sendung derselben
     * Bestellung, ebenso `created = false` mit Warnung `duplicate_tracking`; fehlende Positionen bzw. Mengen werden an
     * der vorhandenen Sendung nachgetragen und als `shipped` mit `supplement = true` gemeldet (ohne Mail).
     * Danach zieht Vectura den Lieferstatus der Lieferung nach (DeliveryStateUpdater).
     * Kunde benachrichtigen (Vertrag 5.1): `notifyCustomer`, Vorgabe true bei `supplier` und `internal`, false bei `manual`.
     * `groupKey` (Vertrag 1 und 6): Sendungsgruppe des Aufrufers, 1–64 Zeichen, ohne Angabe `default`.
     * Bei `internal` ist `actor` Pflicht (Mitarbeiter, der „Versand fertig“ auslöst).
     *
     * @param array<string, mixed> $input siehe Vertrag Abschnitt 1
     *
     * @return array{shipmentId: string, orderDeliveryId: ?string, groupKey: string, carrierKey: ?string, carrierName: ?string,
     *     trackingCodes: list<string>, trackingUrls: list<string>, created: bool, warnings: list<array<string, mixed>>}
     */
    public function registerExternal(array $input, Context $context): array
    {
        return $this->register($input, $context, false);
    }

    /**
     * Sendung zu einem Paketschein (LabelService, sendungen.md 11.2): wie registerExternal mit `origin = label`, dazu
     * `labelReference` und `labelMediaId`. Vorgabe `notifyCustomer = true` (Vertrag 5.1).
     *
     * @param array<string, mixed> $input wie registerExternal, ohne `source`, mit `labelReference`, `labelMediaId`
     *
     * @return array<string, mixed>
     */
    public function registerLabel(array $input, Context $context): array
    {
        return $this->register(['source' => self::SOURCE_LABEL] + $input, $context, true);
    }

    /**
     * @param array<string, mixed> $input
     *
     * @return array<string, mixed>
     */
    private function register(array $input, Context $context, bool $label): array
    {
        $externalId = \is_string($input['externalId'] ?? null) ? trim($input['externalId']) : '';
        if ($externalId === '') {
            throw ShipmentException::invalidInput('externalId fehlt.');
        }
        $source = $input['source'] ?? null;
        if (!\in_array($source, $label ? [self::SOURCE_LABEL] : self::SOURCES, true)) {
            throw ShipmentException::invalidInput('source muss „supplier“, „manual“ oder „internal“ sein.');
        }
        $groupKey = self::groupKey($input['groupKey'] ?? null);
        if ($source === self::SOURCE_INTERNAL && !\is_array($input['actor'] ?? null)) {
            throw ShipmentException::invalidInput('actor ist bei source „internal“ Pflicht.');
        }
        $requested = self::requestedLineItems($input['lineItems'] ?? null);
        $notify = self::notifyCustomer($input['notifyCustomer'] ?? null, $source);
        // Ersatzsendung zu einer Ordo-Reklamation (sendungen.md 7.5)
        $complaintId = self::complaintText($input['complaintId'] ?? null, 'complaintId', 64);
        $complaintNumber = $complaintId === null ? null : self::complaintText($input['complaintNumber'] ?? null, 'complaintNumber', 100);

        $carrierName = self::carrierName($input['carrierName'] ?? null);

        $existing = $this->findByExternalId($externalId, $context);
        if ($existing !== null) {
            return $this->response($this->fillCarrierName($existing, $carrierName, $context), false, [], $context);
        }

        $orderId = \is_string($input['orderId'] ?? null) ? strtolower(trim($input['orderId'])) : '';
        $order = Uuid::isValid($orderId) ? $this->loadOrder($orderId, $context) : null;
        if ($order === null) {
            throw ShipmentException::orderNotFound($orderId);
        }

        $ordered = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            $ordered[$lineItem->getId()] = $lineItem->getQuantity();
        }
        foreach ($requested as $item) {
            if (!isset($ordered[$item['orderLineItemId']])) {
                throw ShipmentException::lineItemNotFound($item['orderLineItemId']);
            }
        }

        $shipments = $this->statusProvider->shipmentsOfOrder($order->getId(), $context);
        $cleaned = CarrierResolver::cleanCodes(\is_array($input['trackingCodes'] ?? null) ? array_values($input['trackingCodes']) : []);
        $duplicate = self::duplicateOf($shipments, $cleaned['codes'], $complaintId);
        $base = $ordered;
        if ($complaintId !== null) {
            // Ersatz kommt zur Originalmenge dazu: Grundlage ist die Menge der Reklamation, sonst die bestellte Menge
            $base = array_replace($ordered, array_intersect_key($this->complaintQuantities($complaintId, $context), $ordered));
            $complaintNumber ??= $this->complaintNumberOf($complaintId, $context);
        }
        if ($duplicate !== null) {
            $duplicate = $this->fillCarrierName($duplicate, $carrierName, $context);

            return $this->repeated($duplicate, $order, $requested, $base, $shipments, $cleaned['codes'], self::parseTime($input['occurredAt'] ?? null), $context);
        }
        $delivery = self::deliveryFor($order, array_column($requested, 'orderLineItemId'));
        if ($delivery === null) {
            throw ShipmentException::deliveryNotFound($order->getId());
        }

        $plan = ShipmentPlanner::plan($requested, $base, ShipmentPlanner::shippedQuantities(self::rows($shipments), $complaintId));
        if ($complaintId !== null) {
            // Ersatz ist keine Überlieferung (sendungen.md 7.5)
            $plan['warnings'] = [];
        }

        $resolver = $this->statusProvider->carrierResolver($context);
        $carrier = $resolver->resolve(\is_string($input['carrierKey'] ?? null) ? $input['carrierKey'] : null, $cleaned['codes']);
        $warnings = [...$plan['warnings'], ...$cleaned['warnings'], ...$carrier['warnings']];

        $sourceKey = \is_string($input['sourceKey'] ?? null) && trim($input['sourceKey']) !== '' ? trim($input['sourceKey']) : null;
        $actor = self::actorFor($input['actor'] ?? null, $source, $context);
        $occurredAt = self::parseTime($input['occurredAt'] ?? null);
        $shipmentId = Uuid::randomHex();
        $eventId = Uuid::randomHex();

        try {
            $this->system($context, fn (Context $system) => $this->shipmentRepository->create([[
                'id' => $shipmentId,
                'orderId' => $order->getId(),
                'orderVersionId' => $order->getVersionId(),
                'orderDeliveryId' => $delivery->getId(),
                'groupKey' => $groupKey,
                'sourceKey' => $sourceKey,
                'origin' => self::originFor($source),
                'externalId' => $externalId,
                'status' => ShipmentDefinition::STATUS_SHIPPED,
                'lineItems' => $plan['lineItems'],
                'carrierKey' => $carrier['carrierKey'],
                'carrierName' => $carrierName,
                'trackingCodes' => $cleaned['codes'],
                'shippedAt' => $occurredAt,
                'shippedEventId' => $eventId,
                'actor' => $actor,
                'complaintId' => $complaintId,
                'complaintNumber' => $complaintNumber,
                'labelReference' => $label && \is_string($input['labelReference'] ?? null) ? $input['labelReference'] : null,
                'labelMediaId' => $label && \is_string($input['labelMediaId'] ?? null) ? $input['labelMediaId'] : null,
            ]], $system));
        } catch (\Throwable $e) {
            // gleichzeitige Meldung mit demselben externalId: die andere hat gewonnen
            $existing = $this->findByExternalId($externalId, $context);
            if ($existing !== null) {
                return $this->response($existing, false, [], $context);
            }
            throw $e;
        }

        $this->mergeDeliveryCodes($delivery, $cleaned['codes'], [], $context);
        if ($complaintId === null) {
            $this->updateDeliveryState($order, $delivery->getId(), $context);
        }

        $shipment = $this->load($shipmentId, $context);
        $this->dispatch(ShipmentStatusEvent::SHIPPED, $eventId, $occurredAt, $shipment, $order, $resolver, $context, $notify);

        return $this->response($shipment, true, $warnings, $context);
    }

    /**
     * Sendung stornieren (`ld_vectura.shipment.cancelled`). Ihre Sendungsnummern verschwinden aus der Lieferung, soweit
     * keine andere versendete Sendung sie trägt. Schon stornierte Sendungen bleiben unverändert (`cancelled = false`).
     *
     * @param array{reasonCode?: string, reason?: string, customerActionRequired?: bool, actor?: array<string, mixed>, occurredAt?: string} $input
     *
     * @return array{shipmentId: string, cancelled: bool, status: string}
     */
    public function cancel(string $shipmentId, array $input, Context $context): array
    {
        $shipment = Uuid::isValid($shipmentId) ? $this->load($shipmentId, $context, false) : null;
        if ($shipment === null) {
            throw ShipmentException::shipmentNotFound($shipmentId);
        }
        if ($shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED) {
            return ['shipmentId' => $shipment->getId(), 'cancelled' => false, 'status' => $shipment->getStatus()];
        }

        $reasonCode = \is_string($input['reasonCode'] ?? null) && trim($input['reasonCode']) !== '' ? trim($input['reasonCode']) : 'manual';
        $reason = \is_string($input['reason'] ?? null) && trim($input['reason']) !== '' ? trim($input['reason']) : null;
        $occurredAt = self::parseTime($input['occurredAt'] ?? null);
        $eventId = Uuid::randomHex();

        $this->system($context, fn (Context $system) => $this->shipmentRepository->update([[
            'id' => $shipment->getId(),
            'status' => ShipmentDefinition::STATUS_CANCELLED,
            'cancelledAt' => $occurredAt,
            'cancelledEventId' => $eventId,
            'reasonCode' => $reasonCode,
            'reason' => $reason,
            'customerActionRequired' => (bool) ($input['customerActionRequired'] ?? false),
            'cancelActor' => self::actorFor($input['actor'] ?? null, self::SOURCE_MANUAL, $context),
        ]], $system));

        $order = $this->loadOrder($shipment->getOrderId(), $context);
        $shipment = $this->load($shipment->getId(), $context);
        if ($order !== null) {
            $delivery = $order->getDeliveries()?->get((string) $shipment->getOrderDeliveryId());
            if ($delivery !== null) {
                $stillShipped = [];
                foreach ($this->statusProvider->shipmentsOfOrder($order->getId(), $context) as $other) {
                    if ($other->getStatus() === ShipmentDefinition::STATUS_SHIPPED) {
                        $stillShipped = [...$stillShipped, ...($other->getTrackingCodes() ?? [])];
                    }
                }
                $remove = array_values(array_diff(
                    self::keys($shipment->getTrackingCodes() ?? []),
                    self::keys($stillShipped),
                ));
                $this->mergeDeliveryCodes($delivery, [], $remove, $context);
            }
            $this->updateDeliveryState($order, $shipment->getOrderDeliveryId(), $context);
            $this->dispatch(
                ShipmentStatusEvent::CANCELLED,
                $eventId,
                $occurredAt,
                $shipment,
                $order,
                $this->statusProvider->carrierResolver($context),
                $context,
            );
        }

        return ['shipmentId' => $shipment->getId(), 'cancelled' => true, 'status' => $shipment->getStatus()];
    }

    /**
     * Wiederholung (Vertrag 5.3): keine neue Sendung; fehlende Positionen bzw. Mengen an der vorhandenen Sendung
     * nachtragen. Nur dann (Ergänzung 06.12.2026) `ld_vectura.shipment.shipped` für die angehängten Positionen mit
     * `supplement = true`, ohne Flow-Ereignis (keine Kundenmail); sonst kein Ereignis.
     *
     * @param list<array{orderLineItemId: string, quantity: int|null}> $requested
     * @param array<string, int> $ordered
     * @param list<string> $codes
     *
     * @return array{shipmentId: string, orderDeliveryId: ?string, groupKey: string, carrierKey: ?string, carrierName: ?string,
     *     trackingCodes: list<string>, trackingUrls: list<string>, created: bool, warnings: list<array<string, mixed>>}
     */
    /**
     * Wiederholung (sendungen.md 1.1): fehlt der Sendung der freie Name und bringt die Meldung einen mit, trägt Vectura
     * ihn nach, ohne Ereignis. Ein vorhandener Name bleibt.
     */
    private function fillCarrierName(ShipmentEntity $shipment, ?string $carrierName, Context $context): ShipmentEntity
    {
        if ($carrierName === null || $shipment->getCarrierName() !== null) {
            return $shipment;
        }
        $this->system($context, fn (Context $system) => $this->shipmentRepository->update([[
            'id' => $shipment->getId(),
            'carrierName' => $carrierName,
        ]], $system));
        $shipment->setCarrierName($carrierName);

        return $shipment;
    }

    private function repeated(
        ShipmentEntity $shipment,
        OrderEntity $order,
        array $requested,
        array $ordered,
        ShipmentCollection $shipments,
        array $codes,
        \DateTimeImmutable $occurredAt,
        Context $context,
    ): array {
        $supplement = ShipmentPlanner::supplement(
            $requested,
            $shipment->getLineItems(),
            $ordered,
            ShipmentPlanner::shippedQuantities(self::rows($shipments), $shipment->getComplaintId()),
        );
        if ($supplement['added'] !== []) {
            $this->system($context, fn (Context $system) => $this->shipmentRepository->update([[
                'id' => $shipment->getId(),
                'lineItems' => $supplement['lineItems'],
            ]], $system));
            $shipment = $this->load($shipment->getId(), $context);
            $this->updateDeliveryState($order, $shipment->getOrderDeliveryId(), $context);
            $this->dispatch(
                ShipmentStatusEvent::SHIPPED,
                Uuid::randomHex(),
                $occurredAt,
                $shipment,
                $order,
                $this->statusProvider->carrierResolver($context),
                $context,
                false,
                $supplement['added'],
            );
        }

        return $this->response($shipment, false, [[
            'code' => 'duplicate_tracking',
            'shipmentId' => $shipment->getId(),
            'externalId' => $shipment->getExternalId(),
            'trackingCodes' => $codes,
            'addedLineItems' => $supplement['added'],
        ], ...$supplement['warnings']], $context);
    }

    /**
     * `origin` der Sendung aus `source` (Vertrag 1 und 6); der Aufrufer gibt `origin` nicht mit.
     */
    public static function originFor(string $source): string
    {
        return match ($source) {
            self::SOURCE_SUPPLIER => ShipmentDefinition::ORIGIN_SUPPLIER,
            self::SOURCE_INTERNAL => ShipmentDefinition::ORIGIN_INTERNAL,
            self::SOURCE_LABEL => ShipmentDefinition::ORIGIN_LABEL,
            default => ShipmentDefinition::ORIGIN_MANUAL,
        };
    }

    /**
     * Sendungsgruppe (Vertrag 1): 1–64 Zeichen, sonst `invalid_input`; ohne Angabe (null) `default`.
     */
    public static function groupKey(mixed $value): string
    {
        if ($value === null) {
            return self::DEFAULT_GROUP;
        }
        $key = \is_string($value) ? trim($value) : '';
        if ($key === '' || mb_strlen($key) > self::GROUP_KEY_MAX_LENGTH) {
            throw ShipmentException::invalidInput(\sprintf('groupKey muss 1 bis %d Zeichen lang sein.', self::GROUP_KEY_MAX_LENGTH));
        }

        return $key;
    }

    /**
     * Vorgabe nach Herkunft (Vertrag 5.1): Lieferant und interne Produktion benachrichtigen, Eingabe von Hand nur mit
     * Häkchen.
     */
    /**
     * Freier Name des Versanddienstleisters (sendungen.md 1.1): Rand-Leerzeichen weg, leer = null, höchstens 100
     * Zeichen (länger wird gekürzt, nie abgelehnt).
     */
    public static function carrierName(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $name = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);

        return $name === '' ? null : mb_substr($name, 0, 100);
    }

    public static function notifyCustomer(mixed $value, string $source): bool
    {
        if (\is_bool($value)) {
            return $value;
        }
        if (\is_string($value) && \in_array(strtolower(trim($value)), ['1', 'true', '0', 'false'], true)) {
            return \in_array(strtolower(trim($value)), ['1', 'true'], true);
        }
        if (\is_int($value) && \in_array($value, [0, 1], true)) {
            return $value === 1;
        }

        return $source !== self::SOURCE_MANUAL;
    }

    /**
     * Nicht stornierte Sendung, in der alle Nummern schon stecken (Vertrag 5.3); ohne Nummern nie. Verglichen werden
     * nur Sendungen derselben Reklamation bzw. beide ohne (sendungen.md 7.5).
     *
     * @param iterable<ShipmentEntity> $shipments
     * @param list<string> $codes bereinigte, gültige Nummern
     */
    public static function duplicateOf(iterable $shipments, array $codes, ?string $complaintId = null): ?ShipmentEntity
    {
        if ($codes === []) {
            return null;
        }
        $wanted = self::keys($codes);
        foreach ($shipments as $shipment) {
            if ($shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED || $shipment->getComplaintId() !== $complaintId) {
                continue;
            }
            if (array_diff($wanted, self::keys(array_values($shipment->getTrackingCodes() ?? []))) === []) {
                return $shipment;
            }
        }

        return null;
    }

    /**
     * Freitext-Feld der Reklamation (sendungen.md 7.5): null bzw. leer = keine Angabe, sonst 1–$max Zeichen.
     */
    public static function complaintText(mixed $value, string $field, int $max): ?string
    {
        if ($value === null || (\is_string($value) && trim($value) === '')) {
            return null;
        }
        $text = \is_string($value) ? trim($value) : '';
        if ($text === '' || mb_strlen($text) > $max) {
            throw ShipmentException::invalidInput(\sprintf('%s muss 1 bis %d Zeichen lang sein.', $field, $max));
        }

        return $text;
    }

    /**
     * Mengen je Position aus den Schadensfällen derselben Reklamation (sendungen.md 7.5); leer ohne Schadensfall.
     *
     * @return array<string, int>
     */
    private function complaintQuantities(string $complaintId, Context $context): array
    {
        $result = [];
        foreach ($this->damageReports($complaintId, $context) as $report) {
            foreach ($report->getPositions() as $position) {
                $id = \is_array($position) && \is_string($position['orderLineItemId'] ?? null) ? strtolower($position['orderLineItemId']) : null;
                if ($id !== null && is_numeric($position['quantity'] ?? null) && (int) $position['quantity'] > 0) {
                    $result[$id] = max($result[$id] ?? 0, (int) $position['quantity']);
                }
            }
        }

        return $result;
    }

    private function complaintNumberOf(string $complaintId, Context $context): ?string
    {
        foreach ($this->damageReports($complaintId, $context) as $report) {
            if ($report->getComplaintNumber() !== null) {
                return $report->getComplaintNumber();
            }
        }

        return null;
    }

    /**
     * @return iterable<DamageReportEntity>
     */
    private function damageReports(string $complaintId, Context $context): iterable
    {
        if ($this->damageReportRepository === null) {
            return [];
        }

        return $this->damageReportRepository->search(
            (new Criteria())->addFilter(new EqualsFilter('complaintId', $complaintId)),
            $context,
        )->getEntities();
    }

    /**
     * @return list<array{orderLineItemId: string, quantity: int|null}>
     */
    private static function requestedLineItems(mixed $lineItems): array
    {
        if (!\is_array($lineItems) || $lineItems === []) {
            throw ShipmentException::invalidInput('lineItems braucht mindestens eine Position.');
        }
        $result = [];
        foreach ($lineItems as $item) {
            $id = \is_array($item) && \is_string($item['orderLineItemId'] ?? null) ? strtolower(trim($item['orderLineItemId'])) : '';
            if ($id === '') {
                throw ShipmentException::invalidInput('Jede Position braucht orderLineItemId.');
            }
            $quantity = $item['quantity'] ?? null;
            if ($quantity !== null && !is_numeric($quantity)) {
                throw ShipmentException::invalidInput(\sprintf('Menge für Position %s ist keine Zahl.', $id));
            }
            $result[] = ['orderLineItemId' => $id, 'quantity' => $quantity === null ? null : (int) $quantity];
        }

        return $result;
    }

    /**
     * Lieferung der gemeldeten Positionen: die erste Lieferung, die eine davon enthält, sonst die Hauptlieferung.
     *
     * @param list<string> $lineItemIds
     */
    private static function deliveryFor(OrderEntity $order, array $lineItemIds): ?OrderDeliveryEntity
    {
        $deliveries = $order->getDeliveries();
        if ($deliveries === null || $deliveries->count() === 0) {
            return null;
        }
        foreach ($deliveries as $delivery) {
            foreach ($delivery->getPositions() ?? [] as $position) {
                if (\in_array($position->getOrderLineItemId(), $lineItemIds, true)) {
                    return $delivery;
                }
            }
        }
        $primaryId = method_exists($order, 'getPrimaryOrderDeliveryId') ? $order->getPrimaryOrderDeliveryId() : null;

        return ($primaryId !== null ? $deliveries->get($primaryId) : null) ?? $deliveries->first();
    }

    /**
     * @param list<string> $add neue Nummern
     * @param list<string> $removeKeys Vergleichsschlüssel (self::keys) zu entfernender Nummern
     */
    private function mergeDeliveryCodes(OrderDeliveryEntity $delivery, array $add, array $removeKeys, Context $context): void
    {
        $current = array_values($delivery->getTrackingCodes());
        $codes = TrackingMerger::merge($current, $add);
        if ($removeKeys !== []) {
            $codes = array_values(array_filter($codes, static fn (string $code): bool => !\in_array(self::keys([$code])[0], $removeKeys, true)));
        }
        if ($codes === $current) {
            return;
        }
        $this->system($context, fn (Context $system) => $this->orderDeliveryRepository->update(
            [['id' => $delivery->getId(), 'trackingCodes' => $codes]],
            $system,
        ));
    }

    /**
     * Lieferstatus nach Sendung bzw. Storno nachziehen (KONZEPT §6, Vertrag §1 Schritt 2); wirft nie.
     */
    private function updateDeliveryState(OrderEntity $order, ?string $deliveryId, Context $context): void
    {
        $this->deliveryState?->update($order, $deliveryId, $this->statusProvider->shipmentsOfOrder($order->getId(), $context), $context);
    }

    /**
     * Schreiben ohne Vectura-/Bestell-Rechteprüfung des Benutzers (Vertrag: das Recht prüft der Aufrufer); Auslöser und
     * Ereignisse behalten den ursprünglichen Kontext.
     */
    private function system(Context $context, callable $write): void
    {
        $context->scope(Context::SYSTEM_SCOPE, $write);
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string>
     */
    private static function keys(array $codes): array
    {
        return array_map(static fn (string $code): string => strtoupper(preg_replace('/\s+/', '', trim($code)) ?? $code), $codes);
    }

    /**
     * @return array{type: string, userId: ?string, name: ?string}
     */
    private static function actorFor(mixed $input, string $source, Context $context): array
    {
        $actor = ShipmentPayload::actor($input);
        $apiSource = $context->getSource();
        if ($source === self::SOURCE_MANUAL && $actor['userId'] === null
            && $apiSource instanceof AdminApiSource && $apiSource->getUserId() !== null) {
            $actor['type'] = 'user';
            $actor['userId'] = $apiSource->getUserId();
        }
        if ($source === self::SOURCE_MANUAL && $actor['userId'] !== null) {
            $actor['type'] = 'user';
        }

        return $actor;
    }

    private static function parseTime(mixed $value): \DateTimeImmutable
    {
        if (\is_string($value) && trim($value) !== '') {
            try {
                return new \DateTimeImmutable($value);
            } catch (\Exception) {
            }
        }

        return new \DateTimeImmutable();
    }

    /**
     * @return iterable<array{status: string, lineItems: mixed, complaintId: ?string}>
     */
    private static function rows(ShipmentCollection $shipments): iterable
    {
        foreach ($shipments as $shipment) {
            yield ['status' => $shipment->getStatus(), 'lineItems' => $shipment->getLineItems(), 'complaintId' => $shipment->getComplaintId()];
        }
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $criteria = (new Criteria([$orderId]))
            ->addAssociation('lineItems')
            ->addAssociation('deliveries.positions')
            ->addAssociation('deliveries.stateMachineState')
            ->addAssociation('orderCustomer');

        return $this->orderRepository->search($criteria, $context)->getEntities()->first();
    }

    /**
     * Id der Sendung zum Schlüssel `externalId` für diese Bestellung, sonst null (Nachfrage nach Zeitüberschreitung, N24).
     */
    public function existingShipmentId(string $externalId, string $orderId, Context $context): ?string
    {
        $externalId = trim($externalId);
        $shipment = $externalId !== '' ? $this->findByExternalId($externalId, $context) : null;

        return $shipment !== null && strtolower($shipment->getOrderId()) === strtolower($orderId) ? $shipment->getId() : null;
    }

    private function findByExternalId(string $externalId, Context $context): ?ShipmentEntity
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('externalId', $externalId))->setLimit(1);

        return $this->shipmentRepository->search($criteria, $context)->getEntities()->first();
    }

    /**
     * @return ($required is true ? ShipmentEntity : ?ShipmentEntity)
     */
    private function load(string $shipmentId, Context $context, bool $required = true): ?ShipmentEntity
    {
        $shipment = $this->shipmentRepository->search(new Criteria([$shipmentId]), $context)->getEntities()->first();
        if ($shipment === null && $required) {
            throw ShipmentException::shipmentNotFound($shipmentId);
        }

        return $shipment;
    }

    /**
     * @param list<array<string, mixed>> $warnings
     *
     * @return array{shipmentId: string, orderDeliveryId: ?string, groupKey: string, carrierKey: ?string, carrierName: ?string,
     *     trackingCodes: list<string>, trackingUrls: list<string>, created: bool, warnings: list<array<string, mixed>>}
     */
    private function response(ShipmentEntity $shipment, bool $created, array $warnings, Context $context): array
    {
        $codes = array_values($shipment->getTrackingCodes() ?? []);

        return [
            'shipmentId' => $shipment->getId(),
            'orderDeliveryId' => $shipment->getOrderDeliveryId(),
            'groupKey' => $shipment->getGroupKey(),
            'carrierKey' => $shipment->getCarrierKey(),
            'carrierName' => $shipment->getCarrierName(),
            'trackingCodes' => $codes,
            'trackingUrls' => $this->statusProvider->carrierResolver($context)->trackingUrls($shipment->getCarrierKey(), $codes),
            'created' => $created,
            'warnings' => $warnings,
            'complaintId' => $shipment->getComplaintId(),
            'complaintNumber' => $shipment->getComplaintNumber(),
        ];
    }

    /**
     * @param list<array{orderLineItemId: string, quantity: int}>|null $supplementLineItems nur angehängte Positionen
     *                                                                     (Vertrag 5.3), dann ohne Flow-Ereignis
     */
    private function dispatch(
        string $key,
        string $eventId,
        \DateTimeInterface $occurredAt,
        ShipmentEntity $shipment,
        OrderEntity $order,
        CarrierResolver $resolver,
        Context $context,
        ?bool $notifyCustomer = null,
        ?array $supplementLineItems = null,
    ): void {
        $codes = array_values($shipment->getTrackingCodes() ?? []);
        $supplement = $supplementLineItems !== null;
        $cancelled = $key === ShipmentStatusEvent::CANCELLED;
        $payload = ShipmentPayload::build($key, $eventId, $occurredAt, [
            'shipmentId' => $shipment->getId(),
            'orderId' => $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'orderDeliveryId' => $shipment->getOrderDeliveryId(),
            'groupKey' => $shipment->getGroupKey(),
            'sourceKey' => $shipment->getSourceKey(),
            'lineItems' => $supplement ? array_values($supplementLineItems) : ShipmentStatusProvider::lineItems($shipment),
            'carrierKey' => $shipment->getCarrierKey(),
            'carrierName' => $shipment->getCarrierName(),
            'trackingCodes' => $codes,
            'trackingUrls' => $resolver->trackingUrls($shipment->getCarrierKey(), $codes),
            'origin' => $shipment->getOrigin(),
            'externalId' => $shipment->getExternalId(),
            'actor' => $cancelled ? $shipment->getCancelActor() : $shipment->getActor(),
            'reasonCode' => $shipment->getReasonCode(),
            'reason' => $shipment->getReason(),
            'customerActionRequired' => $shipment->getCustomerActionRequired(),
            'notifyCustomer' => $notifyCustomer,
            'supplement' => $supplement,
            'complaintId' => $shipment->getComplaintId(),
            'complaintNumber' => $shipment->getComplaintNumber(),
        ]);

        // Andere Plugins sehen jede Sendung; Flow (Mail) bei `shipped` nur mit Benachrichtigung (Vertrag 5.1), bei
        // angehängten Positionen nie (Vertrag 5.3)
        $this->eventDispatcher->dispatch(new ShipmentStatusEvent($key, $payload, $context));
        if (!$supplement && ($key !== ShipmentStatusEvent::SHIPPED || $notifyCustomer === true)) {
            $positions = ShipmentFlowEvent::positions($order, $payload['lineItems']);
            $completed = $key === ShipmentStatusEvent::SHIPPED && empty($payload['complaintId']) && $this->orderCompleted($order, $context);
            $this->eventDispatcher->dispatch(new ShipmentFlowEvent($key, $order, $payload, $context, $positions, $completed), $key);
        }
    }

    /**
     * Ist die Bestellung mit dieser Sendung vollständig versandt? Frisch aus der Datenbank gelesen (Ordo setzt `completed`
     * vor dem Flow-Ereignis, auch bei Fremdlieferanten); ohne Ordo gilt: alle Lieferungen stehen auf „versendet“.
     * Bei Fehlern gilt die normale Versandmail.
     */
    private function orderCompleted(OrderEntity $order, Context $context): bool
    {
        try {
            $criteria = (new Criteria([$order->getId()]))->addAssociation('stateMachineState')->addAssociation('deliveries.stateMachineState');
            $fresh = $this->orderRepository->search($criteria, $context)->getEntities()->first();
            if (!$fresh instanceof OrderEntity) {
                return false;
            }
            if ($fresh->getStateMachineState()?->getTechnicalName() === 'completed') {
                return true;
            }
            $deliveries = $fresh->getDeliveries()?->getElements() ?? [];

            return $deliveries !== [] && array_reduce(
                $deliveries,
                static fn (bool $all, $delivery): bool => $all && $delivery->getStateMachineState()?->getTechnicalName() === 'shipped',
                true,
            );
        } catch (\Throwable) {
            return false;
        }
    }
}
