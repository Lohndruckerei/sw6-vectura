<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Recht „Einrichtung ansehen“ `ld_vectura.setup_view` (F3, Benutzer 22.12.2026, Ordo-Vertrag 5.29.2): `ld_vectura.viewer` hängt
 * jetzt davon ab. Rollen mit „Ansehen“ bekommen den Schlüssel, damit Menüeintrag und Einrichtung für sie sichtbar bleiben (die
 * Entity-Rechte, nur lesen, haben sie schon). Wiederholbar: Rollen mit dem Schlüssel bleiben unverändert.
 */
class Migration1798848000SetupViewPrivilege extends MigrationStep
{
    public function getCreationTimestamp(): int
    {
        return 1798848000;
    }

    public function update(Connection $connection): void
    {
        $roles = $connection->fetchAllKeyValue(
            "SELECT `id`, `privileges` FROM `acl_role` WHERE JSON_CONTAINS(`privileges`, '\"ld_vectura.viewer\"')
               AND NOT JSON_CONTAINS(`privileges`, '\"ld_vectura.setup_view\"')"
        );
        foreach ($roles as $id => $privileges) {
            $list = json_decode((string) $privileges, true, 512, \JSON_THROW_ON_ERROR);
            $list[] = 'ld_vectura.setup_view';
            $connection->executeStatement(
                'UPDATE `acl_role` SET `privileges` = :privileges, `updated_at` = NOW(3) WHERE `id` = :id',
                ['privileges' => json_encode(array_values($list), \JSON_THROW_ON_ERROR), 'id' => $id],
            );
        }
    }
}
