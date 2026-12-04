<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Plugin;
use Shopware\Core\Framework\Plugin\Context\UninstallContext;

/**
 * Vectura – Versand-, Verpackungs- und Servicekosten, Zustelltermine und Sendungen der Lohndruckerei.
 *
 * Konzept: docs/KONZEPT.md
 */
class LdVectura extends Plugin
{
    /**
     * Tabellen in Löschreihenfolge (Zuordnungen vor den Stammdaten).
     */
    private const TABLES = [
        'ld_vectura_shipping_cost',
        'ld_vectura_shipment',
        'ld_vectura_format_tier',
        'ld_vectura_tariff',
        'ld_vectura_source_carrier',
        'ld_vectura_zone_country',
        'ld_vectura_source',
        'ld_vectura_carrier',
        'ld_vectura_zone',
    ];

    /**
     * Beim Deinstallieren ohne „Daten behalten“ werden alle Vectura-Tabellen entfernt.
     */
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }
}
