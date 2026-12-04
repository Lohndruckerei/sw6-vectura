<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Cart;

use Lohndruckerei\Vectura\Service\Pickup\PickupSources;
use Lohndruckerei\Vectura\Service\Price\TariffData;
use Lohndruckerei\Vectura\Service\Zone\ZoneData;
use Shopware\Core\Framework\Struct\Struct;

/**
 * Für eine Warenkorbberechnung geladene Zonen und Tarife (nur aktive), die Platten-Erkennung und die Versandquellen
 * für die Abholung.
 */
final class ShippingData extends Struct
{
    /**
     * @param list<ZoneData> $zones
     * @param array<string, TariffData> $tariffs Schlüssel "<zoneId>|<shippingMethodId>"
     */
    public function __construct(
        public readonly array $zones,
        public readonly array $tariffs,
        public readonly PlateClassifier $plates = new PlateClassifier(),
        public readonly PickupSources $pickupSources = new PickupSources(),
    ) {
    }

    public function tariffFor(string $zoneId, string $shippingMethodId): ?TariffData
    {
        return $this->tariffs[$zoneId . '|' . $shippingMethodId] ?? null;
    }
}
