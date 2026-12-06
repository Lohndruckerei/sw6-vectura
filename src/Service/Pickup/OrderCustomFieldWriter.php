<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

use Doctrine\DBAL\Connection;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Schreibt einzelne Schlüssel in `order.customFields` der Live-Version, ohne die übrigen anzufassen.
 *
 * - Setzen über die DAL (Shopware mischt Custom-Fields per JSON_SET in den vorhandenen Wert).
 * - Entfernen per SQL `JSON_REMOVE`: Die DAL kann einen Schlüssel nur auf `null` setzen, der Vertrag verlangt aber
 *   „Feld vorhanden ⇔ Abholung“ (docs/contract/README.md, Wechsel der Versandart).
 */
class OrderCustomFieldWriter
{
    /**
     * @param EntityRepository<OrderCollection> $orderRepository
     */
    public function __construct(
        private readonly EntityRepository $orderRepository,
        private readonly ?Connection $connection,
    ) {
    }

    /**
     * @param array<string, mixed> $values
     */
    public function set(string $orderId, array $values, Context $context): void
    {
        if ($values === []) {
            return;
        }
        $context->scope(Context::SYSTEM_SCOPE, function (Context $system) use ($orderId, $values): void {
            $this->orderRepository->update([['id' => $orderId, 'customFields' => $values]], $system);
        });
    }

    /**
     * @param list<string> $keys
     */
    public function remove(string $orderId, array $keys): void
    {
        if ($keys === [] || $this->connection === null) {
            return;
        }
        $paths = array_map(static fn (string $key): string => '$."' . str_replace(['\\', '"'], '', $key) . '"', $keys);
        $this->connection->executeStatement(
            'UPDATE `order` SET `custom_fields` = JSON_REMOVE(`custom_fields`, ' . implode(', ', array_fill(0, \count($paths), '?')) . ')
             WHERE `id` = ? AND `version_id` = ? AND `custom_fields` IS NOT NULL',
            [...$paths, Uuid::fromHexToBytes($orderId), Uuid::fromHexToBytes(Defaults::LIVE_VERSION)],
        );
    }
}
