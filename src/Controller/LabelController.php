<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Dispatch\OutboxService;
use Lohndruckerei\Vectura\Service\Label\LabelMediaStore;
use Lohndruckerei\Vectura\Service\LabelService;
use Lohndruckerei\Vectura\Service\Sandbox\SandboxConfig;
use Lohndruckerei\Vectura\Service\Sandbox\SandboxSimulator;
use Lohndruckerei\Vectura\Service\Dispatch\ReplayGate;
use Lohndruckerei\Vectura\Service\ShipmentException;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\User\UserCollection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Admin-API Paketschein und Versand-Sandbox (sendungen.md 11.6). Gleiche Formen wie der PHP-Dienst LabelService.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class LabelController
{
    /**
     * @param EntityRepository<UserCollection> $userRepository
     */
    public function __construct(
        private readonly LabelService $labelService,
        private readonly LabelMediaStore $mediaStore,
        private readonly SandboxSimulator $simulator,
        private readonly SandboxConfig $sandboxConfig,
        private readonly EntityRepository $userRepository,
        private readonly Connection $connection,
        private readonly OutboxService $outbox,
    ) {
    }

    /** Schalter für das gelbe Band „SANDBOX – nur Test“; jeder angemeldete Benutzer darf ihn lesen. */
    #[Route(path: '/api/_action/ld-vectura/sandbox', name: 'api.action.ld_vectura.sandbox.status', methods: ['GET'])]
    public function sandbox(): JsonResponse
    {
        return new JsonResponse(['data' => ['active' => $this->sandboxConfig->isActive(), 'stepMinutes' => $this->sandboxConfig->stepMinutes()]]);
    }

    #[Route(path: '/api/_action/ld-vectura/label/carriers', name: 'api.action.ld_vectura.label.carriers', defaults: ['_acl' => ['ld_vectura.viewer']], methods: ['GET'])]
    public function carriers(): JsonResponse
    {
        return new JsonResponse(['data' => $this->labelService->carriers()]);
    }

    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/packaging', name: 'api.action.ld_vectura.label.packaging', defaults: ['_acl' => ['ld_vectura.viewer']], methods: ['GET'])]
    public function packaging(string $orderId, Context $context): JsonResponse
    {
        return new JsonResponse(['data' => $this->labelService->packaging($orderId, $context)]);
    }

    /**
     * Paketschein: `{ reference, orderDeliveryId?, groupKey?, carrierKey?, packages[]?, lineItems[]?, notifyCustomer? }`.
     * `reference` erzeugt der Client je Dialog (z. B. `vectura:<uuid>`), damit ein Doppelklick denselben Schein liefert.
     */
    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/label', name: 'api.action.ld_vectura.label.create', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function create(string $orderId, Request $request, Context $context): JsonResponse
    {
        $body = $request->request->all();
        $reference = \is_string($body['reference'] ?? null) && trim($body['reference']) !== '' ? trim($body['reference']) : 'vectura:' . Uuid::randomHex();
        // Nachfrage nach Zeitüberschreitung (N24): Gibt es zur Referenz schon einen Schein, kommt er zurück (created=false), ohne die
        // Sperre des Ausgangskorbs: nach dem ersten Erfolg sind die Positionen nicht mehr versandbereit. Sonst Sperre wie bisher
        // (V-21): ohne versandbereite Position (oder Freigabe der Teillieferung) kein Paketschein.
        [$existing, $denied] = ReplayGate::run(
            fn (): ?array => $this->labelService->existingResult($reference, $orderId, $context),
            fn (): mixed => $this->outbox->guard($orderId, $body['lineItems'] ?? [], $context->getLanguageId()),
        );
        if ($existing !== null) {
            return self::answer($existing);
        }
        if ($denied !== null) {
            return self::answer(['success' => false, 'shipmentId' => null, 'reference' => null, 'carrierKey' => null, 'trackingCodes' => [],
                'trackingUrls' => [], 'labelMediaId' => null, 'created' => false,
                'errors' => [['code' => 'not_ready', 'detail' => $denied->getMessage()]]]);
        }
        $result = $this->labelService->createLabel([
            'orderId' => $orderId,
            'orderDeliveryId' => $body['orderDeliveryId'] ?? null,
            'groupKey' => $body['groupKey'] ?? null,
            'carrierKey' => $body['carrierKey'] ?? null,
            'packages' => $body['packages'] ?? null,
            'lineItems' => $body['lineItems'] ?? null,
            'notifyCustomer' => $body['notifyCustomer'] ?? null,
            'additional' => filter_var($body['additional'] ?? false, \FILTER_VALIDATE_BOOLEAN),
            'reference' => $reference,
            'actor' => $this->actor($context),
        ], $context);

        return self::answer($result);
    }

    #[Route(path: '/api/_action/ld-vectura/label/cancel', name: 'api.action.ld_vectura.label.cancel', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function cancel(Request $request, Context $context): JsonResponse
    {
        $reference = $request->request->get('reference');
        $result = $this->labelService->cancelLabel(\is_string($reference) ? $reference : '', $context, ['actor' => $this->actor($context)]);

        return self::answer($result);
    }

    /** PDF eines Paket- oder Rücksendescheins (nur Vectura-Scheine im privaten Medienordner) */
    #[Route(path: '/api/_action/ld-vectura/label/{mediaId}/pdf', name: 'api.action.ld_vectura.label.pdf', defaults: ['_acl' => ['ld_vectura.viewer']], methods: ['GET'])]
    public function pdf(string $mediaId, Context $context): Response
    {
        $fileName = Uuid::isValid($mediaId) ? $this->connection->fetchOne(
            "SELECT file_name FROM media WHERE id = :id AND private = 1 AND (file_name LIKE 'paketschein-%' OR file_name LIKE 'ruecksendeschein-%')",
            ['id' => Uuid::fromHexToBytes($mediaId)],
        ) : false;
        if (!\is_string($fileName)) {
            return new JsonResponse(['errors' => [['status' => '404', 'code' => 'LD_VECTURA__LABEL_NOT_FOUND', 'detail' => 'Schein nicht gefunden.']]], 404);
        }

        return new Response($this->mediaStore->load($mediaId, $context), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $fileName . '.pdf"',
        ]);
    }

    /** Sandbox-Knopf: `next` | `delivered` | `delivery_failed` | `returned` */
    #[Route(path: '/api/_action/ld-vectura/shipment/{shipmentId}/sandbox/{action}', name: 'api.action.ld_vectura.sandbox.trigger', defaults: ['_acl' => ['ld_vectura.ship']], methods: ['POST'])]
    public function trigger(string $shipmentId, string $action, Context $context): JsonResponse
    {
        try {
            return new JsonResponse(['data' => $this->simulator->trigger($shipmentId, $action, $this->actor($context), $context)]);
        } catch (ShipmentException $e) {
            $status = $e->getErrorCode() === ShipmentException::SHIPMENT_NOT_FOUND ? 404 : 400;

            return new JsonResponse(['errors' => [[
                'status' => (string) $status,
                'code' => 'LD_VECTURA__' . strtoupper($e->getErrorCode()),
                'detail' => $e->getMessage(),
            ]]], $status);
        }
    }

    /**
     * Erfolg 200 `{data}`, sonst 422 `{errors[{status, code: LD_VECTURA__LABEL_<CODE>, detail}], data}`.
     *
     * @param array<string, mixed> $result
     */
    private static function answer(array $result): JsonResponse
    {
        if ($result['success'] === true) {
            return new JsonResponse(['data' => $result]);
        }

        return new JsonResponse([
            'errors' => array_map(static fn (array $error): array => [
                'status' => '422',
                'code' => 'LD_VECTURA__LABEL_' . strtoupper($error['code']),
                'detail' => $error['detail'],
            ], $result['errors']),
            'data' => $result,
        ], 422);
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
        $user = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->userRepository->search(new Criteria([$userId]), $system)->getEntities()->first());
        $name = $user !== null ? trim($user->getFirstName() . ' ' . $user->getLastName()) : '';
        if ($name === '' && $user !== null) {
            $name = $user->getUsername();
        }

        return array_filter(['type' => 'user', 'userId' => $userId, 'name' => $name], static fn (string $value): bool => $value !== '');
    }
}
