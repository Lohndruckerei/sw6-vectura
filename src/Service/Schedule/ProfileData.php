<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Produktionsprofil für die Rechnung, Annahmeschluss schon aufgelöst (Profil → Quelle → Mensura → 11:30).
 */
final class ProfileData
{
    /**
     * @param list<string> $deliveryKeys Mensura-Werte vom Typ `delivery` (klein geschrieben)
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly float $productionDays,
        public readonly string $cutoff,
        public readonly ?string $dispatchCutoff = null,
        public readonly array $deliveryKeys = [],
    ) {
    }

    /** Arbeitstage bis zum Versand: 0 bei 0,5 AT (Versand am Starttag), sonst aufgerundet. */
    public function shippingOffset(): int
    {
        return $this->productionDays < 1 ? 0 : (int) ceil($this->productionDays);
    }

    public function matches(string $deliveryKey): bool
    {
        $deliveryKey = strtolower(trim($deliveryKey));

        return $deliveryKey !== '' && ($deliveryKey === strtolower($this->key) || \in_array($deliveryKey, $this->deliveryKeys, true));
    }

    /** `HH:MM` prüfen; Ungültiges → null. */
    public static function normalizeTime(mixed $value): ?string
    {
        if (!\is_string($value) || preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($value), $m) !== 1) {
            return null;
        }

        return sprintf('%02d:%s', (int) $m[1], $m[2]);
    }
}
