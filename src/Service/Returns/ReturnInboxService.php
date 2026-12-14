<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Returns;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Lohndruckerei\Vectura\Event\ReturnEvent;
use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Station „Retouren-Eingang“ (Vertrag sendungen.md 10.2): liest Ordos Retouren nur lesend per SQL (`ld_ordo_return`, lose, ohne
 * Klassen und Fremdschlüssel), bucht den Eingang ins eigene Protokoll `ld_vectura_return_receipt` und löst `vectura.return.received`
 * aus. Ordo hört auf den Namen und setzt die Retoure auf `received`. Ohne Ordo bleibt die Liste leer.
 */
class ReturnInboxService
{
    private const LIMIT = 200;

    public function __construct(
        private readonly Connection $connection,
        private readonly EventDispatcherInterface $dispatcher,
    ) {
    }

    public function hasOrdo(): bool
    {
        try {
            return $this->connection->createSchemaManager()->tablesExist(['ld_ordo_return']);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array{ordo: bool, expected: list<array<string, mixed>>, received: list<array<string, mixed>>, counts: array{expected: int, receivedToday: int}}
     */
    public function inbox(string $term): array
    {
        $received = $this->receivedToday();
        if (!$this->hasOrdo()) {
            return ['ordo' => false, 'expected' => [], 'received' => $received, 'counts' => ['expected' => 0, 'receivedToday' => \count($received)]];
        }
        $expected = array_map(ReturnRules::item(...), $this->rows('r.`state` IN (:states)', ['states' => ReturnRules::EXPECTED_STATES]));
        $all = \count($expected);
        $expected = array_values(array_filter($expected, static fn (array $item): bool => ReturnRules::matches($item, $term)));
        $received = array_values(array_filter($received, static fn (array $item): bool => ReturnRules::matches($item, $term)));

        return ['ordo' => true, 'expected' => $expected, 'received' => $received, 'counts' => ['expected' => $all, 'receivedToday' => \count($this->receivedToday())]];
    }

    /** Anzahl erwarteter Retouren (Kachel an der Station), eine Zählung */
    public function countExpected(): int
    {
        if (!$this->hasOrdo()) {
            return 0;
        }

        return (int) $this->connection->fetchOne(
            'SELECT COUNT(*) FROM `ld_ordo_return` WHERE `state` IN (:states)',
            ['states' => ReturnRules::EXPECTED_STATES],
            ['states' => ArrayParameterType::STRING]
        );
    }

    /**
     * Eingang buchen und `vectura.return.received` auslösen.
     *
     * @param array<string, mixed> $actor {type, userId?, name?}
     *
     * @return array{returnId: string, returnNumber: string, state: string, eventId: string}
     */
    public function receive(string $returnId, mixed $condition, mixed $note, array $actor, Context $context): array
    {
        $condition = ReturnRules::condition($condition);
        if ($condition === null) {
            throw ReturnInboxException::condition();
        }
        $returnId = strtolower($returnId);
        if (!Uuid::isValid($returnId) || !$this->hasOrdo()) {
            throw ReturnInboxException::notFound();
        }
        $rows = $this->rows('r.`id` = :id', ['id' => Uuid::fromHexToBytes($returnId)]);
        if ($rows === []) {
            throw ReturnInboxException::notFound();
        }
        $item = ReturnRules::item($rows[0]);
        if (!ReturnRules::isExpected($item['state']) || $this->isBooked($returnId)) {
            throw ReturnInboxException::notExpected($item['number']);
        }

        $note = ReturnRules::note($note);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $eventId = Uuid::randomHex();
        try {
            $this->connection->insert('`ld_vectura_return_receipt`', [
                // Spalten mit Backticks: `condition` ist in MySQL ein reserviertes Wort
                '`id`' => Uuid::randomBytes(),
                '`return_id`' => Uuid::fromHexToBytes($returnId),
                '`return_number`' => $item['number'],
                '`order_id`' => \is_string($item['orderId']) && Uuid::isValid($item['orderId']) ? Uuid::fromHexToBytes($item['orderId']) : null,
                '`condition`' => $condition,
                '`note`' => $note,
                '`received_at`' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                '`user_id`' => \is_string($actor['userId'] ?? null) && Uuid::isValid($actor['userId']) ? Uuid::fromHexToBytes($actor['userId']) : null,
                '`actor_name`' => \is_string($actor['name'] ?? null) ? mb_substr($actor['name'], 0, 255) : null,
                '`event_id`' => Uuid::fromHexToBytes($eventId),
                '`created_at`' => $now->format(Defaults::STORAGE_DATE_TIME_FORMAT),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ReturnInboxException::notExpected($item['number']);
        }

        $payload = ReturnRules::receivedPayload($item, $condition, $note, $now, $actor, $eventId);
        $this->dispatcher->dispatch(new ReturnEvent(ReturnEvent::RECEIVED, $payload, $context), ReturnEvent::RECEIVED);

        $state = $this->connection->fetchOne('SELECT `state` FROM `ld_ordo_return` WHERE `id` = :id', ['id' => Uuid::fromHexToBytes($returnId)]);

        return ['returnId' => $returnId, 'returnNumber' => $item['number'], 'state' => \is_string($state) ? $state : $item['state'], 'eventId' => $eventId];
    }

    private function isBooked(string $returnId): bool
    {
        return $this->connection->fetchOne('SELECT 1 FROM `ld_vectura_return_receipt` WHERE `return_id` = :id', ['id' => Uuid::fromHexToBytes($returnId)]) !== false;
    }

    /**
     * Eingänge von heute (Zeitzone des Versand-Arbeitsplatzes), neueste zuerst.
     *
     * @return list<array<string, mixed>>
     */
    private function receivedToday(): array
    {
        $from = (new \DateTimeImmutable(DispatchLoader::today() . ' 00:00:00', new \DateTimeZone(DispatchLoader::TIMEZONE)))->setTimezone(new \DateTimeZone('UTC'));
        $rows = $this->connection->fetchAllAssociative(
            'SELECT LOWER(HEX(rr.`return_id`)) AS returnId, rr.`return_number` AS number, LOWER(HEX(rr.`order_id`)) AS orderId,
                    o.`order_number` AS orderNumber, rr.`condition`, rr.`note`, rr.`received_at` AS receivedAt, rr.`actor_name` AS actor
             FROM `ld_vectura_return_receipt` rr
             LEFT JOIN `order` o ON o.`id` = rr.`order_id` AND o.`version_id` = :live
             WHERE rr.`received_at` >= :from
             ORDER BY rr.`received_at` DESC
             LIMIT ' . self::LIMIT,
            ['from' => $from->format(Defaults::STORAGE_DATE_TIME_FORMAT), 'live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)]
        );

        return array_map(static fn (array $row): array => [
            'returnId' => (string) $row['returnId'],
            'number' => (string) $row['number'],
            'orderId' => $row['orderId'] !== null && $row['orderId'] !== '' ? (string) $row['orderId'] : null,
            'orderNumber' => $row['orderNumber'] !== null ? (string) $row['orderNumber'] : null,
            'condition' => (string) $row['condition'],
            'note' => $row['note'] !== null ? (string) $row['note'] : null,
            'receivedAt' => (new \DateTimeImmutable((string) $row['receivedAt'], new \DateTimeZone('UTC')))->format(\DATE_ATOM),
            'actor' => $row['actor'] !== null ? (string) $row['actor'] : null,
        ], $rows);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return list<array<string, mixed>>
     */
    private function rows(string $where, array $params): array
    {
        $types = isset($params['states']) ? ['states' => ArrayParameterType::STRING] : [];

        return $this->connection->fetchAllAssociative(
            "SELECT LOWER(HEX(r.`id`)) AS id, r.`number`, LOWER(HEX(r.`order_id`)) AS orderId, r.`positions`, r.`reason`, r.`note`,
                    r.`state`, r.`label`, r.`created_at` AS createdAt, r.`updated_at` AS updatedAt, o.`order_number` AS orderNumber,
                    TRIM(CONCAT(COALESCE(oc.`company`, ''), IF(oc.`company` IS NULL OR oc.`company` = '', '', ' · '),
                         COALESCE(oc.`first_name`, ''), ' ', COALESCE(oc.`last_name`, ''))) AS customerName
             FROM `ld_ordo_return` r
             LEFT JOIN `order` o ON o.`id` = r.`order_id` AND o.`version_id` = :live
             LEFT JOIN `order_customer` oc ON oc.`order_id` = o.`id` AND oc.`order_version_id` = o.`version_id`
             WHERE " . $where . '
             ORDER BY COALESCE(r.`updated_at`, r.`created_at`) ASC
             LIMIT ' . self::LIMIT,
            $params + ['live' => Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
            $types
        );
    }
}
