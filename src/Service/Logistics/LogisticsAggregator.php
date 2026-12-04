<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Logistics;

/**
 * Ordnet Ist-Kosten und Logistikerlöse eines Zeitraums den Verursachern zu (docs/contract/logistik-vorschlaege.md
 * Abschnitt 3), reine PHP-Klasse.
 *
 * Position (Bestellposition mit Mensura-Payload oder ein importierter Altauftrag):
 * `{ order, date, id, materialKey, calculationKey, deliveryKey, longestSide, sqm, count, shipmentIds, lines }`,
 * `lines` = Mensura-Logistikzeilen `{ costType, amount, form, value, deliveryKey? }`; zugeordnet über die Position, nicht
 * über die Schlüssel der Zeile (eine Regel an der Kalkulation trägt nur `calculationKey`). `sqm` = abgerechnete Fläche.
 * Bezugsgröße je Verursacher = wirksame Fläche wie in Mensura: bei `bulky` × Rampenfaktor, bei `quantity` ×
 * Schwellenfaktor.
 * Kosten: `{ order, costType, amount, rank, shipmentId? }`. Je Auftrag und Kostenart zählt nur der höchste Rang
 * (kleinste Zahl); mehrere Einträge desselben Rangs werden addiert.
 */
final class LogisticsAggregator
{
    public function __construct(private readonly LogisticsConfig $config)
    {
    }

    /**
     * @param list<array<string, mixed>> $positions
     * @param list<array<string, mixed>> $costs
     *
     * @return array{causes: array<string, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function aggregate(array $positions, array $costs): array
    {
        $causes = [];
        $summary = ['costs' => 0.0, 'actual' => 0.0, 'revenue' => 0.0, 'unassignedCosts' => 0.0, 'unassignedRevenue' => 0.0, 'otherCosts' => 0.0, 'orders' => []];

        $byOrder = [];
        foreach ($positions as $position) {
            $position = self::position($position);
            $byOrder[$position['order']][] = $position;
            $summary['orders'][$position['order']] = true;
            foreach ($this->membership($position) as $costType => $sqm) {
                $this->member($causes, $position, $costType, $sqm);
            }
            foreach ($position['lines'] as $line) {
                $amount = (float) ($line['amount'] ?? 0);
                $costType = (string) ($line['costType'] ?? '');
                $summary['revenue'] += $amount;
                $cause = $this->causeFor($position, $costType, \is_string($line['deliveryKey'] ?? null) ? $line['deliveryKey'] : null);
                if ($cause === null) {
                    // z. B. Express-Regel an einer Lieferzeit, die nicht als Express zählt
                    $summary['unassignedRevenue'] += $amount;
                    continue;
                }
                $entry = &$this->entry($causes, $cause);
                $entry['revenue'] += $amount;
                if (isset($line['form'], $line['value']) && ($entry['current'] === null || $position['date'] >= $entry['current']['date'])) {
                    $entry['current'] = ['date' => $position['date'], 'form' => (string) $line['form'], 'value' => (float) $line['value']];
                }
                unset($entry);
            }
        }

        foreach (self::effectiveCosts($costs) as $order => $types) {
            $summary['orders'][$order] = true;
            foreach ($types as $costType => $cost) {
                $summary['costs'] += $cost['amount'];
                $summary['actual'] += $cost['actual'] ? $cost['amount'] : 0.0;
                if ($costType === 'other') {
                    $summary['otherCosts'] += $cost['amount'];
                    continue;
                }
                $shares = $this->allocate($byOrder[$order] ?? [], $costType, $cost['shipmentIds']);
                $assigned = 0.0;
                foreach ($shares as [$position, $share]) {
                    $cause = $this->causeFor($position, $costType, null);
                    if ($cause === null) {
                        continue;
                    }
                    $amount = $cost['amount'] * $share;
                    $assigned += $amount;
                    $entry = &$this->entry($causes, $cause);
                    $entry['costsByOrder'][$order] = ($entry['costsByOrder'][$order] ?? 0.0) + $amount;
                    $entry['actualByOrder'][$order] = ($entry['actualByOrder'][$order] ?? 0.0) + ($cost['actual'] ? $amount : 0.0);
                    unset($entry);
                    if ($costType === 'multi_source') {
                        $this->member($causes, $position, $costType, $position['sqm']);
                    }
                }
                $summary['unassignedCosts'] += $cost['amount'] - $assigned;
            }
        }

        $summary['cases'] = \count($summary['orders']);
        unset($summary['orders']);
        foreach (['costs', 'actual', 'revenue', 'unassignedCosts', 'unassignedRevenue', 'otherCosts'] as $key) {
            $summary[$key] = round($summary[$key], 2);
        }

        return ['causes' => $causes, 'summary' => $summary];
    }

    /**
     * Verursacher einer Position für eine Kostenart, null = keiner (dann „nicht zugeordnet“).
     *
     * @param array<string, mixed> $position
     *
     * @return array{id: string, costType: string, cause: array<string, mixed>}|null
     */
    public function causeFor(array $position, string $costType, ?string $lineDeliveryKey): ?array
    {
        $material = $position['materialKey'];
        $cause = [
            'materialKeys' => $material !== null ? [$material] : [],
            'calculationKey' => $position['calculationKey'],
            'deliveryKey' => null,
            'lengthFrom' => null,
            'lengthTo' => null,
            'thresholdBasis' => null,
            'thresholdFrom' => null,
        ];

        if ($costType === 'express') {
            $delivery = $lineDeliveryKey ?? $position['deliveryKey'];
            if (!$this->config->isExpress($delivery)) {
                return null;
            }

            return ['id' => self::slug('express-' . $delivery), 'costType' => 'express', 'cause' => ['materialKeys' => [], 'calculationKey' => null, 'deliveryKey' => $delivery] + $cause];
        }
        if ($material === null) {
            return null;
        }

        return match ($costType) {
            'base', 'multi_source' => ['id' => self::slug($material . '-' . $costType), 'costType' => $costType, 'cause' => $cause],
            'quantity' => ['id' => self::slug($material . '-quantity'), 'costType' => 'quantity', 'cause' => ['thresholdBasis' => LogisticsConfig::THRESHOLD_BASIS, 'thresholdFrom' => LogisticsConfig::QUANTITY_THRESHOLD_FROM] + $cause],
            // ein Vorschlag je Material, alle Längen ab 1.200 mm (eine Mensura-Regel kennt keinen Längenbereich)
            'bulky' => ['id' => self::slug($material . '-bulky'), 'costType' => 'bulky', 'cause' => ['lengthFrom' => LogisticsConfig::BULKY_FROM, 'lengthTo' => null] + $cause],
            default => null,
        };
    }

    /**
     * Kostenarten, zu deren Verursacher eine Position gehört, mit ihrer wirksamen Fläche (Kostenart => m²), auch ohne
     * Kosten. `bulky` und `quantity` nur mit Faktor > 0, wie Mensura die Regel anwendet.
     *
     * @param array<string, mixed> $position
     *
     * @return array<string, float>
     */
    private function membership(array $position): array
    {
        $types = ['base' => $position['sqm'], 'express' => $position['sqm']];
        $ramp = LogisticsConfig::rampFactor($position['longestSide']);
        if ($ramp > 0) {
            $types['bulky'] = $position['sqm'] * $ramp;
        }
        $threshold = LogisticsConfig::thresholdFactor($position['sqm']);
        if ($threshold > 0) {
            $types['quantity'] = $position['sqm'] * $threshold;
        }

        return $types;
    }

    /**
     * @param array<string, array<string, mixed>> $causes
     * @param array<string, mixed> $position
     */
    private function member(array &$causes, array $position, string $costType, float $sqm): void
    {
        $cause = $this->causeFor($position, $costType, null);
        if ($cause === null) {
            return;
        }
        $entry = &$this->entry($causes, $cause);
        $entry['members'][$position['id']] = ['sqm' => $sqm, 'count' => $position['count']];
        $entry['orders'][$position['order']] = true;
        unset($entry);
    }

    /**
     * @param array<string, array<string, mixed>> $causes
     * @param array{id: string, costType: string, cause: array<string, mixed>} $cause
     *
     * @return array<string, mixed>
     */
    private function &entry(array &$causes, array $cause): array
    {
        if (!isset($causes[$cause['id']])) {
            $causes[$cause['id']] = $cause + ['costsByOrder' => [], 'actualByOrder' => [], 'revenue' => 0.0, 'members' => [], 'orders' => [], 'current' => null];
        }

        return $causes[$cause['id']];
    }

    /**
     * Verteilung einer Kostenart eines Auftrags auf seine Positionen: Liste `[position, Anteil 0–1]`.
     *
     * @param list<array<string, mixed>> $positions
     * @param list<string> $shipmentIds
     *
     * @return list<array{0: array<string, mixed>, 1: float}>
     */
    private function allocate(array $positions, string $costType, array $shipmentIds): array
    {
        if ($positions === []) {
            return [];
        }

        $targets = match ($costType) {
            'bulky' => self::longest($positions),
            'express' => array_values(array_filter($positions, fn (array $p): bool => $this->config->isExpress($p['deliveryKey']))),
            'multi_source' => self::inShipments($positions, $shipmentIds),
            default => $positions,
        };
        if ($targets === []) {
            return [];
        }

        $weights = array_map(
            static fn (array $p): float => \in_array($costType, ['base', 'quantity'], true) ? max(0.0, $p['sqm']) : (float) $p['count'],
            $targets,
        );
        $total = array_sum($weights);
        if ($total <= 0) {
            $weights = array_fill(0, \count($targets), 1.0);
            $total = (float) \count($targets);
        }

        $shares = [];
        foreach ($targets as $i => $position) {
            $shares[] = [$position, $weights[$i] / $total];
        }

        return $shares;
    }

    /**
     * @param list<array<string, mixed>> $positions
     *
     * @return list<array<string, mixed>>
     */
    private static function longest(array $positions): array
    {
        $best = null;
        foreach ($positions as $position) {
            if ($position['longestSide'] !== null && ($best === null || $position['longestSide'] > $best['longestSide'])) {
                $best = $position;
            }
        }

        return $best === null ? [] : [$best];
    }

    /**
     * @param list<array<string, mixed>> $positions
     * @param list<string> $shipmentIds
     *
     * @return list<array<string, mixed>>
     */
    private static function inShipments(array $positions, array $shipmentIds): array
    {
        if ($shipmentIds === []) {
            return $positions;
        }
        $found = array_values(array_filter($positions, static fn (array $p): bool => array_intersect($p['shipmentIds'], $shipmentIds) !== []));

        return $found === [] ? $positions : $found;
    }

    /**
     * Je Auftrag und Kostenart der höchste Rang: `[order => [costType => {amount, actual, shipmentIds}]]`.
     *
     * @param list<array<string, mixed>> $costs
     *
     * @return array<string, array<string, array{amount: float, actual: bool, shipmentIds: list<string>}>>
     */
    public static function effectiveCosts(array $costs): array
    {
        $best = [];
        foreach ($costs as $cost) {
            $order = (string) $cost['order'];
            $type = (string) $cost['costType'];
            $rank = (int) $cost['rank'];
            $current = $best[$order][$type] ?? null;
            if ($current !== null && $current['rank'] < $rank) {
                continue;
            }
            if ($current === null || $current['rank'] > $rank) {
                $current = ['rank' => $rank, 'amount' => 0.0, 'shipmentIds' => []];
            }
            $current['amount'] += (float) $cost['amount'];
            if (\is_string($cost['shipmentId'] ?? null)) {
                $current['shipmentIds'][] = $cost['shipmentId'];
            }
            $best[$order][$type] = $current;
        }

        $result = [];
        foreach ($best as $order => $types) {
            foreach ($types as $type => $cost) {
                $result[$order][$type] = ['amount' => $cost['amount'], 'actual' => $cost['rank'] <= 3, 'shipmentIds' => $cost['shipmentIds']];
            }
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $position
     *
     * @return array<string, mixed>
     */
    private static function position(array $position): array
    {
        $text = static fn (mixed $v): ?string => \is_string($v) && trim($v) !== '' ? trim($v) : null;

        return [
            'order' => (string) $position['order'],
            'date' => (string) ($position['date'] ?? ''),
            'id' => (string) ($position['id'] ?? $position['order']),
            'materialKey' => $text($position['materialKey'] ?? null),
            'calculationKey' => $text($position['calculationKey'] ?? null),
            'deliveryKey' => $text($position['deliveryKey'] ?? null),
            'longestSide' => is_numeric($position['longestSide'] ?? null) && (float) $position['longestSide'] > 0 ? (int) ceil((float) $position['longestSide']) : null,
            'sqm' => is_numeric($position['sqm'] ?? null) ? max(0.0, (float) $position['sqm']) : 0.0,
            'count' => is_numeric($position['count'] ?? null) && (int) $position['count'] > 0 ? (int) $position['count'] : 1,
            'shipmentIds' => array_values(array_filter((array) ($position['shipmentIds'] ?? []), 'is_string')),
            'lines' => array_values(array_filter((array) ($position['lines'] ?? []), 'is_array')),
        ];
    }

    public static function slug(string $value): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($value)) ?? '', '-');
    }
}
