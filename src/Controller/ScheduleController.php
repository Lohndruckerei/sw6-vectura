<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\Schedule\ScheduleBuilder;
use Lohndruckerei\Vectura\Service\Schedule\ScheduleProvider;
use Shopware\Core\Framework\Context;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Termine (docs/contract/termine.md 5 und 6): Store-API für Storefront und Portal, Admin-API als Simulator.
 * Termine rechnet nur der Server; die Store-API nimmt keine Bezugszeit `at` an.
 */
class ScheduleController
{
    public const ERROR_INVALID_INPUT = 'LD_VECTURA__SCHEDULE_INVALID_INPUT';

    public function __construct(private readonly ScheduleProvider $scheduleProvider)
    {
    }

    #[Route(path: '/store-api/ld-vectura/schedule', name: 'store-api.ld_vectura.schedule', defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['store-api']], methods: ['POST'])]
    public function storeApi(Request $request, SalesChannelContext $context): JsonResponse
    {
        $input = $request->request->all();
        if (\array_key_exists('at', $input) || \array_key_exists('salesChannelId', $input)) {
            return $this->invalid([\array_key_exists('at', $input) ? 'at' : 'salesChannelId']);
        }

        return $this->respond($this->scheduleProvider->forStoreApi($input, $context));
    }

    #[Route(path: '/api/_action/ld-vectura/schedule', name: 'api.action.ld_vectura.schedule', defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api'], '_acl' => ['ld_vectura_source:read']], methods: ['POST'])]
    public function adminApi(Request $request, Context $context): JsonResponse
    {
        return $this->respond($this->scheduleProvider->forAdminApi($request->request->all(), $context));
    }

    /**
     * @param array<string, mixed> $result
     */
    private function respond(array $result): JsonResponse
    {
        if (($result['reason'] ?? null) === ScheduleBuilder::REASON_INVALID_INPUT) {
            return $this->invalid($result['invalidFields'] ?? []);
        }

        return new JsonResponse($result);
    }

    /**
     * @param list<string> $fields
     */
    private function invalid(array $fields): JsonResponse
    {
        return new JsonResponse(['errors' => [[
            'status' => (string) Response::HTTP_BAD_REQUEST,
            'code' => self::ERROR_INVALID_INPUT,
            'title' => 'Invalid input',
            'detail' => 'Invalid fields: ' . implode(', ', $fields),
            'meta' => ['invalidFields' => array_values($fields)],
        ]]], Response::HTTP_BAD_REQUEST);
    }
}
