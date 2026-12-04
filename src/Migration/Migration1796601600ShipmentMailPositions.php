<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Mail\ShipmentMailContent;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Versandmail mit Positionen (Runde 9, Entscheidung 4 a; Vertrag sendungen.md 5.2): die Vorlage
 * `ld_vectura_shipment_shipped` nennt die Positionen der Sendung mit Name und Menge.
 *
 * Aktualisiert wird eine Übersetzung nur, wenn Betreff und Texte noch genau einer ausgelieferten Fassung entsprechen
 * (Prüfsumme aus `ShipmentMailContent::PREVIOUS_VERSIONS`). Angepasste Vorlagen bleiben unverändert; die Variable
 * `positions` steht dort trotzdem bereit. Absendername und Beschreibung bleiben immer, wie sie sind.
 */
class Migration1796601600ShipmentMailPositions extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1796601600;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative(
            'SELECT `language_id`, `subject`, `content_html`, `content_plain` FROM `mail_template_translation`
             WHERE `mail_template_id` = :id',
            ['id' => Uuid::fromHexToBytes(self::templateId())],
        );

        foreach ($rows as $row) {
            $content = self::replacementFor([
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
                    'id' => Uuid::fromHexToBytes(self::templateId()),
                    'language' => $row['language_id'],
                ],
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }

    public static function templateId(): string
    {
        return Uuid::fromStringToHex('vectura.mail-template.' . Migration1796428800PickupAndShipmentMail::MAIL_TYPE);
    }

    /**
     * Neue Fassung, wenn die vorhandene unverändert ausgeliefert ist (Sprache über die Prüfsumme), sonst null.
     *
     * @param array{subject: string, content_html: string, content_plain: string} $current
     *
     * @return array{subject: string, description: string, content_html: string, content_plain: string}|null
     */
    public static function replacementFor(array $current): ?array
    {
        $fingerprint = ShipmentMailContent::fingerprint($current);
        if (\in_array($fingerprint, ShipmentMailContent::PREVIOUS_VERSIONS['de-DE'], true)) {
            return ShipmentMailContent::german();
        }
        if (\in_array($fingerprint, ShipmentMailContent::PREVIOUS_VERSIONS['en-GB'], true)) {
            return ShipmentMailContent::english();
        }

        return null;
    }
}
