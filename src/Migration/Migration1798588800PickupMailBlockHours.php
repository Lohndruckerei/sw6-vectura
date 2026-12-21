<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Mail\PickupMailBlock;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Abholungs-Block der Bestellbestätigung, Fassung 4 (Gesamttest G-22): zusätzlich die Zeile „Öffnungszeiten“ aus dem Schnappschuss
 * `ld_vectura_pickup.hours` (Plugin-Konfiguration `pickupHours`, beim Bestellabschluss festgehalten).
 *
 * Anders als Migration1796774400 greift sie auch bei Vorlagen, die im Admin schon einmal gespeichert wurden (`updated_at`):
 * Ersetzt wird ohnehin nur ein Block, der genau einer älteren Fassung entspricht; alles andere im Text bleibt unberührt.
 */
class Migration1798588800PickupMailBlockHours extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798588800;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT mtt.`mail_template_id`, mtt.`language_id`, mtt.`content_html`, mtt.`content_plain`, loc.`code` AS `locale`
             FROM `mail_template_translation` mtt
             INNER JOIN `mail_template` mt ON mt.`id` = mtt.`mail_template_id`
             INNER JOIN `mail_template_type` mtype ON mtype.`id` = mt.`mail_template_type_id`
             LEFT JOIN `language` lang ON lang.`id` = mtt.`language_id`
             LEFT JOIN `locale` loc ON loc.`id` = lang.`locale_id`
             WHERE mtype.`technical_name` = :type',
            ['type' => PickupMailBlock::MAIL_TYPE],
        );

        foreach ($rows as $row) {
            $locale = (string) ($row['locale'] ?? '');
            $html = PickupMailBlock::upgradeToCurrent((string) ($row['content_html'] ?? ''), $locale, 'html');
            $plain = PickupMailBlock::upgradeToCurrent((string) ($row['content_plain'] ?? ''), $locale, 'plain');
            if ($html === null && $plain === null) {
                continue;
            }
            $connection->executeStatement(
                'UPDATE `mail_template_translation` SET `content_html` = :html, `content_plain` = :plain
                 WHERE `mail_template_id` = :id AND `language_id` = :language',
                ['html' => $html ?? $row['content_html'], 'plain' => $plain ?? $row['content_plain'], 'id' => $row['mail_template_id'], 'language' => $row['language_id']],
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
