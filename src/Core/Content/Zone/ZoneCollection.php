<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Zone;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<ZoneEntity>
 */
class ZoneCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return ZoneEntity::class;
    }
}
