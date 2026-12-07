<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\DamageReport;

use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\DateField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\JsonField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Schadensfall „Transportschaden“ je Reklamation und Sendung (docs/contract/sendungen.md 7.2). Felder mit stabilen
 * Schlüsseln für spätere Auswertungen; Bestellung, Sendung und Reklamation nur als IDs (ohne Fremdschlüssel).
 */
class DamageReportDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_damage_report';

    public const PROBLEM_TRANSPORT_DAMAGE = 'transport_damage';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return DamageReportEntity::class;
    }

    public function getCollectionClass(): string
    {
        return DamageReportCollection::class;
    }

    public function getDefaults(): array
    {
        return ['problemType' => self::PROBLEM_TRANSPORT_DAMAGE, 'positions' => []];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new IdField('order_id', 'orderId'))->addFlags(new Required()),
            new IdField('shipment_id', 'shipmentId'),
            (new StringField('complaint_id', 'complaintId', 64))->addFlags(new Required()),
            new StringField('complaint_number', 'complaintNumber', 100),
            (new StringField('problem_type', 'problemType', 32))->addFlags(new Required()),
            (new JsonField('positions', 'positions'))->addFlags(new Required()),
            new DateField('received_at', 'receivedAt'),
            new StringField('carrier_key', 'carrierKey', 32),
            new DateField('deadline_at', 'deadlineAt'),
            new DateField('reported_at', 'reportedAt'),
            new StringField('carrier_reference', 'carrierReference', 100),
            new JsonField('reported_by', 'reportedBy'),
        ]);
    }
}
