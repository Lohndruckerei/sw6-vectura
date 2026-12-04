<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Mail\PickupMailBlock;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Abholadresse in der Mail „Bestellbestätigung“ (Entscheidung A-1 c, Block `PickupMailBlock`).
 *
 * Angefasst werden nur Übersetzungen von `order_confirmation_mail`, die nie bearbeitet wurden (`updated_at IS NULL`),
 * den Marker noch nicht haben und den Anker genau einmal enthalten. Alle anderen bleiben unverändert; für sie steht
 * der Block zum Einfügen von Hand in docs/UMSETZUNG.md. `updated_at` bleibt leer, damit spätere Shopware-Updates der
 * Standardvorlage weiter greifen (sie ersetzen dann auch den Block, siehe Doku). Rückbau: `LdVectura::uninstall()`.
 */
class Migration1796688000PickupOrderConfirmationMail extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796688000;
    }

    public function update(Connection $connection): void
    {
        foreach (self::translations($connection) as $row) {
            $content = self::insertion($row);
            if ($content !== null) {
                self::write($connection, $row, $content['content_html'], $content['content_plain']);
            }
        }
    }

    /**
     * Neue Inhalte einer Übersetzung mit Block, null = Vorlage nicht anfassen (bearbeitet, Marker schon da, Anker fehlt).
     * Nur beide Fassungen zusammen, sonst fehlte die Abholung in HTML oder Text.
     *
     * @param array<string, mixed> $row `content_html`, `content_plain`, `updated_at`, `locale`
     *
     * @return array{content_html: string, content_plain: string}|null
     */
    public static function insertion(array $row): ?array
    {
        if (($row['updated_at'] ?? null) !== null) {
            return null;
        }
        $locale = (string) ($row['locale'] ?? '');
        $html = PickupMailBlock::insert((string) ($row['content_html'] ?? ''), PickupMailBlock::html($locale));
        $plain = PickupMailBlock::insert((string) ($row['content_plain'] ?? ''), PickupMailBlock::plain($locale));

        return $html === null || $plain === null ? null : ['content_html' => $html, 'content_plain' => $plain];
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    /**
     * Entfernt den markierten Block aus allen Übersetzungen (auch bearbeiteten, nur zwischen den Markern).
     */
    public static function removeBlocks(Connection $connection): void
    {
        foreach (self::translations($connection) as $row) {
            $html = PickupMailBlock::remove((string) $row['content_html']);
            $plain = PickupMailBlock::remove((string) $row['content_plain']);
            if ($html === null && $plain === null) {
                continue;
            }
            self::write($connection, $row, $html ?? (string) $row['content_html'], $plain ?? (string) $row['content_plain']);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function translations(Connection $connection): array
    {
        return $connection->fetchAllAssociative(
            'SELECT mtt.`mail_template_id`, mtt.`language_id`, mtt.`content_html`, mtt.`content_plain`, mtt.`updated_at`, loc.`code` AS `locale`
             FROM `mail_template_translation` mtt
             INNER JOIN `mail_template` mt ON mt.`id` = mtt.`mail_template_id`
             INNER JOIN `mail_template_type` mtype ON mtype.`id` = mt.`mail_template_type_id`
             LEFT JOIN `language` lang ON lang.`id` = mtt.`language_id`
             LEFT JOIN `locale` loc ON loc.`id` = lang.`locale_id`
             WHERE mtype.`technical_name` = :type',
            ['type' => PickupMailBlock::MAIL_TYPE],
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function write(Connection $connection, array $row, string $html, string $plain): void
    {
        // updated_at bleibt, wie es ist: ein unverändertes Template gilt weiter als Standard
        $connection->executeStatement(
            'UPDATE `mail_template_translation` SET `content_html` = :html, `content_plain` = :plain
             WHERE `mail_template_id` = :id AND `language_id` = :language',
            ['html' => $html, 'plain' => $plain, 'id' => $row['mail_template_id'], 'language' => $row['language_id']],
        );
    }
}
