<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Schedule;

/**
 * Arbeitskalender einer Versandquelle: Arbeitstage (ISO 1–7), gesetzliche Feiertage der Region und zusätzliche freie
 * Tage. Gilt für Produktion und Laufzeit (TERMINE.md 8, Fragen 3 und 6). Reine PHP-Klasse; Tage als `Y-m-d`.
 */
final class WorkCalendar
{
    public const DEFAULT_WORKING_DAYS = [1, 2, 3, 4, 5];

    /** Sicherheitsgrenze beim Suchen des nächsten Arbeitstags (z. B. Kalender ohne Arbeitstage). */
    private const MAX_SEARCH_DAYS = 400;

    /** @var list<int> */
    public readonly array $workingDays;

    /** @var array<string, string> */
    private readonly array $extraHolidays;

    /** @var array<int, array<string, string>> */
    private array $regionCache = [];

    /**
     * @param list<int> $workingDays
     * @param array<string, string> $extraHolidays `Y-m-d` => Name (Betriebsruhe, örtliche Feiertage)
     */
    /**
     * @param \Closure(\DateTimeImmutable): ?string|null $external zentraler Kalender (Ordo `ordo.work_calendar`): liefert den Namen, wenn der Tag dort
     *                                                              als Produktionstag gesperrt ist (Betriebsferien), sonst null
     */
    public function __construct(array $workingDays = self::DEFAULT_WORKING_DAYS, public readonly ?string $region = null, array $extraHolidays = [], private readonly ?\Closure $external = null)
    {
        $days = array_values(array_unique(array_filter(array_map('intval', $workingDays), static fn (int $d): bool => $d >= 1 && $d <= 7)));
        sort($days);
        $this->workingDays = $days === [] ? self::DEFAULT_WORKING_DAYS : $days;
        $this->extraHolidays = $extraHolidays;
    }

    /**
     * Kalender aus den Entity-Feldern (`workingDays`, `region`, `holidays` = `[{date, name}]`); Ungültiges wird übergangen.
     */
    public static function fromFields(mixed $workingDays, ?string $region, mixed $holidays): self
    {
        $extra = [];
        foreach (\is_array($holidays) ? $holidays : [] as $holiday) {
            $date = \is_array($holiday) ? ($holiday['date'] ?? null) : $holiday;
            if (\is_string($date) && self::isDate($date)) {
                $name = \is_array($holiday) && \is_string($holiday['name'] ?? null) && trim($holiday['name']) !== '' ? trim($holiday['name']) : 'Betriebsruhe';
                $extra[$date] = $name;
            }
        }

        return new self(\is_array($workingDays) ? $workingDays : self::DEFAULT_WORKING_DAYS, $region !== null && trim($region) !== '' ? $region : null, $extra);
    }

    /**
     * Rückfall ohne Kalender an der Quelle: Mensuras `workingDays` (Liste ISO-Tage) und `holidays` (ein Datum je Zeile),
     * Leseregeln wie Mensura INTEGRATION.md §9 (leere Liste → Mo–Fr).
     */
    public static function fromMensuraConfig(mixed $workingDays, mixed $holidays): self
    {
        $extra = [];
        $lines = \is_string($holidays) ? preg_split('/\R/', $holidays) : (\is_array($holidays) ? $holidays : []);
        foreach ($lines ?: [] as $line) {
            $line = \is_string($line) ? trim($line) : '';
            if (self::isDate($line)) {
                $extra[$line] = 'Feiertag';
            }
        }

        return new self(\is_array($workingDays) ? $workingDays : self::DEFAULT_WORKING_DAYS, null, $extra);
    }

    /** Dieselbe Kalenderregel, zusätzlich gesperrt, was der zentrale Kalender sperrt (Betriebsferien, Ordo-Vertrag 1.29). */
    public function withExternal(\Closure $external): self
    {
        return new self($this->workingDays, $this->region, $this->extraHolidays, $external);
    }

    public static function isDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y);
    }

    /**
     * Grund, warum der Tag kein Arbeitstag ist: `['reason' => 'weekend'|'holiday', 'name' => ?string]`, sonst null.
     *
     * @return array{reason: string, name: ?string}|null
     */
    public function closedReason(\DateTimeImmutable $day): ?array
    {
        $date = $day->format('Y-m-d');
        $name = $this->holidays((int) $day->format('Y'))[$date] ?? ($this->external !== null ? ($this->external)($day) : null);
        if ($name !== null) {
            return ['reason' => 'holiday', 'name' => $name];
        }
        if (!\in_array((int) $day->format('N'), $this->workingDays, true)) {
            return ['reason' => 'weekend', 'name' => null];
        }

        return null;
    }

    public function isWorkingDay(\DateTimeImmutable $day): bool
    {
        return $this->closedReason($day) === null;
    }

    /** Nächster Arbeitstag nach `$day` (ausschließlich). */
    public function nextWorkingDay(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return $this->step($day, 1);
    }

    /** Arbeitstag `$count` Arbeitstage nach (positiv) bzw. vor (negativ) `$day`; 0 = `$day` selbst. */
    public function addWorkingDays(\DateTimeImmutable $day, int $count): \DateTimeImmutable
    {
        $direction = $count < 0 ? -1 : 1;
        for ($i = 0; $i < abs($count); ++$i) {
            $day = $this->step($day, $direction);
        }

        return $day;
    }

    /**
     * Nicht-Arbeitstage im Bereich (einschließlich).
     *
     * @return list<array{date: string, reason: string, name: ?string}>
     */
    public function closedDays(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $days = [];
        for ($day = $from; $day <= $to; $day = $day->modify('+1 day')) {
            $closed = $this->closedReason($day);
            if ($closed !== null) {
                $days[] = ['date' => $day->format('Y-m-d')] + $closed;
            }
        }

        return $days;
    }

    /**
     * @return array<string, string>
     */
    private function holidays(int $year): array
    {
        return $this->regionCache[$year] ??= $this->extraHolidays + HolidayCalendar::forRegion($this->region, $year);
    }

    private function step(\DateTimeImmutable $day, int $direction): \DateTimeImmutable
    {
        $modifier = $direction < 0 ? '-1 day' : '+1 day';
        for ($i = 0; $i < self::MAX_SEARCH_DAYS; ++$i) {
            $day = $day->modify($modifier);
            if ($this->isWorkingDay($day)) {
                return $day;
            }
        }

        return $day;
    }
}
