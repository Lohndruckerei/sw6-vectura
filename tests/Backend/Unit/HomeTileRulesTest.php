<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Station\HomeTileRules;
use Lohndruckerei\Vectura\Service\Station\StationSubscriber;
use PHPUnit\Framework\TestCase;

final class HomeTileRulesTest extends TestCase
{
    /** @return list<array<string, mixed>> */
    private static function stations(): array
    {
        return [
            ['id' => 's-ship', 'plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/ship'],
            ['id' => 's-pickup', 'plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/pickup'],
            ['id' => 's-done', 'plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/done'],
            // fremd bzw. unbekannt
            ['id' => 's-proba', 'plugin' => 'proba', 'typeKey' => 'proba.check'],
            ['id' => 's-fake', 'plugin' => 'ordo', 'typeKey' => 'list:ld.vectura.dispatch/ship'],
            ['id' => 's-setup', 'plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/setup'],
            ['plugin' => 'vectura', 'typeKey' => 'list:ld.vectura.dispatch/ship'],
            'kaputt',
        ];
    }

    /** @return array<string, mixed> */
    private static function order(string $urgency, bool $complete = true, ?string $readyAt = null): array
    {
        return ['urgency' => $urgency, 'complete' => $complete, 'pickupReadyAt' => $readyAt];
    }

    public function testListensOnlyByName(): void
    {
        $this->assertSame(['ordo.home_tiles.collect' => 'onHomeTiles'], StationSubscriber::getSubscribedEvents());
    }

    public function testOwnStations(): void
    {
        $own = HomeTileRules::ownStations(self::stations());
        $this->assertSame(['s-ship', 's-pickup', 's-done'], array_column($own, 'id'));
        $this->assertSame(['ship', 'pickup', 'done'], array_column($own, 'area'));
        $this->assertSame([], HomeTileRules::ownStations([]));
    }

    public function testTally(): void
    {
        $tally = HomeTileRules::tally(
            [self::order('overdue'), self::order('today', false), self::order('later'), self::order('none')],
            [self::order('today', true, '2026-12-14T08:00:00+00:00'), self::order('tomorrow'), 'kaputt'],
        );
        $this->assertSame(['total' => 4, 'complete' => 3, 'ready' => 0, 'overdue' => 1, 'today' => 1], $tally['ship']);
        $this->assertSame(['total' => 2, 'complete' => 2, 'ready' => 1, 'overdue' => 0, 'today' => 1], $tally['pickup']);
    }

    public function testRoleTiles(): void
    {
        $tally = HomeTileRules::tally(
            [self::order('overdue'), self::order('today', false), self::order('later')],
            [self::order('overdue', true, '2026-12-13T08:00:00+00:00'), self::order('today'), self::order('none')],
        );
        $tiles = HomeTileRules::tiles($tally, 7);
        $this->assertSame(2, \count($tiles));

        [$pickup, $labels] = $tiles;
        $this->assertSame('metrics', $pickup['section']);
        $this->assertSame('vectura.pickup_waiting', $pickup['tile']['key']);
        $this->assertSame('vectura', $pickup['tile']['plugin']);
        $this->assertSame(3, $pickup['tile']['value']);
        $this->assertSame('warn', $pickup['tile']['state']);
        $this->assertSame('ld_vectura.viewer', $pickup['tile']['privilege']);
        $this->assertSame(['name' => 'ld.vectura.dispatch', 'params' => ['area' => 'pickup']], array_slice($pickup['tile']['to'], 0, 2));
        $this->assertSame(
            [['ld-vectura.home.pickupReady', 1], ['ld-vectura.home.pickupNotReady', 2], ['ld-vectura.home.overdue', 1]],
            array_map(static fn (array $r): array => [$r['label'], $r['value']], $pickup['tile']['rows'])
        );

        $this->assertSame('vectura.labels_today', $labels['tile']['key']);
        $this->assertSame(7, $labels['tile']['value']);
        $this->assertSame('ok', $labels['tile']['state']);
        $this->assertSame('done', $labels['tile']['to']['params']['area']);
        $this->assertSame(1, \count($labels['tile']['rows']));
        $this->assertSame(2, $labels['tile']['rows'][0]['value']);
        $this->assertSame(['complete' => '1'], $labels['tile']['rows'][0]['to']['query']);
    }

    public function testEmptyTilesHaveNoRows(): void
    {
        $tiles = HomeTileRules::tiles(HomeTileRules::tally([], []), 0);
        $this->assertSame(0, $tiles[0]['tile']['value']);
        $this->assertSame('ok', $tiles[0]['tile']['state']);
        $this->assertFalse(isset($tiles[0]['tile']['rows']));
        $this->assertFalse(isset($tiles[1]['tile']['rows']));
        // `query` leer als Objekt, damit JSON `{}` statt `[]` liefert
        $this->assertSame('{}', json_encode($tiles[0]['tile']['to']['query']));
    }

    public function testStationTiles(): void
    {
        $own = HomeTileRules::ownStations(self::stations());
        $tally = HomeTileRules::tally(
            [self::order('overdue'), self::order('today')],
            [self::order('today'), self::order('later')],
        );
        $tiles = HomeTileRules::stationTiles($own, $tally);
        $this->assertSame(['s-ship', 's-pickup'], array_column($tiles, 'stationId'));
        $this->assertSame('err', $tiles[0]['tile']['state']);
        $this->assertSame('ld-vectura.home.overdue', $tiles[0]['tile']['label']);
        $this->assertSame(1, $tiles[0]['tile']['value']);
        $this->assertSame('warn', $tiles[1]['tile']['state']);
        $this->assertSame('ld-vectura.home.dueToday', $tiles[1]['tile']['label']);
        $this->assertSame('pickup', $tiles[1]['tile']['to']['params']['area']);

        // nichts fällig → keine Stationskachel
        $this->assertSame([], HomeTileRules::stationTiles($own, HomeTileRules::tally([self::order('later')], [])));
    }
}
