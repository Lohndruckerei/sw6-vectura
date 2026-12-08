<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Baut die Antwort von `ScheduleProvider::forward` / `backward` (docs/contract/termine.md 4.2) aus aufgelösten
 * Positionen. Reine PHP-Klasse. Jede Position hat ihren eigenen Termin (TERMINE.md 8, Frage 4); `order` ist nur die
 * Gesamtinfo „spätester Termin“.
 */
final class ScheduleBuilder
{
    public const SCHEMA = 1;

    public const REASON_PAST_DATE = 'past_date';
    public const REASON_NO_ZONE = 'no_zone';
    public const REASON_NO_PROFILE = 'no_profile';
    public const REASON_UNKNOWN_LINE_ITEM = 'unknown_line_item';
    public const REASON_INVALID_INPUT = 'invalid_input';

    /** Nicht-Liefertage rückwärts: von heute bis Wunschtag + so viele Tage. */
    public const CLOSED_DAYS_AFTER = 31;

    public function __construct(private readonly ScheduleCalculator $calculator = new ScheduleCalculator())
    {
    }

    /**
     * @param list<SchedulePosition> $positions
     * @param array{id: string, name: string}|null $zone
     *
     * @return array<string, mixed>
     */
    public function build(
        array $positions,
        ?array $zone,
        \DateTimeImmutable $serverNow,
        ?\DateTimeImmutable $reference = null,
        ?\DateTimeImmutable $desired = null,
        ?string $shippingMethodId = null,
    ): array {
        $reference ??= $serverNow;
        $today = ScheduleCalculator::day($reference);
        $desired = $desired === null ? null : ScheduleCalculator::day($desired);
        $backward = $desired !== null;
        $pastDate = $backward && $desired < $today;

        $rows = [];
        $deadlines = [];
        foreach ($positions as $position) {
            $rows[] = $this->position($position, $zone, $reference, $backward && !$pastDate ? $desired : null, $backward, $shippingMethodId, $deadlines);
        }

        $reason = null;
        if ($pastDate) {
            $reason = self::REASON_PAST_DATE;
        } elseif ($zone === null) {
            $reason = self::REASON_NO_ZONE;
        } elseif ($backward) {
            $reason = $this->firstReason($rows, [ScheduleCalculator::REASON_NO_DELIVERY_DAY, ScheduleCalculator::REASON_HOLIDAY])
                ?? ($this->firstReason($rows, [ScheduleCalculator::REASON_TOO_LATE]) !== null ? ScheduleCalculator::REASON_TOO_LATE : null)
                ?? $this->firstReason($rows, null);
        }

        $open = array_filter($deadlines, static fn (\DateTimeImmutable $d): bool => $d >= $reference);

        return [
            'schema' => self::SCHEMA,
            'direction' => $backward ? 'backward' : 'forward',
            'serverNow' => ScheduleCalculator::iso($serverNow),
            'reference' => ScheduleCalculator::iso($reference),
            'timezone' => ScheduleCalculator::TIMEZONE,
            'deadline' => $open === [] ? null : ScheduleCalculator::iso(min($open)),
            'desiredDate' => $desired?->format('Y-m-d'),
            'zone' => $zone,
            'reachable' => !$pastDate && $rows !== [] && array_reduce($rows, static fn (bool $all, array $row): bool => $all && $row['reachable'], true),
            'reason' => $reason,
            'earliestDeliveryDate' => $this->latestOrNull(array_column($rows, 'earliestDeliveryDate'), $rows),
            'positions' => $rows,
            'order' => ['deliveryDate' => $this->latestOrNull(array_column($rows, 'deliveryDate'), $rows)],
            'closedDays' => $backward ? $this->closedDays($positions, $today, ($pastDate ? $today : $desired)->modify('+' . self::CLOSED_DAYS_AFTER . ' days')) : [],
        ];
    }

    /**
     * Antwort für ungültige Eingaben (gleiche Schlüssel, leere Positionen).
     *
     * @param list<string> $invalidFields
     *
     * @return array<string, mixed>
     */
    public function invalid(array $invalidFields, \DateTimeImmutable $serverNow, bool $backward): array
    {
        return [
            'schema' => self::SCHEMA,
            'direction' => $backward ? 'backward' : 'forward',
            'serverNow' => ScheduleCalculator::iso($serverNow),
            'reference' => ScheduleCalculator::iso($serverNow),
            'timezone' => ScheduleCalculator::TIMEZONE,
            'deadline' => null,
            'desiredDate' => null,
            'zone' => null,
            'reachable' => false,
            'reason' => self::REASON_INVALID_INPUT,
            'invalidFields' => array_values($invalidFields),
            'earliestDeliveryDate' => null,
            'positions' => [],
            'order' => ['deliveryDate' => null],
            'closedDays' => [],
        ];
    }

    /**
     * @param array{id: string, name: string}|null $zone
     * @param list<\DateTimeImmutable> $deadlines gesammelte Fristen (für `deadline`)
     *
     * @return array<string, mixed>
     */
    private function position(SchedulePosition $position, ?array $zone, \DateTimeImmutable $reference, ?\DateTimeImmutable $desired, bool $backward, ?string $shippingMethodId, array &$deadlines): array
    {
        $source = $position->source;
        $row = [
            'key' => $position->key,
            'lineItemId' => $position->lineItemId,
            'productId' => $position->productId,
            'source' => $source === null ? null : ['id' => $source->id, 'name' => $source->name, 'type' => $source->type],
            'shippingMethodId' => $shippingMethodId,
            'carrier' => $source?->carrier,
            'selectedKey' => null,
            'deliveryDate' => null,
            'earliestDeliveryDate' => null,
            'reachable' => false,
            'reason' => $position->reason,
            'profiles' => [],
        ];
        if ($source === null || $position->reason !== null) {
            $row['reason'] ??= self::REASON_UNKNOWN_LINE_ITEM;

            return $row;
        }
        if ($source->profiles === []) {
            $row['reason'] = self::REASON_NO_PROFILE;

            return $row;
        }

        $transit = $source->transitFor($zone['id'] ?? null);
        $selected = $source->profile($position->deliveryKey);
        $row['selectedKey'] = $selected?->key;

        $earliest = null;
        $selectedRow = null;
        foreach ($source->profiles as $profile) {
            $forward = $this->calculator->forward($profile, $source->calendar, $transit, $reference);
            if ($forward['orderDeadline'] !== null) {
                $deadlines[] = new \DateTimeImmutable($forward['orderDeadline']);
            }
            $latest = $forward['delivery']['latest'] ?? null;
            if ($latest !== null && ($earliest === null || $latest < $earliest)) {
                $earliest = $latest;
            }

            $profileRow = $forward;
            if ($backward) {
                if ($desired === null) {
                    // Wunschtag vor heute: nichts rechnen, nur Kennzeichen
                    $profileRow = array_map(static fn (mixed $v): mixed => null, $forward);
                    $profileRow = ['key' => $profile->key, 'label' => $forward['label'], 'productionDays' => $forward['productionDays'], 'cutoff' => $forward['cutoff'], 'dispatchCutoff' => $forward['dispatchCutoff']]
                        + $profileRow;
                    $profileRow['startsToday'] = false;
                    $profileRow['reachable'] = false;
                    $profileRow['reason'] = self::REASON_PAST_DATE;
                } else {
                    $profileRow = $this->calculator->backward($profile, $source->calendar, $transit, $reference, $desired);
                }
                if ($profileRow['reachable'] && $profileRow['orderDeadline'] !== null) {
                    $deadlines[] = new \DateTimeImmutable($profileRow['orderDeadline']);
                }
            }
            $row['profiles'][] = $profileRow;
            if ($selected !== null && $profile->key === $selected->key) {
                $selectedRow = $profileRow;
            }
        }
        $row['earliestDeliveryDate'] = $earliest;

        $considered = $selectedRow !== null ? [$selectedRow] : $row['profiles'];
        $reachable = array_filter($considered, static fn (array $p): bool => $p['reachable']) !== [];
        $row['reachable'] = $reachable;

        if (!$backward) {
            $row['deliveryDate'] = $selectedRow['delivery']['latest'] ?? null;
            $row['reason'] = $transit === null ? ScheduleCalculator::REASON_NO_TRANSIT : null;

            return $row;
        }

        $closed = $desired === null ? null : ScheduleCalculator::closedReason($source->calendar, $desired);
        $row['deliveryDate'] = $selectedRow !== null && $reachable ? $desired?->format('Y-m-d') : null;
        $row['reason'] = match (true) {
            $reachable => null,
            $desired === null => self::REASON_PAST_DATE,
            $closed !== null => $closed,
            $transit === null => ScheduleCalculator::REASON_NO_TRANSIT,
            default => ScheduleCalculator::REASON_TOO_LATE,
        };

        return $row;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string>|null $only nur diese Schlüssel, null = jeder
     */
    private function firstReason(array $rows, ?array $only): ?string
    {
        foreach ($rows as $row) {
            $reason = $row['reason'];
            if ($reason !== null && ($only === null || \in_array($reason, $only, true))) {
                return $reason;
            }
        }

        return null;
    }

    /**
     * Spätestes Datum, null wenn eine Position keines hat oder keine Position da ist.
     *
     * @param list<?string> $dates
     * @param list<array<string, mixed>> $rows
     */
    private function latestOrNull(array $dates, array $rows): ?string
    {
        if ($rows === [] || \in_array(null, $dates, true)) {
            return null;
        }

        return max($dates);
    }

    /**
     * Nicht-Liefertage über die Kalender aller beteiligten Quellen, je Datum einmal (Feiertag vor Wochenende).
     *
     * @param list<SchedulePosition> $positions
     *
     * @return list<array{date: string, reason: string, name: ?string}>
     */
    private function closedDays(array $positions, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $days = [];
        $seen = [];
        foreach ($positions as $position) {
            $source = $position->source;
            if ($source === null || isset($seen[$source->id])) {
                continue;
            }
            $seen[$source->id] = true;
            foreach ($source->calendar->closedDays($from, $to) as $day) {
                if (!isset($days[$day['date']]) || $day['reason'] === 'holiday') {
                    $days[$day['date']] = $day;
                }
            }
        }
        ksort($days);

        return array_values($days);
    }
}
