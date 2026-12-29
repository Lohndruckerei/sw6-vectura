<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchBoard;
use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use Lohndruckerei\Vectura\Service\Dispatch\OutboxService;
use Lohndruckerei\Vectura\Service\Dispatch\ReplayGate;
use Lohndruckerei\Vectura\Service\LabelService;
use Lohndruckerei\Vectura\Service\Pickup\PickupReadySubscriber;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Service\ShipmentService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Versand-Arbeitsplatz bzw. Station „Versand“ als **Ausgangskorb** (V1, Stationen Stufe 4): Karte je Bestellung mit allen
 * Positionen, Paketschein (Sendung melden) und „Abholbereit melden“. Die Liste liest die Positionen aus Ordo (lose, nur lesend);
 * das Melden ruft dieselbe Funktion wie der Reiter „Sendungen“ der Bestellung (ShipmentService::registerExternal, Quelle
 * `manual`), Ordo schaltet danach selbst (V3).
 *
 * **Sperre (Stufe 4):** Hat die Bestellung Positionen in Ordo, gehen nur Positionen raus, die im Korb liegen, und nur wenn die
 * Bestellung vollständig ist oder eine Teillieferung (Freigabe von Ordo) sie umfasst (DispatchBoard::denyReason). Ohne Ordo
 * keine Sperre, ebenso bei abgeschaltetem Ausgangskorb (Einstellung `outboxActive`). `registerExternal` aus Lieferant, Opus oder Ordo bleibt ohne Sperre.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class DispatchController
{
    /** höchstens so viele Bestellungen je Sammelmeldung */
    private const MAX_ORDERS = 100;

    /**
     * @param EntityRepository<\Shopware\Core\System\User\UserCollection> $userRepository
     */
    public function __construct(
        private readonly DispatchLoader $loader,
        private readonly ShipmentService $shipmentService,
        private readonly EntityRepository $userRepository,
        private readonly PickupReadySubscriber $pickupReady,
        private readonly OutboxService $outbox,
        private readonly LabelService $labelService,
    ) {
    }

    /**
     * `area` = ship | pickup, `term` Suche, `untilTomorrow` = 1 nur bis morgen fällige.
     */
    #[Route(path: '/api/_action/ld-vectura/dispatch/list', name: 'api.action.ld_vectura.dispatch.list', defaults: ['_acl' => ['ld_vectura_shipment:read', 'order:read']], methods: ['GET'])]
    public function list(Request $request, Context $context): JsonResponse
    {
        return new JsonResponse(['data' => $this->loader->list(
            (string) $request->query->get('area', 'ship'),
            (string) $request->query->get('term', ''),
            $request->query->getBoolean('untilTomorrow'),
            $context->getLanguageId(),
            $this->outbox->isActive(),
            $context,
        )]);
    }

    #[Route(path: '/api/_action/ld-vectura/dispatch/shipped-today', name: 'api.action.ld_vectura.dispatch.shipped_today', defaults: ['_acl' => ['ld_vectura_shipment:read', 'order:read']], methods: ['GET'])]
    public function shippedToday(): JsonResponse
    {
        return new JsonResponse(['data' => $this->loader->shippedToday()]);
    }

    /**
     * Sammelmeldung: `{ orders: [{ orderId, lineItems[{ orderLineItemId, quantity|null }], trackingCodes[], carrierKey?, carrierName?,
     * notifyCustomer?, externalId? }] }`. Je Bestellung eine Sendung (`quantity` null = ganze offene Menge). Antwort je
     * Bestellung `{ orderId, ok, created?, shipmentId?, warnings?, error? }`; ein Fehler stoppt die anderen nicht.
     * `externalId` erzeugt der Client je Bestellung und Klick, damit ein Doppelklick dieselbe Sendung liefert.
     */
    #[Route(path: '/api/_action/ld-vectura/dispatch/ship', name: 'api.action.ld_vectura.dispatch.ship', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function ship(Request $request, Context $context): JsonResponse
    {
        $orders = $request->request->all()['orders'] ?? null;
        if (!\is_array($orders) || $orders === [] || \count($orders) > self::MAX_ORDERS) {
            return new JsonResponse(['errors' => [[
                'status' => '400',
                'code' => 'LD_VECTURA__INVALID_INPUT',
                'detail' => 'orders muss 1 bis ' . self::MAX_ORDERS . ' Bestellungen enthalten.',
            ]]], 400);
        }

        $actor = $this->actor($context);
        $results = [];
        foreach ($orders as $order) {
            $orderId = \is_array($order) && \is_string($order['orderId'] ?? null) ? $order['orderId'] : '';
            try {
                if (!\is_array($order)) {
                    throw ShipmentException::invalidInput('Eintrag ist keine Bestellung.');
                }
                $externalId = \is_string($order['externalId'] ?? null) && trim($order['externalId']) !== ''
                    ? trim($order['externalId'])
                    : 'manual:' . Uuid::randomHex();
                // Nachfrage nach Zeitüberschreitung (N24): Gibt es zum externalId schon eine Sendung, kommt sie zurück (created=false),
                // ohne die Sperre des Ausgangskorbs (die Positionen sind nach dem ersten Erfolg nicht mehr versandbereit)
                [$existingId, $denied] = ReplayGate::run(
                    fn (): ?array => ($id = $this->shipmentService->existingShipmentId($externalId, $orderId, $context)) !== null ? ['shipmentId' => $id] : null,
                    fn (): mixed => $this->guard($orderId, $order['lineItems'] ?? [], $context),
                );
                if ($denied !== null) {
                    throw $denied;
                }
                if ($existingId !== null) {
                    $results[] = ['orderId' => $orderId, 'ok' => true, 'created' => false, 'shipmentId' => $existingId['shipmentId'], 'warnings' => []];
                    continue;
                }
                // Das Recht `ld_vectura.ship` prüft die Route; geschrieben wird im Systembereich, damit „Melden“
                // kein `order:update` braucht (Logistik hat es nicht, Welle 2 V1)
                $result = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): array => $this->shipmentService->registerExternal([
                    'orderId' => $orderId,
                    'lineItems' => $order['lineItems'] ?? [],
                    'carrierKey' => $order['carrierKey'] ?? null,
                    'carrierName' => $order['carrierName'] ?? null,
                    'trackingCodes' => $order['trackingCodes'] ?? [],
                    'source' => ShipmentService::SOURCE_MANUAL,
                    'externalId' => $externalId,
                    'actor' => $actor,
                    'notifyCustomer' => ShipmentService::notifyCustomer($order['notifyCustomer'] ?? false, ShipmentService::SOURCE_MANUAL),
                ], $system));
                // Teillieferung: Ordo erkennt sie an den Positionen der Sendung und setzt sie auf versendet (Ordo-Vertrag 1.24, 5.15.3)
                $results[] = [
                    'orderId' => $orderId,
                    'ok' => true,
                    'created' => $result['created'],
                    'shipmentId' => $result['shipmentId'],
                    'warnings' => $result['warnings'],
                ];
            } catch (ShipmentException $e) {
                $results[] = ['orderId' => $orderId, 'ok' => false, 'code' => 'LD_VECTURA__' . strtoupper($e->getErrorCode()), 'error' => $e->getMessage()];
            }
        }

        return new JsonResponse(['data' => ['results' => $results]]);
    }

    /**
     * Ersatz versenden (Testtag R-1, Ordo-Vertrag 1.38.2): `{ orderId, complaintId, orderLineItemId, quantity?, carrierKey?, carrierName?,
     * trackingCodes?, notifyCustomer?, externalId? }`. Nur für Ersatzteile, die Ordo als versandbereit meldet
     * (`replacementsReady`); die Sendung ist eine Ersatzsendung der Reklamation (Vertrag 7.5) und braucht keine Position im Korb.
     */
    #[Route(path: '/api/_action/ld-vectura/dispatch/ship-replacement', name: 'api.action.ld_vectura.dispatch.ship_replacement', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function shipReplacement(Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();
        // Nachfrage nach Zeitüberschreitung (N24): schon versendet mit demselben Schlüssel → dieselbe Sendung, nicht „nicht bereit“
        $replay = fn (): ?JsonResponse => $this->replayedReplacement($body, $context);
        if (($again = $replay()) !== null) {
            return $again;
        }
        $entry = null;
        foreach ($this->loader->readyReplacements() as $candidate) {
            if ($candidate['complaintId'] === ($body['complaintId'] ?? null) && $candidate['orderId'] === ($body['orderId'] ?? null)
                && $candidate['orderLineItemId'] === ($body['orderLineItemId'] ?? null)) {
                $entry = $candidate;
                break;
            }
        }
        if ($entry === null) {
            if (($again = $replay()) !== null) {
                return $again;
            }

            return self::error(409, 'LD_VECTURA__REPLACEMENT_NOT_READY', 'Dieser Ersatz ist nicht (mehr) als versandbereit gemeldet.');
        }
        $quantity = is_numeric($body['quantity'] ?? null) ? (int) $body['quantity'] : $entry['quantity'];
        if ($quantity < 1 || $quantity > $entry['quantity']) {
            return self::error(400, 'LD_VECTURA__INVALID_INPUT', 'Die Menge muss zwischen 1 und ' . $entry['quantity'] . ' liegen.');
        }
        // Mit Paketschein (`createLabel`): Schein beim Paketdienst bestellen, die Sendung kommt mit Nummer und Ersatz-Kennung zustande
        if (filter_var($body['createLabel'] ?? false, \FILTER_VALIDATE_BOOLEAN)) {
            $reference = \is_string($body['reference'] ?? null) && trim($body['reference']) !== '' ? trim($body['reference']) : 'vectura:' . Uuid::randomHex();
            $result = $this->labelService->createLabel([
                'orderId' => $entry['orderId'],
                'carrierKey' => $body['carrierKey'] ?? null,
                'lineItems' => [['orderLineItemId' => $entry['orderLineItemId'], 'quantity' => $quantity]],
                'notifyCustomer' => ShipmentService::notifyCustomer($body['notifyCustomer'] ?? false, ShipmentService::SOURCE_MANUAL),
                'reference' => $reference,
                'complaintId' => $entry['complaintId'],
                'complaintNumber' => $entry['complaintNumber'],
                'actor' => $this->actor($context),
            ], $context);
            if ($result['success'] !== true) {
                $error = $result['errors'][0] ?? ['code' => 'unknown', 'detail' => 'Paketschein nicht erstellt.'];

                return self::error(422, 'LD_VECTURA__LABEL_' . strtoupper((string) $error['code']), (string) $error['detail']);
            }

            return new JsonResponse(['data' => ['created' => (bool) ($result['created'] ?? true), 'shipmentId' => $result['shipmentId'], 'warnings' => [], 'trackingCodes' => $result['trackingCodes'] ?? []]]);
        }
        try {
            $externalId = \is_string($body['externalId'] ?? null) && trim($body['externalId']) !== '' ? trim($body['externalId']) : 'manual:' . Uuid::randomHex();
            $result = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): array => $this->shipmentService->registerExternal([
                'orderId' => $entry['orderId'],
                'lineItems' => [['orderLineItemId' => $entry['orderLineItemId'], 'quantity' => $quantity]],
                'carrierKey' => $body['carrierKey'] ?? null,
                'carrierName' => $body['carrierName'] ?? null,
                'trackingCodes' => $body['trackingCodes'] ?? [],
                'complaintId' => $entry['complaintId'],
                'complaintNumber' => $entry['complaintNumber'],
                'source' => ShipmentService::SOURCE_MANUAL,
                'externalId' => $externalId,
                'actor' => $this->actor($context),
                'notifyCustomer' => ShipmentService::notifyCustomer($body['notifyCustomer'] ?? false, ShipmentService::SOURCE_MANUAL),
            ], $system));
        } catch (ShipmentException $e) {
            return self::error(422, 'LD_VECTURA__' . strtoupper($e->getErrorCode()), $e->getMessage());
        }

        return new JsonResponse(['data' => ['created' => $result['created'], 'shipmentId' => $result['shipmentId'], 'warnings' => $result['warnings']]]);
    }

    /**
     * „Abholbereit melden“ (Station Abholung, Stufe 4): `{ orderId, lineItemIds[], notifyCustomer? }`. Gleiche Sperre wie beim
     * Paketschein. Setzt den Merker `ld_vectura_pickup_ready` (mit Positionen) und löst mit `notifyCustomer` (Vorgabe an) die Mail
     * „Abholbereit“ aus (Flow `ld_vectura.pickup.ready`, `source = vectura`). Danach bleibt die Bestellung in „Abholung“, bis
     * „Abgeholt“ (= `ship` ohne Sendungsnummer) sie als versendet meldet; erst das erledigt eine Teillieferung.
     */
    #[Route(path: '/api/_action/ld-vectura/dispatch/pickup-ready', name: 'api.action.ld_vectura.dispatch.pickup_ready', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function pickupReady(Request $request, Context $context): JsonResponse
    {
        $orderId = (string) $request->request->get('orderId', '');
        $lineItemIds = $request->request->all()['lineItemIds'] ?? [];
        $lineItemIds = \is_array($lineItemIds) ? array_values(array_filter($lineItemIds, 'is_string')) : [];
        if (!Uuid::isValid($orderId) || $lineItemIds === []) {
            return self::error(400, 'LD_VECTURA__INVALID_INPUT', 'orderId und mindestens eine Position sind Pflicht.');
        }
        try {
            $this->guard($orderId, array_map(static fn (string $id): array => ['orderLineItemId' => $id], $lineItemIds), $context);
        } catch (ShipmentException $e) {
            return self::error(400, 'LD_VECTURA__' . strtoupper($e->getErrorCode()), $e->getMessage());
        }
        $notify = $request->request->has('notifyCustomer') ? $request->request->getBoolean('notifyCustomer') : true;
        if (!$context->scope(Context::SYSTEM_SCOPE, fn (Context $system): bool => $this->pickupReady->report($orderId, $lineItemIds, $notify, $system))) {
            return self::error(400, 'LD_VECTURA__NOT_PICKUP', 'Diese Bestellung wird nicht abgeholt.');
        }

        return new JsonResponse(['data' => ['orderId' => strtolower($orderId), 'lineItemIds' => array_map('strtolower', $lineItemIds), 'notifyCustomer' => $notify]]);
    }

    /**
     * Sperre des Ausgangskorbs. Null = keine Ordo-Akte (frei), sonst die Karte der Bestellung.
     *
     * @param mixed $lineItems `[{ orderLineItemId }]`
     *
     * @return array<string, mixed>|null
     */
    /**
     * Ersatzsendung zum Schlüssel (Referenz mit Paketschein, sonst externalId) schon vorhanden: Antwort wie beim ersten Aufruf mit
     * `created = false`; sonst null.
     *
     * @param array<string, mixed> $body
     */
    private function replayedReplacement(array $body, Context $context): ?JsonResponse
    {
        $orderId = \is_string($body['orderId'] ?? null) ? $body['orderId'] : '';
        if ($orderId === '') {
            return null;
        }
        if (filter_var($body['createLabel'] ?? false, \FILTER_VALIDATE_BOOLEAN) && \is_string($body['reference'] ?? null)) {
            $existing = $this->labelService->existingResult($body['reference'], $orderId, $context);

            return $existing === null ? null : new JsonResponse(['data' => ['created' => false, 'shipmentId' => $existing['shipmentId'], 'warnings' => [], 'trackingCodes' => $existing['trackingCodes'] ?? []]]);
        }
        $id = \is_string($body['externalId'] ?? null) ? $this->shipmentService->existingShipmentId($body['externalId'], $orderId, $context) : null;

        return $id === null ? null : new JsonResponse(['data' => ['created' => false, 'shipmentId' => $id, 'warnings' => []]]);
    }

    private function guard(string $orderId, mixed $lineItems, Context $context): ?array
    {
        return $this->outbox->guard($orderId, $lineItems, $context->getLanguageId());
    }

    private static function error(int $status, string $code, string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'code' => $code, 'detail' => $detail]]], $status);
    }

    /**
     * @return array{type: string, userId?: string, name?: string}
     */
    private function actor(Context $context): array
    {
        $source = $context->getSource();
        $userId = $source instanceof AdminApiSource ? $source->getUserId() : null;
        if ($userId === null) {
            return ['type' => 'integration'];
        }

        $user = $this->userRepository->search(new Criteria([$userId]), $context)->getEntities()->first();
        $name = $user !== null ? trim($user->getFirstName() . ' ' . $user->getLastName()) : '';
        if ($name === '' && $user !== null) {
            $name = $user->getUsername();
        }

        return array_filter(['type' => 'user', 'userId' => $userId, 'name' => $name], static fn (string $value): bool => $value !== '');
    }
}
