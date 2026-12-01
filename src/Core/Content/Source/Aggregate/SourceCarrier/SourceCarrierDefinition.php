<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Source\Aggregate\SourceCarrier;

use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierDefinition;
use Lohndruckerei\Vectura\Core\Content\Source\SourceDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;
use Shopware\Core\Framework\DataAbstractionLayer\MappingEntityDefinition;

class SourceCarrierDefinition extends MappingEntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_source_carrier';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new FkField('source_id', 'sourceId', SourceDefinition::class))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('carrier_id', 'carrierId', CarrierDefinition::class))->addFlags(new PrimaryKey(), new Required()),
            new ManyToOneAssociationField('source', 'source_id', SourceDefinition::class, 'id', false),
            new ManyToOneAssociationField('carrier', 'carrier_id', CarrierDefinition::class, 'id', false),
        ]);
    }
}
