<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Terminrechnung je Produktionsprofil (docs/contract/termine.md 2, TERMINE.md 4). Reine PHP-Klasse ohne Shopware.
 *
 * Vorwärts: ab Bezugszeit frühester Versand und Zustellung. Rückwärts: ab Wunschtag die späteste Frist für Bestellung
 * und Druckdaten. Bestellung und Druckdaten müssen beide da sein (TERMINE.md 8, Frage 1), deshalb sind beide Fristen
 * gleich; getrennt ausgegeben, falls sie später auseinandergehen.
 */
final class ScheduleCalculator
{
    public const TIMEZONE = 'Europe/Berlin';

    public const REASON_TOO_LATE = 'too_late';
    public const REASON_NO_DELIVERY_DAY = 'no_delivery_day';
    public const REASON_HOLIDAY = 'holiday';
    public const REASON_NO_TRANSIT = 'no_transit';

    public static function timezone(): \DateTimeZone
    {
        return new \DateTimeZone(self::TIMEZONE);
    }

    /** Ortsdatum (00:00 Europe/Berlin) eines Zeitpunkts. */
    public static function day(\DateTimeImmutable $moment): \DateTimeImmutable
    {
        return $moment->setTimezone(self::timezone())->setTime(0, 0);
    }

    public static function dateFromString(string $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date . ' 00:00:00', self::timezone());
    }

    /**
     * @param array{min: int, max: int}|null $transit
     *
     * @return array<string, mixed>
     */
    public function forward(ProfileData $profile, WorkCalendar $calendar, ?array $transit, \DateTimeImmutable $reference): array
    {
        $reference = $reference->setTimezone(self::timezone());
        $today = self::day($reference);
        $startsToday = $calendar->isWorkingDay($today) && $reference <= $this->at($today, $profile->cutoff);
        $start = $startsToday ? $today : $calendar->nextWorkingDay($today);
        $ship = $calendar->addWorkingDays($start, $profile->shippingOffset());
        $deadline = $this->at($start, $profile->cutoff);

        return $this->row($profile, $deadline, $startsToday, $start, $ship, $this->delivery($calendar, $ship, $transit), true, $transit === null ? self::REASON_NO_TRANSIT : null);
    }

    /**
     * @param array{min: int, max: int}|null $transit
     *
     * @return array<string, mixed>
     */
    public function backward(ProfileData $profile, WorkCalendar $calendar, ?array $transit, \DateTimeImmutable $reference, \DateTimeImmutable $desired): array
    {
        $reference = $reference->setTimezone(self::timezone());
        $desired = self::day($desired);

        $closed = self::closedReason($calendar, $desired);
        if ($closed !== null || $transit === null) {
            return $this->row($profile, null, false, null, null, null, false, $closed ?? self::REASON_NO_TRANSIT);
        }

        $ship = $calendar->addWorkingDays($desired, -$transit['max']);
        $start = $calendar->addWorkingDays($ship, -$profile->shippingOffset());
        $deadline = $this->at($start, $profile->cutoff);
        $reachable = $reference <= $deadline;

        return $this->row(
            $profile,
            $deadline,
            $reachable && $start == self::day($reference),
            $start,
            $ship,
            $this->delivery($calendar, $ship, $transit),
            $reachable,
            $reachable ? null : self::REASON_TOO_LATE,
        );
    }

    /** `no_delivery_day` bzw. `holiday`, wenn der Tag kein Zustelltag der Quelle ist, sonst null. */
    public static function closedReason(WorkCalendar $calendar, \DateTimeImmutable $day): ?string
    {
        $closed = $calendar->closedReason($day);
        if ($closed === null) {
            return null;
        }

        return $closed['reason'] === 'holiday' ? self::REASON_HOLIDAY : self::REASON_NO_DELIVERY_DAY;
    }

    public static function iso(?\DateTimeImmutable $moment): ?string
    {
        return $moment?->setTimezone(self::timezone())->format(\DATE_ATOM);
    }

    private function at(\DateTimeImmutable $day, string $time): \DateTimeImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $day->setTime($hour, $minute);
    }

    /**
     * @param array{min: int, max: int}|null $transit
     *
     * @return array{earliest: string, latest: string}|null
     */
    private function delivery(WorkCalendar $calendar, \DateTimeImmutable $ship, ?array $transit): ?array
    {
        if ($transit === null) {
            return null;
        }

        return [
            'earliest' => $calendar->addWorkingDays($ship, $transit['min'])->format('Y-m-d'),
            'latest' => $calendar->addWorkingDays($ship, $transit['max'])->format('Y-m-d'),
        ];
    }

    /**
     * @param array{earliest: string, latest: string}|null $delivery
     *
     * @return array<string, mixed>
     */
    private function row(ProfileData $profile, ?\DateTimeImmutable $deadline, bool $startsToday, ?\DateTimeImmutable $start, ?\DateTimeImmutable $ship, ?array $delivery, bool $reachable, ?string $reason): array
    {
        $productionDays = $profile->productionDays == floor($profile->productionDays) ? (int) $profile->productionDays : $profile->productionDays;

        return [
            'key' => $profile->key,
            'label' => $profile->label,
            'productionDays' => $productionDays,
            'cutoff' => $profile->cutoff,
            'dispatchCutoff' => $profile->dispatchCutoff,
            'orderDeadline' => self::iso($deadline),
            'artworkDeadline' => self::iso($deadline),
            'startsToday' => $startsToday,
            'productionStart' => $start?->format('Y-m-d'),
            'shipDate' => $ship?->format('Y-m-d'),
            'delivery' => $delivery,
            'reachable' => $reachable,
            'reason' => $reason,
        ];
    }
}
