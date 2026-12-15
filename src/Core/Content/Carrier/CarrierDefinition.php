<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Core\Content\Carrier;

use Lohndruckerei\Vectura\Core\Content\Source\Aggregate\SourceCarrier\SourceCarrierDefinition;
use Lohndruckerei\Vectura\Core\Content\Source\SourceDefinition;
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

/**
 * Paketdienst (GLS, DPD, UPS, DHL …): Tracking-Link, Muster der Sendungsnummer und Absender der Versandmails.
 */
class CarrierDefinition extends EntityDefinition
{
    public const ENTITY_NAME = 'ld_vectura_carrier';

    public const COLORS = ['c1', 'c2', 'c3', 'c4'];

    public function getEntityName(): string
    {
        return self::ENTITY_NAME;
    }

    public function getEntityClass(): string
    {
        return CarrierEntity::class;
    }

    public function getCollectionClass(): string
    {
        return CarrierCollection::class;
    }

    public function getDefaults(): array
    {
        return ['active' => true, 'color' => 'c1', 'mailSenders' => []];
    }

    protected function defineFields(): FieldCollection
    {
        return new FieldCollection([
            (new IdField('id', 'id'))->addFlags(new PrimaryKey(), new Required()),
            // technischer Schlüssel, eindeutig, z. B. „gls“
            (new StringField('code', 'code', 32))
                ->addFlags(new Required(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            (new StringField('name', 'name'))
                ->addFlags(new Required(), new SearchRanking(SearchRanking::HIGH_SEARCH_RANKING)),
            // Platzhalter {code} wird durch die Sendungsnummer ersetzt
            new StringField('tracking_url', 'trackingUrl', 500),
            // regulärer Ausdruck ohne Begrenzer, z. B. ^1Z[0-9A-Z]{16}$
            new StringField('tracking_pattern', 'trackingPattern'),
            // Anbindung (sendungen.md 11): null = keine, `sandbox` = Testversand
            new StringField('adapter', 'adapter', 32),
            new ListField('mail_senders', 'mailSenders', StringField::class),
            (new StringField('color', 'color', 4))->addFlags(new Required()),
            new BoolField('active', 'active'),
            new LongTextField('notes', 'notes'),
            // Reklamation „Transportschaden“ (sendungen.md 7.1): Frist in Tagen (0 = unverzüglich), Link zum Formular
            new IntField('damage_claim_days', 'damageClaimDays', 0, 365),
            new StringField('damage_claim_url', 'damageClaimUrl', 500),

            new ManyToManyAssociationField(
                'sources',
                SourceDefinition::class,
                SourceCarrierDefinition::class,
                'carrier_id',
                'source_id',
            ),
        ]);
    }
}
