<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Mail\ShipmentMailContent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Abholung und Versandmail (KONZEPT 9 Punkt 14 und 16, Freigabe F2):
 *
 * - Feld „Abholadresse“ an der Versandquelle (leer ausgeliefert, im Admin an der Quelle „Interne Produktion“ pflegen);
 * - Regel „Vectura: Abholung möglich“ (Bedingung `ldVecturaPickupAllowed`: alle Positionen abholbar und intern) und
 *   Versandart „Abholung“ (`ld_vectura_pickup`, 0 €) mit dieser Regel als Verfügbarkeit, in allen Storefront-Kanälen;
 * - Mail-Template-Typ `ld_vectura_shipment_shipped` mit Vorlage „Ihre Sendung ist unterwegs“ (de/en, neutraler
 *   Absendername) und Flow auf `ld_vectura.shipment.shipped`, **inaktiv** (aktiviert wird nach Rücksprache).
 *   Ohne Payload: Shopware baut ihn nur für aktive Flows. Aktivieren im Admin oder per Admin-API baut ihn sofort,
 *   ein Umschalten per SQL braucht danach `dal:refresh:index --only=flow.indexer` (UMSETZUNG Abschnitt 4).
 *
 * Alles nur neu anlegen, nie überschreiben (feste IDs, INSERT IGNORE bzw. nur wenn neu).
 */
class Migration1796428800PickupAndShipmentMail extends MigrationStep
{
    use ImportTranslationsTrait;

    public const SHIPPING_METHOD_PICKUP = 'ld_vectura_pickup';
    public const RULE_PICKUP = 'vectura.rule.pickup-allowed';
    public const MAIL_TYPE = 'ld_vectura_shipment_shipped';
    public const FLOW_SHIPPED = 'vectura.flow.shipment-shipped';

    public const SENDER_NAME = 'Versand Logistik';

    public static function shippingMethodId(): string
    {
        return Uuid::fromStringToHex('vectura.shipping-method.pickup');
    }

    public static function ruleId(): string
    {
        return Uuid::fromStringToHex(self::RULE_PICKUP);
    }

    public function getCreationTimestamp(): int
    {
        return 1796428800;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $this->addPickupAddress($connection);
        $this->seedRule($connection, $now);
        $this->seedShippingMethod($connection, $now);
        $this->seedMail($connection, $now);
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    private function addPickupAddress(Connection $connection): void
    {
        $columns = array_map('strtolower', array_column($connection->fetchAllAssociative('SHOW COLUMNS FROM `ld_vectura_source`'), 'Field'));
        if (!\in_array('pickup_address', $columns, true)) {
            $connection->executeStatement('ALTER TABLE `ld_vectura_source` ADD COLUMN `pickup_address` LONGTEXT NULL AFTER `cutoff`');
        }
    }

    private function seedRule(Connection $connection, string $now): void
    {
        $ruleId = Uuid::fromHexToBytes(self::ruleId());
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `rule` (`id`, `name`, `description`, `priority`, `payload`, `invalid`, `created_at`)
             VALUES (:id, :name, :description, 100, NULL, 0, :now)',
            [
                'id' => $ruleId,
                'name' => 'Vectura: Abholung möglich',
                'description' => 'Wahr, wenn alle Positionen des Warenkorbs abgeholt werden dürfen (Mensura: pickupAllowed) und aus der '
                    . 'internen Produktion kommen. Verfügbarkeit der Versandart „Abholung“ (Vectura).',
                'now' => $now,
            ],
        );
        if ($inserted === 0) {
            return;
        }

        $connection->executeStatement(
            'INSERT INTO `rule_condition` (`id`, `type`, `rule_id`, `parent_id`, `value`, `position`, `created_at`)
             VALUES (:id, :type, :rule, NULL, :value, 0, :now)',
            [
                'id' => Uuid::randomBytes(),
                'type' => 'ldVecturaPickupAllowed',
                'rule' => $ruleId,
                'value' => json_encode(['isPickupAllowed' => true], \JSON_THROW_ON_ERROR),
                'now' => $now,
            ],
        );
    }

    private function seedShippingMethod(Connection $connection, string $now): void
    {
        $standard = $connection->fetchAssociative(
            'SELECT `delivery_time_id` FROM `shipping_method` WHERE `technical_name` = :name LIMIT 1',
            ['name' => 'shipping_standard'],
        );
        $deliveryTimeId = $standard['delivery_time_id'] ?? $connection->fetchOne('SELECT `id` FROM `delivery_time` LIMIT 1');
        if ($deliveryTimeId === false || $deliveryTimeId === null) {
            return;
        }

        $methodId = Uuid::fromHexToBytes(self::shippingMethodId());
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `shipping_method` (`id`, `technical_name`, `active`, `position`, `availability_rule_id`, `delivery_time_id`, `tax_type`, `created_at`)
             VALUES (:id, :technical, 1, 10, :rule, :deliveryTime, :taxType, :now)',
            [
                'id' => $methodId,
                'technical' => self::SHIPPING_METHOD_PICKUP,
                'rule' => Uuid::fromHexToBytes(self::ruleId()),
                'deliveryTime' => $deliveryTimeId,
                'taxType' => 'auto',
                'now' => $now,
            ],
        );
        if ($inserted === 0) {
            return;
        }

        $this->importTranslation('shipping_method_translation', new Translations(
            [
                'shipping_method_id' => $methodId,
                'name' => 'Abholung',
                'description' => 'Abholung nach Fertigstellung in unserer Produktion, wir melden uns. Nur möglich, wenn alle Positionen '
                    . 'abgeholt werden dürfen und bei uns produziert werden.',
            ],
            [
                'shipping_method_id' => $methodId,
                'name' => 'Pickup',
                'description' => 'Pickup from our production after completion, we will contact you. Only available if all items may be '
                    . 'picked up and are produced in-house.',
            ],
        ), $connection);

        $currencyId = Defaults::CURRENCY;
        $connection->executeStatement(
            'INSERT INTO `shipping_method_price` (`id`, `shipping_method_id`, `calculation`, `quantity_start`, `currency_price`, `created_at`)
             VALUES (:id, :method, 1, 1, :price, :now)',
            [
                'id' => Uuid::randomBytes(),
                'method' => $methodId,
                'price' => json_encode(['c' . $currencyId => ['currencyId' => $currencyId, 'net' => 0.0, 'gross' => 0.0, 'linked' => false]], \JSON_THROW_ON_ERROR),
                'now' => $now,
            ],
        );

        $connection->executeStatement(
            'INSERT IGNORE INTO `sales_channel_shipping_method` (`sales_channel_id`, `shipping_method_id`)
             SELECT `id`, :method FROM `sales_channel` WHERE `type_id` = :storefront',
            ['method' => $methodId, 'storefront' => Uuid::fromHexToBytes(Defaults::SALES_CHANNEL_TYPE_STOREFRONT)],
        );
    }

    private function seedMail(Connection $connection, string $now): void
    {
        $typeId = Uuid::fromHexToBytes(Uuid::fromStringToHex('vectura.mail-type.' . self::MAIL_TYPE));
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `mail_template_type` (`id`, `technical_name`, `available_entities`, `created_at`)
             VALUES (:id, :technical, :entities, :now)',
            [
                'id' => $typeId,
                'technical' => self::MAIL_TYPE,
                'entities' => json_encode(['order' => 'order', 'salesChannel' => 'sales_channel'], \JSON_THROW_ON_ERROR),
                'now' => $now,
            ],
        );
        if ($inserted > 0) {
            $this->importTranslation('mail_template_type_translation', new Translations(
                ['mail_template_type_id' => $typeId, 'name' => 'Vectura: Sendung versendet'],
                ['mail_template_type_id' => $typeId, 'name' => 'Vectura: shipment shipped'],
            ), $connection);
        }

        $templateId = Uuid::fromHexToBytes(Uuid::fromStringToHex('vectura.mail-template.' . self::MAIL_TYPE));
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `mail_template` (`id`, `mail_template_type_id`, `system_default`, `created_at`)
             VALUES (:id, :type, 1, :now)',
            ['id' => $templateId, 'type' => $typeId, 'now' => $now],
        );
        if ($inserted > 0) {
            $this->importTranslation('mail_template_translation', new Translations(
                ['mail_template_id' => $templateId, 'sender_name' => self::SENDER_NAME] + ShipmentMailContent::german(),
                ['mail_template_id' => $templateId, 'sender_name' => self::SENDER_NAME] + ShipmentMailContent::english(),
            ), $connection);
        }

        $flowId = Uuid::fromHexToBytes(Uuid::fromStringToHex(self::FLOW_SHIPPED));
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `flow` (`id`, `name`, `description`, `event_name`, `priority`, `payload`, `invalid`, `active`, `created_at`)
             VALUES (:id, :name, :description, :event, 1, NULL, 0, 0, :now)',
            [
                'id' => $flowId,
                'name' => 'Vectura: Versandmail „Ihre Sendung ist unterwegs“',
                'description' => 'Schickt dem Kunden die Sendungsnummern und Tracking-Links, sobald eine Sendung als versendet gemeldet '
                    . 'wird (Paketschein, Lieferant über Ordo oder von Hand). Inaktiv ausgeliefert – erst nach Rücksprache aktivieren.',
                'event' => 'ld_vectura.shipment.shipped',
                'now' => $now,
            ],
        );
        if ($inserted === 0) {
            return;
        }

        $connection->executeStatement(
            'INSERT INTO `flow_sequence` (`id`, `flow_id`, `parent_id`, `rule_id`, `action_name`, `config`, `position`, `display_group`, `true_case`, `created_at`)
             VALUES (:id, :flow, NULL, NULL, :action, :config, 1, 1, 0, :now)',
            [
                'id' => Uuid::randomBytes(),
                'flow' => $flowId,
                'action' => 'action.mail.send',
                'config' => json_encode([
                    'recipient' => ['data' => [], 'type' => 'default'],
                    'mailTemplateId' => Uuid::fromBytesToHex($templateId),
                    'mailTemplateTypeId' => Uuid::fromBytesToHex($typeId),
                ], \JSON_THROW_ON_ERROR),
                'now' => $now,
            ],
        );
    }
}
