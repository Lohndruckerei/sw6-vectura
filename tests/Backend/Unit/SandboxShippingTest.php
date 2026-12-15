<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Tests\Backend\Unit;

use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterException;
use Lohndruckerei\Vectura\Service\Label\LabelPdfRenderer;
use Lohndruckerei\Vectura\Service\Sandbox\SandboxCarrierAdapter;
use Lohndruckerei\Vectura\Service\Sandbox\SandboxConfig;
use Lohndruckerei\Vectura\Service\Shipment\CarrierResolver;
use Lohndruckerei\Vectura\Service\Shipment\DeliveryStateUpdater;
use Lohndruckerei\Vectura\Service\Tracking\TrackingStatus;
use PHPUnit\Framework\TestCase;

/**
 * Versand-Sandbox S1 (sendungen.md 11): Statusmodell, Testversand-Adapter, Tracking-Links, Lieferstatus bei Rücksendung.
 */
final class SandboxShippingTest extends TestCase
{
    private static function config(bool $active, int $minutes = 5): SandboxConfig
    {
        return new class($active, $minutes) extends SandboxConfig {
            public function __construct(private readonly bool $on, private readonly int $minutes)
            {
            }

            public function isActive(): bool
            {
                return $this->on;
            }

            public function stepMinutes(): int
            {
                return $this->minutes;
            }
        };
    }

    private static function adapter(bool $active = true, int $minutes = 5): SandboxCarrierAdapter
    {
        return new SandboxCarrierAdapter(self::config($active, $minutes), new LabelPdfRenderer());
    }

    public function testRegularPathAndFinalStates(): void
    {
        self::assertSame(TrackingStatus::LABEL_CREATED, TrackingStatus::next(null));
        self::assertSame(TrackingStatus::HANDED_OVER, TrackingStatus::next(TrackingStatus::LABEL_CREATED));
        self::assertSame(TrackingStatus::IN_TRANSIT, TrackingStatus::next(TrackingStatus::HANDED_OVER));
        self::assertSame(TrackingStatus::DELIVERED, TrackingStatus::next(TrackingStatus::IN_TRANSIT));
        self::assertSame(TrackingStatus::IN_TRANSIT, TrackingStatus::next(TrackingStatus::DELIVERY_FAILED));
        self::assertNull(TrackingStatus::next(TrackingStatus::DELIVERED));
        self::assertNull(TrackingStatus::next(TrackingStatus::RETURNED));
    }

    public function testAllowedTransitions(): void
    {
        self::assertTrue(TrackingStatus::allowed(null, TrackingStatus::LABEL_CREATED));
        self::assertTrue(TrackingStatus::allowed(TrackingStatus::LABEL_CREATED, TrackingStatus::HANDED_OVER));
        // ein echter Dienstleister darf Stände überspringen
        self::assertTrue(TrackingStatus::allowed(TrackingStatus::LABEL_CREATED, TrackingStatus::DELIVERED));
        self::assertTrue(TrackingStatus::allowed(TrackingStatus::IN_TRANSIT, TrackingStatus::DELIVERY_FAILED));
        self::assertTrue(TrackingStatus::allowed(TrackingStatus::DELIVERY_FAILED, TrackingStatus::IN_TRANSIT));
        self::assertTrue(TrackingStatus::allowed(TrackingStatus::DELIVERY_FAILED, TrackingStatus::RETURNED));
        // vor der Übergabe weder fehlgeschlagen noch Retoure; Endstände bleiben; nicht rückwärts
        self::assertFalse(TrackingStatus::allowed(TrackingStatus::LABEL_CREATED, TrackingStatus::RETURNED));
        self::assertFalse(TrackingStatus::allowed(TrackingStatus::LABEL_CREATED, TrackingStatus::DELIVERY_FAILED));
        self::assertFalse(TrackingStatus::allowed(TrackingStatus::DELIVERED, TrackingStatus::RETURNED));
        self::assertFalse(TrackingStatus::allowed(TrackingStatus::IN_TRANSIT, TrackingStatus::HANDED_OVER));
        self::assertFalse(TrackingStatus::allowed(TrackingStatus::IN_TRANSIT, TrackingStatus::IN_TRANSIT));
        self::assertFalse(TrackingStatus::allowed(TrackingStatus::IN_TRANSIT, 'lost'));
    }

    public function testEventKeys(): void
    {
        self::assertNull(TrackingStatus::eventKey(TrackingStatus::LABEL_CREATED));
        self::assertSame(ShipmentStatusEvent::IN_TRANSIT, TrackingStatus::eventKey(TrackingStatus::HANDED_OVER));
        self::assertSame(ShipmentStatusEvent::IN_TRANSIT, TrackingStatus::eventKey(TrackingStatus::IN_TRANSIT));
        self::assertSame(ShipmentStatusEvent::DELIVERED, TrackingStatus::eventKey(TrackingStatus::DELIVERED));
        self::assertSame(ShipmentStatusEvent::EXCEPTION, TrackingStatus::eventKey(TrackingStatus::DELIVERY_FAILED));
        self::assertSame(ShipmentStatusEvent::EXCEPTION, TrackingStatus::eventKey(TrackingStatus::RETURNED));
        // Flow Builder kennt alle Schlüssel
        foreach (ShipmentStatusEvent::TRACKING_KEYS as $key) {
            self::assertTrue(\in_array($key, ShipmentStatusEvent::KEYS, true));
        }
    }

    public function testSandboxCodesAreValidTrackingCodes(): void
    {
        $code = SandboxCarrierAdapter::newCode('');
        self::assertSame(1, preg_match('/^TEST-\d{6}-[A-Z2-9]{6}$/', $code));
        self::assertTrue(CarrierResolver::isValidCode($code));
        $return = SandboxCarrierAdapter::newCode('R');
        self::assertSame(1, preg_match('/^TEST-R\d{6}-[A-Z2-9]{6}$/', $return));
        self::assertTrue(SandboxCarrierAdapter::isSandboxCode(' test-123 '));
        self::assertFalse(SandboxCarrierAdapter::isSandboxCode('00340434123456789012'));
    }

    public function testCreateLabelReturnsCodeAndPdf(): void
    {
        $label = self::adapter()->createLabel(self::labelRequest([['weightKg' => 2.5]]));

        self::assertSame(1, \count($label['trackingCodes']));
        self::assertTrue(str_starts_with($label['trackingCodes'][0], 'TEST-'));
        self::assertTrue(str_starts_with($label['pdf'], '%PDF'));
        self::assertSame('paketschein-' . strtolower($label['trackingCodes'][0]), $label['fileName']);
    }

    public function testLabelHtmlCarriesSampleImprint(): void
    {
        $html = LabelPdfRenderer::html(['title' => 'Paketschein', 'trackingCode' => 'TEST-261215-ABCDEF'] + self::labelRequest([['weightKg' => 1.25]]));

        self::assertTrue(str_contains($html, 'MUSTER'));
        self::assertTrue(str_contains($html, 'TEST-261215-ABCDEF'));
        self::assertTrue(str_contains($html, 'Versand Logistik'));
        self::assertTrue(str_contains($html, '1 Paket, 1,25 kg'));
        self::assertFalse(str_contains($html, '<script'));
    }

    public function testSwitchedOffSandboxRefuses(): void
    {
        $code = null;
        try {
            self::adapter(false)->createLabel(self::labelRequest([]));
        } catch (CarrierAdapterException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame(CarrierAdapterException::CARRIER_UNAVAILABLE, $code);
        self::assertSame([], self::adapter(false)->fetchTracking('TEST-261215-ABCDEF', TrackingStatus::LABEL_CREATED));
    }

    public function testWeightExceeded(): void
    {
        $code = null;
        try {
            self::adapter()->createLabel(self::labelRequest([['weightKg' => 2], ['weightKg' => 40]]));
        } catch (CarrierAdapterException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame(CarrierAdapterException::WEIGHT_EXCEEDED, $code);
    }

    public function testCancelOnlyBeforeHandover(): void
    {
        self::adapter()->cancelLabel(['TEST-1'], TrackingStatus::LABEL_CREATED);
        $code = null;
        try {
            self::adapter()->cancelLabel(['TEST-1'], TrackingStatus::IN_TRANSIT);
        } catch (CarrierAdapterException $e) {
            $code = $e->getErrorCode();
        }
        self::assertSame(CarrierAdapterException::CARRIER_REJECTED, $code);
    }

    public function testSimulationStepsAndPolling(): void
    {
        $adapter = self::adapter(true, 3);
        self::assertSame(TrackingStatus::HANDED_OVER, $adapter->fetchTracking('TEST-261215-ABCDEF', TrackingStatus::LABEL_CREATED)[0]['status']);
        self::assertSame(TrackingStatus::DELIVERED, $adapter->fetchTracking('TEST-261215-ABCDEF', TrackingStatus::IN_TRANSIT)[0]['status']);
        self::assertSame([], $adapter->fetchTracking('TEST-261215-ABCDEF', TrackingStatus::DELIVERED));
        // fremde Nummern fragt die Sandbox nicht ab
        self::assertSame([], $adapter->fetchTracking('00340434123456789012', TrackingStatus::LABEL_CREATED));
        self::assertSame(3, $adapter->nextPollMinutes(TrackingStatus::LABEL_CREATED));
        self::assertNull($adapter->nextPollMinutes(TrackingStatus::DELIVERED));
        self::assertNull($adapter->nextPollMinutes(TrackingStatus::RETURNED));
        // 0 Minuten = nur per Knopf
        self::assertNull(self::adapter(true, 0)->nextPollMinutes(TrackingStatus::LABEL_CREATED));
    }

    public function testSandboxCarrierLinksToShopTrackingPage(): void
    {
        $_SERVER['APP_URL'] = 'http://ld-dev.lan/';
        $resolver = new CarrierResolver([
            ['code' => 'sandbox', 'trackingUrl' => null, 'trackingPattern' => '^TEST-', 'active' => true, 'adapter' => 'sandbox'],
            ['code' => 'gls', 'trackingUrl' => 'https://gls.example/{code}', 'trackingPattern' => null, 'active' => true],
        ]);

        self::assertSame(['http://ld-dev.lan/sandbox/sendung/TEST-261215-ABCDEF'], $resolver->trackingUrls('sandbox', ['TEST-261215-ABCDEF']));
        self::assertSame(['https://gls.example/123456'], $resolver->trackingUrls('gls', ['123456']));
        self::assertSame('sandbox', $resolver->detect('TEST-261215-ABCDEF'));
    }

    public function testReturnActionForDeliveryState(): void
    {
        self::assertSame('retour', DeliveryStateUpdater::returnAction('shipped', true));
        self::assertSame('retour_partially', DeliveryStateUpdater::returnAction('shipped', false));
        self::assertSame('retour_partially', DeliveryStateUpdater::returnAction('shipped_partially', true));
        self::assertNull(DeliveryStateUpdater::returnAction('open', true));
        self::assertNull(DeliveryStateUpdater::returnAction('returned', true));
    }

    /**
     * @param list<array<string, mixed>> $packages
     *
     * @return array<string, mixed>
     */
    private static function labelRequest(array $packages): array
    {
        return [
            'reference' => 'vectura:test',
            'orderNumber' => '10042',
            'carrierKey' => 'sandbox',
            'carrierName' => 'Testversand (Sandbox)',
            'sender' => ['company' => 'Versand Logistik', 'street' => 'Steinacher Straße 101', 'zipcode' => '90427', 'city' => 'Nürnberg', 'countryIso' => 'DE'],
            'recipient' => ['company' => 'Muster GmbH', 'name' => 'Erika Muster', 'street' => 'Hauptstraße 1', 'zipcode' => '10115', 'city' => 'Berlin', 'countryIso' => 'DE'],
            'packages' => $packages,
            'lineItems' => [],
        ];
    }
}
