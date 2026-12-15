<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;

/**
 * Inhalt des Sendungs-Ereignisses, schema 1 (docs/contract/sendungen.md Abschnitt 3), aus einem Sendungs-Datensatz
 * (reine PHP-Klasse, getestet). `reasonCode`, `reason` und `customerActionRequired` nur bei `cancelled`, sonst null.
 *
 * @phpstan-type ShipmentRow array{
 *     shipmentId: string, orderId: string, orderNumber: ?string, orderDeliveryId: ?string, groupKey: string,
 *     sourceKey: ?string, lineItems: list<array{orderLineItemId: string, quantity: int|null, quantityUnknown?: true}>, carrierKey: ?string,
 *     carrierName?: ?string, trackingCodes: list<string>, trackingUrls: list<string>, origin: string, externalId: ?string,
 *     actor: ?array<string, mixed>, reasonCode?: ?string, reason?: ?string, customerActionRequired?: ?bool,
 *     notifyCustomer?: ?bool, supplement?: bool, complaintId?: ?string, complaintNumber?: ?string
 * }
 */
final class ShipmentPayload
{
    /**
     * @param ShipmentRow $row
     *
     * @return array<string, mixed>
     */
    public static function build(string $key, string $eventId, \DateTimeInterface $occurredAt, array $row): array
    {
        $cancelled = $key === ShipmentStatusEvent::CANCELLED;
        $actor = \is_array($row['actor'] ?? null) ? $row['actor'] : [];

        return [
            'schema' => ShipmentStatusEvent::SCHEMA,
            'eventId' => $eventId,
            'key' => $key,
            'orderId' => $row['orderId'],
            'orderNumber' => $row['orderNumber'],
            'orderDeliveryId' => $row['orderDeliveryId'],
            'shipmentId' => $row['shipmentId'],
            'groupKey' => $row['groupKey'],
            'sourceKey' => $row['sourceKey'],
            'lineItems' => array_values($row['lineItems']),
            'carrierKey' => $row['carrierKey'],
            // sendungen.md 1.1: freier Name, nur Anzeige
            'carrierName' => $row['carrierName'] ?? null,
            'trackingCodes' => array_values($row['trackingCodes']),
            'trackingUrls' => array_values($row['trackingUrls']),
            'occurredAt' => \DateTimeImmutable::createFromInterface($occurredAt)->format(\DATE_ATOM),
            'origin' => $row['origin'],
            'externalId' => $row['externalId'],
            'actorType' => \is_string($actor['type'] ?? null) ? $actor['type'] : 'system',
            'actorUserId' => \is_string($actor['userId'] ?? null) ? $actor['userId'] : null,
            'actorName' => \is_string($actor['name'] ?? null) ? $actor['name'] : null,
            'reasonCode' => $cancelled ? ($row['reasonCode'] ?? null) : null,
            'reason' => $cancelled ? ($row['reason'] ?? null) : null,
            'customerActionRequired' => $cancelled ? (bool) ($row['customerActionRequired'] ?? false) : null,
            // Runde 9 (Vertrag 5.1): Kunde benachrichtigt? Bei `cancelled` immer null
            'notifyCustomer' => $cancelled ? null : (bool) ($row['notifyCustomer'] ?? true),
            // Ergänzung 06.12.2026 (Vertrag 5.3): true = nur angehängte Positionen einer vorhandenen Sendung, keine Mail
            'supplement' => !$cancelled && (bool) ($row['supplement'] ?? false),
            // Reklamation (sendungen.md 7.5): Ersatzsendung zu dieser Reklamation, sonst null
            'complaintId' => $row['complaintId'] ?? null,
            'complaintNumber' => $row['complaintNumber'] ?? null,
            // Sendungsverfolgung (sendungen.md 11.3): Stand beim Versanddienstleister, sonst null
            'trackingStatus' => $row['trackingStatus'] ?? null,
        ];
    }

    /**
     * Auslöser normalisieren: `type` user | system | integration (sonst system), `userId` und `name` optional.
     *
     * @return array{type: string, userId: ?string, name: ?string}
     */
    public static function actor(mixed $actor): array
    {
        $actor = \is_array($actor) ? $actor : [];
        $type = \is_string($actor['type'] ?? null) && \in_array($actor['type'], ['user', 'system', 'integration'], true)
            ? $actor['type'] : 'system';

        return [
            'type' => $type,
            'userId' => \is_string($actor['userId'] ?? null) && $actor['userId'] !== '' ? $actor['userId'] : null,
            'name' => \is_string($actor['name'] ?? null) && $actor['name'] !== '' ? $actor['name'] : null,
        ];
    }
}
