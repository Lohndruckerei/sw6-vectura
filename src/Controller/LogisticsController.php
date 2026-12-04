<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\Logistics\LogisticsSuggestionService;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Shopware\Core\Framework\Context;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Logistik-Vorschläge für Mensura (docs/contract/logistik-vorschlaege.md). Einkaufsdaten: nur mit dem Zusatzrecht
 * `ld_vectura.cost`, sonst 403; nie Store-API.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class LogisticsController
{
    public const ERROR_INVALID_PERIOD = 'LD_VECTURA__LOGISTICS_INVALID_PERIOD';

    public function __construct(private readonly LogisticsSuggestionService $suggestionService)
    {
    }

    #[Route(path: '/api/_action/ld-vectura/logistics/suggestions', name: 'api.action.ld_vectura.logistics.suggestions', defaults: ['_acl' => ['ld_vectura.cost']], methods: ['GET'])]
    public function suggestions(Request $request, Context $context): JsonResponse
    {
        $from = $request->query->get('from');
        $to = $request->query->get('to');

        try {
            return new JsonResponse($this->suggestionService->suggestions(
                \is_string($from) ? trim($from) : null,
                \is_string($to) ? trim($to) : null,
                $context,
            ));
        } catch (ShipmentException $e) {
            return new JsonResponse(['errors' => [[
                'status' => (string) Response::HTTP_BAD_REQUEST,
                'code' => self::ERROR_INVALID_PERIOD,
                'title' => 'Invalid period',
                'detail' => $e->getMessage(),
            ]]], Response::HTTP_BAD_REQUEST);
        }
    }
}
