<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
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
 * Versand-Arbeitsplatz (V1): Liste „heute zu versenden“ und Sammelmeldung „versendet“. Die Liste liest versandbereite
 * Positionen aus Ordo (lose, nur lesend); das Melden ruft dieselbe Funktion wie der Reiter „Sendungen“ der Bestellung
 * (ShipmentService::registerExternal, Quelle `manual`), Ordo schaltet danach selbst (V3).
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
    ) {
    }

    /**
     * `area` = ship | pickup, `term` Suche, `untilTomorrow` = 1 nur bis morgen fällige.
     */
    #[Route(path: '/api/_action/ld-vectura/dispatch/list', name: 'api.action.ld_vectura.dispatch.list', defaults: ['_acl' => ['ld_vectura_shipment:read', 'order:read']], methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->loader->list(
            (string) $request->query->get('area', 'ship'),
            (string) $request->query->get('term', ''),
            $request->query->getBoolean('untilTomorrow'),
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
    #[Route(path: '/api/_action/ld-vectura/dispatch/ship', name: 'api.action.ld_vectura.dispatch.ship', defaults: ['_acl' => ['ld_vectura.ship', 'order:update']], methods: ['POST'])]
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
                $result = $this->shipmentService->registerExternal([
                    'orderId' => $orderId,
                    'lineItems' => $order['lineItems'] ?? [],
                    'carrierKey' => $order['carrierKey'] ?? null,
                    'carrierName' => $order['carrierName'] ?? null,
                    'trackingCodes' => $order['trackingCodes'] ?? [],
                    'source' => ShipmentService::SOURCE_MANUAL,
                    'externalId' => $externalId,
                    'actor' => $actor,
                    'notifyCustomer' => ShipmentService::notifyCustomer($order['notifyCustomer'] ?? false, ShipmentService::SOURCE_MANUAL),
                ], $context);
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
