<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Damage;

use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierCollection;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierEntity;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportCollection;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportDefinition;
use Lohndruckerei\Vectura\Core\Content\DamageReport\DamageReportEntity;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\DamageReportedEvent;
use Lohndruckerei\Vectura\Event\DamageReportedFlowEvent;
use Lohndruckerei\Vectura\Service\Order\PositionNumber;
use Lohndruckerei\Vectura\Service\Shipment\CarrierResolver;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPayload;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Service\ShipmentStatusProvider;
use Shopware\Core\Checkout\Cart\Price\Struct\CartPrice;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Reklamation „Transportschaden“ (docs/contract/sendungen.md 7): Schadensfälle aus Ordos Ereignis anlegen, mit Frist
 * und Datenblock lesen, „gemeldet am“ und Aktenzeichen speichern und `ld_vectura.damage.reported` auslösen.
 * Ohne Schnittstelle zum Versanddienstleister (kommt mit N6b).
 */
class DamageReportService
{
    public const TIMEZONE = 'Europe/Berlin';

    public const REFERENCE_MAX_LENGTH = 100;

    public const DEADLINE_NO_SHIPMENT = 'no_shipment';
    public const DEADLINE_CARRIER_UNKNOWN = 'carrier_unknown';
    public const DEADLINE_NOT_CONFIGURED = 'not_configured';

    private const REPORT_FIELDS = ['reportedAt', 'carrierReference'];

    /**
     * @param EntityRepository<DamageReportCollection> $damageReportRepository
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     * @param EntityRepository<CarrierCollection> $carrierRepository
     */
    public function __construct(
        private readonly EntityRepository $damageReportRepository,
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $shipmentRepository,
        private readonly EntityRepository $carrierRepository,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * Ordos `ordo.complaint.transport_damage` (Ordo-Vertrag 1.10, 5.7.8): je betroffener Sendung einen Schadensfall
     * anlegen bzw. aktualisieren. „Gemeldet am“ und Aktenzeichen bleiben dabei erhalten.
     *
     * @param array<string, mixed> $values Werte des Ereignisses
     *
     * @return list<string> IDs der Schadensfälle; leer, wenn nichts zu tun war
     */
    public function fromComplaint(array $values, Context $context): array
    {
        $complaint = self::parseComplaint($values);
        if ($complaint === null) {
            return [];
        }
        $order = $this->loadOrder($complaint['orderId'], $context);
        if ($order === null) {
            return [];
        }

        $shipments = $this->shipmentsOfOrder($order->getId(), $context);
        $affected = self::affectedShipments($shipments, $complaint['shipmentIds'], array_column($complaint['positions'], 'orderLineItemId'));
        $carriers = $this->carriers($context);
        $existing = $this->reportsOfComplaint($complaint['complaintId'], $context);

        $rows = [];
        foreach ($affected === [] ? [null] : $affected as $shipment) {
            $id = self::reportId($complaint['complaintId'], $shipment?->getId());
            $carrier = $shipment !== null ? $carriers[(string) $shipment->getCarrierKey()] ?? null : null;
            $row = [
                'id' => $id,
                'orderId' => $order->getId(),
                'shipmentId' => $shipment?->getId(),
                'complaintId' => $complaint['complaintId'],
                'complaintNumber' => $complaint['complaintNumber'],
                'problemType' => DamageReportDefinition::PROBLEM_TRANSPORT_DAMAGE,
                'positions' => $complaint['positions'],
                'receivedAt' => $complaint['receivedAt'],
            ];
            if ($existing->get($id) === null) {
                $deadline = self::deadline($carrier?->getDamageClaimDays(), $shipment?->getShippedAt(), null, null, $carrier !== null);
                $row += ['carrierKey' => $shipment?->getCarrierKey(), 'deadlineAt' => $deadline['date']];
            }
            $rows[] = $row;
        }
        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->damageReportRepository->upsert($rows, $system));

        return array_column($rows, 'id');
    }

    /**
     * Schadensfälle der Bestellung mit Frist, Link zum Formular und Datenblock (Vertrag 7.3), älteste zuerst.
     *
     * @return list<array<string, mixed>>
     */
    public function forOrder(string $orderId, Context $context, string $language = 'de', ?\DateTimeInterface $today = null): array
    {
        if (!Uuid::isValid(strtolower($orderId))) {
            return [];
        }
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', strtolower($orderId)))
            ->addSorting(new FieldSorting('createdAt'));
        $reports = $this->damageReportRepository->search($criteria, $context)->getEntities();
        if ($reports->count() === 0) {
            return [];
        }
        $order = $this->loadOrder(strtolower($orderId), $context);
        $shipments = $this->shipmentsOfOrder(strtolower($orderId), $context);
        $carriers = $this->carriers($context);
        $resolver = $this->resolver($carriers);

        $result = [];
        foreach ($reports as $report) {
            $result[] = self::present($report, $order, $shipments->get((string) $report->getShipmentId()), $carriers, $resolver, $language, $today);
        }

        return $result;
    }

    /**
     * „Gemeldet am“ und Aktenzeichen speichern (Vertrag 7.3), danach `ld_vectura.damage.reported` (7.4).
     *
     * @param array<string, mixed> $input `{ reportedAt?: Y-m-d, carrierReference }`
     * @param array<string, mixed> $actor `{ type, userId?, name? }`
     *
     * @return array<string, mixed> der Schadensfall wie in forOrder
     */
    public function report(string $id, array $input, array $actor, Context $context, string $language = 'de', ?\DateTimeInterface $today = null): array
    {
        $report = Uuid::isValid(strtolower($id)) ? $this->loadReport(strtolower($id), $context) : null;
        if ($report === null) {
            throw ShipmentException::damageReportNotFound($id);
        }
        [$reportedAt, $reference] = self::reportInput($input, $today);
        $actor = ShipmentPayload::actor($actor);

        $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->damageReportRepository->update([[
            'id' => $report->getId(),
            'reportedAt' => $reportedAt,
            'carrierReference' => $reference,
            'reportedBy' => $actor,
        ]], $system));
        $report = $this->loadReport($report->getId(), $context) ?? $report;

        $order = $this->loadOrder($report->getOrderId(), $context);
        $shipment = $report->getShipmentId() !== null ? $this->shipmentsOfOrder($report->getOrderId(), $context)->get($report->getShipmentId()) : null;
        $payload = self::payload($report, $order, $shipment, Uuid::randomHex(), new \DateTimeImmutable());
        $this->eventDispatcher->dispatch(new DamageReportedEvent($payload, $context));
        if ($order !== null) {
            $this->eventDispatcher->dispatch(new DamageReportedFlowEvent($order, $payload, $context), DamageReportedFlowEvent::NAME);
        }

        $carriers = $this->carriers($context);

        return self::present($report, $order, $shipment, $carriers, $this->resolver($carriers), $language, $today);
    }

    /**
     * Werte aus Ordos Ereignis lesen: `getValues()['complaint']` (Ordo-Vertrag 1.10, 5.7.8); ersatzweise die Werte selbst. Null ohne gültige
     * `complaintId` bzw. `orderId`.
     *
     * @param array<string, mixed> $values
     *
     * @return array{complaintId: string, complaintNumber: ?string, orderId: string, positions: list<array{orderLineItemId: string, positionReference: ?string, quantity: ?int}>, shipmentIds: list<string>, receivedAt: ?string}|null
     */
    public static function parseComplaint(array $values): ?array
    {
        $data = \is_array($values['complaint'] ?? null) ? $values['complaint'] : $values;
        $complaintId = \is_string($data['complaintId'] ?? null) ? trim($data['complaintId']) : '';
        if ($complaintId === '' && \is_string($data['id'] ?? null)) {
            $complaintId = trim($data['id']);
        }
        $orderId = \is_string($data['orderId'] ?? null) ? strtolower(trim($data['orderId'])) : '';
        if ($complaintId === '' || mb_strlen($complaintId) > 64 || !Uuid::isValid($orderId)) {
            return null;
        }

        $positions = [];
        foreach (\is_array($data['positions'] ?? null) ? $data['positions'] : [] as $position) {
            $id = \is_array($position) && \is_string($position['orderLineItemId'] ?? null) ? strtolower(trim($position['orderLineItemId'])) : '';
            if (!Uuid::isValid($id)) {
                continue;
            }
            $reference = $position['positionReference'] ?? ($position['reference'] ?? null);
            $positions[] = [
                'orderLineItemId' => $id,
                'positionReference' => \is_string($reference) && trim($reference) !== '' ? trim($reference) : null,
                'quantity' => is_numeric($position['quantity'] ?? null) && (int) $position['quantity'] > 0 ? (int) $position['quantity'] : null,
            ];
        }
        $shipmentIds = [];
        foreach (\is_array($data['shipmentIds'] ?? null) ? $data['shipmentIds'] : [] as $shipmentId) {
            if (\is_string($shipmentId) && Uuid::isValid(strtolower(trim($shipmentId)))) {
                $shipmentIds[] = strtolower(trim($shipmentId));
            }
        }
        $number = $data['complaintNumber'] ?? ($data['number'] ?? null);

        return [
            'complaintId' => $complaintId,
            'complaintNumber' => \is_string($number) && trim($number) !== '' ? mb_substr(trim($number), 0, 100) : null,
            'orderId' => $orderId,
            'positions' => $positions,
            'shipmentIds' => array_values(array_unique($shipmentIds)),
            'receivedAt' => self::date($data['receivedAt'] ?? null),
        ];
    }

    /**
     * Betroffene Sendungen (Vertrag 7.2): aus `shipmentIds`, soweit sie zur Bestellung gehören; ohne Angabe alle nicht
     * stornierten Sendungen mit einer der Positionen.
     *
     * @param iterable<ShipmentEntity> $shipments Sendungen der Bestellung
     * @param list<string> $shipmentIds
     * @param list<string> $lineItemIds
     *
     * @return list<ShipmentEntity>
     */
    public static function affectedShipments(iterable $shipments, array $shipmentIds, array $lineItemIds): array
    {
        $result = [];
        foreach ($shipments as $shipment) {
            if ($shipmentIds !== []) {
                if (\in_array($shipment->getId(), $shipmentIds, true)) {
                    $result[] = $shipment;
                }
                continue;
            }
            if ($shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED) {
                continue;
            }
            foreach ($shipment->getLineItems() as $item) {
                if (\is_array($item) && \in_array(strtolower((string) ($item['orderLineItemId'] ?? '')), $lineItemIds, true)) {
                    $result[] = $shipment;
                    break;
                }
            }
        }

        return $result;
    }

    public static function reportId(string $complaintId, ?string $shipmentId): string
    {
        return Uuid::fromStringToHex('ld_vectura_damage_report:' . $complaintId . ':' . ($shipmentId ?? '-'));
    }

    /**
     * Frist „Schaden melden bis“ (Vertrag 7.1): Versanddatum (Zeitzone des Shops) + Tage; 0 = unverzüglich.
     * Ohne Frist sagt `reason`, warum (Vertrag 7.3): `no_shipment` (Schadensfall ohne Sendung), `carrier_unknown`
     * (Sendung ohne bzw. mit unbekanntem Versanddienstleister), `not_configured` (Frist am Versanddienstleister nicht
     * gepflegt); mit Frist `null`.
     *
     * @return array{date: ?string, days: ?int, immediately: bool, overdue: bool, reason: ?string}
     */
    public static function deadline(?int $days, ?\DateTimeInterface $shippedAt, ?\DateTimeInterface $reportedAt, ?\DateTimeInterface $today = null, bool $carrierKnown = true): array
    {
        $reason = match (true) {
            $shippedAt === null => self::DEADLINE_NO_SHIPMENT,
            !$carrierKnown => self::DEADLINE_CARRIER_UNKNOWN,
            $days === null || $days < 0 => self::DEADLINE_NOT_CONFIGURED,
            default => null,
        };
        if ($reason !== null || $days === null || $shippedAt === null) {
            return ['date' => null, 'days' => $carrierKnown ? $days : null, 'immediately' => false, 'overdue' => false, 'reason' => $reason];
        }
        $zone = new \DateTimeZone(self::TIMEZONE);
        $date = \DateTimeImmutable::createFromInterface($shippedAt)->setTimezone($zone)->setTime(0, 0)->modify(\sprintf('+%d days', $days));
        $today = \DateTimeImmutable::createFromInterface($today ?? new \DateTimeImmutable())->setTimezone($zone)->format('Y-m-d');

        return [
            'date' => $date->format('Y-m-d'),
            'days' => $days,
            'immediately' => $days === 0,
            'overdue' => $reportedAt === null && $today > $date->format('Y-m-d'),
            'reason' => null,
        ];
    }

    /**
     * Eingabe „gemeldet“ prüfen: nur `reportedAt` (Y-m-d, Vorgabe heute) und `carrierReference` (1–100 Zeichen).
     *
     * @param array<string, mixed> $input
     *
     * @return array{0: string, 1: string}
     */
    public static function reportInput(array $input, ?\DateTimeInterface $today = null): array
    {
        $unknown = array_diff(array_keys($input), self::REPORT_FIELDS);
        if ($unknown !== []) {
            throw ShipmentException::invalidInput(\sprintf('Unbekannte Felder: %s.', implode(', ', $unknown)));
        }
        $reference = \is_string($input['carrierReference'] ?? null) ? trim($input['carrierReference']) : '';
        if ($reference === '' || mb_strlen($reference) > self::REFERENCE_MAX_LENGTH) {
            throw ShipmentException::invalidInput(\sprintf('carrierReference muss 1 bis %d Zeichen lang sein.', self::REFERENCE_MAX_LENGTH));
        }
        $raw = $input['reportedAt'] ?? null;
        if ($raw === null) {
            $date = \DateTimeImmutable::createFromInterface($today ?? new \DateTimeImmutable())->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
        } else {
            $date = self::date($raw);
            if ($date === null) {
                throw ShipmentException::invalidInput('reportedAt muss ein Datum im Format JJJJ-MM-TT sein.');
            }
        }

        return [$date, $reference];
    }

    /**
     * Inhalt von `ld_vectura.damage.reported` (Vertrag 7.4).
     *
     * @return array<string, mixed>
     */
    public static function payload(DamageReportEntity $report, ?OrderEntity $order, ?ShipmentEntity $shipment, string $eventId, \DateTimeInterface $occurredAt): array
    {
        $actor = ShipmentPayload::actor($report->getReportedBy());

        return [
            'schema' => DamageReportedEvent::SCHEMA,
            'eventId' => $eventId,
            'complaintId' => $report->getComplaintId(),
            'complaintNumber' => $report->getComplaintNumber(),
            'orderId' => $report->getOrderId(),
            'orderNumber' => $order?->getOrderNumber(),
            'shipmentId' => $report->getShipmentId(),
            'damageReportId' => $report->getId(),
            'carrierKey' => $shipment?->getCarrierKey() ?? $report->getCarrierKey(),
            'trackingCodes' => array_values($shipment?->getTrackingCodes() ?? []),
            'reportedAt' => $report->getReportedAt()?->format('Y-m-d'),
            'carrierReference' => $report->getCarrierReference(),
            'actorType' => $actor['type'],
            'actorUserId' => $actor['userId'],
            'actorName' => $actor['name'],
            'occurredAt' => \DateTimeImmutable::createFromInterface($occurredAt)->format(\DATE_ATOM),
        ];
    }

    /**
     * Schadensfall für die Admin-API (Vertrag 7.3).
     *
     * @param array<string, CarrierEntity> $carriers nach Schlüssel
     *
     * @return array<string, mixed>
     */
    public static function present(
        DamageReportEntity $report,
        ?OrderEntity $order,
        ?ShipmentEntity $shipment,
        array $carriers,
        CarrierResolver $resolver,
        string $language = 'de',
        ?\DateTimeInterface $today = null,
    ): array {
        $carrier = $carriers[(string) ($shipment?->getCarrierKey() ?? $report->getCarrierKey())] ?? null;
        $data = $shipment !== null && $order !== null ? self::dataBlock($order, $shipment, $carrier, $resolver, $report, $language) : null;

        return [
            'id' => $report->getId(),
            'orderId' => $report->getOrderId(),
            'shipmentId' => $report->getShipmentId(),
            'complaintId' => $report->getComplaintId(),
            'complaintNumber' => $report->getComplaintNumber(),
            'problemType' => $report->getProblemType(),
            'positions' => $report->getPositions(),
            'receivedAt' => $report->getReceivedAt()?->format('Y-m-d'),
            'carrierKey' => $report->getCarrierKey(),
            'deadlineAt' => $report->getDeadlineAt()?->format('Y-m-d'),
            'reportedAt' => $report->getReportedAt()?->format('Y-m-d'),
            'carrierReference' => $report->getCarrierReference(),
            'reportedBy' => $report->getReportedBy() !== null ? ShipmentPayload::actor($report->getReportedBy()) : null,
            'createdAt' => $report->getCreatedAt()?->format(\DATE_ATOM),
            'updatedAt' => $report->getUpdatedAt()?->format(\DATE_ATOM),
            'deadline' => self::deadline($carrier?->getDamageClaimDays(), $shipment?->getShippedAt(), $report->getReportedAt(), $today, $carrier !== null),
            'claimUrl' => $carrier?->getDamageClaimUrl(),
            'data' => $data,
        ];
    }

    /**
     * Datenblock zum Kopieren in das Schadensformular (Vertrag 7.3).
     *
     * @return array<string, mixed>
     */
    public static function dataBlock(OrderEntity $order, ShipmentEntity $shipment, ?CarrierEntity $carrier, CarrierResolver $resolver, ?DamageReportEntity $report = null, string $language = 'de'): array
    {
        $codes = array_values($shipment->getTrackingCodes() ?? []);
        $lineItems = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            $lineItems[$lineItem->getId()] = $lineItem;
        }
        $orderNumber = PositionNumber::orderNumber($order);
        $net = $order->getVars()['taxStatus'] ?? null;
        $net = $net === CartPrice::TAX_STATE_NET || $net === CartPrice::TAX_STATE_FREE;

        $positions = [];
        $total = 0.0;
        $complete = true;
        foreach (ShipmentStatusProvider::lineItems($shipment) as $item) {
            $lineItem = $lineItems[$item['orderLineItemId']] ?? null;
            $quantity = $item['quantity'];
            $value = $lineItem !== null && $quantity !== null ? round(self::netUnitPrice($lineItem, $net) * $quantity, 2) : null;
            if ($value === null) {
                $complete = false;
            } else {
                $total += $value;
            }
            $positions[] = [
                'orderLineItemId' => $item['orderLineItemId'],
                'positionNumber' => $lineItem !== null ? PositionNumber::of($orderNumber, $lineItem) : null,
                'label' => $lineItem?->getLabel() ?? '',
                'quantity' => $quantity,
            ] + (($item['quantityUnknown'] ?? false) === true ? ['quantityUnknown' => true] : []) + ['valueNet' => $value];
        }

        $block = [
            'carrier' => $carrier !== null ? ['key' => $carrier->getCode(), 'name' => $carrier->getName()] : ($shipment->getCarrierKey() !== null
                ? ['key' => $shipment->getCarrierKey(), 'name' => $shipment->getCarrierName() ?? $shipment->getCarrierKey()]
                // freier Name ohne Schlüssel (sendungen.md 1.1)
                : ($shipment->getCarrierName() !== null ? ['key' => null, 'name' => $shipment->getCarrierName()] : null)),
            'trackingCodes' => $codes,
            'trackingUrls' => $resolver->trackingUrls($shipment->getCarrierKey(), $codes),
            'shippedAt' => \DateTimeImmutable::createFromInterface($shipment->getShippedAt())->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d'),
            'recipient' => self::recipient($order, $shipment->getOrderDeliveryId()),
            'positions' => $positions,
            'goodsValueNet' => round($total, 2),
            'goodsValueComplete' => $complete,
            'currency' => $order->getCurrency()?->getIsoCode(),
        ];
        $block['text'] = self::text($block, $orderNumber, $report?->getComplaintNumber(), $language);

        return $block;
    }

    /**
     * Netto-Stückpreis: bei Netto-Bestellungen der Stückpreis, sonst Gesamtpreis minus Steuer durch Menge.
     */
    public static function netUnitPrice(OrderLineItemEntity $lineItem, bool $netOrder): float
    {
        $price = $lineItem->getPrice();
        if ($price === null) {
            return 0.0;
        }
        if ($netOrder) {
            return $price->getUnitPrice();
        }
        $quantity = max(1, $price->getQuantity());

        return ($price->getTotalPrice() - $price->getCalculatedTaxes()->getAmount()) / $quantity;
    }

    /**
     * @return array{company: ?string, name: string, street: ?string, additionalAddressLine1: ?string, additionalAddressLine2: ?string, zipcode: ?string, city: ?string, country: ?string}|null
     */
    public static function recipient(OrderEntity $order, ?string $deliveryId): ?array
    {
        $deliveries = $order->getDeliveries();
        $delivery = $deliveries !== null ? (($deliveryId !== null ? $deliveries->get($deliveryId) : null) ?? $deliveries->first()) : null;
        $address = $delivery instanceof OrderDeliveryEntity ? ($delivery->getVars()['shippingOrderAddress'] ?? null) : null;
        if ($address === null) {
            return null;
        }
        $vars = $address->getVars();
        $text = static fn (string $key): ?string => \is_string($vars[$key] ?? null) && trim($vars[$key]) !== '' ? trim($vars[$key]) : null;
        $country = $vars['country'] ?? null;
        $countryName = $country !== null ? ($country->getTranslation('name') ?? $country->getName()) : null;

        return [
            'company' => $text('company'),
            'name' => trim(($text('firstName') ?? '') . ' ' . ($text('lastName') ?? '')),
            'street' => $text('street'),
            'additionalAddressLine1' => $text('additionalAddressLine1'),
            'additionalAddressLine2' => $text('additionalAddressLine2'),
            'zipcode' => $text('zipcode'),
            'city' => $text('city'),
            'country' => \is_string($countryName) ? $countryName : null,
        ];
    }

    /**
     * Datenblock als Text (de bzw. en).
     *
     * @param array<string, mixed> $block
     */
    public static function text(array $block, ?string $orderNumber, ?string $complaintNumber, string $language = 'de'): string
    {
        $en = $language === 'en';
        $l = static fn (string $de, string $english): string => $en ? $english : $de;
        $money = static function (float $value) use ($en): string {
            return $en ? number_format($value, 2, '.', ',') : number_format($value, 2, ',', '.');
        };
        $date = static function (?string $value) use ($en): string {
            if ($value === null) {
                return '–';
            }
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

            return $parsed === false ? $value : $parsed->format($en ? 'Y-m-d' : 'd.m.Y');
        };
        $currency = \is_string($block['currency'] ?? null) ? ' ' . $block['currency'] : '';

        $lines = [];
        if ($complaintNumber !== null) {
            $lines[] = $l('Reklamation', 'Complaint') . ': ' . $complaintNumber;
        }
        if ($orderNumber !== null) {
            $lines[] = $l('Bestellnummer', 'Order number') . ': ' . $orderNumber;
        }
        $lines[] = $l('Versanddienstleister', 'Carrier') . ': ' . ($block['carrier']['name'] ?? '–');
        $lines[] = $l('Paketnummer(n)', 'Tracking number(s)') . ': ' . ($block['trackingCodes'] !== [] ? implode(', ', $block['trackingCodes']) : '–');
        $lines[] = $l('Versanddatum', 'Shipping date') . ': ' . $date($block['shippedAt'] ?? null);
        $recipient = $block['recipient'];
        if (\is_array($recipient)) {
            $parts = array_filter([
                $recipient['company'], $recipient['name'] !== '' ? $recipient['name'] : null, $recipient['street'],
                $recipient['additionalAddressLine1'], $recipient['additionalAddressLine2'],
                trim(($recipient['zipcode'] ?? '') . ' ' . ($recipient['city'] ?? '')), $recipient['country'],
            ], static fn (?string $part): bool => $part !== null && $part !== '');
            $lines[] = $l('Empfänger', 'Recipient') . ': ' . implode(', ', $parts);
        }
        $lines[] = $l('Inhalt', 'Contents') . ':';
        foreach ($block['positions'] as $position) {
            $prefix = $position['positionNumber'] !== null ? $position['positionNumber'] . ': ' : '';
            $quantity = $position['quantity'] !== null ? $position['quantity'] . ' × ' : $l('weiteres Paket zu: ', 'additional parcel for: ');
            $value = $position['valueNet'] !== null ? ' (' . $money((float) $position['valueNet']) . $currency . ')' : '';
            $lines[] = '- ' . $prefix . $quantity . $position['label'] . $value;
        }
        $lines[] = $l('Warenwert netto', 'Goods value (net)') . ': ' . $money((float) $block['goodsValueNet']) . $currency
            . ($block['goodsValueComplete'] ? '' : ' ' . $l('(ohne Pakete unbekannter Menge)', '(excluding parcels of unknown quantity)'));

        return implode("\n", $lines);
    }

    private static function date(mixed $value): ?string
    {
        if (!\is_string($value) || trim($value) === '') {
            return null;
        }
        $value = trim($value);
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', substr($value, 0, 10));
        if ($parsed === false || $parsed->format('Y-m-d') !== substr($value, 0, 10)) {
            return null;
        }

        return $parsed->format('Y-m-d');
    }

    /**
     * @param array<string, CarrierEntity> $carriers
     */
    private function resolver(array $carriers): CarrierResolver
    {
        $rows = [];
        foreach ($carriers as $carrier) {
            $rows[] = [
                'code' => $carrier->getCode(),
                'trackingUrl' => $carrier->getTrackingUrl(),
                'trackingPattern' => $carrier->getTrackingPattern(),
                'active' => $carrier->isActive(),
            ];
        }

        return new CarrierResolver($rows);
    }

    /**
     * @return array<string, CarrierEntity>
     */
    private function carriers(Context $context): array
    {
        $result = [];
        foreach ($this->carrierRepository->search(new Criteria(), $context)->getEntities() as $carrier) {
            $result[$carrier->getCode()] = $carrier;
        }

        return $result;
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $criteria = (new Criteria([$orderId]))
            ->addAssociation('lineItems')
            ->addAssociation('currency')
            ->addAssociation('deliveries.shippingOrderAddress.country');

        return $this->orderRepository->search($criteria, $context)->getEntities()->first();
    }

    private function shipmentsOfOrder(string $orderId, Context $context): ShipmentCollection
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', $orderId))
            ->addSorting(new FieldSorting('shippedAt'));

        return $this->shipmentRepository->search($criteria, $context)->getEntities();
    }

    private function reportsOfComplaint(string $complaintId, Context $context): DamageReportCollection
    {
        return $this->damageReportRepository->search(
            (new Criteria())->addFilter(new EqualsFilter('complaintId', $complaintId)),
            $context,
        )->getEntities();
    }

    private function loadReport(string $id, Context $context): ?DamageReportEntity
    {
        return $this->damageReportRepository->search(new Criteria([$id]), $context)->getEntities()->first();
    }
}
