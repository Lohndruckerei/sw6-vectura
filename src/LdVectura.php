<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Migration\Migration1796688000PickupOrderConfirmationMail;
use Shopware\Core\Framework\Plugin;
use Lohndruckerei\Vectura\Service\Rights\SetupViewPrivileges;
use Shopware\Core\Framework\Plugin\Context\ActivateContext;
use Shopware\Core\Framework\Plugin\Context\InstallContext;
use Shopware\Core\Framework\Plugin\Context\UpdateContext;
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
        'ld_vectura_return_receipt',
        'ld_vectura_damage_report',
        'ld_vectura_shipping_cost',
        'ld_vectura_shipment',
        'ld_vectura_format_tier',
        'ld_vectura_tariff',
        'ld_vectura_production_profile',
        'ld_vectura_source_carrier',
        'ld_vectura_zone_country',
        'ld_vectura_source',
        'ld_vectura_calendar',
        'ld_vectura_carrier',
        'ld_vectura_zone',
    ];

    public function install(InstallContext $installContext): void
    {
        parent::install($installContext);
        $this->refreshSetupView();
    }

    public function postUpdate(UpdateContext $updateContext): void
    {
        parent::postUpdate($updateContext);
        $this->refreshSetupView();
    }

    public function activate(ActivateContext $activateContext): void
    {
        parent::activate($activateContext);
        $this->refreshSetupView();
    }

    /**
     * Leserechte „Einrichtung ansehen“ in allen Rollen nachziehen (Ordo-Vertrag 5.29.2 Punkt 7); Fehler werden je Rolle
     * geloggt, der Plugin-Vorgang bricht nie ab.
     */
    private function refreshSetupView(): void
    {
        try {
            $logger = $this->container->has('logger') ? $this->container->get('logger') : null;
            SetupViewPrivileges::complete($this->container->get(Connection::class), null, $logger);
        } catch (\Throwable) {
            // nie den Plugin-Vorgang abbrechen
        }
    }

    /**
     * Beim Deinstallieren ohne „Daten behalten“ werden alle Vectura-Tabellen und der markierte Abholungs-Block der
     * Bestellbestätigung entfernt.
     */
    public function uninstall(UninstallContext $uninstallContext): void
    {
        parent::uninstall($uninstallContext);

        if ($uninstallContext->keepUserData()) {
            return;
        }

        /** @var Connection $connection */
        $connection = $this->container->get(Connection::class);

        // Abholungs-Block aus der Bestellbestätigung (nur der markierte Teil, der Rest der Vorlage bleibt)
        Migration1796688000PickupOrderConfirmationMail::removeBlocks($connection);

        foreach (self::TABLES as $table) {
            $connection->executeStatement('DROP TABLE IF EXISTS `' . $table . '`');
        }
    }
}
