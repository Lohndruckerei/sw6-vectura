<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use Lohndruckerei\Vectura\Service\Dispatch\OutboxService;
use Lohndruckerei\Vectura\Service\Station\HomeTileRules;
use Lohndruckerei\Vectura\Service\Station\HomeTileService;
use Lohndruckerei\Vectura\Service\Station\StationSubscriber;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Api\Context\AdminApiSource;
use Shopware\Core\Framework\Context;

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

    public function testPickupReadyWidgetDefinition(): void
    {
        $de = HomeTileRules::pickupReadyWidget('de');
        $this->assertSame('vectura.pickup_ready', $de['key']);
        $this->assertSame('vectura', $de['plugin']);
        $this->assertSame('logistics', $de['area']);
        $this->assertTrue($de['standard']);
        $this->assertSame('S', $de['size']);
        $this->assertSame('ld_vectura.viewer', $de['privilege']);
        $this->assertSame('Abholung bereit', $de['label']);
        $this->assertFalse(str_contains($de['label'], 'ld-vectura.'));
        $this->assertSame('ld.vectura.dispatch', $de['to']['name']);
        $this->assertSame('pickup', $de['to']['params']['area']);
        $this->assertSame('Ready for pickup', HomeTileRules::pickupReadyWidget('en')['label']);
        $this->assertSame('en', HomeTileRules::language('en-GB'));
        $this->assertSame('de', HomeTileRules::language('de-DE'));
        $this->assertSame('de', HomeTileRules::language(null));
    }

    public function testPickupReadyTile(): void
    {
        $tally = HomeTileRules::tally([], [self::order('overdue', true, '2026-12-14T08:00:00+00:00'), self::order('later', true, '2026-12-14T09:00:00+00:00'), self::order('later')]);
        $tile = HomeTileRules::pickupReadyTile($tally, 'de');
        $this->assertSame('vectura.pickup_ready', $tile['key']);
        $this->assertSame(2, $tile['value']);
        $this->assertSame('warn', $tile['state']);
        $this->assertSame(['noch nicht gemeldet', 'überfällig'], array_column($tile['rows'], 'label'));
        $this->assertSame('ok', HomeTileRules::pickupReadyTile(HomeTileRules::tally([], []), 'en')['state']);
    }

    /** Ereignis-Attrappe nach dem Muster von Ordos HomeTilesCollectEvent (nur Namen, keine Ordo-Klasse) */
    private static function event(string $mode, bool $withWidgets, array $stations = []): object
    {
        $source = new AdminApiSource(null, null);
        $source->setIsAdmin(true);
        $context = new Context($source);
        $base = new class($mode, $stations, $context) {
            public array $widgets = [];
            public array $tiles = [];

            public function __construct(protected string $mode, protected array $stations, protected Context $context)
            {
            }

            public function getStations(): array
            {
                return $this->stations;
            }

            public function addTile(array $tile, ?string $stationId = null, string $section = 'metrics'): void
            {
                $this->tiles[] = $tile;
            }

            public function getContext(): Context
            {
                return $this->context;
            }
        };
        if (!$withWidgets) {
            return $base;
        }

        return new class($mode, $stations, $context) {
            public array $widgets = [];
            public array $tiles = [];

            public function __construct(private string $mode, private array $stations, private Context $context)
            {
            }

            public function getStations(): array
            {
                return $this->stations;
            }

            public function getContext(): Context
            {
                return $this->context;
            }

            public function addTile(array $tile, ?string $stationId = null, string $section = 'metrics'): void
            {
                $this->tiles[] = $tile;
            }

            public function addWidget(array $definition): void
            {
                $this->widgets[] = $definition;
            }

            public function isCatalog(): bool
            {
                return $this->mode === 'catalog';
            }

            public function getMode(): string
            {
                return $this->mode;
            }

            public function wants(string $plugin, string $key): bool
            {
                return $this->mode !== 'catalog';
            }
        };
    }

    private function service(): HomeTileService
    {
        // ohne Konstruktor: in diesen Fällen darf nichts gezählt werden (homeData würde mit einem Fehler scheitern)
        return new HomeTileService(
            (new \ReflectionClass(DispatchLoader::class))->newInstanceWithoutConstructor(),
            (new \ReflectionClass(OutboxService::class))->newInstanceWithoutConstructor(),
        );
    }

    public function testCatalogReportsWidgetWithoutNumbers(): void
    {
        $event = self::event('catalog', true);
        $this->service()->collect($event);
        $this->assertSame(1, \count($event->widgets));
        $this->assertSame('vectura.pickup_ready', $event->widgets[0]['key']);
        $this->assertSame([], $event->tiles);
    }

    public function testOlderOrdoWithoutAddWidgetKeepsWorking(): void
    {
        $event = self::event('tiles', false);
        $this->service()->collect($event);
        $this->assertSame([], $event->tiles);
    }

    public function testNoPrivilegeReportsNothing(): void
    {
        $event = self::event('catalog', true);
        $ref = new \ReflectionProperty($event, 'context');
        $ref->setValue($event, new Context(new AdminApiSource(null, null)));
        $this->service()->collect($event);
        $this->assertSame([], $event->widgets);
    }
}
