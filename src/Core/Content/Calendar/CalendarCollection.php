<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Calendar;

use Shopware\Core\Framework\DataAbstractionLayer\EntityCollection;

/**
 * @extends EntityCollection<CalendarEntity>
 */
class CalendarCollection extends EntityCollection
{
    protected function getExpectedClass(): string
    {
        return CalendarEntity::class;
    }
}
