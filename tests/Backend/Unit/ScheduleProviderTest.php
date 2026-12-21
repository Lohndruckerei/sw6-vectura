<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Core\Content\Calendar\CalendarEntity;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierCollection;
use Lohndruckerei\Vectura\Core\Content\Carrier\CarrierEntity;
use Lohndruckerei\Vectura\Core\Content\ProductionProfile\ProductionProfileCollection;
use Lohndruckerei\Vectura\Core\Content\ProductionProfile\ProductionProfileEntity;
use Lohndruckerei\Vectura\Core\Content\Source\SourceCollection;
use Lohndruckerei\Vectura\Core\Content\Source\SourceEntity;
use Lohndruckerei\Vectura\Core\Content\Zone\ZoneCollection;
use Lohndruckerei\Vectura\Core\Content\Zone\ZoneEntity;
use Lohndruckerei\Vectura\Service\Pickup\PickupSupplierLookup;
use Lohndruckerei\Vectura\Service\Schedule\ScheduleCalculator;
use Lohndruckerei\Vectura\Service\Schedule\ScheduleProvider;
use Lohndruckerei\Vectura\Tests\Backend\Fake\MemoryRepository;
use PHPUnit\Framework\TestCase;
use Shopware\Core\Framework\Context;
use Shopware\Core\System\Country\CountryCollection;
use Shopware\Core\System\Country\CountryEntity;
use Shopware\Core\System\SystemConfig\SystemConfigService;

/**
 * ScheduleProvider ohne Datenbank (docs/contract/termine.md 4): Quelle je Position, Mensura-Rückfall, Eingaben.
 */
final class ScheduleProviderTest extends TestCase
{
    private const INTERNAL = '0190c1b2c3d4e5f60718293a4b5c6d01';
    private const COMDATEK = '0190c1b2c3d4e5f60718293a4b5c6d02';
    private const SUPPLIER = '0194e1a00000700080000000c0d00001';
    private const MATERIAL_CD = '0190c1b2c3d4e5f60718293a4b5c6d03';
    private const MATERIAL_IN = '0190c1b2c3d4e5f60718293a4b5c6d04';
    private const ZONE = '32b77679b1853c27df3c29a7fc8d7dcd';
    private const COUNTRY_DE = '0190c1b2c3d4e5f60718293a4b5c6d05';

    public function testBackwardFreePositionsPickSourceByMaterial(): void
    {
        $result = $this->provider()->backward([
            'desiredDate' => '2026-12-11',
            'countryIso' => 'de',
            'zipcode' => '90427',
            'positions' => [
                ['id' => 'p1', 'configuration' => ['materialId' => self::MATERIAL_CD, 'deliveryValue' => '24h-express'], 'quantity' => 10],
                ['id' => 'p2', 'configuration' => ['materialId' => self::MATERIAL_IN, 'deliveryValue' => 'at-1']],
                ['id' => 'p3', 'sourceId' => self::COMDATEK, 'deliveryKey' => 'at-5'],
                ['id' => 'p4', 'productId' => '0190c1b2c3d4e5f60718293a4b5c6d0a', 'quantity' => 2],
                ['id' => 'p5', 'productId' => '0190c1b2c3d4e5f60718293a4b5c6d0b', 'deliveryKey' => '5'],
            ],
        ], Context::createDefaultContext());

        self::assertSame(['id' => self::ZONE, 'name' => 'Deutschland'], $result['zone']);
        [$p1, $p2, $p3, $p4, $p5] = $result['positions'];
        self::assertSame('not_scheduled', $p4['reason'], 'Handelsware ohne Mensura und Profil');
        self::assertSame('not_scheduled', $p5['reason'], 'Wert passt zu keinem deliveryKey (nicht über den Schlüssel)');
        self::assertNull($p4['reachable']);
        self::assertSame('Comdatek', $p1['source']['name'], 'Standard-Lieferant des Materials');
        self::assertSame('1', $p1['selectedKey'], 'Mensura-Wert über deliveryKeys');
        self::assertTrue($p1['reachable']);
        self::assertSame('2026-12-11', $p1['deliveryDate']);
        self::assertSame('Interne Produktion', $p2['source']['name'], 'Lieferant intern → Standardquelle');
        self::assertSame(['code' => 'dpd', 'name' => 'DPD'], $p2['carrier'], 'erster aktiver Carrier nach Name');
        self::assertSame('5', $p3['selectedKey']);
        self::assertFalse($p3['reachable']);
        self::assertSame('too_late', $p3['reason']);
        self::assertSame('too_late', $result['reason'], 'eine Position nicht erreichbar');
        self::assertFalse($result['reachable']);
        self::assertSame('2026-12-07T10:00:00+01:00', $result['serverNow']);
    }

    public function testForwardWithoutPositionsUsesDefaultSourceAndMensuraFallback(): void
    {
        $result = $this->provider(withCalendar: false)->forward(['countryIso' => 'DE', 'at' => '2026-12-23T09:00:00+01:00'], Context::createDefaultContext());

        $position = $result['positions'][0];
        self::assertSame('source', $position['key']);
        self::assertSame('Interne Produktion', $position['source']['name']);
        self::assertSame('2026-12-23T09:00:00+01:00', $result['reference']);
        // Mensura: Arbeitstage Mo–Fr, 24.12. frei, Annahmeschluss 11:00 (Quelle ohne eigenen)
        self::assertSame('11:00', $position['profiles'][1]['cutoff']);
        self::assertSame('2026-12-25', $position['profiles'][1]['shipDate'], 'ohne Kalender: Mensura kennt den 25.12. nicht als Feiertag');
    }

    public function testInvalidInput(): void
    {
        $provider = $this->provider();

        $result = $provider->backward(['desiredDate' => '11.12.2026', 'countryIso' => 'Deutschland', 'positions' => [['lineItemId' => 'abc']]], Context::createDefaultContext());
        self::assertSame('invalid_input', $result['reason']);
        self::assertSame(['desiredDate', 'countryIso', 'positions.lineItemId'], $result['invalidFields']);

        $unknown = $provider->forward(['sourceId' => '0190c1b2c3d4e5f60718293a4b5c6dff'], Context::createDefaultContext());
        self::assertSame(['sourceId'], $unknown['invalidFields']);

        $store = $provider->forward(['at' => 'gestern'], Context::createDefaultContext());
        self::assertSame(['at'], $store['invalidFields']);
    }

    private function provider(bool $withCalendar = true): ScheduleProvider
    {
        $internal = $this->source(self::INTERNAL, 'Interne Produktion', 'internal', null, true, $withCalendar ? '11:30' : null, $withCalendar, [
            ['0.5', '0,5 Arbeitstage', 0.5, '11:00', ['at-05']],
            ['1', '1 Arbeitstag', 1.0, null, ['at-1']],
            ['5', '5 Arbeitstage', 5.0, null, ['at-5']],
        ], ['gls' => 'GLS', 'dpd' => 'DPD']);
        $comdatek = $this->source(self::COMDATEK, 'Comdatek', 'supplier', self::SUPPLIER, false, null, true, [
            ['1', '1 Arbeitstag', 1.0, null, ['24h-express']],
            ['5', '5 Arbeitstage', 5.0, null, ['at-5']],
        ], []);

        $zone = new ZoneEntity();
        $zone->setUniqueIdentifier(self::ZONE);
        $zone->setId(self::ZONE);
        $zone->setName('Deutschland');
        $zone->setPriority(10);
        $zone->setZipPatterns([]);
        $zone->setActive(true);
        $country = new CountryEntity();
        $country->setUniqueIdentifier(self::COUNTRY_DE);
        $country->setId(self::COUNTRY_DE);
        $country->setIso('DE');
        $zone->setCountries(new CountryCollection([$country]));

        $config = new class extends SystemConfigService {
            public function __construct()
            {
            }

            public function get(string $key, ?string $salesChannelId = null): mixed
            {
                return match ($key) {
                    ScheduleProvider::MENSURA_CUTOFF => '11:00',
                    ScheduleProvider::MENSURA_WORKING_DAYS => ['1', '2', '3', '4', '5'],
                    ScheduleProvider::MENSURA_HOLIDAYS => "2026-12-24\n2026-12-31",
                    default => null,
                };
            }
        };

        $suppliers = new PickupSupplierLookup(new class {
            /** @param list<string> $ids */
            public function forMaterials(array $ids): array
            {
                return [
                    ScheduleProviderTest::material('cd') => ['defaultSupplierId' => '0194E1A00000700080000000C0D00001', 'suppliers' => [['id' => '0194e1a00000700080000000c0d00001', 'internal' => false]]],
                    ScheduleProviderTest::material('in') => ['defaultSupplierId' => 'fb8d3cd2c98a7e4dbdbd07537038621a', 'suppliers' => [['id' => 'fb8d3cd2c98a7e4dbdbd07537038621a', 'internal' => true]]],
                ];
            }
        });

        return new ScheduleProvider(
            new MemoryRepository(SourceCollection::class, SourceEntity::class, [$internal, $comdatek]),
            new MemoryRepository(ZoneCollection::class, ZoneEntity::class, [$zone]),
            new MemoryRepository(CountryCollection::class, CountryEntity::class, [$country]),
            $config,
            $suppliers,
            null,
            null,
            static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-12-07 10:00', ScheduleCalculator::timezone()),
        );
    }

    public static function material(string $which): string
    {
        return $which === 'cd' ? self::MATERIAL_CD : self::MATERIAL_IN;
    }

    /**
     * @param list<array{string, string, float, ?string, list<string>}> $profiles
     * @param array<string, string> $carriers
     */
    private function source(string $id, string $name, string $type, ?string $supplierId, bool $isDefault, ?string $cutoff, bool $withCalendar, array $profiles, array $carriers): SourceEntity
    {
        $source = new SourceEntity();
        $source->setUniqueIdentifier($id);
        $source->setId($id);
        $source->setName($name);
        $source->setType($type);
        $source->setSupplierId($supplierId);
        $source->setIsDefault($isDefault);
        $source->setCutoff($cutoff);
        $source->setActive(true);
        $source->setTransitDays([self::ZONE => ['min' => 1, 'max' => 1]]);
        if ($withCalendar) {
            $calendar = new CalendarEntity();
            $calendar->setUniqueIdentifier($id . 'c');
            $calendar->setName($type === 'internal' ? 'Bayern' : 'NRW');
            $calendar->setRegion($type === 'internal' ? 'DE-BY' : 'DE-NW');
            $calendar->setWorkingDays([1, 2, 3, 4, 5]);
            $calendar->setHolidays([]);
            $source->setCalendar($calendar);
        }

        $collection = new ProductionProfileCollection();
        foreach ($profiles as $i => [$key, $label, $days, $profileCutoff, $deliveryKeys]) {
            $profile = new ProductionProfileEntity();
            $profile->setUniqueIdentifier($id . $i);
            $profile->setKey($key);
            $profile->setName($label);
            $profile->setProductionDays($days);
            $profile->setCutoff($profileCutoff);
            $profile->setDeliveryKeys($deliveryKeys);
            $profile->setActive(true);
            $collection->add($profile);
        }
        $source->setProductionProfiles($collection);

        $carrierCollection = new CarrierCollection();
        foreach ($carriers as $code => $carrierName) {
            $carrier = new CarrierEntity();
            $carrier->setUniqueIdentifier($code);
            $carrier->setCode($code);
            $carrier->setName($carrierName);
            $carrier->setActive(true);
            $carrierCollection->add($carrier);
        }
        $source->setCarriers($carrierCollection);

        return $source;
    }
}
