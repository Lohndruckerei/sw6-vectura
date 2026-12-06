<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Service\Cart\VecturaCartProcessor;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Cart\CartBehavior;
use Shopware\Core\Checkout\Cart\Error\Error;
use Shopware\Core\Checkout\Cart\Order\OrderConverter;
use Shopware\Core\Checkout\Cart\Order\RecalculationService;
use Shopware\Core\Checkout\Cart\Processor;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryCollection;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Checkout\Shipping\ShippingMethodCollection;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Struct\ArrayStruct;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Versandart einer Bestellung umstellen (Vertrag docs/contract/README.md, „Versandart umstellen per Admin-API“,
 * Benutzer 06.12.2026). Ablauf wie Shopwares Bestellbearbeitung: Entwurfsversion anlegen → Versandart der Lieferung
 * ändern → neu berechnen → zusammenführen. Beim Neuberechnen trägt der Kontext das Kennzeichen
 * `VecturaCartProcessor::TARIFF_RECALCULATION`: Vectura rechnet die Versandkosten für die neue Versandart neu
 * (Abholung 0 €, Tarif, sonst Shopwares Preis der Versandart). Waren die Versandkosten vorher von Hand gesetzt
 * (isManual), bleibt es beim normalen Neuberechnen (gespeicherte Kosten bleiben), Warnung `manual_shipping_costs`.
 *
 * Abholfeld, Ereignis `ld_vectura.pickup.changed` und Vermerk setzt danach der PickupChangeSubscriber beim Merge.
 */
class ShippingMethodChanger
{
    public const WARNING_HAD_SHIPMENTS = 'had_shipments';
    public const WARNING_PICKUP_READY_SENT = 'pickup_ready_sent';
    public const WARNING_MANUAL_SHIPPING_COSTS = 'manual_shipping_costs';
    public const WARNING_CART_ERRORS = 'cart_errors';
    public const WARNING_SHIPPING_METHOD_BLOCKED = 'shipping_method_blocked';

    /**
     * Hinweise aus Shopwares Neuberechnung, die nur einen Wechsel melden (Storefront-Hinweise), also nichts Neues sagen.
     */
    public const HARMLESS_CART_ERRORS = ['shipping-method-changed', 'payment-method-changed'];

    private const SHIPPING_METHOD_BLOCKED = 'shipping-method-blocked';

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<OrderDeliveryCollection> $orderDeliveryRepository
     * @param EntityRepository<ShippingMethodCollection> $shippingMethodRepository
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $orderDeliveryRepository,
        private readonly EntityRepository $shippingMethodRepository,
        private readonly EntityRepository $shipmentRepository,
        private readonly RecalculationService $recalculationService,
        private readonly OrderConverter $orderConverter,
        private readonly Processor $processor,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array<string, mixed> $body `{ shippingMethodId, orderDeliveryId? }`
     *
     * @return array<string, mixed> Antwort nach Vertrag
     */
    public function change(string $orderId, array $body, Context $context): array
    {
        [$shippingMethodId, $deliveryId] = self::input($body);
        $orderId = strtolower($orderId);
        if (!Uuid::isValid($orderId)) {
            throw ShipmentException::orderNotFound($orderId);
        }

        $order = $this->loadOrder($orderId, $context);
        if ($order === null) {
            throw ShipmentException::orderNotFound($orderId);
        }
        $delivery = self::delivery($order, $deliveryId);
        if ($delivery === null) {
            throw ShipmentException::deliveryNotFound($orderId);
        }
        if (!$this->shippingMethodExists($shippingMethodId, $context)) {
            throw ShipmentException::shippingMethodNotFound($shippingMethodId);
        }
        $previousMethodId = $delivery->getShippingMethodId();
        if ($previousMethodId === $shippingMethodId) {
            throw ShipmentException::unchanged($shippingMethodId);
        }

        $manual = $this->isManual($order, $delivery, $context);
        $warnings = self::warnings(
            $this->hasShipments($orderId, $context),
            \is_array(($order->getCustomFields() ?? [])[PickupChange::READY_FIELD] ?? null),
            $manual,
        );
        $before = self::amounts($order);

        $cartErrors = [];
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($orderId, $delivery, $shippingMethodId, $manual, &$cartErrors): void {
            $versionId = $this->orderRepository->createVersion($orderId, $system);
            $versionContext = $system->createWithVersionId($versionId);
            $this->orderDeliveryRepository->update([['id' => $delivery->getId(), 'shippingMethodId' => $shippingMethodId]], $versionContext);
            $errors = $this->recalculationService->recalculate($orderId, $manual ? $versionContext : self::withTariffRecalculation($versionContext));
            $cartErrors = iterator_to_array($errors);
            $this->orderRepository->merge($versionId, $system);
        });
        $warnings = [...$warnings, ...self::cartWarnings($cartErrors, $shippingMethodId)];

        $after = $this->loadOrder($orderId, $context);

        return [
            'orderId' => $orderId,
            'orderDeliveryId' => $delivery->getId(),
            'shippingMethodId' => $shippingMethodId,
            'pickup' => PickupSnapshot::isPickupMethod($shippingMethodId),
            'previousPickup' => PickupSnapshot::isPickupMethod($previousMethodId),
            'shippingCosts' => ['before' => $before['shippingTotal'], 'after' => $after === null ? null : self::amounts($after)['shippingTotal']],
            'amountTotal' => ['before' => $before['amountTotal'], 'after' => $after === null ? null : self::amounts($after)['amountTotal']],
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<string, mixed> $body
     *
     * @return array{string, ?string} Versandart, Lieferung (null = Hauptlieferung)
     */
    public static function input(array $body): array
    {
        $shippingMethodId = \is_string($body['shippingMethodId'] ?? null) ? strtolower($body['shippingMethodId']) : null;
        if ($shippingMethodId === null || !Uuid::isValid($shippingMethodId)) {
            throw ShipmentException::invalidInput('shippingMethodId fehlt oder ist keine ID.');
        }
        $deliveryId = $body['orderDeliveryId'] ?? null;
        if ($deliveryId !== null && (!\is_string($deliveryId) || !Uuid::isValid(strtolower($deliveryId)))) {
            throw ShipmentException::invalidInput('orderDeliveryId ist keine ID.');
        }

        return [$shippingMethodId, $deliveryId === null ? null : strtolower($deliveryId)];
    }

    /**
     * Lieferung der Bestellung: die genannte, sonst die Hauptlieferung; null = gehört nicht zur Bestellung.
     */
    public static function delivery(OrderEntity $order, ?string $deliveryId): ?OrderDeliveryEntity
    {
        $deliveries = $order->getVars()['deliveries'] ?? null;
        if (!$deliveries instanceof OrderDeliveryCollection) {
            return null;
        }
        $deliveryId ??= PickupChangeSubscriber::primaryDeliveryId($order);

        return $deliveryId === null ? null : $deliveries->get($deliveryId);
    }

    /**
     * Warnungen vor dem Umstellen, je `{ code }`.
     *
     * @return list<array{code: string}>
     */
    public static function warnings(bool $hadShipments, bool $pickupReadySent, bool $manual): array
    {
        $codes = array_keys(array_filter([
            self::WARNING_HAD_SHIPMENTS => $hadShipments,
            self::WARNING_PICKUP_READY_SENT => $pickupReadySent,
            self::WARNING_MANUAL_SHIPPING_COSTS => $manual,
        ]));

        return array_map(static fn (string $code): array => ['code' => $code], $codes);
    }

    /**
     * Warnungen aus Shopwares Fehlerliste der Neuberechnung:
     * - Die neue Versandart ist laut ihrer Verfügbarkeitsregel gesperrt (`shipping-method-blocked`, z. B. Abholung bei
     *   einer nicht abholbaren Position): eigene Warnung `{ code: shipping_method_blocked, reason }`. Umgestellt wird
     *   trotzdem (Entscheidung der Administration).
     * - Harmlose Wechsel-Hinweise (HARMLESS_CART_ERRORS) entfallen.
     * - Alles Übrige: `{ code: cart_errors, errors[{ key, level, message }] }`; `key` = Shopwares messageKey,
     *   `level` 0 Hinweis, 10 Warnung, 20 Fehler, `message` Shopwares Text (Englisch).
     *
     * @param iterable<Error> $errors
     *
     * @return list<array<string, mixed>>
     */
    public static function cartWarnings(iterable $errors, string $shippingMethodId): array
    {
        $warnings = [];
        $other = [];
        foreach ($errors as $error) {
            $key = $error->getMessageKey();
            if (\in_array($key, self::HARMLESS_CART_ERRORS, true)) {
                continue;
            }
            $parameters = $error->getParameters();
            if ($key === self::SHIPPING_METHOD_BLOCKED && strtolower((string) ($parameters['id'] ?? '')) === $shippingMethodId) {
                $warnings[self::WARNING_SHIPPING_METHOD_BLOCKED] = [
                    'code' => self::WARNING_SHIPPING_METHOD_BLOCKED,
                    'reason' => \is_string($parameters['reason'] ?? null) ? $parameters['reason'] : null,
                ];
                continue;
            }
            $other[] = ['key' => $key, 'level' => $error->getLevel(), 'message' => $error->getMessage()];
        }
        if ($other !== []) {
            $warnings[] = ['code' => self::WARNING_CART_ERRORS, 'errors' => $other];
        }

        return array_values($warnings);
    }

    /**
     * Von Hand gesetzt = gespeicherter Betrag weicht (auf Cent) von Vectura für die bisherige Versandart ab.
     */
    public static function differs(float $stored, ?float $calculated): bool
    {
        return $calculated !== null && abs(round($stored, 2) - round($calculated, 2)) >= 0.005;
    }

    /**
     * @return array{shippingTotal: ?float, amountTotal: ?float}
     */
    public static function amounts(OrderEntity $order): array
    {
        $vars = $order->getVars();

        return [
            'shippingTotal' => is_numeric($vars['shippingTotal'] ?? null) ? (float) $vars['shippingTotal'] : null,
            'amountTotal' => is_numeric($vars['amountTotal'] ?? null) ? (float) $vars['amountTotal'] : null,
        ];
    }

    public static function withTariffRecalculation(Context $context): Context
    {
        $flagged = clone $context;
        $flagged->addExtension(VecturaCartProcessor::TARIFF_RECALCULATION, new ArrayStruct());

        return $flagged;
    }

    /**
     * Probelauf ohne Schreiben: Was berechnet Vectura heute für die bisherige Versandart? Weicht der gespeicherte Betrag
     * der Lieferung ab, wurden die Versandkosten von Hand gesetzt (oder der Tarif hat sich seitdem geändert – dann
     * ebenfalls nicht stillschweigend ändern). Fehler im Probelauf: nicht als manuell werten, protokollieren.
     */
    private function isManual(OrderEntity $order, OrderDeliveryEntity $delivery, Context $context): bool
    {
        try {
            $flagged = self::withTariffRecalculation($context);
            $cart = $this->orderConverter->convertToCart($order, $flagged);
            $salesChannelContext = $this->orderConverter->assembleSalesChannelContext($order, $flagged);
            $calculated = $this->processor->process($cart, $salesChannelContext, new CartBehavior($salesChannelContext->getPermissions()));
            $costs = null;
            foreach ($calculated->getDeliveries() as $cartDelivery) {
                $original = $cartDelivery->getExtension(OrderConverter::ORIGINAL_ID);
                if ($original !== null && ($original->getVars()['id'] ?? null) === $delivery->getId()) {
                    $costs = $cartDelivery->getShippingCosts()->getTotalPrice();
                }
            }

            return self::differs($delivery->getShippingCosts()->getTotalPrice(), $costs);
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Probelauf Versandkosten fehlgeschlagen: ' . $e->getMessage(), ['exception' => $e]);

            return false;
        }
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        // wie RecalculationService::fetchOrder (convertToCart, assembleSalesChannelContext)
        $criteria = (new Criteria([$orderId]))
            ->addAssociations([
                'primaryOrderDelivery',
                'lineItems.downloads',
                'transactions.stateMachineState',
                'deliveries.shippingMethod.tax',
                'deliveries.shippingMethod.deliveryTime',
                'deliveries.positions.orderLineItem',
                'deliveries.shippingOrderAddress.country',
                'deliveries.shippingOrderAddress.countryState',
            ]);

        $order = null;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($criteria, &$order): void {
            $order = $this->orderRepository->search($criteria, $system)->getEntities()->first();
        });

        return $order instanceof OrderEntity ? $order : null;
    }

    private function shippingMethodExists(string $shippingMethodId, Context $context): bool
    {
        $found = false;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($shippingMethodId, &$found): void {
            $found = $this->shippingMethodRepository->search(new Criteria([$shippingMethodId]), $system)->getTotal() > 0;
        });

        return $found;
    }

    private function hasShipments(string $orderId, Context $context): bool
    {
        $criteria = (new Criteria())->addFilter(new EqualsFilter('orderId', $orderId));
        $found = false;
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($criteria, &$found): void {
            foreach ($this->shipmentRepository->search($criteria, $system)->getEntities() as $shipment) {
                if ($shipment->getStatus() !== ShipmentDefinition::STATUS_CANCELLED) {
                    $found = true;
                }
            }
        });

        return $found;
    }
}
