<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Flow „Vectura: Mail ‚Abholbereit‘“ nach der Installation einschalten, wie den Versand-Flow (Migration1798070400ShipmentMailFlows).
 * Migration1796947200 legt ihn inaktiv an; ohne diesen Schritt bekäme der Kunde nach einer frischen Installation keine Abholmail.
 * Nur ergänzend und wiederholbar: aktiviert nur den eigenen Flow, wenn er existiert und inaktiv ist.
 */
class Migration1798243200PickupMailFlowActive extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798243200;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(
            'UPDATE `flow` SET `active` = 1, `updated_at` = NOW(3) WHERE `id` = :id AND `active` = 0',
            ['id' => hex2bin(Migration1796947200PickupReadyMail::flowId())],
        );
    }
}
