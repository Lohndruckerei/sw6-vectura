<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Schedule\ProfileData;
use Lohndruckerei\Vectura\Service\Schedule\ScheduleBuilder;
use Lohndruckerei\Vectura\Service\Schedule\ScheduleCalculator;
use Lohndruckerei\Vectura\Service\Schedule\SchedulePosition;
use Lohndruckerei\Vectura\Service\Schedule\SourceSchedule;
use Lohndruckerei\Vectura\Service\Schedule\WorkCalendar;
use PHPUnit\Framework\TestCase;

/**
 * Antwort von ScheduleProvider (docs/contract/termine.md 4.2): Positionen getrennt (TERMINE.md 8, Frage 4).
 */
final class ScheduleBuilderTest extends TestCase
{
    private const ZONE = ['id' => '32b77679b1853c27df3c29a7fc8d7dcd', 'name' => 'Deutschland'];

    public function testForwardPositionsKeepTheirOwnDates(): void
    {
        $result = $this->builder()->build([
            new SchedulePosition('a', $this->internal(), 'at-05', 'a'),
            new SchedulePosition('b', $this->internal(), 'at-5'),
        ], self::ZONE, $this->at('2026-12-07 10:20'), null, null, 'sm1');

        self::assertSame('forward', $result['direction']);
        self::assertSame('2026-12-07T10:20:00+01:00', $result['serverNow']);
        self::assertSame('2026-12-07T11:00:00+01:00', $result['deadline'], 'früheste offene Frist (0,5 AT)');
        [$a, $b] = $result['positions'];
        self::assertSame('0.5', $a['selectedKey'], 'über deliveryKeys zugeordnet');
        self::assertNull($this->internal()->profile('5'), 'nie über den Schlüssel, nur deliveryKeys');
        self::assertNull($this->internal()->profile('AT-1'), 'exakt');
        self::assertSame('2026-12-08', $a['deliveryDate']);
        self::assertSame('5', $b['selectedKey']);
        self::assertSame('2026-12-15', $b['deliveryDate'], 'eigener Termin, wartet nicht auf andere');
        self::assertSame('2026-12-15', $result['order']['deliveryDate'], 'Gesamtinfo: spätester');
        self::assertSame('2026-12-08', $a['earliestDeliveryDate']);
        self::assertSame('sm1', $a['shippingMethodId']);
        self::assertSame(['code' => 'gls', 'name' => 'GLS'], $a['carrier']);
        self::assertSame(3, \count($a['profiles']));
        self::assertTrue($result['reachable']);
        self::assertNull($result['reason']);
        self::assertSame([], $result['closedDays']);
    }

    public function testBackwardReachableAndClosedDays(): void
    {
        $result = $this->builder()->build([
            new SchedulePosition('a', $this->internal(), 'at-1'),
            new SchedulePosition('b', $this->internal(), null),
        ], self::ZONE, $this->at('2026-12-07 10:00'), null, ScheduleCalculator::dateFromString('2026-12-11'));

        self::assertSame('backward', $result['direction']);
        self::assertSame('2026-12-11', $result['desiredDate']);
        [$a, $b] = $result['positions'];
        self::assertTrue($a['reachable']);
        self::assertSame('2026-12-11', $a['deliveryDate']);
        self::assertSame('2026-12-09T11:30:00+01:00', $a['profiles'][1]['orderDeadline'], '1 AT: Start Mi, Versand Do');
        self::assertFalse($a['profiles'][2]['reachable'], '5 AT reicht nicht mehr');
        self::assertSame('too_late', $a['profiles'][2]['reason']);
        self::assertTrue($b['reachable'], 'ohne Auswahl: irgendein Profil erreichbar');
        self::assertNull($b['deliveryDate'], 'ohne Auswahl kein Termin');
        self::assertNull($result['order']['deliveryDate']);
        self::assertTrue($result['reachable']);
        self::assertSame('2026-12-08', $result['earliestDeliveryDate']);

        $closed = array_column($result['closedDays'], 'reason', 'date');
        self::assertSame('weekend', $closed['2026-12-12']);
        self::assertSame('holiday', $closed['2026-12-25']);
        self::assertSame('holiday', $closed['2026-12-26'], 'Feiertag vor Wochenende');
        self::assertFalse(isset($closed['2026-12-24']));
        self::assertSame('holiday', $closed['2027-01-06'], 'Hl. Drei Könige (Bayern)');
        self::assertSame('2027-01-10', array_key_last($closed), 'bis Wunschtag + 31 Tage (11.01.)');
    }

    public function testBackwardTooLateAndClosedDesiredDay(): void
    {
        $late = $this->builder()->build([new SchedulePosition('a', $this->internal(), 'at-5')], self::ZONE, $this->at('2026-12-07 10:00'), null, ScheduleCalculator::dateFromString('2026-12-11'));
        self::assertFalse($late['reachable']);
        self::assertSame('too_late', $late['reason']);
        self::assertSame('too_late', $late['positions'][0]['reason']);
        self::assertSame('2026-12-08', $late['earliestDeliveryDate'], 'Angebot: frühester sicherer Tag');

        $saturday = $this->builder()->build([new SchedulePosition('a', $this->internal(), 'at-1')], self::ZONE, $this->at('2026-12-07 10:00'), null, ScheduleCalculator::dateFromString('2026-12-12'));
        self::assertSame('no_delivery_day', $saturday['reason']);
        self::assertSame('no_delivery_day', $saturday['positions'][0]['reason']);
    }

    public function testPastDateNoZoneAndBrokenPositions(): void
    {
        $past = $this->builder()->build([new SchedulePosition('a', $this->internal(), 'at-1')], self::ZONE, $this->at('2026-12-07 10:00'), null, ScheduleCalculator::dateFromString('2026-12-04'));
        self::assertSame('past_date', $past['reason']);
        self::assertFalse($past['reachable']);
        self::assertSame('past_date', $past['positions'][0]['profiles'][0]['reason']);
        self::assertNull($past['positions'][0]['profiles'][0]['orderDeadline']);

        $noZone = $this->builder()->build([new SchedulePosition('a', $this->internal(), 'at-1')], null, $this->at('2026-12-07 10:00'));
        self::assertSame('no_zone', $noZone['reason']);
        self::assertSame('no_transit', $noZone['positions'][0]['reason']);
        self::assertNull($noZone['positions'][0]['deliveryDate']);
        self::assertSame('2026-12-08', $noZone['positions'][0]['profiles'][1]['shipDate'], 'Versandtag ohne Zone');

        $broken = $this->builder()->build([
            new SchedulePosition('x', null, null, 'x', null, ScheduleBuilder::REASON_UNKNOWN_LINE_ITEM),
            new SchedulePosition('y', new SourceSchedule('s2', 'Leer', 'supplier', new WorkCalendar(), [])),
        ], self::ZONE, $this->at('2026-12-07 10:00'));
        self::assertSame('unknown_line_item', $broken['positions'][0]['reason']);
        self::assertSame('no_profile', $broken['positions'][1]['reason']);
        self::assertFalse($broken['reachable']);
        self::assertNull($broken['order']['deliveryDate']);
    }

    public function testNotScheduledPositionsDoNotCount(): void
    {
        $result = $this->builder()->build([
            new SchedulePosition('ware', null, null, 'ware', null, ScheduleBuilder::REASON_NOT_SCHEDULED),
            new SchedulePosition('a', $this->internal(), 'at-1'),
        ], self::ZONE, $this->at('2026-12-07 10:00'), null, ScheduleCalculator::dateFromString('2026-12-11'));

        [$ware, $a] = $result['positions'];
        self::assertSame('not_scheduled', $ware['reason']);
        self::assertNull($ware['reachable']);
        self::assertSame([], $ware['profiles']);
        self::assertTrue($result['reachable'], 'Handelsware zählt nicht');
        self::assertNull($result['reason']);
        self::assertSame('2026-12-11', $result['order']['deliveryDate']);
        self::assertSame('2026-12-08', $result['earliestDeliveryDate']);
        self::assertSame('2026-12-11', $a['deliveryDate']);
    }

    public function testOverallReasonIsFirstUnreachablePosition(): void
    {
        $noTransit = new SourceSchedule('s3', 'Ohne Laufzeit', 'supplier', new WorkCalendar(), [new ProfileData('1', '1 Arbeitstag', 1.0, '11:30', null, ['at-1'])]);
        $result = $this->builder()->build([
            new SchedulePosition('a', $this->internal(), 'at-1'),
            new SchedulePosition('b', $noTransit, 'at-1'),
            new SchedulePosition('c', $this->internal(), 'at-5'),
        ], self::ZONE, $this->at('2026-12-07 10:00'), null, ScheduleCalculator::dateFromString('2026-12-11'));

        self::assertSame('no_transit', $result['positions'][1]['reason']);
        self::assertSame('too_late', $result['positions'][2]['reason']);
        self::assertSame('no_transit', $result['reason'], 'erste nicht erreichbare Position, nicht pauschal too_late');
        self::assertFalse($result['reachable']);
    }

    public function testReferenceDiffersFromServerNow(): void
    {
        $result = $this->builder()->build([new SchedulePosition('a', $this->internal(), 'at-1')], self::ZONE, $this->at('2026-12-07 10:00'), $this->at('2026-12-07 12:00'));

        self::assertSame('2026-12-07T10:00:00+01:00', $result['serverNow']);
        self::assertSame('2026-12-07T12:00:00+01:00', $result['reference']);
        self::assertSame('2026-12-08', $result['positions'][0]['profiles'][1]['productionStart']);
    }

    public function testInvalid(): void
    {
        $result = $this->builder()->invalid(['desiredDate'], $this->at('2026-12-07 10:00'), true);

        self::assertSame('invalid_input', $result['reason']);
        self::assertSame(['desiredDate'], $result['invalidFields']);
        self::assertSame([], $result['positions']);
    }

    private function builder(): ScheduleBuilder
    {
        return new ScheduleBuilder();
    }

    private function internal(): SourceSchedule
    {
        return new SourceSchedule(
            's1',
            'Interne Produktion',
            'internal',
            new WorkCalendar([1, 2, 3, 4, 5], 'DE-BY'),
            [
                new ProfileData('0.5', '0,5 Arbeitstage', 0.5, '11:00', null, ['at-05']),
                new ProfileData('1', '1 Arbeitstag', 1.0, '11:30', null, ['at-1']),
                new ProfileData('5', '5 Arbeitstage', 5.0, '11:30', null, ['at-5']),
            ],
            [self::ZONE['id'] => ['min' => 1, 'max' => 1]],
            ['code' => 'gls', 'name' => 'GLS'],
        );
    }

    private function at(string $local): \DateTimeImmutable
    {
        return new \DateTimeImmutable($local, ScheduleCalculator::timezone());
    }
}
