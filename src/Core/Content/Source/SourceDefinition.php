<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Source;

use Lohndruckerei\Vectura\Core\Content\Calendar\CalendarDefinition;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierDefinition;
use Lohndruckerei\Vectura\Core\Content\ProductionProfile\ProductionProfileDefinition;
use Lohndruckerei\Vectura\Core\Content\Source\Aggregate\SourceCarrier\SourceCarrierDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Versandquelle: woher eine Sendung kommt, z. B. „Interne Produktion“ oder ein Lieferant aus dem LieferLotse.
 * Die Lieferanten-ID wird bewusst ohne Fremdschlüssel gespeichert (lose Kopplung, Vectura läuft auch ohne LieferLotse).
 */
class SourceDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_source';

    public const TYPE_INTERNAL = 'internal';

    public const TYPE_SUPPLIER = 'supplier';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return SourceEntity::class;
    }

    public function getCollectionClass(): string
    {
        return SourceCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'isDefault' => false, 'type' => self::TYPE_INTERNAL, 'transitDays' => []];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name'))
                ->addFlags(new Required(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            (new StringField('type', 'type', 16))->addFlags(new Required()),
            // LieferLotse-Lieferant (ld_supplier.id), ohne Fremdschlüssel
            new IdField('supplier_id', 'supplierId'),
            new BoolField('is_default', 'isDefault'),
            // Annahmeschluss „HH:MM“, z. B. 11:30
            new StringField('cutoff', 'cutoff', 5),
            // Abholadresse mit Zeiten (mehrzeilig), angezeigt bei der Versandart „Abholung“
            new LongTextField('pickup_address', 'pickupAddress'),
            // Laufzeit in Arbeitstagen je Zone: { "<zoneId>": { "min": 1, "max": 2 } }
            new JsonField('transit_days', 'transitDays'),
            new BoolField('active', 'active'),
            new LongTextField('notes', 'notes'),
            // Kalender für Produktion und Laufzeit (Modul „Termine“); leer = Mensura-Arbeitstage als Rückfall
            new FkField('calendar_id', 'calendarId', CalendarDefinition::class),

            new ManyToOneAssociationField('calendar', 'calendar_id', CalendarDefinition::class, 'id', false),
            (new OneToManyAssociationField('productionProfiles', ProductionProfileDefinition::class, 'source_id'))->addFlags(new CascadeDelete()),

            new ManyToManyAssociationField(
                'carriers',
                CarrierDefinition::class,
                SourceCarrierDefinition::class,
                'source_id',
                'carrier_id',
            ),
        ]);
    }
}
