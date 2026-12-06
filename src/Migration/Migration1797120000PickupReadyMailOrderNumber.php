<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Mail\PickupReadyMailContent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Mail „Abholbereit“, Fassung 2 (06.12.2026, Fund aus dem Opus-Test, Bestellung 10350): ohne den Abholhinweis aus dem
 * Checkout, stattdessen „Bitte nennen Sie bei der Abholung Ihre Bestellnummer …“ (de/en).
 *
 * Aktualisiert wird eine Übersetzung nur, wenn Betreff und Texte noch genau einer ausgelieferten Fassung entsprechen
 * (`PickupReadyMailContent::PREVIOUS_VERSIONS`); angepasste Vorlagen bleiben. Absendername und Beschreibung bleiben.
 */
class Migration1797120000PickupReadyMailOrderNumber extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1797120000;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT `language_id`, `subject`, `content_html`, `content_plain` FROM `mail_template_translation`
             WHERE `mail_template_id` = :id',
            ['id' => Uuid::fromHexToBytes(Migration1796947200PickupReadyMail::templateId())],
        );

        foreach ($rows as $row) {
            $content = PickupReadyMailContent::replacementFor([
                'subject' => (string) $row['subject'],
                'content_html' => (string) $row['content_html'],
                'content_plain' => (string) $row['content_plain'],
            ]);
            if ($content === null) {
                continue;
            }
            $connection->executeStatement(
                'UPDATE `mail_template_translation`
                 SET `subject` = :subject, `content_html` = :html, `content_plain` = :plain, `updated_at` = :now
                 WHERE `mail_template_id` = :id AND `language_id` = :language',
                [
                    'subject' => $content['subject'],
                    'html' => $content['content_html'],
                    'plain' => $content['content_plain'],
                    'now' => (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT),
                    'id' => Uuid::fromHexToBytes(Migration1796947200PickupReadyMail::templateId()),
                    'language' => $row['language_id'],
                ],
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
