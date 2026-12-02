<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Tariff\Aggregate\FormatTier;

use Lohndruckerei\Vectura\Core\Content\Tariff\TariffDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\EntityDefinition;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FkField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\PrimaryKey;
use Shopware\Core\Framework\DataAbstractionLayer\Field\Flag\Required;
use Shopware\Core\Framework\DataAbstractionLayer\Field\FloatField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IdField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\IntField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\ManyToOneAssociationField;
use Shopware\Core\Framework\DataAbstractionLayer\Field\StringField;
use Shopware\Core\Framework\DataAbstractionLayer\FieldCollection;

/**
 * Stufe der Format-/Verpackungsstaffel: ab dieser längsten Seite (mm) gilt dieser Betrag (VK netto).
 * Als ab-Tabelle gepflegt (KONZEPT 2.1): ab 500 mm 7 €, ab 900 mm 15 € …
 */
class FormatTierDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_format_tier';

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return FormatTierEntity::class;
    }

    public function getCollectionClass(): string
    {
        return FormatTierCollection::class;
    }

    protected function getParentDefinitionClass(): ?string
    {
        return TariffDefinition::class;
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            (new FkField('tariff_id', 'tariffId', TariffDefinition::class))->addFlags(new Required()),
            new ManyToOneAssociationField('tariff', 'tariff_id', TariffDefinition::class, 'id', false),
            (new IntField('from_mm', 'fromMm', 0))->addFlags(new Required()),
            (new FloatField('price', 'price'))->addFlags(new Required()),
            // optionale Bezeichnung im Warenkorb, z. B. „Verpackung mit Kantenschutz“
            new StringField('label', 'label'),
        ]);
    }
}
