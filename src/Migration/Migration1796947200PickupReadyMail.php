<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Event\PickupReadyFlowEvent;
use Lohndruckerei\Vectura\Service\Mail\PickupReadyMailContent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;
use Shopware\Core\Migration\Traits\ImportTranslationsTrait;
use Shopware\Core\Migration\Traits\Translations;

/**
 * Mail „Abholbereit“ (KONZEPT §9 Punkt 14, Freigabe Runde 18-1 vom 05.12.2026):
 *
 * - Mail-Template-Typ `ld_vectura_pickup_ready` mit Vorlage „Ihre Bestellung ist abholbereit“ (de/en, Absendername wie
 *   die Versandmail);
 * - Flow „Vectura: Mail „Abholbereit““ auf das eigene Ereignis `ld_vectura.pickup.ready`, **inaktiv** ausgeliefert wie
 *   die Versandmail (sendungen.md 5.4). Das Ereignis löst `PickupReadySubscriber` auf Opus' `opus.shipment.pickup_ready`
 *   aus; der Flow hängt also nicht an einem fremden Ereignisnamen und läuft auch ohne Opus sauber durch.
 *
 * Alles nur neu anlegen, nie überschreiben (feste IDs, INSERT IGNORE bzw. nur wenn neu).
 */
class Migration1796947200PickupReadyMail extends MigrationStep
{
    use ImportTranslationsTrait;

    public const MAIL_TYPE = 'ld_vectura_pickup_ready';
    public const FLOW_PICKUP_READY = 'vectura.flow.pickup-ready';

    public static function flowId(): string
    {
        return Uuid::fromStringToHex(self::FLOW_PICKUP_READY);
    }

    public static function mailTypeId(): string
    {
        return Uuid::fromStringToHex('vectura.mail-type.' . self::MAIL_TYPE);
    }

    public static function templateId(): string
    {
        return Uuid::fromStringToHex('vectura.mail-template.' . self::MAIL_TYPE);
    }

    public function getCreationTimestamp(): int
    {
        return 1796947200;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $typeId = Uuid::fromHexToBytes(self::mailTypeId());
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
                ['mail_template_type_id' => $typeId, 'name' => 'Vectura: Bestellung abholbereit'],
                ['mail_template_type_id' => $typeId, 'name' => 'Vectura: order ready for pickup'],
            ), $connection);
        }

        $templateId = Uuid::fromHexToBytes(self::templateId());
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `mail_template` (`id`, `mail_template_type_id`, `system_default`, `created_at`)
             VALUES (:id, :type, 1, :now)',
            ['id' => $templateId, 'type' => $typeId, 'now' => $now],
        );
        if ($inserted > 0) {
            $sender = Migration1796428800PickupAndShipmentMail::SENDER_NAME;
            $this->importTranslation('mail_template_translation', new Translations(
                ['mail_template_id' => $templateId, 'sender_name' => $sender] + PickupReadyMailContent::german(),
                ['mail_template_id' => $templateId, 'sender_name' => $sender] + PickupReadyMailContent::english(),
            ), $connection);
        }

        $flowId = Uuid::fromHexToBytes(self::flowId());
        $inserted = $connection->executeStatement(
            'INSERT IGNORE INTO `flow` (`id`, `name`, `description`, `event_name`, `priority`, `payload`, `invalid`, `active`, `created_at`)
             VALUES (:id, :name, :description, :event, 1, NULL, 0, 0, :now)',
            [
                'id' => $flowId,
                'name' => 'Vectura: Mail „Abholbereit“',
                'description' => 'Schickt dem Kunden „Ihre Bestellung ist abholbereit“ mit Abholadresse und Positionen, sobald die '
                    . 'Produktion (Opus) eine Abholbestellung bzw. eine Gruppe daraus als abholbereit meldet. Nur bei Bestellungen '
                    . 'mit Versandart „Abholung“. Inaktiv ausgeliefert – erst nach Rücksprache aktivieren.',
                'event' => PickupReadyFlowEvent::NAME,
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
                    'mailTemplateId' => self::templateId(),
                    'mailTemplateTypeId' => self::mailTypeId(),
                ], \JSON_THROW_ON_ERROR),
                'now' => $now,
            ],
        );
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
