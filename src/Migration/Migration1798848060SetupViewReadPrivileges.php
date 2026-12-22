<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Lohndruckerei\Vectura\Service\Rights\SetupViewPrivileges;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Trägt die Leserechte hinter `ld_vectura.setup_view` einmal in alle bestehenden Rollen mit dem Schlüssel nach (Ordo-Vertrag
 * 5.29.2 Punkt 6). Danach hält der Subscriber auf `acl_role.written` sie aktuell. Wiederholbar, nur hinzufügen.
 */
class Migration1798848060SetupViewReadPrivileges extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798848060;
    }

    public function update(Connection $connection): void
    {
        SetupViewPrivileges::complete($connection);
    }
}
