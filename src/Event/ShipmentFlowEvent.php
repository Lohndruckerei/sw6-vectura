<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Event;

use Lohndruckerei\Vectura\Service\Order\PositionNumber;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPlanner;
use Shopware\Core\Checkout\Order\Aggregate\OrderLineItem\OrderLineItemEntity;
use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Content\Flow\Dispatching\Aware\ScalarValuesAware;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Event\EventData\EntityType;
use Shopware\Core\Framework\Event\EventData\EventDataCollection;
use Shopware\Core\Framework\Event\EventData\MailRecipientStruct;
use Shopware\Core\Framework\Event\FlowEventAware;
use Shopware\Core\Framework\Event\LanguageAware;
use Shopware\Core\Framework\Event\MailAware;
use Shopware\Core\Framework\Event\OrderAware;
use Shopware\Core\Framework\Event\SalesChannelAware;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Flow-Ereignis je Sendungs-Schlüssel (`ld_vectura.shipment.shipped`, `ld_vectura.shipment.cancelled`) mit Bestellung,
 * damit Flows und Mails möglich sind. In Mails stehen zusätzlich die Werte `shipment` (Vertrags-Inhalt),
 * `trackingCodes`, `trackingUrls`, `carrierKey`, `carrierName` (sendungen.md 1.1) und `positions` (Positionen dieser Sendung mit Name und Menge,
 * Vertrag 5.2) bereit. `shipped` kommt nur mit Kundenbenachrichtigung (Vertrag 5.1).
 *
 * Sprache: Die Mail geht in der Sprache der Bestellung, nicht in der des Auslösers (Admin, API). Dafür trägt das
 * Ereignis einen Kontext mit der Bestellsprache vorn in der Sprachkette (wie Shopware bei Statuswechseln der Bestellung,
 * OrderStateChangeEventListener) und meldet sie über LanguageAware an die Mail-Aktion.
 */
class ShipmentFlowEvent extends Event implements FlowEventAware, OrderAware, MailAware, SalesChannelAware, LanguageAware, ScalarValuesAware
{
    private string $name = ShipmentStatusEvent::SHIPPED;

    private readonly Context $context;

    /**
     * @param array<string, mixed> $payload
     * @param list<array{orderLineItemId: string, label: string, productNumber: ?string, quantity: int|null, quantityUnknown?: true}> $positions
     */
    public function __construct(
        string $name,
        private readonly OrderEntity $order,
        private readonly array $payload,
        Context $context,
        private readonly array $positions = [],
        private readonly bool $orderCompleted = false,
    ) {
        $this->name = $name;
        $this->context = self::orderContext($context, $order);
    }

    /**
     * Kontext des Auslösers mit der Sprache der Bestellung vorn in der Sprachkette (Rückfall: übrige Kette).
     */
    public static function orderContext(Context $context, OrderEntity $order): Context
    {
        $languageId = self::orderLanguageId($order);
        if ($languageId === null || $context->getLanguageId() === $languageId) {
            return $context;
        }

        // Kopie, damit Quelle, Scope, Version, Zustände und Erweiterungen des Auslösers erhalten bleiben
        $orderContext = clone $context;
        $orderContext->assign([
            'languageIdChain' => array_values(array_unique(array_merge([$languageId], $context->getLanguageIdChain()))),
        ]);

        return $orderContext;
    }

    public function getLanguageId(): ?string
    {
        return self::orderLanguageId($this->order);
    }

    /**
     * Sprache der Bestellung, null = nicht geladen (get_object_vars lässt nicht gesetzte Felder aus).
     */
    private static function orderLanguageId(OrderEntity $order): ?string
    {
        $languageId = $order->getVars()['languageId'] ?? null;

        return \is_string($languageId) && $languageId !== '' ? $languageId : null;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public static function getAvailableData(): EventDataCollection
    {
        return (new EventDataCollection())->add(OrderAware::ORDER, new EntityType(OrderDefinition::class));
    }

    public function getContext(): Context
    {
        return $this->context;
    }

    public function getOrderId(): string
    {
        return $this->order->getId();
    }

    public function getOrder(): OrderEntity
    {
        return $this->order;
    }

    public function getSalesChannelId(): string
    {
        return $this->order->getSalesChannelId();
    }

    public function getMailStruct(): MailRecipientStruct
    {
        $customer = $this->order->getOrderCustomer();
        if ($customer === null) {
            return new MailRecipientStruct([]);
        }

        return new MailRecipientStruct([
            $customer->getEmail() => trim($customer->getFirstName() . ' ' . $customer->getLastName()),
        ]);
    }

    /**
     * @return array<string, scalar|array<mixed>|null>
     */
    public function getValues(): array
    {
        return [
            'shipment' => $this->payload,
            'trackingCodes' => $this->payload['trackingCodes'] ?? [],
            'trackingUrls' => $this->payload['trackingUrls'] ?? [],
            'carrierKey' => $this->payload['carrierKey'] ?? null,
            'carrierName' => $this->payload['carrierName'] ?? null,
            'positions' => $this->positions,
            // Letzte Sendung: die Bestellung ist vollständig versandt (Ordo `completed` bzw. alle Lieferungen `shipped`), Abschluss-Fassung der Mail
            'orderCompleted' => $this->orderCompleted,
            // Ersatzsendung (sendungen.md 7.5): kurz für den Betreff (VARCHAR 255)
            'complaintId' => $this->payload['complaintId'] ?? null,
            'complaintNumber' => $this->payload['complaintNumber'] ?? null,
        ];
    }

    /**
     * Positionen der Sendung für die Mail, in Bestellreihenfolge: Name der Bestellposition, Artikelnummer (Payload) und
     * versandte Menge. Positionen, die die Bestellung nicht (mehr) kennt, und Menge 0 entfallen. „Weiteres Paket ohne
     * Stückzahl“ steht mit `quantity: null, quantityUnknown: true` darin (sendungen.md 5.2), jede Position mit
     * `positionNumber` „Best.-Nr. - Pos.“ (sendungen.md 5.5).
     *
     * @param list<array{orderLineItemId: string, quantity: int|null}>|mixed $lineItems
     *
     * @return list<array{orderLineItemId: string, positionNumber: ?string, label: string, productNumber: ?string, quantity: int|null, quantityUnknown?: true}>
     */
    public static function positions(OrderEntity $order, mixed $lineItems): array
    {
        $quantities = [];
        $unknown = [];
        foreach (\is_array($lineItems) ? $lineItems : [] as $item) {
            if (!\is_array($item) || !\is_string($item['orderLineItemId'] ?? null)) {
                continue;
            }
            if (ShipmentPlanner::isUnknown($item)) {
                $unknown[$item['orderLineItemId']] = true;
                continue;
            }
            $quantities[$item['orderLineItemId']] = ($quantities[$item['orderLineItemId']] ?? 0) + (int) ($item['quantity'] ?? 0);
        }
        // Positionen mit Menge 0 nie in der Mail (ältere Sendungen können sie noch enthalten)
        $quantities = array_filter($quantities, static fn (int $quantity): bool => $quantity > 0);
        // weiteres Paket ohne Stückzahl: ohne Menge, nur wenn nicht zugleich eine Menge gemeldet ist
        foreach (array_keys($unknown) as $id) {
            $quantities[$id] ??= null;
        }
        $orderLineItems = $order->getVars()['lineItems'] ?? null;
        if ($quantities === [] || !is_iterable($orderLineItems)) {
            return [];
        }

        $orderNumber = PositionNumber::orderNumber($order);
        $result = [];
        foreach ($orderLineItems as $lineItem) {
            if (!$lineItem instanceof OrderLineItemEntity || !\array_key_exists($lineItem->getId(), $quantities)) {
                continue;
            }
            // getVars: nicht gesetzte Felder fehlen statt Fehler
            $vars = $lineItem->getVars();
            $payload = \is_array($vars['payload'] ?? null) ? $vars['payload'] : [];
            $quantity = $quantities[$lineItem->getId()];
            $result[] = [
                'position' => (int) ($vars['position'] ?? 0),
                'orderLineItemId' => $lineItem->getId(),
                // „Best.-Nr. - Pos.“ (sendungen.md 5.5)
                'positionNumber' => PositionNumber::of($orderNumber, $lineItem),
                'label' => \is_string($vars['label'] ?? null) ? $vars['label'] : '',
                'productNumber' => \is_string($payload['productNumber'] ?? null) && $payload['productNumber'] !== '' ? $payload['productNumber'] : null,
                'quantity' => $quantity,
            ] + ($quantity === null ? [ShipmentPlanner::QUANTITY_UNKNOWN => true] : []);
        }
        usort($result, static fn (array $a, array $b): int => $a['position'] <=> $b['position']);

        return array_map(static function (array $row): array {
            unset($row['position']);

            return $row;
        }, $result);
    }

    /**
     * @return array<string, mixed>
     */
    public function getPayload(): array
    {
        return $this->payload;
    }
}
