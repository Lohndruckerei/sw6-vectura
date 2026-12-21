<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\Pickup\ShippingMethodChanger;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API „Versandart umstellen“ (Vertrag docs/contract/README.md, „Versandart umstellen per Admin-API“), nur für
 * Vecturas Administration. Recht: Bestellung bearbeiten.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class ShippingMethodController
{
    public function __construct(private readonly ShippingMethodChanger $changer)
    {
    }

    /**
     * Body `{ shippingMethodId, orderDeliveryId? }`; Antwort `data` = { orderId, orderDeliveryId, shippingMethodId, pickup,
     * previousPickup, shippingCosts{before, after}, amountTotal{before, after}, warnings[] }.
     */
    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/shipping-method', name: 'api.action.ld_vectura.order.shipping_method', defaults: ['_acl' => ['ld_vectura.change_shipping_method']], methods: ['POST'])]
    public function change(string $orderId, Request $request, Context $context): JsonResponse
    {
        try {
            return new JsonResponse(['data' => $this->changer->change($orderId, $request->request->all(), $context)]);
        } catch (ShipmentException $e) {
            $status = \in_array($e->getErrorCode(), [ShipmentException::INVALID_INPUT, ShipmentException::UNCHANGED], true)
                ? Response::HTTP_BAD_REQUEST
                : Response::HTTP_NOT_FOUND;

            return new JsonResponse(['errors' => [[
                'status' => (string) $status,
                'code' => 'LD_VECTURA__' . strtoupper($e->getErrorCode()),
                'detail' => $e->getMessage(),
            ]]], $status);
        }
    }
}
