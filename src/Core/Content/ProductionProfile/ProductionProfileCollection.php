<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\ProductionProfile;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ProductionProfileEntity>
 */
class ProductionProfileCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ProductionProfileEntity::class;
    }
}
