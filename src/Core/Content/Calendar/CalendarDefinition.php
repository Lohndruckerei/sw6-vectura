<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Calendar;

use Lohndruckerei\Vectura\Core\Content\Source\SourceDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Arbeitskalender einer Versandquelle (Modul „Termine“, docs/contract/termine.md 3): Arbeitstage, Region für die
 * gesetzlichen Feiertage (`DE`, `DE-BY`, `DE-NW`, jedes Jahr gerechnet) und zusätzliche freie Tage.
 */
class CalendarDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_calendar';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return CalendarEntity::class;
    }

    public function getCollectionClass(): string
    {
        return CalendarCollection::class;
    }

    public function getDefaults(): array
    {
        return ['workingDays' => [1, 2, 3, 4, 5], 'holidays' => []];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name'))->addFlags(new Required(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            // gesetzliche Feiertage: DE, DE-BY, DE-NW; leer = keine
            new StringField('region', 'region', 8),
            // ISO-Wochentage 1 = Montag … 7 = Sonntag
            new JsonField('working_days', 'workingDays'),
            // zusätzliche freie Tage: [{ "date": "2026-12-24", "name": "Betriebsruhe" }]
            new JsonField('holidays', 'holidays'),
            new LongTextField('notes', 'notes'),

            new OneToManyAssociationField('sources', SourceDefinition::class, 'calendar_id'),
        ]);
    }
}
