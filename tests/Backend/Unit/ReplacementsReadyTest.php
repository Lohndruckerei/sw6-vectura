<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Service\Dispatch\DispatchLoader;
use PHPUnit\Framework\TestCase;

/** Ersatzteile aus Neuproduktion (Testtag R-1, Ordo-Vertrag 1.38.2): bereinigte Liste aus `replacementsReady`. */
final class ReplacementsReadyTest extends TestCase
{
    private static function loader(?object $overview): DispatchLoader
    {
        $loader = (new \ReflectionClass(DispatchLoader::class))->newInstanceWithoutConstructor();
        $property = new \ReflectionProperty(DispatchLoader::class, 'ordoOverview');
        $property->setValue($loader, $overview);
        (new \ReflectionProperty(DispatchLoader::class, 'logger'))->setValue($loader, null);

        return $loader;
    }

    public function testWithoutOrdoMethodNothing(): void
    {
        $this->assertSame([], self::loader(null)->readyReplacements());
        $this->assertSame([], self::loader(new \stdClass())->readyReplacements());
    }

    public function testCleansEntries(): void
    {
        $overview = new class() {
            /** @return list<mixed> */
            public function replacementsReady(?array $orderIds = null, mixed $context = null): array
            {
                return [
                    ['complaintId' => 'c1', 'complaintNumber' => 'REKLA_2610019 - 1', 'orderId' => 'o1', 'orderNumber' => '2610019', 'orderLineItemId' => 'l1',
                        'positionNumber' => '2610019 - 1', 'reference' => 'REKLA_2610019 - 1', 'label' => 'Plakat', 'quantity' => 1, 'readyAt' => '2026-12-20T17:48:17+00:00', 'dueDate' => null],
                    ['complaintId' => 'c2', 'orderId' => 'o2', 'quantity' => 2], // ohne Position: fällt weg
                    ['complaintId' => 'c3', 'orderId' => 'o3', 'orderLineItemId' => 'l3', 'quantity' => 0], // keine Menge: fällt weg
                    'kaputt',
                ];
            }
        };
        $result = self::loader($overview)->readyReplacements();

        $this->assertSame(1, \count($result));
        $this->assertSame('REKLA_2610019 - 1', $result[0]['complaintNumber']);
        $this->assertSame(1, $result[0]['quantity']);
        $this->assertNull($result[0]['dueDate']);
    }

    public function testErrorsGiveEmptyList(): void
    {
        $overview = new class() {
            public function replacementsReady(?array $orderIds = null, mixed $context = null): array
            {
                throw new \RuntimeException('Ordo nicht erreichbar');
            }
        };
        $this->assertSame([], self::loader($overview)->readyReplacements());
    }
}
