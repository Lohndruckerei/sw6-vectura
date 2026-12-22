<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\Damage\DamageReportService;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\User\UserCollection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API der Schadensfälle „Transportschaden“ (docs/contract/sendungen.md 7.3). Rechte: Bestellung lesen bzw.
 * bearbeiten.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class DamageReportController
{
    /**
     * @param EntityRepository<UserCollection> $userRepository
     */
    public function __construct(
        private readonly DamageReportService $damageReports,
        private readonly EntityRepository $userRepository,
    ) {
    }

    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/damage-reports', name: 'api.action.ld_vectura.damage_report.list', defaults: ['_acl' => ['order:read']], methods: ['GET'])]
    public function list(string $orderId, Request $request, Context $context): JsonResponse
    {
        return new JsonResponse(['data' => $this->damageReports->forOrder($orderId, $context, self::language($request))]);
    }

    /**
     * „Gemeldet am“ und Aktenzeichen: `{ reportedAt?: Y-m-d, carrierReference }`.
     */
    #[Route(path: '/api/_action/ld-vectura/damage-report/{id}/reported', name: 'api.action.ld_vectura.damage_report.reported', defaults: ['_acl' => ['ld_vectura.damage']], methods: ['POST'])]
    public function reported(string $id, Request $request, Context $context): JsonResponse
    {
        try {
            // Recht `ld_vectura.damage` prüft die Route; geschrieben wird im Systembereich, ohne `order:update` (E-1d, 22.12.2026)
            $actor = $this->actor($context);

            return new JsonResponse(['data' => $context->scope(Context::SYSTEM_SCOPE, fn (Context $system): array => $this->damageReports->report($id, $request->request->all(), $actor, $system, self::language($request)))]);
        } catch (ShipmentException $e) {
            $status = $e->getErrorCode() === ShipmentException::INVALID_INPUT ? Response::HTTP_BAD_REQUEST : Response::HTTP_NOT_FOUND;

            return new JsonResponse(['errors' => [[
                'status' => (string) $status,
                'code' => 'LD_VECTURA__' . strtoupper($e->getErrorCode()),
                'detail' => $e->getMessage(),
            ]]], $status);
        }
    }

    /** Sprache des Datenblocks nach `Accept-Language` (en…, sonst de). */
    public static function language(Request $request): string
    {
        return str_starts_with(strtolower((string) $request->headers->get('Accept-Language', '')), 'en') ? 'en' : 'de';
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
