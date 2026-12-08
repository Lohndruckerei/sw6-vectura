<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Versandquelle mit allem, was die Terminrechnung braucht: Kalender, aktive Profile, Laufzeit je Zone, Carrier.
 */
final class SourceSchedule
{
    /**
     * @param list<ProfileData> $profiles sortiert
     * @param array<string, mixed> $transitDays Zone-ID => `{min, max}`
     * @param array{code: string, name: string}|null $carrier erster aktiver Carrier
     */
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $type,
        public readonly WorkCalendar $calendar,
        public readonly array $profiles,
        public readonly array $transitDays = [],
        public readonly ?array $carrier = null,
    ) {
    }

    /**
     * Laufzeit für die Zone als `{min, max}` (ganze Arbeitstage ≥ 0, min ≤ max); null = nicht gepflegt bzw. keine Zone.
     *
     * @return array{min: int, max: int}|null
     */
    public function transitFor(?string $zoneId): ?array
    {
        $row = $zoneId === null ? null : ($this->transitDays[$zoneId] ?? $this->transitDays[strtolower($zoneId)] ?? null);
        if (!\is_array($row)) {
            return null;
        }
        $min = is_numeric($row['min'] ?? null) ? max(0, (int) $row['min']) : null;
        $max = is_numeric($row['max'] ?? null) ? max(0, (int) $row['max']) : null;
        if ($min === null && $max === null) {
            return null;
        }
        $min ??= $max;
        $max ??= $min;

        return ['min' => min($min, $max), 'max' => max($min, $max)];
    }

    public function profile(?string $deliveryKey): ?ProfileData
    {
        if ($deliveryKey === null) {
            return null;
        }
        foreach ($this->profiles as $profile) {
            if ($profile->matches($deliveryKey)) {
                return $profile;
            }
        }

        return null;
    }
}
