<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

/**
 * Versandquellen für die Abholregel: Typ der Standardquelle, Typ je LieferLotse-Lieferant und die Abholadresse der
 * internen Quelle (Standardquelle, wenn sie intern ist, sonst die erste interne Quelle mit Adresse).
 */
final class PickupSources
{
    /**
     * @param array<string, string> $typeBySupplier Lieferanten-ID (hex, klein) => Typ
     */
    public function __construct(
        public readonly ?string $defaultType = null,
        public readonly array $typeBySupplier = [],
        public readonly ?string $pickupAddress = null,
    ) {
    }

    /**
     * @param list<array{type: string, supplierId: ?string, isDefault: bool, pickupAddress: ?string}> $sources aktive Quellen
     */
    public static function fromRows(array $sources): self
    {
        $defaultType = null;
        $typeBySupplier = [];
        $defaultAddress = null;
        $anyAddress = null;
        foreach ($sources as $source) {
            $address = \is_string($source['pickupAddress']) && trim($source['pickupAddress']) !== '' ? trim($source['pickupAddress']) : null;
            if ($source['isDefault']) {
                $defaultType = $source['type'];
                if ($source['type'] === PickupRule::SOURCE_INTERNAL) {
                    $defaultAddress = $address;
                }
            }
            if ($source['supplierId'] !== null) {
                $typeBySupplier[strtolower($source['supplierId'])] = $source['type'];
            }
            if ($source['type'] === PickupRule::SOURCE_INTERNAL && $anyAddress === null) {
                $anyAddress = $address;
            }
        }

        return new self($defaultType, $typeBySupplier, $defaultAddress ?? $anyAddress);
    }
}
