<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Schedule\HolidayCalendar;
use Lohndruckerei\Vectura\Service\Schedule\ProfileData;
use Lohndruckerei\Vectura\Service\Schedule\ScheduleCalculator;
use Lohndruckerei\Vectura\Service\Schedule\WorkCalendar;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Beispiele aus docs/contract/termine.md 2 und TERMINE.md 4: Quelle intern, Kalender Bayern, Laufzeit DE {1, 1},
 * Mo = 07.12.2026.
 */
final class ScheduleCalculatorTest extends TestCase
{
    private const TRANSIT = ['min' => 1, 'max' => 1];

    /**
     * @return iterable<string, array{string, string, array<string, mixed>}>
     */
    public static function forwardCases(): iterable
    {
        yield '0,5 AT Mo 10:20' => ['0.5', '2026-12-07 10:20', ['orderDeadline' => '2026-12-07T11:00:00+01:00', 'startsToday' => true, 'productionStart' => '2026-12-07', 'shipDate' => '2026-12-07', 'delivery' => ['earliest' => '2026-12-08', 'latest' => '2026-12-08']]];
        yield '0,5 AT Mo 11:05' => ['0.5', '2026-12-07 11:05', ['orderDeadline' => '2026-12-08T11:00:00+01:00', 'startsToday' => false, 'productionStart' => '2026-12-08', 'shipDate' => '2026-12-08', 'delivery' => ['earliest' => '2026-12-09', 'latest' => '2026-12-09']]];
        yield '1 AT Mo 11:05' => ['1', '2026-12-07 11:05', ['orderDeadline' => '2026-12-07T11:30:00+01:00', 'startsToday' => true, 'productionStart' => '2026-12-07', 'shipDate' => '2026-12-08', 'delivery' => ['earliest' => '2026-12-09', 'latest' => '2026-12-09']]];
        yield '1 AT genau 11:30 zählt noch' => ['1', '2026-12-07 11:30', ['startsToday' => true, 'productionStart' => '2026-12-07']];
        yield '1 AT 11:30:01 nicht mehr' => ['1', '2026-12-07 11:30:01', ['startsToday' => false, 'productionStart' => '2026-12-08']];
        yield '2 AT Mo' => ['2', '2026-12-07 09:00', ['shipDate' => '2026-12-09']];
        yield '5 AT Mo' => ['5', '2026-12-07 09:00', ['shipDate' => '2026-12-14', 'delivery' => ['earliest' => '2026-12-15', 'latest' => '2026-12-15']]];
        yield '1 AT Fr 12:00' => ['1', '2026-12-18 12:00', ['productionStart' => '2026-12-21', 'shipDate' => '2026-12-22', 'delivery' => ['earliest' => '2026-12-23', 'latest' => '2026-12-23']]];
        yield '2 AT über Weihnachten' => ['2', '2026-12-23 09:00', ['shipDate' => '2026-12-28', 'delivery' => ['earliest' => '2026-12-29', 'latest' => '2026-12-29']]];
        yield 'Samstag zählt Montag' => ['1', '2026-12-12 09:00', ['startsToday' => false, 'productionStart' => '2026-12-14', 'orderDeadline' => '2026-12-14T11:30:00+01:00']];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('forwardCases')]
    public function testForward(string $key, string $at, array $expected): void
    {
        $row = (new ScheduleCalculator())->forward($this->profile($key), $this->bavaria(), self::TRANSIT, $this->at($at));

        foreach ($expected as $field => $value) {
            self::assertSame($value, $row[$field], $field);
        }
        self::assertTrue($row['reachable']);
        self::assertNull($row['reason']);
        self::assertSame($row['orderDeadline'], $row['artworkDeadline'], 'Bestellung und Druckdaten gleiche Frist');
    }

    /**
     * @return iterable<string, array{string, string, string, array<string, mixed>}>
     */
    public static function backwardCases(): iterable
    {
        yield '2 AT Wunsch Fr' => ['2', '2026-12-11', '2026-12-07 10:00', ['shipDate' => '2026-12-10', 'productionStart' => '2026-12-08', 'orderDeadline' => '2026-12-08T11:30:00+01:00', 'reachable' => true, 'reason' => null, 'startsToday' => false]];
        yield '0,5 AT zu spät' => ['0.5', '2026-12-08', '2026-12-07 11:05', ['shipDate' => '2026-12-07', 'productionStart' => '2026-12-07', 'orderDeadline' => '2026-12-07T11:00:00+01:00', 'reachable' => false, 'reason' => 'too_late']];
        yield '0,5 AT gerade noch' => ['0.5', '2026-12-08', '2026-12-07 10:20', ['reachable' => true, 'startsToday' => true]];
        yield 'Samstag' => ['1', '2026-12-12', '2026-12-07 10:00', ['reachable' => false, 'reason' => 'no_delivery_day', 'orderDeadline' => null, 'delivery' => null]];
        yield 'Weihnachten' => ['1', '2026-12-25', '2026-12-07 10:00', ['reachable' => false, 'reason' => 'holiday']];
        yield '5 AT über Wochenende' => ['5', '2026-12-15', '2026-12-07 08:00', ['shipDate' => '2026-12-14', 'productionStart' => '2026-12-07', 'reachable' => true]];
    }

    /**
     * @param array<string, mixed> $expected
     */
    #[DataProvider('backwardCases')]
    public function testBackward(string $key, string $desired, string $at, array $expected): void
    {
        $row = (new ScheduleCalculator())->backward($this->profile($key), $this->bavaria(), self::TRANSIT, $this->at($at), ScheduleCalculator::dateFromString($desired));

        foreach ($expected as $field => $value) {
            self::assertSame($value, $row[$field], $field);
        }
    }

    public function testBackwardWithTransitRangeUsesLongestTransit(): void
    {
        $row = (new ScheduleCalculator())->backward($this->profile('1'), $this->bavaria(), ['min' => 1, 'max' => 2], $this->at('2026-12-07 08:00'), ScheduleCalculator::dateFromString('2026-12-11'));

        self::assertSame('2026-12-09', $row['shipDate'], 'Fr − 2 AT Laufzeit');
        self::assertSame(['earliest' => '2026-12-10', 'latest' => '2026-12-11'], $row['delivery']);
    }

    public function testWithoutTransitNoDelivery(): void
    {
        $calculator = new ScheduleCalculator();
        $forward = $calculator->forward($this->profile('1'), $this->bavaria(), null, $this->at('2026-12-07 08:00'));
        $backward = $calculator->backward($this->profile('1'), $this->bavaria(), null, $this->at('2026-12-07 08:00'), ScheduleCalculator::dateFromString('2026-12-11'));

        self::assertNull($forward['delivery']);
        self::assertSame('2026-12-08', $forward['shipDate']);
        self::assertSame('no_transit', $forward['reason']);
        self::assertFalse($backward['reachable']);
        self::assertSame('no_transit', $backward['reason']);
    }

    public function testSummerTimeOffset(): void
    {
        $row = (new ScheduleCalculator())->forward($this->profile('1'), $this->bavaria(), self::TRANSIT, $this->at('2027-06-01 09:00'));

        self::assertSame('2027-06-01T11:30:00+02:00', $row['orderDeadline']);
    }

    public function testHolidaysBavariaAndNrw(): void
    {
        $by = HolidayCalendar::forRegion('DE-BY', 2026);
        $nw = HolidayCalendar::forRegion('de-nw', 2026);

        self::assertSame('2026-04-05', HolidayCalendar::easterSunday(2026)->format('Y-m-d'));
        self::assertSame('2027-03-28', HolidayCalendar::easterSunday(2027)->format('Y-m-d'));
        self::assertSame('Karfreitag', $by['2026-04-03']);
        self::assertSame('Christi Himmelfahrt', $by['2026-05-14']);
        self::assertSame('Fronleichnam', $nw['2026-06-04']);
        self::assertSame('Heilige Drei Könige', $by['2026-01-06']);
        self::assertFalse(isset($nw['2026-01-06']));
        self::assertFalse(isset($by['2026-08-15']), 'Mariä Himmelfahrt nicht landesweit');
        self::assertSame(12, \count($by));
        self::assertSame(11, \count($nw));
        self::assertSame(9, \count(HolidayCalendar::forRegion('DE', 2026)));
        self::assertSame([], HolidayCalendar::forRegion('XX', 2026));
    }

    public function testCalendarFromFieldsAndMensura(): void
    {
        $calendar = WorkCalendar::fromFields([1, 2, 3, 4, 5], 'DE-BY', [['date' => '2026-12-24', 'name' => 'Betriebsruhe'], ['date' => 'kaputt']]);
        self::assertSame(['reason' => 'holiday', 'name' => 'Betriebsruhe'], $calendar->closedReason(ScheduleCalculator::dateFromString('2026-12-24')));

        $mensura = WorkCalendar::fromMensuraConfig(['1', 2, 3, 4, 5, 9], "2026-12-24\n\n2026-12-31");
        self::assertSame([1, 2, 3, 4, 5], $mensura->workingDays);
        self::assertFalse($mensura->isWorkingDay(ScheduleCalculator::dateFromString('2026-12-31')));
        self::assertTrue($mensura->isWorkingDay(ScheduleCalculator::dateFromString('2026-12-30')));
        self::assertTrue($mensura->isWorkingDay(ScheduleCalculator::dateFromString('2026-12-25')), 'Mensura kennt keine Region');

        self::assertSame([1, 2, 3, 4, 5], WorkCalendar::fromMensuraConfig([], '')->workingDays, 'leere Liste → Mo–Fr');
        self::assertSame([1, 2, 3, 4, 5], WorkCalendar::fromMensuraConfig(['1', '2', '3', '4', '5'], null)->workingDays, 'Mensura liefert Strings');
        self::assertSame([1, 3], WorkCalendar::fromMensuraConfig(['1', 'Mo', '3', '8', null], null)->workingDays, 'Unbekanntes ignorieren');
    }

    private function profile(string $key): ProfileData
    {
        return new ProfileData($key, $key . ' AT', (float) $key, $key === '0.5' ? '11:00' : '11:30');
    }

    private function bavaria(): WorkCalendar
    {
        return new WorkCalendar([1, 2, 3, 4, 5], 'DE-BY');
    }

    private function at(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, ScheduleCalculator::timezone());
    }
}
