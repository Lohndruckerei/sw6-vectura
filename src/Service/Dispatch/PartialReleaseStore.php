<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Teillieferungen im Ausgangskorb (Stationen Stufe 4): Ordo gibt sie frei (Knopf und Vertrag bei Ordo), Vectura merkt sich
 * die Freigabe in `ld_vectura_partial_release` und lässt genau diese Positionen versenden. Mit der ersten Sendung ist die
 * Freigabe verbraucht; der Rest bleibt im Korb. Eine Wiederholung derselben `releaseId` ändert nichts.
 */
class PartialReleaseStore
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param list<string> $lineItemIds
     * @param array<string, mixed>|null $actor `{type, userId?, name?}`
     *
     * @return bool true = neu angelegt, false = schon bekannt
     */
    public function store(string $releaseId, string $orderId, array $lineItemIds, string $reason, ?array $actor): bool
    {
        $releaseId = trim($releaseId);
        $lineItemIds = array_values(array_unique(array_map('strtolower', array_filter($lineItemIds, static fn ($id): bool => \is_string($id) && Uuid::isValid($id)))));
        if ($releaseId === '' || mb_strlen($releaseId) > 64 || !Uuid::isValid($orderId) || $lineItemIds === []) {
            throw new \InvalidArgumentException('Teillieferung unvollständig: releaseId, orderId und mindestens eine Position sind Pflicht.');
        }
        if ($this->connection->fetchOne('SELECT 1 FROM ld_vectura_partial_release WHERE release_id = :id', ['id' => $releaseId]) !== false) {
            return false;
        }

        $this->connection->insert('ld_vectura_partial_release', [
            'id' => Uuid::randomBytes(),
            'release_id' => $releaseId,
            'order_id' => Uuid::fromHexToBytes(strtolower($orderId)),
            'line_item_ids' => json_encode($lineItemIds, \JSON_THROW_ON_ERROR),
            'reason' => mb_substr(trim($reason), 0, 500),
            'actor' => $actor === null ? null : json_encode($actor, \JSON_THROW_ON_ERROR),
            'created_at' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
        ]);

        return true;
    }

    /**
     * Freigabe zurückgenommen (z. B. in Ordo storniert), solange sie noch nicht verbraucht ist.
     */
    public function cancel(string $releaseId): void
    {
        $this->connection->executeStatement(
            'UPDATE ld_vectura_partial_release SET cancelled_at = :now, updated_at = :now WHERE release_id = :id AND shipment_id IS NULL AND cancelled_at IS NULL',
            ['id' => $releaseId, 'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT)]
        );
    }

    /**
     * Mit der Sendung verbraucht.
     */
    public function markUsed(string $releaseId, string $shipmentId): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);
        $this->connection->executeStatement(
            'UPDATE ld_vectura_partial_release SET shipment_id = :shipment, used_at = :now, updated_at = :now WHERE release_id = :id AND shipment_id IS NULL',
            ['id' => $releaseId, 'shipment' => Uuid::fromHexToBytes(strtolower($shipmentId)), 'now' => $now]
        );
    }
}
