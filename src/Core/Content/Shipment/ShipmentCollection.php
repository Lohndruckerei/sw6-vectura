<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Shipment;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ShipmentEntity>
 */
class ShipmentCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ShipmentEntity::class;
    }
}
