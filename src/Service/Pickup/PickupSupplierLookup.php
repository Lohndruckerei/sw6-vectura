<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

/**
 * Standard-Lieferant je Mensura-Material aus dem LieferLotse, lose eingebunden: der öffentliche Dienst
 * `Lohndruckerei\LieferLotse\Service\Resolver\MaterialSupplierProvider` (`on-invalid="null"`, einfache Arrays, keine
 * LieferLotse-Klassen). Ohne LieferLotse oder bei Fehlern: keine Zuordnung, dann gilt die Vectura-Standardquelle.
 */
class PickupSupplierLookup
{
    public function __construct(private readonly ?object $materialSupplierProvider = null)
    {
    }

    /**
     * @param list<string> $materialIds hex
     *
     * @return array<string, array{supplierId: ?string, internal: bool}> Material-ID => Standard-Lieferant
     */
    public function lookup(array $materialIds): array
    {
        $materialIds = array_values(array_unique($materialIds));
        if ($materialIds === [] || $this->materialSupplierProvider === null || !method_exists($this->materialSupplierProvider, 'forMaterials')) {
            return [];
        }

        try {
            $rows = $this->materialSupplierProvider->forMaterials($materialIds);
        } catch (\Throwable) {
            return [];
        }

        return self::fromProviderRows(\is_array($rows) ? $rows : []);
    }

    /**
     * @param array<mixed> $rows Antwort von `MaterialSupplierProvider::forMaterials()`
     *
     * @return array<string, array{supplierId: ?string, internal: bool}>
     */
    public static function fromProviderRows(array $rows): array
    {
        $result = [];
        foreach ($rows as $materialId => $row) {
            if (!\is_array($row) || !\is_string($materialId)) {
                continue;
            }
            $supplierId = \is_string($row['defaultSupplierId'] ?? null) ? strtolower($row['defaultSupplierId']) : null;
            $internal = false;
            foreach (\is_array($row['suppliers'] ?? null) ? $row['suppliers'] : [] as $supplier) {
                if (\is_array($supplier) && strtolower((string) ($supplier['id'] ?? '')) === $supplierId) {
                    $internal = ($supplier['internal'] ?? false) === true;
                }
            }
            $result[strtolower($materialId)] = ['supplierId' => $supplierId, 'internal' => $internal];
        }

        return $result;
    }
}
