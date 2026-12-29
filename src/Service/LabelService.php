<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentCollection;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentDefinition;
use Lohndruckerei\Vectura\Core\Content\Shipment\ShipmentEntity;
use Lohndruckerei\Vectura\Event\LabelEvent;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterException;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterInterface;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterRegistry;
use Lohndruckerei\Vectura\Service\Label\LabelMediaStore;
use Lohndruckerei\Vectura\Service\Sender\SenderProvider;
use Lohndruckerei\Vectura\Service\Shipment\ShipmentPayload;
use Lohndruckerei\Vectura\Service\Tracking\TrackingService;
use Lohndruckerei\Vectura\Service\Tracking\TrackingStatus;
use Psr\Log\LoggerInterface;
use Shopware\Core\Checkout\Order\Aggregate\OrderDelivery\OrderDeliveryEntity;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Checkout\Order\OrderEntity;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Paketschein-Dienst (sendungen.md Abschnitt 11, KONZEPT §9 Punkt 10, Opus INTEGRATION.md). Öffentlich, Dienst-ID =
 * Klassenname; beim internen PHP-Aufruf prüft er keine Vectura-Rechte (das tut der Aufrufer). Er wirft nie: Fehler stehen
 * in `errors[{code, detail}]`.
 *
 * `createLabel` bestellt den Schein beim Adapter des Versanddienstleisters (erster Adapter: Testversand/Sandbox), legt
 * **eine** Sendung `origin = label` als „versendet“ an (Ereignis `ld_vectura.shipment.shipped`, Versandmail mit
 * Tracking-Link) und startet die Sendungsverfolgung. Idempotent über `reference`.
 */
class LabelService
{
    /** Erlaubte Länge von `reference` */
    public const REFERENCE_MAX_LENGTH = 200;
    /** Sekunden, die ein zweiter Aufruf mit derselben Referenz auf den ersten wartet (danach „läuft noch“) */
    public const LOCK_WAIT_SECONDS = 100;

    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<ShipmentCollection> $shipmentRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $shipmentRepository,
        private readonly ShipmentService $shipmentService,
        private readonly TrackingService $tracking,
        private readonly CarrierAdapterRegistry $adapters,
        private readonly LabelMediaStore $mediaStore,
        private readonly SenderProvider $senderProvider,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly Connection $connection,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Sendungsgruppen je Lieferung als Vorschlag: `[{ groupKey, orderDeliveryId, carrierKey, packages[{ weightKg,
     * lengthMm, widthMm, heightMm }] }]`. Bis die Sendungsgruppen aus KONZEPT 9.1 gebaut sind: eine Gruppe `default`
     * je Lieferung mit einem Paket ohne Maße; `carrierKey` = erster aktiver Versanddienstleister mit Anbindung.
     *
     * @return list<array<string, mixed>>
     */
    public function packaging(string $orderId, Context $context): array
    {
        $order = Uuid::isValid($orderId) ? $this->loadOrder(strtolower($orderId), $context) : null;
        if ($order === null) {
            return [];
        }
        $carrierKey = $this->defaultCarrier()['code'] ?? null;
        $groups = [];
        foreach ($order->getDeliveries() ?? [] as $delivery) {
            $groups[] = [
                'groupKey' => ShipmentService::DEFAULT_GROUP,
                'orderDeliveryId' => $delivery->getId(),
                'carrierKey' => $carrierKey,
                'packages' => [['weightKg' => null, 'lengthMm' => null, 'widthMm' => null, 'heightMm' => null]],
            ];
        }

        return $groups;
    }

    /**
     * Paketschein erstellen. Anfrage `{ orderId, orderDeliveryId?, groupKey?, carrierKey?, packages[]?, reference,
     * lineItems[{orderLineItemId, quantity|null}]?, notifyCustomer?, actor? }`; ohne `lineItems` alle Warenpositionen
     * der Lieferung mit ihrer offenen Menge.
     *
     * @param array<string, mixed> $request
     *
     * @return array{success: bool, shipmentId: ?string, reference: ?string, carrierKey: ?string, trackingCodes: list<string>,
     *     trackingUrls: list<string>, labelMediaId: ?string, created: bool, errors: list<array{code: string, detail: string}>}
     */
    public function createLabel(array $request, Context $context): array
    {
        $reference = \is_string($request['reference'] ?? null) ? trim($request['reference']) : '';
        // Zeitüberschreitung in der Administration: sie fragt mit derselben Referenz nach. Gespeichert wird die Referenz erst nach PDF
        // und Adapter; ohne Sperre würden zwei gleichzeitige Aufrufe zwei Scheine und zwei Mails erzeugen. Der zweite wartet hier und
        // findet dann den fertigen Schein (`created = false`).
        $result = $this->withReferenceLock($reference, fn (): array => $this->createLabelLocked($request, $reference, $context));

        return $result ?? self::failure($reference, ['code' => 'in_progress', 'detail' => 'Der Paketschein zu dieser Referenz wird noch erstellt. Bitte kurz warten und die Seite neu laden, bevor ein neuer Versuch gestartet wird.']);
    }

    /**
     * Führt `$run` unter einer Sperre je Referenz aus (MySQL `GET_LOCK`, gilt je Verbindung und fällt bei Abbruch von selbst).
     * `null`, wenn die Sperre nach `LOCK_WAIT_SECONDS` nicht frei wurde; ohne Referenz keine Sperre.
     *
     * @template T
     *
     * @param callable(): T $run
     *
     * @return T|null
     */
    private function withReferenceLock(string $reference, callable $run): mixed
    {
        if ($reference === '') {
            return $run();
        }
        $name = 'ld_vectura_label_' . md5($reference);
        try {
            $got = (int) $this->connection->fetchOne('SELECT GET_LOCK(:name, :wait)', ['name' => $name, 'wait' => self::LOCK_WAIT_SECONDS]) === 1;
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Sperre je Referenz nicht möglich: ' . $e->getMessage());
            $got = false;
            // ohne Sperrdienst wie bisher arbeiten, statt den Versand zu blockieren
            return $run();
        }
        if (!$got) {
            return null;
        }
        try {
            return $run();
        } finally {
            try {
                $this->connection->fetchOne('SELECT RELEASE_LOCK(:name)', ['name' => $name]);
            } catch (\Throwable) {
            }
        }
    }

    /**
     * @param array<string, mixed> $request
     *
     * @return array<string, mixed>
     */
    private function createLabelLocked(array $request, string $reference, Context $context): array
    {
        try {
            if ($reference === '' || mb_strlen($reference) > self::REFERENCE_MAX_LENGTH) {
                throw new CarrierAdapterException(CarrierAdapterException::INVALID_INPUT, \sprintf('reference fehlt oder ist länger als %d Zeichen.', self::REFERENCE_MAX_LENGTH));
            }
            $existing = $this->findByReference($reference, $context);
            if ($existing !== null) {
                if ($existing->getStatus() === ShipmentDefinition::STATUS_CANCELLED) {
                    throw new CarrierAdapterException(CarrierAdapterException::ALREADY_CANCELLED, 'Der Paketschein zu dieser Referenz ist storniert; für einen neuen Schein eine neue Referenz verwenden.');
                }

                return $this->result($existing, false, $context);
            }

            $orderId = \is_string($request['orderId'] ?? null) ? strtolower(trim($request['orderId'])) : '';
            $order = Uuid::isValid($orderId) ? $this->loadOrder($orderId, $context) : null;
            if ($order === null) {
                throw new CarrierAdapterException(CarrierAdapterException::NOT_FOUND, 'Bestellung nicht gefunden.');
            }
            $delivery = self::delivery($order, \is_string($request['orderDeliveryId'] ?? null) ? strtolower($request['orderDeliveryId']) : null);
            if ($delivery === null) {
                throw new CarrierAdapterException(CarrierAdapterException::INVALID_INPUT, 'Die Bestellung hat keine passende Lieferung.');
            }

            $carrier = $this->carrier(\is_string($request['carrierKey'] ?? null) ? $request['carrierKey'] : null);
            $adapter = $this->adapters->get($carrier['adapter']);
            if ($adapter === null) {
                throw new CarrierAdapterException(CarrierAdapterException::CARRIER_UNAVAILABLE, \sprintf('Für „%s“ ist keine Anbindung eingerichtet.', $carrier['name']));
            }
            $adapter->assertAvailable();

            $recipient = self::recipient($delivery);
            $sender = $this->senderProvider->forOrder($order->getId(), $context) ?? [];
            if (trim((string) ($sender['company'] ?? $sender['name'] ?? '')) === '' || trim((string) ($sender['street'] ?? '')) === ''
                || trim((string) ($sender['zipcode'] ?? '')) === '' || trim((string) ($sender['city'] ?? '')) === '') {
                throw new CarrierAdapterException(CarrierAdapterException::SENDER_MISSING, 'Absender unvollständig: Firma, Straße, PLZ und Ort in der Vectura-Konfiguration (Neutraler Versand) eintragen.');
            }
            $packages = self::packages($request['packages'] ?? null);
            $lineItems = $this->lineItems($order, $delivery, $request['lineItems'] ?? null);
            $additional = filter_var($request['additional'] ?? false, \FILTER_VALIDATE_BOOLEAN);
            if (!$additional && empty($request['complaintId']) && !$this->hasOpenQuantity($order, $lineItems, $context)) {
                throw new CarrierAdapterException(CarrierAdapterException::ALREADY_SHIPPED, 'Diese Positionen sind schon versendet. Ein zweiter Paketschein ist nur als bewusste Zusatzsendung möglich.');
            }

            $label = $adapter->createLabel([
                'reference' => $reference,
                'orderNumber' => $order->getOrderNumber(),
                'carrierKey' => $carrier['code'],
                'carrierName' => $carrier['name'],
                'sender' => array_map(static fn (mixed $v): ?string => \is_string($v) ? $v : null, $sender),
                'recipient' => $recipient,
                'packages' => $packages,
                'lineItems' => $lineItems,
            ]);
            $mediaId = $this->mediaStore->save($label['pdf'], $label['fileName'], $context);

            $actor = ShipmentPayload::actor($request['actor'] ?? null);
            $registered = $this->shipmentService->registerLabel([
                'orderId' => $order->getId(),
                'externalId' => 'label:' . $reference,
                'groupKey' => $request['groupKey'] ?? null,
                'lineItems' => $lineItems,
                'trackingCodes' => $label['trackingCodes'],
                'carrierKey' => $carrier['code'],
                // Zusatzsendung: keine zweite „komplett versandt“-Mail, außer ausdrücklich gewünscht
                'notifyCustomer' => $request['notifyCustomer'] ?? ($additional ? false : null),
                'actor' => $actor,
                'labelReference' => $reference,
                'labelMediaId' => $mediaId,
                // Ersatzsendung zu einer Reklamation (sendungen.md 7.5)
                'complaintId' => $request['complaintId'] ?? null,
                'complaintNumber' => $request['complaintNumber'] ?? null,
            ], $context);

            $this->tracking->apply($registered['shipmentId'], TrackingStatus::LABEL_CREATED, $context, [
                'source' => $adapter->getKey() === 'sandbox' ? 'sandbox' : 'carrier',
                'text' => 'Paketschein erstellt, Sendung angekündigt',
            ]);

            $shipment = $this->loadShipment($registered['shipmentId'], $context);
            if ($shipment === null) {
                throw new CarrierAdapterException(CarrierAdapterException::NOT_FOUND, 'Sendung nach dem Paketschein nicht gefunden.');
            }
            $this->event(LabelEvent::CREATED, $shipment, $order, $actor, $context);

            return $this->result($shipment, (bool) $registered['created'], $context);
        } catch (CarrierAdapterException $e) {
            return self::failure($reference, $e->toError());
        } catch (ShipmentException $e) {
            return self::failure($reference, ['code' => CarrierAdapterException::INVALID_INPUT, 'detail' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Paketschein nicht erstellt: ' . $e->getMessage(), ['exception' => $e]);

            return self::failure($reference, ['code' => CarrierAdapterException::CARRIER_UNAVAILABLE, 'detail' => 'Paketschein nicht erstellt: ' . $e->getMessage()]);
        }
    }

    /**
     * Paketschein stornieren: beim Adapter (nur vor der Übergabe) und die Sendung (`ld_vectura.shipment.cancelled`,
     * Grund `label_cancelled`, Nummer verschwindet aus der Lieferung). Schon storniert → `already_cancelled`.
     *
     * @param array{actor?: array<string, mixed>, reason?: string} $options
     *
     * @return array{success: bool, shipmentId: ?string, reference: string, cancelled: bool, errors: list<array{code: string, detail: string}>}
     */
    public function cancelLabel(string $reference, Context $context, array $options = []): array
    {
        $reference = trim($reference);
        $result = $this->withReferenceLock($reference, fn (): array => $this->cancelLabelLocked($reference, $context, $options));

        return $result ?? ['success' => false, 'shipmentId' => null, 'reference' => $reference, 'cancelled' => false, 'errors' => [[
            'code' => 'in_progress',
            'detail' => 'Zu diesem Paketschein läuft gerade noch ein Vorgang. Bitte kurz warten und die Seite neu laden.',
        ]]];
    }

    /**
     * @param array{actor?: array<string, mixed>, reason?: string} $options
     *
     * @return array{success: bool, shipmentId: ?string, reference: string, cancelled: bool, errors: list<array{code: string, detail: string}>}
     */
    private function cancelLabelLocked(string $reference, Context $context, array $options): array
    {
        $shipment = $reference !== '' ? $this->findByReference($reference, $context) : null;
        try {
            if ($shipment === null) {
                throw new CarrierAdapterException(CarrierAdapterException::NOT_FOUND, 'Kein Paketschein zu dieser Referenz.');
            }
            if ($shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED) {
                throw new CarrierAdapterException(CarrierAdapterException::ALREADY_CANCELLED, 'Der Paketschein ist schon storniert.');
            }
            $zone = new \DateTimeZone('Europe/Berlin');
            if ($shipment->getShippedAt()->setTimezone($zone)->format('Y-m-d') !== (new \DateTimeImmutable('now', $zone))->format('Y-m-d')) {
                throw new CarrierAdapterException(CarrierAdapterException::CANCEL_WINDOW_OVER, 'Ein Paketschein lässt sich nur am Versandtag stornieren. Danach bitte den Paketdienst fragen.');
            }
            $adapter = $this->tracking->adapterFor($shipment->getCarrierKey(), $context);
            if ($adapter === null) {
                throw new CarrierAdapterException(CarrierAdapterException::CARRIER_UNAVAILABLE, 'Für den Versanddienstleister der Sendung ist keine Anbindung eingerichtet.');
            }
            $adapter->cancelLabel(array_values($shipment->getTrackingCodes() ?? []), $shipment->getTrackingStatus());

            $actor = ShipmentPayload::actor($options['actor'] ?? null);
            $this->shipmentService->cancel($shipment->getId(), [
                'reasonCode' => 'label_cancelled',
                'reason' => \is_string($options['reason'] ?? null) && trim($options['reason']) !== '' ? trim($options['reason']) : 'Paketschein storniert',
                'customerActionRequired' => false,
                'actor' => $actor,
            ], $context);
            $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->shipmentRepository->update([[
                'id' => $shipment->getId(),
                'trackingNextAt' => null,
            ]], $system));

            $order = $this->loadOrder($shipment->getOrderId(), $context);
            $shipment = $this->loadShipment($shipment->getId(), $context) ?? $shipment;
            if ($order !== null) {
                $this->event(LabelEvent::CANCELLED, $shipment, $order, $actor, $context);
            }

            return ['success' => true, 'shipmentId' => $shipment->getId(), 'reference' => $reference, 'cancelled' => true, 'errors' => []];
        } catch (CarrierAdapterException $e) {
            return ['success' => false, 'shipmentId' => $shipment?->getId(), 'reference' => $reference, 'cancelled' => false, 'errors' => [$e->toError()]];
        } catch (\Throwable $e) {
            $this->logger->error('LdVectura: Paketschein nicht storniert: ' . $e->getMessage(), ['exception' => $e]);

            return ['success' => false, 'shipmentId' => $shipment?->getId(), 'reference' => $reference, 'cancelled' => false, 'errors' => [[
                'code' => CarrierAdapterException::CARRIER_UNAVAILABLE,
                'detail' => 'Paketschein nicht storniert: ' . $e->getMessage(),
            ]]];
        }
    }

    /**
     * Versanddienstleister mit Anbindung, die gerade nutzbar sind (für die Administration):
     * `[{ code, name, adapter, adapterName, available, reason }]`.
     *
     * @return list<array<string, mixed>>
     */
    public function carriers(): array
    {
        $result = [];
        foreach ($this->connection->fetchAllAssociative('SELECT code, name, adapter, active FROM ld_vectura_carrier WHERE adapter IS NOT NULL ORDER BY name') as $row) {
            $adapter = $this->adapters->get((string) $row['adapter']);
            $reason = null;
            if ($adapter === null) {
                $reason = 'Anbindung unbekannt';
            } elseif (!(bool) $row['active']) {
                $reason = 'Versanddienstleister inaktiv';
            } else {
                try {
                    $adapter->assertAvailable();
                } catch (CarrierAdapterException $e) {
                    $reason = $e->getMessage();
                }
            }
            $result[] = [
                'code' => (string) $row['code'],
                'name' => (string) $row['name'],
                'adapter' => (string) $row['adapter'],
                'adapterName' => $adapter?->getName(),
                'available' => $reason === null,
                'reason' => $reason,
            ];
        }

        return $result;
    }

    /**
     * @return array{code: string, name: string, adapter: ?string}
     */
    private function carrier(?string $carrierKey): array
    {
        if ($carrierKey !== null && trim($carrierKey) !== '') {
            $row = $this->connection->fetchAssociative(
                'SELECT code, name, adapter, active FROM ld_vectura_carrier WHERE code = :code',
                ['code' => strtolower(trim($carrierKey))],
            );
            if ($row === false) {
                throw new CarrierAdapterException(CarrierAdapterException::CARRIER_UNAVAILABLE, \sprintf('Versanddienstleister „%s“ ist unbekannt.', $carrierKey));
            }
            if (!(bool) $row['active']) {
                throw new CarrierAdapterException(CarrierAdapterException::CARRIER_UNAVAILABLE, \sprintf('Versanddienstleister „%s“ ist inaktiv.', $row['name']));
            }

            return ['code' => (string) $row['code'], 'name' => (string) $row['name'], 'adapter' => $row['adapter'] !== null ? (string) $row['adapter'] : null];
        }
        $default = $this->defaultCarrier();
        if ($default === null) {
            throw new CarrierAdapterException(
                CarrierAdapterException::CARRIER_UNAVAILABLE,
                'Kein aktiver Versanddienstleister mit Anbindung. Im Testsystem: „Sandbox aktiv“ einschalten und den Versanddienstleister „Testversand (Sandbox)“ aktivieren.',
            );
        }

        return $default;
    }

    /**
     * @return array{code: string, name: string, adapter: ?string}|null
     */
    private function defaultCarrier(): ?array
    {
        foreach ($this->connection->fetchAllAssociative('SELECT code, name, adapter FROM ld_vectura_carrier WHERE active = 1 AND adapter IS NOT NULL ORDER BY name') as $row) {
            if ($this->adapters->get((string) $row['adapter']) instanceof CarrierAdapterInterface) {
                return ['code' => (string) $row['code'], 'name' => (string) $row['name'], 'adapter' => (string) $row['adapter']];
            }
        }

        return null;
    }

    private static function delivery(OrderEntity $order, ?string $deliveryId): ?OrderDeliveryEntity
    {
        $deliveries = $order->getDeliveries();
        if ($deliveries === null || $deliveries->count() === 0) {
            return null;
        }
        if ($deliveryId !== null) {
            return $deliveries->get($deliveryId);
        }
        $primaryId = method_exists($order, 'getPrimaryOrderDeliveryId') ? $order->getPrimaryOrderDeliveryId() : null;

        return ($primaryId !== null ? $deliveries->get($primaryId) : null) ?? $deliveries->first();
    }

    /**
     * @return array<string, ?string>
     */
    private static function recipient(OrderDeliveryEntity $delivery): array
    {
        $address = $delivery->getShippingOrderAddress();
        if ($address === null || trim($address->getStreet()) === '' || trim((string) $address->getZipcode()) === '' || trim($address->getCity()) === '') {
            throw new CarrierAdapterException(CarrierAdapterException::ADDRESS_INVALID, 'Lieferadresse unvollständig: Straße, PLZ und Ort sind Pflicht.');
        }

        return [
            'company' => $address->getCompany(),
            'department' => $address->getDepartment(),
            'name' => trim($address->getFirstName() . ' ' . $address->getLastName()),
            'street' => $address->getStreet(),
            'additionalAddressLine1' => $address->getAdditionalAddressLine1(),
            'zipcode' => $address->getZipcode(),
            'city' => $address->getCity(),
            'countryIso' => $address->getCountry()?->getIso(),
        ];
    }

    /**
     * @return list<array{weightKg: ?float, lengthMm: ?int, widthMm: ?int, heightMm: ?int}>
     */
    private static function packages(mixed $packages): array
    {
        if (!\is_array($packages) || $packages === []) {
            return [['weightKg' => null, 'lengthMm' => null, 'widthMm' => null, 'heightMm' => null]];
        }
        $result = [];
        foreach (array_values($packages) as $package) {
            $package = \is_array($package) ? $package : [];
            $int = static fn (mixed $v): ?int => is_numeric($v) && (int) $v > 0 ? (int) $v : null;
            $result[] = [
                'weightKg' => is_numeric($package['weightKg'] ?? null) && (float) $package['weightKg'] > 0 ? (float) $package['weightKg'] : null,
                'lengthMm' => $int($package['lengthMm'] ?? null),
                'widthMm' => $int($package['widthMm'] ?? null),
                'heightMm' => $int($package['heightMm'] ?? null),
            ];
        }

        return $result;
    }

    /**
     * Ist von mindestens einer der gewählten Positionen noch etwas offen? Frühere versendete Sendungen (ohne Reklamation) zählen;
     * eine frühere Meldung ohne Menge gilt als vollständig versendet.
     *
     * @param list<array{orderLineItemId: string, quantity: int|null}> $lineItems
     */
    private function hasOpenQuantity(OrderEntity $order, array $lineItems, Context $context): bool
    {
        $criteria = (new Criteria())
            ->addFilter(new EqualsFilter('orderId', $order->getId()))
            ->addFilter(new EqualsFilter('status', ShipmentDefinition::STATUS_SHIPPED));
        $shipped = [];
        foreach ($this->shipmentRepository->search($criteria, $context)->getEntities() as $shipment) {
            if ($shipment->getComplaintId() !== null) {
                continue;
            }
            foreach ($shipment->getLineItems() ?? [] as $item) {
                if (!\is_array($item) || !\is_string($item['orderLineItemId'] ?? null)) {
                    continue;
                }
                $id = $item['orderLineItemId'];
                $shipped[$id] = isset($item['quantity']) && is_numeric($item['quantity']) ? ($shipped[$id] ?? 0) + (int) $item['quantity'] : \PHP_INT_MAX;
            }
        }
        $ordered = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            $ordered[$lineItem->getId()] = $lineItem->getQuantity();
        }
        foreach ($lineItems as $item) {
            if (($shipped[$item['orderLineItemId']] ?? 0) < ($ordered[$item['orderLineItemId']] ?? 0)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Positionen der Sendung: wie angefragt, sonst alle Warenpositionen der Lieferung mit offener Menge (`quantity` null).
     *
     * @return list<array{orderLineItemId: string, quantity: int|null}>
     */
    private function lineItems(OrderEntity $order, OrderDeliveryEntity $delivery, mixed $requested): array
    {
        if (\is_array($requested) && $requested !== []) {
            return array_values(array_map(static fn (mixed $item): array => [
                'orderLineItemId' => \is_array($item) && \is_string($item['orderLineItemId'] ?? null) ? $item['orderLineItemId'] : '',
                'quantity' => \is_array($item) && is_numeric($item['quantity'] ?? null) ? (int) $item['quantity'] : null,
            ], $requested));
        }
        $inDelivery = [];
        foreach ($delivery->getPositions() ?? [] as $position) {
            $inDelivery[$position->getOrderLineItemId()] = true;
        }
        $result = [];
        foreach ($order->getLineItems() ?? [] as $lineItem) {
            if (($lineItem->getVars()['good'] ?? false) !== true || ($inDelivery !== [] && !isset($inDelivery[$lineItem->getId()]))) {
                continue;
            }
            $result[] = ['orderLineItemId' => $lineItem->getId(), 'quantity' => null];
        }
        if ($result === []) {
            throw new CarrierAdapterException(CarrierAdapterException::INVALID_INPUT, 'Die Lieferung hat keine Warenpositionen.');
        }

        return $result;
    }

    /**
     * @param array{type: string, userId: ?string, name: ?string} $actor
     */
    private function event(string $name, ShipmentEntity $shipment, OrderEntity $order, array $actor, Context $context): void
    {
        $payload = [
            'schema' => 1,
            'eventId' => Uuid::randomHex(),
            'key' => $name,
            'reference' => $shipment->getLabelReference(),
            'shipmentId' => $shipment->getId(),
            'orderId' => $order->getId(),
            'orderNumber' => $order->getOrderNumber(),
            'orderDeliveryId' => $shipment->getOrderDeliveryId(),
            'groupKey' => $shipment->getGroupKey(),
            'carrierKey' => $shipment->getCarrierKey(),
            'trackingCodes' => array_values($shipment->getTrackingCodes() ?? []),
            'labelMediaId' => $shipment->getLabelMediaId(),
            'occurredAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'actor' => $actor,
        ];
        try {
            $this->eventDispatcher->dispatch(new LabelEvent($name, $payload, $context), $name);
        } catch (\Throwable $e) {
            $this->logger->warning('LdVectura: Ereignis ' . $name . ' – ein Empfänger ist gescheitert: ' . $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function result(ShipmentEntity $shipment, bool $created, Context $context): array
    {
        $codes = array_values($shipment->getTrackingCodes() ?? []);

        return [
            'success' => true,
            'shipmentId' => $shipment->getId(),
            'reference' => $shipment->getLabelReference(),
            'carrierKey' => $shipment->getCarrierKey(),
            'trackingCodes' => $codes,
            'trackingUrls' => $this->trackingUrls($shipment, $context),
            'labelMediaId' => $shipment->getLabelMediaId(),
            'created' => $created,
            'errors' => [],
        ];
    }

    /** @return list<string> */
    private function trackingUrls(ShipmentEntity $shipment, Context $context): array
    {
        $codes = array_values($shipment->getTrackingCodes() ?? []);
        $adapter = $this->tracking->adapterFor($shipment->getCarrierKey(), $context);
        if ($adapter !== null) {
            $urls = array_values(array_filter(array_map(static fn (string $code): ?string => $adapter->trackingUrl($code), $codes)));
            if ($urls !== []) {
                return $urls;
            }
        }

        return [];
    }

    /**
     * @param array{code: string, detail: string} $error
     *
     * @return array<string, mixed>
     */
    private static function failure(string $reference, array $error): array
    {
        return [
            'success' => false, 'shipmentId' => null, 'reference' => $reference !== '' ? $reference : null, 'carrierKey' => null,
            'trackingCodes' => [], 'trackingUrls' => [], 'labelMediaId' => null, 'created' => false, 'errors' => [$error],
        ];
    }

    /**
     * Schon vorhandener Schein zur Referenz für dieselbe Bestellung (nicht storniert), als Ergebnis wie `createLabel` mit
     * `created = false`; sonst null. Für die Nachfrage der Administration nach einer Zeitüberschreitung (N24).
     *
     * @return array<string, mixed>|null
     */
    public function existingResult(string $reference, string $orderId, Context $context): ?array
    {
        $reference = trim($reference);
        $shipment = $reference !== '' ? $this->findByReference($reference, $context) : null;
        if ($shipment === null || $shipment->getStatus() === ShipmentDefinition::STATUS_CANCELLED
            || strtolower($shipment->getOrderId()) !== strtolower($orderId)) {
            return null;
        }

        return $this->result($shipment, false, $context);
    }

    private function findByReference(string $reference, Context $context): ?ShipmentEntity
    {
        return $this->shipmentRepository->search(
            (new Criteria())->addFilter(new EqualsFilter('labelReference', $reference))->setLimit(1),
            $context,
        )->getEntities()->first();
    }

    private function loadShipment(string $shipmentId, Context $context): ?ShipmentEntity
    {
        return $this->shipmentRepository->search(new Criteria([$shipmentId]), $context)->getEntities()->first();
    }

    private function loadOrder(string $orderId, Context $context): ?OrderEntity
    {
        $criteria = (new Criteria([$orderId]))
            ->addAssociation('lineItems')
            ->addAssociation('deliveries.positions')
            ->addAssociation('deliveries.shippingOrderAddress.country');

        return $this->orderRepository->search($criteria, $context)->getEntities()->first();
    }
}
