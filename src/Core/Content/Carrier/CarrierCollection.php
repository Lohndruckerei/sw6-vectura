<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Carrier;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<CarrierEntity>
 */
class CarrierCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return CarrierEntity::class;
    }
}
