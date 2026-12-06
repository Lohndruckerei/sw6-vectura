<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\DamageReport;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<DamageReportEntity>
 */
class DamageReportCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return DamageReportEntity::class;
    }
}
