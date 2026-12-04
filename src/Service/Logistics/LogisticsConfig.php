<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Logistics;

/**
 * Einstellungen der Logistik-Vorschläge (docs/contract/logistik-vorschlaege.md 2.1, 2.4, 4).
 * `knownKeys` = Schlüssel, die Mensura kennt (`materials`, `calculations`, `deliveries`); null = Mensura fehlt, dann
 * keine Warnung `unmapped_key`.
 */
final class LogisticsConfig
{
    /** Entscheidung des Benutzers vom 04.12.2026 (Vertrag Abschnitt 4) */
    public const DEFAULT_EXPRESS_KEYS = ['at-0', 'at-05', 'at-1', 'at-2', 'express'];

    /** Mengenschwelle für `quantity`: Rampe über die abgerechnete Fläche je Position (m², Mensura `total_area`) */
    public const THRESHOLD_BASIS = 'total_area';
    public const QUANTITY_THRESHOLD_FROM = 10.0;
    public const QUANTITY_THRESHOLD_TO = 15.0;

    /** `bulky`: ein Vorschlag je Material ab 1.200 mm, Rampe über die längste Seite (mm) */
    public const BULKY_FROM = 1200;
    public const RAMP_FROM = 1000;
    public const RAMP_TO = 1400;

    public const FEW_CASES = 10;
    public const CAP_MIN_CASES = 20;
    public const CAP_PERCENTILE = 95;
    public const STEP_LIMIT_SQM = 1.0;
    public const STEP_LIMIT_PERCENT = 2.0;
    public const ESTIMATED_SHARE = 0.5;

    /**
     * @param list<string> $expressKeys
     * @param array{materials: list<string>, calculations: list<string>, deliveries: list<string>}|null $knownKeys
     */
    public function __construct(
        public readonly float $targetMargin = 25.0,
        public readonly float $corridorMin = 20.0,
        public readonly float $corridorMax = 30.0,
        public readonly array $expressKeys = self::DEFAULT_EXPRESS_KEYS,
        public readonly ?array $knownKeys = null,
    ) {
    }

    /**
     * Aus der Plugin-Konfiguration (`LdVectura.config.logistics*`); leere oder ungültige Werte = Vorgabe.
     *
     * @param array<string, mixed> $config
     * @param array{materials: list<string>, calculations: list<string>, deliveries: list<string>}|null $knownKeys
     */
    public static function fromConfig(array $config, ?array $knownKeys = null): self
    {
        $number = static fn (string $key, float $default): float => is_numeric($config[$key] ?? null) && (float) $config[$key] >= 0 ? (float) $config[$key] : $default;
        $keys = self::parseKeys($config['logisticsExpressKeys'] ?? null);
        $min = $number('logisticsCorridorMin', 20.0);
        $max = $number('logisticsCorridorMax', 30.0);

        return new self(
            $number('logisticsTargetMargin', 25.0),
            min($min, $max),
            max($min, $max),
            $keys === [] ? self::DEFAULT_EXPRESS_KEYS : $keys,
            $knownKeys,
        );
    }

    public function targetCoverage(): float
    {
        return round(1 + $this->targetMargin / 100, 4);
    }

    public function coverageMin(): float
    {
        return round(1 + $this->corridorMin / 100, 4);
    }

    public function coverageMax(): float
    {
        return round(1 + $this->corridorMax / 100, 4);
    }

    /**
     * Faktor der Rampe über die längste Seite wie in Mensura (0 bis RAMP_FROM, linear bis 1 bei RAMP_TO).
     */
    public static function rampFactor(?int $longestSide): float
    {
        return $longestSide === null ? 0.0 : self::clamp(($longestSide - self::RAMP_FROM) / (self::RAMP_TO - self::RAMP_FROM));
    }

    /**
     * Faktor der Mengenschwelle wie in Mensura (0 bis 10 m², linear bis 1 bei 15 m²).
     */
    public static function thresholdFactor(float $sqm): float
    {
        return self::clamp(($sqm - self::QUANTITY_THRESHOLD_FROM) / (self::QUANTITY_THRESHOLD_TO - self::QUANTITY_THRESHOLD_FROM));
    }

    private static function clamp(float $value): float
    {
        return max(0.0, min(1.0, $value));
    }

    public function isExpress(?string $deliveryKey): bool
    {
        return $deliveryKey !== null && \in_array($deliveryKey, $this->expressKeys, true);
    }

    /**
     * @return list<string>
     */
    public static function parseKeys(mixed $value): array
    {
        if (\is_array($value)) {
            $value = implode(',', array_filter($value, 'is_string'));
        }
        if (!\is_string($value)) {
            return [];
        }
        $items = array_map('trim', preg_split('/[,;\r\n]+/', strtolower($value)) ?: []);

        return array_values(array_unique(array_filter($items, static fn (string $item): bool => $item !== '')));
    }
}
