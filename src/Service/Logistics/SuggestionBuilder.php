<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Logistics;

/**
 * Baut aus den Verursachern zweier Zeiträume (LogisticsAggregator) die Vorschläge nach
 * docs/contract/logistik-vorschlaege.md Abschnitt 2, reine PHP-Klasse. Ändert nichts (LP-8 b): Gruppen unter dem
 * Ziel werden gemeldet, übernommen wird nur in Mensura per Klick.
 */
final class SuggestionBuilder
{
    public function __construct(private readonly LogisticsConfig $config)
    {
    }

    /**
     * @param array{causes: array<string, array<string, mixed>>, summary: array<string, mixed>} $period
     * @param array{causes: array<string, array<string, mixed>>, summary: array<string, mixed>} $previous
     *
     * @return array{summary: array<string, mixed>, suggestions: list<array<string, mixed>>}
     */
    public function build(array $period, array $previous): array
    {
        $suggestions = [];
        foreach ($period['causes'] as $id => $entry) {
            $suggestion = $this->suggestion($entry, $previous['causes'][$id] ?? null);
            if ($suggestion !== null) {
                $suggestions[] = $suggestion;
            }
        }
        usort($suggestions, static fn (array $a, array $b): int => [$b['costs'], $a['id']] <=> [$a['costs'], $b['id']]);

        $summary = $period['summary'];
        $costs = (float) $summary['costs'];

        return [
            'summary' => [
                'costs' => $costs,
                'revenue' => (float) $summary['revenue'],
                'coverage' => self::coverage((float) $summary['revenue'], $costs),
                'actualCostShare' => $costs > 0 ? round((float) $summary['actual'] / $costs, 2) : null,
                'cases' => (int) $summary['cases'],
                'unassignedCosts' => (float) $summary['unassignedCosts'],
                'unassignedRevenue' => (float) ($summary['unassignedRevenue'] ?? 0.0),
                'otherCosts' => (float) $summary['otherCosts'],
            ],
            'suggestions' => $suggestions,
        ];
    }

    /**
     * @param array<string, mixed> $entry
     * @param array<string, mixed>|null $previous
     *
     * @return array<string, mixed>|null
     */
    public function suggestion(array $entry, ?array $previous): ?array
    {
        [$costs, $capped] = self::cappedCosts($entry['costsByOrder']);
        $revenue = round((float) $entry['revenue'], 2);
        if ($costs <= 0 && $revenue <= 0) {
            return null;
        }

        $actual = array_sum($entry['actualByOrder']);
        $rawCosts = array_sum($entry['costsByOrder']);
        $actualShare = $rawCosts > 0 ? round($actual / $rawCosts, 2) : null;
        $coverage = self::coverage($revenue, $costs);
        $status = $this->status($coverage, $costs, $revenue);

        $previousCoverage = null;
        $previousStatus = null;
        if ($previous !== null) {
            [$previousCosts] = self::cappedCosts($previous['costsByOrder']);
            $previousRevenue = round((float) $previous['revenue'], 2);
            if ($previousCosts > 0 || $previousRevenue > 0) {
                $previousCoverage = self::coverage($previousRevenue, $previousCosts);
                $previousStatus = $this->status($previousCoverage, $previousCosts, $previousRevenue);
            }
        }

        $sqm = round(array_sum(array_column($entry['members'], 'sqm')), 3);
        $positions = (int) array_sum(array_column($entry['members'], 'count'));
        $cases = \count($entry['orders']) > 0 ? \count($entry['orders']) : \count($entry['costsByOrder']);
        $proposal = $this->proposal($entry, $costs, $sqm, $positions);
        $current = $entry['current'] !== null ? ['form' => $entry['current']['form'], 'value' => $entry['current']['value']] : null;

        $warnings = [];
        if ($cases < LogisticsConfig::FEW_CASES) {
            $warnings[] = 'few_cases';
        }
        if (self::stepLimitExceeded($proposal, $current)) {
            $warnings[] = 'step_limit_exceeded';
        }
        if ($capped) {
            $warnings[] = 'outliers_capped';
        }
        if ($this->unmapped($entry['cause'])) {
            $warnings[] = 'unmapped_key';
        }
        if ($actualShare !== null && $actualShare < LogisticsConfig::ESTIMATED_SHARE) {
            $warnings[] = 'estimated_costs';
        }

        return [
            'id' => $entry['id'],
            'cause' => $entry['cause'],
            'costType' => $entry['costType'],
            'costs' => $costs,
            'revenue' => $revenue,
            'coverage' => $coverage,
            'targetCoverage' => $this->config->targetCoverage(),
            'cases' => $cases,
            'proposal' => $proposal,
            'current' => $current,
            'stable' => $status !== 'within' && $status === $previousStatus,
            'warnings' => $warnings,
            'corridorStatus' => $status,
            'previousCoverage' => $previousCoverage,
            'actualCostShare' => $actualShare,
            'basis' => ['sqm' => $sqm, 'positions' => $positions, 'orders' => $cases],
        ];
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return array<string, mixed>|null
     */
    private function proposal(array $entry, float $costs, float $sqm, int $positions): ?array
    {
        $perPosition = \in_array($entry['costType'], ['express', 'multi_source'], true);
        $basis = $perPosition ? (float) $positions : $sqm;
        if ($basis <= 0 || $costs <= 0) {
            return null;
        }

        $ramp = $entry['costType'] === 'bulky';
        $threshold = $entry['costType'] === 'quantity';

        return [
            'form' => $perPosition ? 'per_position' : 'per_sqm',
            'value' => round($costs * $this->config->targetCoverage() / $basis, 2),
            'rampFrom' => $ramp ? LogisticsConfig::RAMP_FROM : null,
            'rampTo' => $ramp ? LogisticsConfig::RAMP_TO : null,
            // Mensura wendet die Schwelle nur mit thresholdTo > thresholdFrom an: immer beide
            'thresholdBasis' => $threshold ? LogisticsConfig::THRESHOLD_BASIS : null,
            'thresholdFrom' => $threshold ? LogisticsConfig::QUANTITY_THRESHOLD_FROM : null,
            'thresholdTo' => $threshold ? LogisticsConfig::QUANTITY_THRESHOLD_TO : null,
            'minimumAmount' => null,
            'minimumScope' => null,
        ];
    }

    private function status(?float $coverage, float $costs, float $revenue): string
    {
        if ($coverage === null) {
            return $costs <= 0 && $revenue > 0 ? 'above' : 'within';
        }
        if ($coverage < $this->config->coverageMin()) {
            return 'below';
        }

        return $coverage > $this->config->coverageMax() ? 'above' : 'within';
    }

    /**
     * @param array<string, mixed> $cause
     */
    private function unmapped(array $cause): bool
    {
        $known = $this->config->knownKeys;
        if ($known === null) {
            return false;
        }
        foreach ($cause['materialKeys'] ?? [] as $key) {
            if (!\in_array($key, $known['materials'], true)) {
                return true;
            }
        }
        if (($cause['calculationKey'] ?? null) !== null && !\in_array($cause['calculationKey'], $known['calculations'], true)) {
            return true;
        }

        return ($cause['deliveryKey'] ?? null) !== null && !\in_array($cause['deliveryKey'], $known['deliveries'], true);
    }

    /**
     * @param array<string, mixed>|null $proposal
     * @param array{form: string, value: float}|null $current
     */
    private static function stepLimitExceeded(?array $proposal, ?array $current): bool
    {
        if ($proposal === null || $current === null || $proposal['form'] !== $current['form']) {
            return false;
        }
        $limit = match ($proposal['form']) {
            'per_sqm' => LogisticsConfig::STEP_LIMIT_SQM,
            'percent' => LogisticsConfig::STEP_LIMIT_PERCENT,
            default => null,
        };

        return $limit !== null && abs($proposal['value'] - $current['value']) > $limit + 1e-9;
    }

    /**
     * Summe der Kosten je Auftrag, ab 20 Aufträgen über dem 95. Perzentil gekappt: `[Summe, gekappt?]`.
     *
     * @param array<string, float> $byOrder
     *
     * @return array{0: float, 1: bool}
     */
    public static function cappedCosts(array $byOrder): array
    {
        $values = array_values(array_map('floatval', $byOrder));
        if (\count($values) < LogisticsConfig::CAP_MIN_CASES) {
            return [round(array_sum($values), 2), false];
        }

        $cap = self::percentile($values, LogisticsConfig::CAP_PERCENTILE);
        $capped = false;
        $sum = 0.0;
        foreach ($values as $value) {
            if ($value > $cap + 1e-9) {
                $capped = true;
                $value = $cap;
            }
            $sum += $value;
        }

        return [round($sum, 2), $capped];
    }

    /**
     * Perzentil nach dem Nächster-Rang-Verfahren.
     *
     * @param list<float> $values
     */
    public static function percentile(array $values, int $percent): float
    {
        sort($values);
        $rank = (int) ceil($percent / 100 * \count($values));

        return $values[max(0, min(\count($values) - 1, $rank - 1))];
    }

    private static function coverage(float $revenue, float $costs): ?float
    {
        return $costs > 0 ? round($revenue / $costs, 2) : null;
    }
}
