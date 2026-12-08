<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Migration\MigrationStep;
use Shopware\Core\Framework\Uuid\Uuid;

/**
 * Versandabteilung der internen Produktion (Wunsch des Benutzers vom 08.12.2026, Umgebung „Korrektur V1/V2“):
 * Versanddienstleister „Deutsche Post“ (Brief, Warenpost) ergänzen und GLS, DPD, DHL, Post und UPS dem internen
 * Standard-Abgangsort „Interne Produktion“ zuordnen.
 *
 * Nur ergänzend: vorhandene Carrier (gleicher `code`) bleiben unverändert, bestehende Zuordnungen bleiben, nichts wird
 * entfernt. Fehlt der interne Abgangsort (vom Benutzer gelöscht), wird nichts zugeordnet. Deutsche-Post-Sendungen
 * (Warenpost, Einschreiben) verfolgt DHL unter derselben Adresse; deshalb dieselbe Tracking-URL wie DHL.
 */
class Migration1797552000CarrierPostInternal extends MigrationStep
{
    private const SOURCE_INTERNAL = 'vectura.source.internal';

    private const POST_TRACKING_URL = 'https://www.dhl.de/de/privatkunden/pakete-empfangen/verfolgen.html?piececode={code}';

    private const INTERNAL_CARRIERS = ['gls', 'dpd', 'dhl', 'post', 'ups'];

    public function getCreationTimestamp(): int
    {
        return 1797552000;
    }

    public function update(Connection $connection): void
    {
        $now = (new \DateTimeImmutable())->format(Defaults::STORAGE_DATE_TIME_FORMAT);

        $connection->executeStatement(
            'INSERT IGNORE INTO `ld_vectura_carrier` (`id`, `code`, `name`, `tracking_url`, `tracking_pattern`, `mail_senders`, `color`, `active`, `notes`, `created_at`)
             VALUES (:id, :code, :name, :url, NULL, :senders, :color, 1, :notes, :now)',
            [
                'id' => Uuid::fromHexToBytes(Uuid::fromStringToHex('vectura.carrier.post')),
                'code' => 'post',
                'name' => 'Deutsche Post',
                'url' => self::POST_TRACKING_URL,
                'senders' => '[]',
                'color' => 'c3',
                'notes' => 'Brief und Warenpost. Sendungsverfolgung über DHL (gleiche Adresse wie DHL).',
                'now' => $now,
            ],
        );

        $sourceId = $connection->fetchOne(
            'SELECT `id` FROM `ld_vectura_source` WHERE `id` = :id',
            ['id' => Uuid::fromHexToBytes(Uuid::fromStringToHex(self::SOURCE_INTERNAL))],
        );
        if ($sourceId === false) {
            return;
        }

        foreach (self::INTERNAL_CARRIERS as $code) {
            $carrierId = $connection->fetchOne('SELECT `id` FROM `ld_vectura_carrier` WHERE `code` = :code', ['code' => $code]);
            if ($carrierId === false) {
                continue;
            }
            $connection->executeStatement(
                'INSERT IGNORE INTO `ld_vectura_source_carrier` (`source_id`, `carrier_id`) VALUES (:source, :carrier)',
                ['source' => $sourceId, 'carrier' => $carrierId],
            );
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
