<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Tariff\Aggregate\FormatTier;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<FormatTierEntity>
 */
class FormatTierCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return FormatTierEntity::class;
    }
}
