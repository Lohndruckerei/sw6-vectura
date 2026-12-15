<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Storefront\Controller;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Sandbox\SandboxCarrierAdapter;
use Lohndruckerei\Vectura\Service\Sandbox\SandboxConfig;
use Lohndruckerei\Vectura\Service\Tracking\TrackingService;
use Lohndruckerei\Vectura\Service\Tracking\TrackingStatus;
use Shopware\Core\PlatformRequest;
use Shopware\Core\System\SalesChannel\SalesChannelContext;
use Shopware\Storefront\Controller\StorefrontController;
use Shopware\Storefront\Page\GenericPageLoader;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sendungsverfolgung des Testversands im Shop (KONZEPT-SANDBOX S1, sendungen.md 11.4): `/sandbox/sendung/<nr>` ist der
 * Tracking-Link in der Versandmail und im Kundenportal. Zeigt nur Stand und Verlauf, keine Anschrift oder Bestellung.
 * Holt beim Aufruf fällige Stände der Simulation nach.
 */
#[Route(defaults: [PlatformRequest::ATTRIBUTE_ROUTE_SCOPE => ['storefront']])]
class SandboxTrackingController extends StorefrontController
{
    public function __construct(
        private readonly GenericPageLoader $pageLoader,
        private readonly Connection $connection,
        private readonly TrackingService $tracking,
        private readonly SandboxConfig $config,
    ) {
    }

    #[Route(path: '/sandbox/sendung/{code}', name: 'frontend.ld_vectura.sandbox.tracking', defaults: ['XmlHttpRequest' => false], methods: ['GET'])]
    public function show(string $code, Request $request, SalesChannelContext $context): Response
    {
        $code = strtoupper(trim($code));
        $shipment = null;
        if (SandboxCarrierAdapter::isSandboxCode($code) && preg_match('/^[A-Z0-9-]{5,40}$/', $code) === 1) {
            $this->tracking->pollDue($context->getContext(), 5, null, $code);
            $shipment = $this->load($code);
        }

        $response = $this->renderStorefront('@LdVectura/storefront/page/ld-vectura/sandbox-tracking.html.twig', [
            'page' => $this->pageLoader->load($request, $context),
            'ldTracking' => [
                'code' => $code,
                'sandboxActive' => $this->config->isActive(),
                'shipment' => $shipment,
            ],
        ]);
        if ($shipment === null) {
            $response->setStatusCode(Response::HTTP_NOT_FOUND);
        }
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function load(string $code): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT s.status, s.tracking_status, s.tracking_events, s.shipped_at, COALESCE(s.carrier_name, c.name) AS carrier_name
             FROM ld_vectura_shipment s LEFT JOIN ld_vectura_carrier c ON c.code = s.carrier_key
             WHERE JSON_CONTAINS(s.tracking_codes, :code) ORDER BY s.created_at DESC LIMIT 1',
            ['code' => json_encode($code, \JSON_THROW_ON_ERROR)],
        );
        if ($row === false) {
            return null;
        }
        $events = json_decode((string) ($row['tracking_events'] ?? '[]'), true);
        $events = \is_array($events) ? array_reverse(array_values(array_filter($events, 'is_array'))) : [];
        $steps = [TrackingStatus::LABEL_CREATED, TrackingStatus::HANDED_OVER, TrackingStatus::IN_TRANSIT, TrackingStatus::DELIVERED];
        $reached = array_column($events, 'status');

        return [
            'cancelled' => $row['status'] === 'cancelled',
            'status' => $row['tracking_status'],
            'statusLabel' => $row['status'] === 'cancelled' ? 'Storniert' : TrackingStatus::label($row['tracking_status']),
            'carrierName' => $row['carrier_name'],
            'steps' => array_map(static fn (string $step): array => [
                'key' => $step,
                'label' => TrackingStatus::label($step),
                'done' => \in_array($step, $reached, true),
            ], $steps),
            'events' => array_map(static fn (array $event): array => [
                'status' => $event['status'] ?? null,
                'text' => $event['text'] ?? TrackingStatus::label($event['status'] ?? null),
                'location' => $event['location'] ?? null,
                'occurredAt' => $event['occurredAt'] ?? null,
            ], $events),
        ];
    }
}
