<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Controller;

use Doctrine\DBAL\Connection;
use Shopware\Core\Content\Media\MediaCollection;
use Shopware\Core\Content\Media\MediaEntity;
use Shopware\Core\Content\Media\MediaService;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\PlatformRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Lieferschein des Kunden zum neutralen Versand (Gesamttest G-26): Das Partnerportal legt ihn als **private** Shopware-Media ab
 * und trägt die Media-ID in `order.customFields.ld_customer_delivery_note` ein. Dieser Weg liefert die Datei an die Versandkarte
 * aus, damit der Versand sie ausdrucken und beilegen kann.
 *
 * Es wird nur die Media ausgeliefert, die an der Bestellung hängt (nie eine frei gewählte Media-ID). Rechte wie die Versandliste:
 * `ld_vectura_shipment:read` und `order:read`. Gelesen wird über den Namen des Custom Fields, ohne Abhängigkeit vom Partnerportal.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['api']])]
class DeliveryNoteController
{
    public const CUSTOM_FIELD = 'ld_customer_delivery_note';

    /**
     * @param EntityRepository<MediaCollection> $mediaRepository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly EntityRepository $mediaRepository,
        private readonly MediaService $mediaService,
    ) {
    }

    #[Route(path: '/api/_action/ld-vectura/order/{orderId}/delivery-note', name: 'api.action.ld_vectura.order.delivery_note', defaults: ['_acl' => ['ld_vectura_shipment:read', 'order:read']], methods: ['GET'])]
    public function download(string $orderId, Context $context): Response
    {
        if (!Uuid::isValid($orderId)) {
            return self::error(Response::HTTP_BAD_REQUEST, 'LD_VECTURA__INVALID_INPUT', 'Ungültige Bestell-ID.');
        }
        $custom = $this->connection->fetchOne(
            'SELECT custom_fields FROM `order` WHERE id = :id AND version_id = :version',
            ['id' => Uuid::fromHexToBytes($orderId), 'version' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
        $fields = \is_string($custom) ? json_decode($custom, true) : null;
        $mediaId = \is_array($fields) ? ($fields[self::CUSTOM_FIELD] ?? null) : null;
        if (!\is_string($mediaId) || !Uuid::isValid($mediaId)) {
            return self::error(Response::HTTP_NOT_FOUND, 'LD_VECTURA__DELIVERY_NOTE_NOT_FOUND', 'Zu dieser Bestellung gibt es keinen Lieferschein des Kunden.');
        }

        // private Medien blendet Shopware außerhalb der Administration aus; die Bestellung ist über das Recht geprüft
        $media = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->mediaRepository->search(new Criteria([strtolower($mediaId)]), $system)->first());
        if (!$media instanceof MediaEntity || !$media->hasFile()) {
            return self::error(Response::HTTP_NOT_FOUND, 'LD_VECTURA__DELIVERY_NOTE_NOT_FOUND', 'Die Datei des Lieferscheins ist nicht mehr vorhanden.');
        }
        $content = $context->scope(Context::SYSTEM_SCOPE, fn (Context $system) => $this->mediaService->loadFile($media->getId(), $system));

        $name = trim((string) $media->getTitle()) !== '' ? trim((string) $media->getTitle()) : $media->getFileName() . ($media->getFileExtension() ? '.' . $media->getFileExtension() : '');
        $name = preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $name) ?? 'lieferschein.pdf';

        $response = new Response($content);
        $response->headers->set('Content-Type', $media->getMimeType() ?: 'application/octet-stream');
        $response->headers->set('Content-Disposition', 'inline; filename="' . $name . '"');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    private static function error(int $status, string $code, string $detail): JsonResponse
    {
        return new JsonResponse(['errors' => [['status' => (string) $status, 'code' => $code, 'detail' => $detail]]], $status);
    }
}
