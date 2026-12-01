<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Source;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<SourceEntity>
 */
class SourceCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return SourceEntity::class;
    }
}
