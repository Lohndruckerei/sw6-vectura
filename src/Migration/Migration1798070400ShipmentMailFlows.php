<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Versandmail-Flows (Welle 2 V2): Die Versandmail kommt von Vectura (`ld_vectura.shipment.shipped`). Damit der Kunde sie nicht doppelt
 * bekommt, werden die Standard-Flows von Shopware für „Lieferstatus versandt“ und „teilweise versandt“ abgeschaltet und der
 * Vectura-Flow eingeschaltet. Nur ergänzend und wiederholbar: Der Vectura-Flow wird nur aktiviert, wenn er noch existiert;
 * die Standard-Flows werden an Ereignis und Standardnamen erkannt, eigene Flows bleiben unberührt.
 */
class Migration1798070400ShipmentMailFlows extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798070400;
    }

    public function update(Connection $connection): void
    {
        $connection->executeStatement(
            'UPDATE `flow` SET `active` = 0, `updated_at` = NOW(3)
             WHERE `active` = 1
               AND `event_name` IN (:events)
               AND `name` IN (:names)',
            [
                'events' => ['state_enter.order_delivery.state.shipped', 'state_enter.order_delivery.state.shipped_partially'],
                'names' => ['Shipment enters status shipped', 'Shipment enters status partially shipped'],
            ],
            ['events' => ArrayParameterType::STRING, 'names' => ArrayParameterType::STRING],
        );

        $connection->executeStatement(
            'UPDATE `flow` SET `active` = 1, `updated_at` = NOW(3) WHERE `id` = :id AND `active` = 0',
            ['id' => Uuid::fromHexToBytes(Uuid::fromStringToHex(Migration1796428800PickupAndShipmentMail::FLOW_SHIPPED))],
        );
    }
}
