<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\ProductionProfile;

use Lohndruckerei\Vectura\Core\Content\Source\SourceDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Produktionszeit, die eine Versandquelle anbietet (Modul „Termine“, docs/contract/termine.md 3), z. B. intern 0,5 AT
 * mit Annahmeschluss 11:00. Keine Preise: den Aufschlag je Produktionszeit führt Mensura.
 */
class ProductionProfileDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_production_profile';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ProductionProfileEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ProductionProfileCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'position' => 0, 'deliveryKeys' => []];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('source_id', 'sourceId', SourceDefinition::class))->addFlags(new Required()),
            // Schlüssel der Produktionszeit, je Quelle eindeutig: „0.5“, „1“ … „10“
            (new StringField('key', 'key', 8))->addFlags(new Required()),
            (new StringField('name', 'name'))->addFlags(new Required()),
            // 0,5 (Versand am Starttag) oder ganze Arbeitstage
            (new FloatField('production_days', 'productionDays'))->addFlags(new Required()),
            // Annahmeschluss „HH:MM“, leer = Quelle bzw. Mensura
            new StringField('cutoff', 'cutoff', 5),
            // Versandschluss „HH:MM“ (gleicher Tag versandfertig bis …), nur Info
            new StringField('dispatch_cutoff', 'dispatchCutoff', 5),
            // Lieferanten-Service, z. B. Comdatek „24h“
            new StringField('service_code', 'serviceCode', 64),
            // Mensura-Werte (technicalName) vom Typ delivery, die zu diesem Profil gehören
            new JsonField('delivery_keys', 'deliveryKeys'),
            // Grenzen (max. Stück, m², Länge, Materialien) – vorbereitet, noch nicht ausgewertet
            new JsonField('limits', 'limits'),
            new IntField('position', 'position'),
            new BoolField('active', 'active'),
            new LongTextField('notes', 'notes'),

            new ManyToOneAssociationField('source', 'source_id', SourceDefinition::class, 'id', false),
        ]);
    }
}
