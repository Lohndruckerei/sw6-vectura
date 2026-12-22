<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Returns;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Lohndruckerei\Vectura\Event\ReturnEvent;
use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\Uuid\Uuid;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

/**
 * Station „Retouren-Eingang“ (Vertrag sendungen.md 10.2): liest Ordos Retouren nur lesend über Ordos Lesedienst `ordo.order_read`
 * (Vertrag 5.31, seit 22.12.2026; lose, keine fremden Tabellen), bucht den Eingang ins eigene Protokoll `ld_vectura_return_receipt` und löst `vectura.return.received`
 * aus. Ordo hört auf den Namen und setzt die Retoure auf `received`. Ohne Ordo bleibt die Liste leer.
 */
class ReturnInboxService
{
    private const LIMIT = 200;

    public function __construct(
        private readonly Connection $connection,
        private readonly EventDispatcherInterface $dispatcher,
        private readonly ?object $orderRead = null,
    ) {
    }

    public function hasOrdo(): bool
    {
        return $this->orderRead !== null && method_exists($this->orderRead, 'returnsInStates');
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
        $expected = array_map(ReturnRules::item(...), $this->expectedRows());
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

        try {
            return (int) $this->orderRead->countReturns(ReturnRules::EXPECTED_STATES);
        } catch (\Throwable) {
            return 0;
        }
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
        $row = $this->rowById($returnId);
        if ($row === null) {
            throw ReturnInboxException::notFound();
        }
        $item = ReturnRules::item($row);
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

        // Ordo setzt die Retoure auf den Namen des Ereignisses hin auf `received`; der Zustand nach dem Buchen kommt erneut aus dem Lesedienst
        $state = $this->rowById($returnId)['state'] ?? null;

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
     * Erwartete Retouren, älteste Änderung zuerst (Ordo-Lesedienst `returnsInStates`).
     *
     * @return list<array<string, mixed>>
     */
    private function expectedRows(): array
    {
        try {
            $returns = $this->orderRead->returnsInStates(ReturnRules::EXPECTED_STATES, self::LIMIT);
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_map(self::rowFromRead(...), array_filter(\is_array($returns) ? $returns : [], 'is_array')));
    }

    /** @return array<string, mixed>|null */
    private function rowById(string $returnId): ?array
    {
        try {
            $returns = $this->orderRead->returnsByIds([$returnId]);
        } catch (\Throwable) {
            return null;
        }
        $return = \is_array($returns) ? ($returns[$returnId] ?? null) : null;

        return \is_array($return) ? self::rowFromRead($return) : null;
    }

    /**
     * Retoure aus `ordo.order_read` (intern) in die Zeile, die ReturnRules::item() kennt.
     *
     * @param array<string, mixed> $return
     *
     * @return array<string, mixed>
     */
    private static function rowFromRead(array $return): array
    {
        return [
            'id' => (string) ($return['id'] ?? ''),
            'number' => (string) ($return['number'] ?? ''),
            'orderId' => $return['orderId'] ?? null,
            'positions' => json_encode($return['positions'] ?? [], \JSON_THROW_ON_ERROR),
            'reason' => $return['reason'] ?? null,
            'note' => $return['note'] ?? null,
            'state' => (string) ($return['state'] ?? ''),
            'label' => \is_array($return['label'] ?? null) ? json_encode($return['label'], \JSON_THROW_ON_ERROR) : null,
            'createdAt' => $return['createdAt'] ?? null,
            'updatedAt' => $return['updatedAt'] ?? null,
            'orderNumber' => $return['orderNumber'] ?? null,
            'customerName' => $return['customerName'] ?? null,
        ];
    }
}
