<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Zone;

use Lohndruckerei\Vectura\Core\Content\Zone\Aggregate\ZoneCountry\ZoneCountryDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ListField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\System\Country\CountryDefinition;

/**
 * Versandzone: Länder und optional PLZ-Bereiche der Lieferanschrift, z. B. „Deutschland“, „DE-Inseln“, „Österreich“.
 * Bei Überschneidung gewinnt die höhere Priorität (DE-Inseln 20 vor Deutschland 10).
 */
class ZoneDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_zone';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ZoneEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ZoneCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'priority' => 10, 'zipPatterns' => []];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name'))
                ->addFlags(new Required(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            (new IntField('priority', 'priority'))->addFlags(new Required()),
            // PLZ-Einträge, einzeln oder als Bereich: ["18565", "25846-25849", "26*"]; leer = ganzes Land
            new ListField('zip_patterns', 'zipPatterns', StringField::class),
            new BoolField('active', 'active'),
            new LongTextField('notes', 'notes'),

            new ManyToManyAssociationField(
                'countries',
                CountryDefinition::class,
                ZoneCountryDefinition::class,
                'zone_id',
                'country_id',
            ),
        ]);
    }
}
