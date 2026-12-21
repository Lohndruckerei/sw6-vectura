<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Migration;

use Doctrine\DBAL\Connection;
use Shopware\Core\Framework\Migration\MigrationStep;

/**
 * Eigenes Recht `ld_vectura.change_shipping_method` (Benutzer 21.12.2026: Logistik darf die Versandart umstellen, ohne
 * Bestellungen allgemein bearbeiten zu dürfen). Es geht an die Rollen mit `ld_vectura.ship` (Arbeitsplatz Logistik, Chef) und
 * an „Arbeitsplatz – Kundenservice“; andere Rollen bleiben unberührt und lassen sich in der Rollenverwaltung ergänzen.
 */
class Migration1798675200ChangeShippingMethodRight extends MigrationStep
{
    private const PRIVILEGE = 'ld_vectura.change_shipping_method';

    public function getCreationTimestamp(): int
    {
        return 1798675200;
    }

    public function update(Connection $connection): void
    {
        $rows = $connection->fetchAllAssociative('SELECT `id`, `name`, `privileges` FROM `acl_role`');
        foreach ($rows as $row) {
            $privileges = json_decode((string) $row['privileges'], true);
            if (!\is_array($privileges) || \in_array(self::PRIVILEGE, $privileges, true)) {
                continue;
            }
            $name = (string) $row['name'];
            $match = \in_array('ld_vectura.ship', $privileges, true) || (str_starts_with($name, 'Arbeitsplatz') && str_contains($name, 'Kundenservice'));
            if (!$match) {
                continue;
            }
            $privileges[] = self::PRIVILEGE;
            $connection->update('acl_role', ['privileges' => json_encode(array_values($privileges), \JSON_THROW_ON_ERROR), 'updated_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s.v')], ['id' => $row['id']]);
        }
    }

    public function updateDestructive(Connection $connection): void
    {
    }
}
