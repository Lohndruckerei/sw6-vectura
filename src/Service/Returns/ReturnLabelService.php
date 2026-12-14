<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Returns;

use Shopware\Core\Framework\Context;

/**
 * Dienst `vectura.return_label` (Vertrag sendungen.md 10.1, Ordo-Vertrag 1.26 5.17.5): Rücksendeschein für eine Ordo-Retoure.
 *
 * Bis zur Anbindung der Versanddienstleister (N6b/V2) antwortet `create()` immer „von Hand“ (`manual: true`) und speichert nichts;
 * der Mitarbeiter lädt den Schein in Ordo hoch. Der Dienst wirft nie.
 */
class ReturnLabelService
{
    public const MANUAL_REASON = 'Rücksendeschein von Hand: Versanddienstleister noch nicht angebunden';

    /**
     * @param array<string, mixed> $request {returnId, returnNumber, orderId, positions[{orderLineItemId, quantity}], addressId, note}
     *
     * @return array{success: bool, manual: bool, shipmentId: ?string, carrier: ?string, trackingCode: ?string, mediaId: ?string, documentId: null, error: ?string}
     */
    public function create(array $request, Context $context): array
    {
        try {
            $problem = self::problem($request);

            return self::manual($problem ?? self::MANUAL_REASON);
        } catch (\Throwable $e) {
            return self::manual($e->getMessage());
        }
    }

    /** Fehlende Pflichtangaben der Anfrage als Text, sonst null */
    public static function problem(array $request): ?string
    {
        if (!\is_string($request['returnId'] ?? null) || $request['returnId'] === '') {
            return 'Rücksendeschein: Retoure fehlt';
        }
        if (!\is_string($request['orderId'] ?? null) || $request['orderId'] === '') {
            return 'Rücksendeschein: Bestellung fehlt';
        }
        if (!\is_array($request['positions'] ?? null) || $request['positions'] === []) {
            return 'Rücksendeschein: keine Positionen';
        }

        return null;
    }

    /** @return array{success: bool, manual: bool, shipmentId: ?string, carrier: ?string, trackingCode: ?string, mediaId: ?string, documentId: null, error: ?string} */
    private static function manual(string $error): array
    {
        return [
            'success' => false, 'manual' => true, 'shipmentId' => null, 'carrier' => null, 'trackingCode' => null,
            'mediaId' => null, 'documentId' => null, 'error' => $error,
        ];
    }
}
