<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Service\ShipmentService;
use Lohndruckerei\Vectura\Service\ShipmentStatusProvider;
use Lohndruckerei\Vectura\Service\Tracking\TrackingService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\System\User\UserCollection;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API für Sendungen an der Bestellung (Eingabe und Storno von Hand). Rechte: Bestellung lesen bzw. bearbeiten.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class ShipmentController
{
    /**
     * @param EntityRepository<UserCollection> $userRepository
     */
    public function __construct(
        private readonly ShipmentService $shipmentService,
        private readonly ShipmentStatusProvider $statusProvider,
        private readonly EntityRepository $userRepository,
        private readonly ?TrackingService $tracking = null,
    ) {
    }

    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/shipments', name: 'api.action.ld_vectura.shipment.list', defaults: ['_acl' => ['order:read']], methods: ['GET'])]
    public function list(string $orderId, Context $context): JsonResponse
    {
        // Sendungsverfolgung: fällige Stände nachholen (sendungen.md 11.3), auch ohne laufende geplante Aufgaben
        $this->tracking?->pollDue($context, 20, $orderId);

        return new JsonResponse(['data' => $this->statusProvider->forOrder($orderId, $context)]);
    }

    /**
     * Sendung von Hand: `{ lineItems[{ orderLineItemId, quantity|null }], trackingCodes[], carrierKey?, carrierName?, externalId?,
     * notifyCustomer?, complaintId?, complaintNumber? }`. Mail an den Kunden nur mit `notifyCustomer = true` (Häkchen, Vorgabe false; Vertrag 5.1).
     * `externalId` erzeugt der Admin-Client je Formular (z. B. `manual:<uuid>`), damit ein Doppelklick dieselbe Sendung
     * liefert; ohne Angabe gilt eine Zufalls-ID.
     */
    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/shipments', name: 'api.action.ld_vectura.shipment.create', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function create(string $orderId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();
        $externalId = \is_string($body['externalId'] ?? null) && trim($body['externalId']) !== ''
            ? trim($body['externalId'])
            : 'manual:' . Uuid::randomHex();

        // Das Recht `ld_vectura.ship` prüft die Route; geschrieben wird im Systembereich, damit „Melden“ kein `order:update` braucht
        return $this->handle(fn (): array => $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): array => $this->shipmentService->registerExternal([
            'orderId' => $orderId,
            'lineItems' => $body['lineItems'] ?? [],
            'carrierKey' => $body['carrierKey'] ?? null,
            'carrierName' => $body['carrierName'] ?? null,
            'trackingCodes' => $body['trackingCodes'] ?? [],
            'source' => ShipmentService::SOURCE_MANUAL,
            'sourceKey' => $body['sourceKey'] ?? null,
            'externalId' => $externalId,
            'occurredAt' => $body['occurredAt'] ?? null,
            'actor' => $this->actor($context),
            'notifyCustomer' => ShipmentService::notifyCustomer($body['notifyCustomer'] ?? false, ShipmentService::SOURCE_MANUAL),
            // Ersatzsendung zu einer Reklamation (sendungen.md 7.5)
            'complaintId' => $body['complaintId'] ?? null,
            'complaintNumber' => $body['complaintNumber'] ?? null,
        ], $system)));
    }

    /**
     * Storno von Hand: `{ reasonCode?, reason?, customerActionRequired? }`.
     */
    #[Route(path: '/api/_action/ld-vectura/shipment/{shipmentId}/cancel', name: 'api.action.ld_vectura.shipment.cancel', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function cancel(string $shipmentId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();

        $actor = $this->actor($context);

        // Recht `ld_vectura.ship` prüft die Route; Schreiben im Systembereich, ohne `order:update`
        return $this->handle(fn (): array => $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): array => $this->shipmentService->cancel($shipmentId, [
            'reasonCode' => $body['reasonCode'] ?? null,
            'reason' => $body['reason'] ?? null,
            'customerActionRequired' => (bool) ($body['customerActionRequired'] ?? false),
            'actor' => $actor,
        ], $system)));
    }

    /**
     * Auslöser bei Eingabe von Hand (Vertrag: origin manual → actorType user mit actorUserId): angemeldeter Benutzer
     * der Administration mit Namen; Integrationen ohne Benutzer gelten als `integration`.
     *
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

    /**
     * @param callable(): array<string, mixed> $action
     */
    private function handle(callable $action): JsonResponse
    {
        try {
            return new JsonResponse(['data' => $action()]);
        } catch (ShipmentException $e) {
            $status = $e->getErrorCode() === ShipmentException::INVALID_INPUT ? Response::HTTP_BAD_REQUEST : Response::HTTP_NOT_FOUND;

            return new JsonResponse(['errors' => [[
                'status' => (string) $status,
                'code' => 'LD_VECTURA__' . strtoupper($e->getErrorCode()),
                'detail' => $e->getMessage(),
            ]]], $status);
        }
    }
}
