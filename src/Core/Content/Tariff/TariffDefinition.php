<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Tariff;

use Lohndruckerei\Vectura\Core\Content\Tariff\Aggregate\FormatTier\FormatTierDefinition;
use Lohndruckerei\Vectura\Core\Content\Zone\ZoneDefinition;
use Shopware\Core\Checkout\Shipping\ShippingMethodDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\CascadeDelete;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\SearchRanking;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\OneToManyAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Kundentarif (VK, netto, Basiswährung EUR) je Zone und Shopware-Versandart: Grundpreis je Bestellung, optional
 * versandkostenfrei ab Warenwert, Format-/Verpackungsstaffel nach der längsten Seite (UMSETZUNG 2.1).
 * Ohne passenden aktiven Tarif bleibt der Shopware-Versandpreis (sicherer Rückfall).
 */
class TariffDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_tariff';

    public const SCOPE_ORDER = 'order';

    public const SCOPE_SHIPMENT = 'shipment';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return TariffEntity::class;
    }

    public function getCollectionClass(): string
    {
        return TariffCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'basePrice' => 0.0, 'perAdditionalSource' => 0.0, 'formatScope' => self::SCOPE_ORDER];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new StringField('name', 'name'))
                ->addFlags(new Required(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            (new FkField('zone_id', 'zoneId', ZoneDefinition::class))->addFlags(new Required()),
            new ManyToOneAssociationField('zone', 'zone_id', ZoneDefinition::class, 'id', false),
            (new FkField('shipping_method_id', 'shippingMethodId', ShippingMethodDefinition::class))->addFlags(new Required()),
            new ManyToOneAssociationField('shippingMethod', 'shipping_method_id', ShippingMethodDefinition::class, 'id', false),
            (new FloatField('base_price', 'basePrice'))->addFlags(new Required()),
            // Zuschlag je weiterer Versandquelle (Fahrplan-Schritt 3), bis dahin ohne Wirkung
            new FloatField('per_additional_source', 'perAdditionalSource'),
            // versandkostenfrei ab Warenwert netto; leer = nie
            new FloatField('free_from', 'freeFrom'),
            // Format-Staffel einmal je Bestellung (wie heute) oder je Sendung (Schritt 3)
            (new StringField('format_scope', 'formatScope', 16))->addFlags(new Required()),
            new BoolField('active', 'active'),
            new LongTextField('notes', 'notes'),

            (new OneToManyAssociationField('formatTiers', FormatTierDefinition::class, 'tariff_id'))
                ->addFlags(new CascadeDelete()),
        ]);
    }
}
