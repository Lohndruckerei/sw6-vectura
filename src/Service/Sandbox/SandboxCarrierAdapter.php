<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Sandbox;

use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterException;
use Lohndruckerei\Vectura\Service\Carrier\CarrierAdapterInterface;
use Lohndruckerei\Vectura\Service\Label\LabelPdfRenderer;
use Lohndruckerei\Vectura\Service\Tracking\TrackingStatus;
use Shopware\Core\DevOps\Environment\EnvironmentHelper;

/**
 * Adapter „Testversand (Sandbox)“ (KONZEPT-SANDBOX S1, sendungen.md 11.4): keine externe Verbindung. Sendungsnummern
 * `TEST-JJMMTT-XXXXXX`, Rücksendescheine `TEST-R…`, PDF mit Muster-Aufdruck. Die Sendungsverfolgung simuliert den
 * Regelweg über den Abfrage-Weg (fetchTracking, alle `sandboxStepMinutes` ein Stand); Knöpfe in der Administration
 * melden über den Empfangs-Weg (SandboxSimulator → TrackingService), wie später ein Webhook.
 * Wirkt nur mit eingeschaltetem Schalter „Sandbox aktiv“.
 */
class SandboxCarrierAdapter implements CarrierAdapterInterface
{
    public const KEY = 'sandbox';
    public const PREFIX = 'TEST-';
    /** Höchstgewicht je Paket wie bei üblichen Paketdiensten, damit sich `weight_exceeded` testen lässt */
    public const MAX_WEIGHT_KG = 31.5;

    private const LOCATIONS = [
        TrackingStatus::HANDED_OVER => 'Abholung beim Absender (Simulation)',
        TrackingStatus::IN_TRANSIT => 'Paketzentrum (Simulation)',
        TrackingStatus::DELIVERED => 'Zustellbezirk des Empfängers (Simulation)',
    ];

    public function __construct(
        private readonly SandboxConfig $config,
        private readonly LabelPdfRenderer $renderer,
    ) {
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getName(): string
    {
        return 'Testversand (Sandbox)';
    }

    public function assertAvailable(): void
    {
        if (!$this->config->isActive()) {
            throw new CarrierAdapterException(
                CarrierAdapterException::CARRIER_UNAVAILABLE,
                'Testversand: Die Sandbox ist ausgeschaltet (Vectura-Konfiguration „Sandbox aktiv“).',
            );
        }
    }

    public function createLabel(array $request): array
    {
        $this->assertAvailable();
        foreach ($request['packages'] as $index => $package) {
            $weight = is_numeric($package['weightKg'] ?? null) ? (float) $package['weightKg'] : null;
            if ($weight !== null && $weight > self::MAX_WEIGHT_KG) {
                throw new CarrierAdapterException(CarrierAdapterException::WEIGHT_EXCEEDED, \sprintf(
                    'Testversand: Paket %d wiegt %s kg, erlaubt sind höchstens %s kg.',
                    $index + 1,
                    self::number($weight),
                    self::number(self::MAX_WEIGHT_KG),
                ));
            }
        }
        $code = self::newCode('');
        $pdf = $this->renderer->render([
            'title' => 'Paketschein',
            'carrierName' => $request['carrierName'],
            'trackingCode' => $code,
            'sender' => $request['sender'],
            'recipient' => $request['recipient'],
            'reference' => $request['reference'],
            'orderNumber' => $request['orderNumber'],
            'packages' => $request['packages'],
        ]);

        return ['trackingCodes' => [$code], 'pdf' => $pdf, 'fileName' => 'paketschein-' . strtolower($code)];
    }

    public function cancelLabel(array $trackingCodes, ?string $trackingStatus): void
    {
        $this->assertAvailable();
        if ($trackingStatus !== null && $trackingStatus !== TrackingStatus::LABEL_CREATED) {
            throw new CarrierAdapterException(
                CarrierAdapterException::CARRIER_REJECTED,
                'Testversand: Das Paket ist schon übergeben; ein Paketschein lässt sich nur vor der Übergabe stornieren.',
            );
        }
    }

    public function createReturnLabel(array $request): array
    {
        $this->assertAvailable();
        $code = self::newCode('R');
        $pdf = $this->renderer->render([
            'title' => 'Rücksendeschein',
            'carrierName' => $request['carrierName'],
            'trackingCode' => $code,
            'sender' => $request['sender'],
            'recipient' => $request['recipient'],
            'reference' => $request['returnNumber'],
            'orderNumber' => $request['orderNumber'],
            'packages' => [],
        ]);

        return ['trackingCode' => $code, 'pdf' => $pdf, 'fileName' => 'ruecksendeschein-' . strtolower($code)];
    }

    public function fetchTracking(string $trackingCode, ?string $currentStatus): array
    {
        if (!$this->config->isActive() || !str_starts_with($trackingCode, self::PREFIX)) {
            return [];
        }
        $next = TrackingStatus::next($currentStatus);
        if ($next === null || $next === TrackingStatus::LABEL_CREATED) {
            return [];
        }

        return [['status' => $next, 'text' => TrackingStatus::label($next) . ' (Simulation)', 'location' => self::LOCATIONS[$next] ?? null]];
    }

    public function nextPollMinutes(?string $status): ?int
    {
        $step = $this->config->stepMinutes();
        if ($step <= 0 || TrackingStatus::isFinal($status) || TrackingStatus::next($status) === null) {
            return null;
        }

        return $step;
    }

    public function trackingUrl(string $trackingCode): ?string
    {
        return self::trackingPageUrl($trackingCode);
    }

    /** Tracking-Seite im Shop (`/sandbox/sendung/<nr>`), absolut über APP_URL */
    public static function trackingPageUrl(string $trackingCode): string
    {
        $base = rtrim((string) (EnvironmentHelper::getVariable('APP_URL') ?? ''), '/');

        return $base . '/sandbox/sendung/' . rawurlencode($trackingCode);
    }

    public static function isSandboxCode(string $code): bool
    {
        return str_starts_with(strtoupper(trim($code)), self::PREFIX);
    }

    /** `TEST-JJMMTT-XXXXXX` bzw. mit `R` für Rücksendescheine `TEST-RJJMMTT-XXXXXX`; ohne leicht verwechselbare Zeichen */
    public static function newCode(string $kind): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $random = '';
        for ($i = 0; $i < 6; ++$i) {
            $random .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
        }

        return self::PREFIX . $kind . (new \DateTimeImmutable())->format('ymd') . '-' . $random;
    }

    private static function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', ''), '0'), ',');
    }
}
