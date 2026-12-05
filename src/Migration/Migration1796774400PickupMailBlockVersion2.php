<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Mail\PickupMailBlock;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Abholungs-Block der Bestellbestätigung, Fassung 2 (Testbericht 04.12.2026, F7): Hinweis nicht doppelt, wenn er schon
 * in der Beschreibung der Versandart steht; „abholbereit ab …“ aus `ld_vectura_pickup.date`; Leerzeilen im Text-Teil.
 *
 * Seit Fassung 3 (Hinweis entfällt, sobald die Versandart eine Beschreibung hat) tauscht sie jede ältere, unverändert
 * eingefügte Fassung gegen die aktuelle; Migration1796860800 macht dasselbe für Shops, in denen diese hier schon lief.
 *
 * Ersetzt wird nur ein Block, der noch genau einer älteren Fassung entspricht, und nur in nie bearbeiteten Übersetzungen
 * (`updated_at IS NULL`). Alles andere bleibt, wie es ist. Neue Installationen bekommen Fassung 2 schon über
 * Migration1796688000.
 */
class Migration1796774400PickupMailBlockVersion2 extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796774400;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT mtt.`mail_template_id`, mtt.`language_id`, mtt.`content_html`, mtt.`content_plain`, mtt.`updated_at`, loc.`code` AS `locale`
             FROM `mail_template_translation` mtt
             INNER JOIN `mail_template` mt ON mt.`id` = mtt.`mail_template_id`
             INNER JOIN `mail_template_type` mtype ON mtype.`id` = mt.`mail_template_type_id`
             LEFT JOIN `language` lang ON lang.`id` = mtt.`language_id`
             LEFT JOIN `locale` loc ON loc.`id` = lang.`locale_id`
             WHERE mtype.`technical_name` = :type',
            ['type' => PickupMailBlock::MAIL_TYPE],
        );

        foreach ($rows as $row) {
            $content = self::upgrade($row);
            if ($content === null) {
                continue;
            }
            // updated_at bleibt, wie es ist (wie Migration1796688000)
            $connection->executeStatement(
                'UPDATE `mail_template_translation` SET `content_html` = :html, `content_plain` = :plain
                 WHERE `mail_template_id` = :id AND `language_id` = :language',
                ['html' => $content['content_html'], 'plain' => $content['content_plain'], 'id' => $row['mail_template_id'], 'language' => $row['language_id']],
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Neue Inhalte mit der aktuellen Fassung, null = nicht anfassen (bearbeitet, kein unveränderter älterer Block).
     * HTML und Text werden einzeln getauscht: ist nur einer unverändert, bekommt nur er die neue Fassung.
     *
     * @param array<string, mixed> $row `content_html`, `content_plain`, `updated_at`, `locale`
     *
     * @return array{content_html: string, content_plain: string}|null
     */
    public static function upgrade(array $row): ?array
    {
        if (($row['updated_at'] ?? null) !== null) {
            return null;
        }
        $locale = (string) ($row['locale'] ?? '');
        $currentHtml = (string) ($row['content_html'] ?? '');
        $currentPlain = (string) ($row['content_plain'] ?? '');
        $html = PickupMailBlock::upgradeToCurrent($currentHtml, $locale, 'html');
        $plain = PickupMailBlock::upgradeToCurrent($currentPlain, $locale, 'plain');
        if ($html === null && $plain === null) {
            return null;
        }

        return ['content_html' => $html ?? $currentHtml, 'content_plain' => $plain ?? $currentPlain];
    }
}
