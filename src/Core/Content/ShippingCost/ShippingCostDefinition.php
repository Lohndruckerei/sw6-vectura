<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\ShippingCost;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Ist-Kosten der Lieferanten (docs/contract/logistik-vorschlaege.md Abschnitt 5). Einkaufsdaten: nur Admin-API und DAL,
 * Recht `ld_vectura.cost`, nie Store-API. `orderId`, `shipmentId` ohne Fremdschlüssel.
 */
class ShippingCostDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_shipping_cost';

    public const COST_TYPES = ['base', 'quantity', 'bulky', 'express', 'multi_source', 'other'];

    /** Herkunft => Rang (1 = endgültig) */
    public const RANKS = ['invoice' => 1, 'supplier_file' => 2, 'shipment_mail' => 3, 'estimate' => 4];

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ShippingCostEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ShippingCostCollection::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            new IdField('order_id', 'orderId'),
            new StringField('external_reference', 'externalReference', 64),
            new IdField('shipment_id', 'shipmentId'),
            new StringField('supplier_key', 'supplierKey', 64),
            new StringField('source_key', 'sourceKey', 64),
            (new StringField('cost_type', 'costType', 16))->addFlags(new Required()),
            (new FloatField('amount', 'amount'))->addFlags(new Required()),
            (new StringField('origin', 'origin', 16))->addFlags(new Required()),
            (new IntField('cost_rank', 'rank'))->addFlags(new Required()),
            (new DateField('order_date', 'orderDate'))->addFlags(new Required()),
            new JsonField('cause', 'cause'),
            new StringField('document', 'document'),
        ]);
    }
}
