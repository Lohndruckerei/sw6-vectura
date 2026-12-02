<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Tariff;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<TariffEntity>
 */
class TariffCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return TariffEntity::class;
    }
}
