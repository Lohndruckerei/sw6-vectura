<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\ShipmentException;
use Lohndruckerei\Vectura\Service\ShipmentService;
use Lohndruckerei\Vectura\Service\ShipmentStatusProvider;
use Shopware\Core\Framework\Context;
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
    public function __construct(
        private readonly ShipmentService $shipmentService,
        private readonly ShipmentStatusProvider $statusProvider,
    ) {
    }

    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/shipments', name: 'api.action.ld_vectura.shipment.list', defaults: ['_acl' => ['order:read']], methods: ['GET'])]
    public function list(string $orderId, Context $context): JsonResponse
    {
        return new JsonResponse(['data' => $this->statusProvider->forOrder($orderId, $context)]);
    }

    /**
     * Sendung von Hand: `{ lineItems[{ orderLineItemId, quantity|null }], trackingCodes[], carrierKey? }`.
     */
    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/shipments', name: 'api.action.ld_vectura.shipment.create', defaults: ['_acl' => ['order:update']], methods: ['POST'])]
    public function create(string $orderId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();

        return $this->handle(fn (): array => $this->shipmentService->registerExternal([
            'orderId' => $orderId,
            'lineItems' => $body['lineItems'] ?? [],
            'carrierKey' => $body['carrierKey'] ?? null,
            'trackingCodes' => $body['trackingCodes'] ?? [],
            'source' => ShipmentService::SOURCE_MANUAL,
            'sourceKey' => $body['sourceKey'] ?? null,
            'externalId' => 'manual:' . Uuid::randomHex(),
            'occurredAt' => $body['occurredAt'] ?? null,
            'actor' => ['type' => 'user'],
        ], $context));
    }

    /**
     * Storno von Hand: `{ reasonCode?, reason?, customerActionRequired? }`.
     */
    #[Route(path: '/api/_action/ld-vectura/shipment/{shipmentId}/cancel', name: 'api.action.ld_vectura.shipment.cancel', defaults: ['_acl' => ['order:update']], methods: ['POST'])]
    public function cancel(string $shipmentId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();

        return $this->handle(fn (): array => $this->shipmentService->cancel($shipmentId, [
            'reasonCode' => $body['reasonCode'] ?? null,
            'reason' => $body['reason'] ?? null,
            'customerActionRequired' => (bool) ($body['customerActionRequired'] ?? false),
            'actor' => ['type' => 'user'],
        ], $context));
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
