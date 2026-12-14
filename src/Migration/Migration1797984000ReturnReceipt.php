<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Retouren (Stationen Stufe 6, Vertrag sendungen.md 10.2): Protokoll der gebuchten Eingänge an der Station „Retouren-Eingang“.
 * Je Retoure (Ordo `ld_ordo_return.id`, ohne Fremdschlüssel) höchstens eine Buchung; `event_id` ist die eventId von
 * `vectura.return.received`.
 */
class Migration1797984000ReturnReceipt extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797984000;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(<<<'SQL'
CREATE TABLE IF NOT EXISTS `ld_vectura_return_receipt` (
    `id` BINARY(16) NOT NULL,
    `return_id` BINARY(16) NOT NULL,
    `return_number` VARCHAR(40) NULL,
    `order_id` BINARY(16) NULL,
    `condition` VARCHAR(20) NOT NULL,
    `note` TEXT NULL,
    `received_at` DATETIME(3) NOT NULL,
    `user_id` BINARY(16) NULL,
    `actor_name` VARCHAR(255) NULL,
    `event_id` BINARY(16) NOT NULL,
    `created_at` DATETIME(3) NOT NULL,
    `updated_at` DATETIME(3) NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq.ld_vectura_return_receipt.return` (`return_id`),
    KEY `idx.ld_vectura_return_receipt.received` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL);
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
