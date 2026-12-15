<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Shipment;

use Shopware\Core\Checkout\Order\OrderDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\BoolField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateTimeField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ListField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\LongTextField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ReferenceVersionField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Sendung (docs/contract/sendungen.md, schema 1): „Versendet“ mit Sendungsnummer(n) bzw. storniert.
 * `lineItems` = `[{ orderLineItemId, quantity }]`, `actor`/`cancelActor` = `{ type, userId, name }`.
 */
class ShipmentDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_shipment';

    public const STATUS_SHIPPED = 'shipped';
    public const STATUS_CANCELLED = 'cancelled';

    public const ORIGIN_LABEL = 'label';
    public const ORIGIN_SUPPLIER = 'supplier_message';
    public const ORIGIN_MANUAL = 'manual';
    /** interne Produktion (Opus „Versand fertig“, Vertrag sendungen.md Abschnitt 6) */
    public const ORIGIN_INTERNAL = 'internal';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return ShipmentEntity::class;
    }

    public function getCollectionClass(): string
    {
        return ShipmentCollection::class;
    }

    public function getDefaults(): array
    {
        return ['status' => self::STATUS_SHIPPED, 'trackingCodes' => [], 'lineItems' => []];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('order_id', 'orderId', OrderDefinition::class))->addFlags(new Required()),
            (new ReferenceVersionField(OrderDefinition::class, 'order_version_id'))->addFlags(new Required()),
            new IdField('order_delivery_id', 'orderDeliveryId'),
            (new StringField('group_key', 'groupKey'))->addFlags(new Required()),
            new StringField('source_key', 'sourceKey'),
            (new StringField('origin', 'origin', 32))->addFlags(new Required()),
            new StringField('external_id', 'externalId'),
            (new StringField('status', 'status', 32))->addFlags(new Required()),
            (new JsonField('line_items', 'lineItems'))->addFlags(new Required()),
            new StringField('carrier_key', 'carrierKey', 32),
            // freier Name, nur Anzeige (sendungen.md 1.1)
            new StringField('carrier_name', 'carrierName', 100),
            new ListField('tracking_codes', 'trackingCodes', StringField::class),
            // Sendungsverfolgung und Paketschein (sendungen.md 11)
            new StringField('tracking_status', 'trackingStatus', 32),
            new JsonField('tracking_events', 'trackingEvents'),
            new DateTimeField('tracking_next_at', 'trackingNextAt'),
            new StringField('label_reference', 'labelReference', 255),
            new IdField('label_media_id', 'labelMediaId'),
            (new DateTimeField('shipped_at', 'shippedAt'))->addFlags(new Required()),
            (new IdField('shipped_event_id', 'shippedEventId'))->addFlags(new Required()),
            new DateTimeField('cancelled_at', 'cancelledAt'),
            new IdField('cancelled_event_id', 'cancelledEventId'),
            new StringField('reason_code', 'reasonCode', 64),
            new LongTextField('reason', 'reason'),
            new BoolField('customer_action_required', 'customerActionRequired'),
            new JsonField('actor', 'actor'),
            new JsonField('cancel_actor', 'cancelActor'),
            // Ersatzsendung zu einer Ordo-Reklamation (sendungen.md 7.5), ohne Fremdschlüssel
            new StringField('complaint_id', 'complaintId', 64),
            new StringField('complaint_number', 'complaintNumber', 100),

            new ManyToOneAssociationField('order', 'order_id', OrderDefinition::class, 'id', false),
        ]);
    }
}
