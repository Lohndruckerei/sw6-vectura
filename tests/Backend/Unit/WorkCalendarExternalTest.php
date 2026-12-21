<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Schedule\WorkCalendar;
use PHPUnit\Framework\TestCase;

/**
 * G-30: Betriebsferien aus dem zentralen Kalender (Ordo `ordo.work_calendar`) sperren zusätzlich zu Wochenende und Feiertagen.
 */
final class WorkCalendarExternalTest extends TestCase
{
    private static function calendar(): WorkCalendar
    {
        $ferien = static fn (\DateTimeImmutable $day): ?string => $day->format('Y-m-d') >= '2026-12-24' && $day->format('Y-m-d') <= '2027-01-01' ? 'Betriebsferien' : null;

        return (new WorkCalendar([1, 2, 3, 4, 5], 'DE-BY'))->withExternal($ferien);
    }

    public function testClosedDaysDuringHolidays(): void
    {
        $calendar = self::calendar();

        $this->assertSame(['reason' => 'holiday', 'name' => 'Betriebsferien'], $calendar->closedReason(new \DateTimeImmutable('2026-12-28')));
        $this->assertTrue($calendar->isWorkingDay(new \DateTimeImmutable('2026-12-23')));
        $this->assertFalse($calendar->isWorkingDay(new \DateTimeImmutable('2026-12-30')));
    }

    public function testNextWorkingDaySkipsHolidays(): void
    {
        // vom 23.12. aus: 24.12.–01.01. frei (Neujahr, Wochenende), nächster Arbeitstag Montag 04.01.
        $this->assertSame('2027-01-04', self::calendar()->nextWorkingDay(new \DateTimeImmutable('2026-12-23'))->format('Y-m-d'));
        // rückwärts vom 04.01.: 23.12.
        $this->assertSame('2026-12-23', self::calendar()->addWorkingDays(new \DateTimeImmutable('2027-01-04'), -1)->format('Y-m-d'));
    }

    public function testWithoutExternalCalendarNothingChanges(): void
    {
        $this->assertNull((new WorkCalendar([1, 2, 3, 4, 5], 'DE-BY'))->closedReason(new \DateTimeImmutable('2026-12-28')));
    }
}
