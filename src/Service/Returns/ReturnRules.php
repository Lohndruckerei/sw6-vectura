<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Returns;

use Lohndruckerei\Vectura\Event\ReturnEvent;

/**
 * Retouren-Eingang (Vertrag sendungen.md 10.2/10.3), rein funktional: erwartete Retouren aus Ordos Lesedienst `ordo.order_read` aufbereiten,
 * Suche, Prüfung der Buchung und Inhalt von `vectura.return.received`.
 */
final class ReturnRules
{
    /** Ordo-Status, in denen Ware erwartet wird */
    public const EXPECTED_STATES = ['approved', 'label_sent'];

    /** Zustand der Ware wie Ordo `receipt.condition` */
    public const CONDITIONS = ['ok', 'damaged', 'incomplete'];

    public const MAX_NOTE = 1000;

    private function __construct()
    {
    }

    /** Zustand prüfen; ungültig → null */
    public static function condition(mixed $value): ?string
    {
        return \is_string($value) && \in_array($value, self::CONDITIONS, true) ? $value : null;
    }

    public static function note(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : mb_substr($value, 0, self::MAX_NOTE);
    }

    public static function isExpected(mixed $state): bool
    {
        return \is_string($state) && \in_array($state, self::EXPECTED_STATES, true);
    }

    /**
     * Zeile (aus `ordo.order_read`, siehe ReturnInboxService::rowFromRead) → Eintrag der Liste „erwartet“.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function item(array $row): array
    {
        $positions = [];
        foreach (self::json($row['positions'] ?? null) as $position) {
            if (!\is_array($position)) {
                continue;
            }
            $positions[] = [
                'orderLineItemId' => \is_string($position['orderLineItemId'] ?? null) ? $position['orderLineItemId'] : null,
                'positionNumber' => \is_string($position['positionNumber'] ?? null) ? $position['positionNumber'] : null,
                'label' => (string) ($position['label'] ?? ''),
                'quantity' => (int) ($position['quantity'] ?? 0),
                'custom' => (bool) ($position['custom'] ?? false),
            ];
        }
        $label = self::json($row['label'] ?? null);
        $labelInfo = $label === [] ? null : [
            'carrier' => self::str($label['carrier'] ?? null),
            'trackingCode' => self::str($label['trackingCode'] ?? null),
            'manual' => (bool) ($label['manual'] ?? false),
            'createdAt' => self::str($label['createdAt'] ?? null),
        ];

        return [
            'returnId' => (string) $row['id'],
            'number' => (string) $row['number'],
            'orderId' => self::str($row['orderId'] ?? null),
            'orderNumber' => self::str($row['orderNumber'] ?? null),
            'customerName' => self::str(trim((string) ($row['customerName'] ?? ''), " ·")),
            'state' => (string) $row['state'],
            'reason' => (string) ($row['reason'] ?? 'other'),
            'note' => self::str($row['note'] ?? null),
            'positions' => $positions,
            'label' => $labelInfo,
            'since' => self::str($row['updatedAt'] ?? null) ?? self::str($row['createdAt'] ?? null),
        ];
    }

    /**
     * Suche: RT-Nummer, Bestellnummer, Sendungsnummer des Scheins, Kunde (ohne Groß-/Kleinschreibung, Leerzeichen egal).
     *
     * @param array<string, mixed> $item
     */
    public static function matches(array $item, string $term): bool
    {
        $needle = self::normalize($term);
        if ($needle === '') {
            return true;
        }
        $haystack = [$item['number'] ?? null, $item['orderNumber'] ?? null, $item['customerName'] ?? null, $item['label']['trackingCode'] ?? null];
        foreach ($haystack as $value) {
            if (\is_string($value) && str_contains(self::normalize($value), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Inhalt von `vectura.return.received` (schema 1).
     *
     * @param array<string, mixed> $item   Eintrag aus item()
     * @param array<string, mixed> $actor  {type, userId?, name?}
     *
     * @return array<string, mixed>
     */
    public static function receivedPayload(array $item, string $condition, ?string $note, \DateTimeInterface $receivedAt, array $actor, string $eventId): array
    {
        return [
            'schema' => ReturnEvent::SCHEMA,
            'eventId' => $eventId,
            'key' => ReturnEvent::RECEIVED,
            'returnId' => (string) $item['returnId'],
            'returnNumber' => (string) $item['number'],
            'orderId' => $item['orderId'] ?? null,
            'orderNumber' => $item['orderNumber'] ?? null,
            'shipmentId' => null,
            'receivedAt' => $receivedAt->format(\DATE_ATOM),
            'condition' => $condition,
            'note' => $note,
            'actor' => $actor,
        ];
    }

    private static function normalize(string $value): string
    {
        return mb_strtolower(preg_replace('/\s+/u', '', $value) ?? $value);
    }

    /** @return array<mixed> */
    private static function json(mixed $value): array
    {
        if (\is_array($value)) {
            return $value;
        }
        if (!\is_string($value) || $value === '') {
            return [];
        }
        $decoded = json_decode($value, true);

        return \is_array($decoded) ? $decoded : [];
    }

    private static function str(mixed $value): ?string
    {
        return \is_string($value) && trim($value) !== '' ? $value : null;
    }
}
