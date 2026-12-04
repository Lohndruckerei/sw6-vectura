<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\ShippingCost;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ShippingCostEntity>
 */
class ShippingCostCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ShippingCostEntity::class;
    }
}
