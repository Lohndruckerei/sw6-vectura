<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Controller\DamageReportController;
use Lohndruckerei\Vectura\Controller\DispatchController;
use Lohndruckerei\Vectura\Controller\ShipmentController;
use Lohndruckerei\Vectura\Controller\ShippingMethodController;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Vertrag sendungen.md 8: Schreibende Routen verlangen `ld_vectura.ship` (Versandart umstellen: `ld_vectura.change_shipping_method`; Schaden gemeldet: `ld_vectura.damage` und `order:update`), lesende bleiben unverändert.
 */
final class ShipRightTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string, string, list<string>}>
     */
    public static function routes(): iterable
    {
        // Welle 2 V1 und 8.3 (Benutzer 20.12.): Melden, Sendung von Hand und Storno verlangen nur `ld_vectura.ship` (Logistik hat kein `order:update`)
        yield 'Melden aus der Liste' => [DispatchController::class, 'api.action.ld_vectura.dispatch.ship', ['ld_vectura.ship']];
        yield 'Abholbereit melden' => [DispatchController::class, 'api.action.ld_vectura.dispatch.pickup_ready', ['ld_vectura.ship']];
        yield 'Sendung von Hand' => [ShipmentController::class, 'api.action.ld_vectura.shipment.create', ['ld_vectura.ship']];
        yield 'Storno' => [ShipmentController::class, 'api.action.ld_vectura.shipment.cancel', ['ld_vectura.ship']];
        yield 'Versandart umstellen' => [ShippingMethodController::class, 'api.action.ld_vectura.order.shipping_method', ['ld_vectura.change_shipping_method']];
        yield 'Schaden gemeldet' => [DamageReportController::class, 'api.action.ld_vectura.damage_report.reported', ['ld_vectura.damage', 'order:update']];
        yield 'Kunden-Lieferschein' => [\Lohndruckerei\Vectura\Controller\DeliveryNoteController::class, 'api.action.ld_vectura.order.delivery_note', ['ld_vectura_shipment:read', 'order:read']];
        yield 'Sendungen lesen' => [ShipmentController::class, 'api.action.ld_vectura.shipment.list', ['order:read']];
        yield 'Schadensfälle lesen' => [DamageReportController::class, 'api.action.ld_vectura.damage_report.list', ['order:read']];
    }

    public function testAcl(): void
    {
        foreach (self::routes() as $label => [$class, $name, $expected]) {
            $this->assertSame($expected, self::aclOf($class, $name), $label);
        }
    }

    /**
     * @param class-string $class
     *
     * @return mixed
     */
    private static function aclOf(string $class, string $name): mixed
    {
        $found = null;
        foreach ((new \ReflectionClass($class))->getMethods() as $method) {
            foreach ($method->getAttributes(Route::class) as $attribute) {
                $route = $attribute->newInstance();
                if ($route->getName() === $name) {
                    $found = $route->getDefaults()['_acl'] ?? null;
                }
            }
        }
        return $found;
    }
}
