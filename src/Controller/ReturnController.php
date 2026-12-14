<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Lohndruckerei\Vectura\Service\Returns\ReturnInboxException;
use Lohndruckerei\Vectura\Service\Returns\ReturnInboxService;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Station „Retouren-Eingang“ (Stationen Stufe 6, Vertrag sendungen.md 10.2): erwartete Retouren aus Ordo, Eingang buchen
 * (`vectura.return.received`). Rechte wie die übrigen Einträge des Versand-Arbeitsplatzes: Ansehen `ld_vectura.viewer`,
 * Buchen `ld_vectura.ship`.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class ReturnController
{
    /**
     * @param EntityRepository<\Shopware\Core\System\User\UserCollection> $userRepository
     */
    public function __construct(
        private readonly ReturnInboxService $inbox,
        private readonly EntityRepository $userRepository,
    ) {
    }

    #[Route(path: '/api/_action/ld-vectura/returns/inbox', name: 'api.action.ld_vectura.returns.inbox', defaults: ['_acl' => ['ld_vectura.viewer']], methods: ['GET'])]
    public function inbox(Request $request): JsonResponse
    {
        return new JsonResponse(['data' => $this->inbox->inbox(trim((string) $request->query->get('term', '')))]);
    }

    #[Route(path: '/api/_action/ld-vectura/returns/{returnId}/receive', name: 'api.action.ld_vectura.returns.receive', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function receive(string $returnId, Request $request, Context $context): JsonResponse
    {
        try {
            $result = $this->inbox->receive($returnId, $request->request->get('condition'), $request->request->get('note'), $this->actor($context), $context);
        } catch (ReturnInboxException $e) {
            return new JsonResponse(['errors' => [['status' => (string) $e->getStatus(), 'code' => $e->getErrorCode(), 'detail' => $e->getMessage()]]], $e->getStatus());
        }

        return new JsonResponse(['data' => $result]);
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
