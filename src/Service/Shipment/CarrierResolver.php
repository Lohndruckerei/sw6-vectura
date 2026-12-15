<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Shipment;

use Lohndruckerei\Vectura\Service\Sandbox\SandboxCarrierAdapter;

/**
 * Carrier und Sendungsnummern einer Sendung (reine PHP-Klasse, getestet; docs/contract/sendungen.md Abschnitt 1):
 * - Nummern bereinigen: Leerzeichen am Rand weg, Duplikate weg (TrackingMerger); ungültige Nummern (Zeichen außer
 *   Buchstaben, Ziffern, Bindestrich, Länge nach Entfernen innerer Leerzeichen nicht 5–40) werden übersprungen →
 *   Warnung `tracking_code_invalid`;
 * - Carrier: bekannter `carrierKey` (aktiver Carrier mit diesem Code) bleibt; sonst Erkennung über das Muster der
 *   Sendungsnummer (`trackingPattern` der aktiven Carrier, erster Treffer); gelingt das nicht, bleibt er leer →
 *   Warnung `carrier_unknown` je Nummer;
 * - Tracking-Links aus `trackingUrl` mit Platzhalter `{code}`.
 */
final class CarrierResolver
{
    public const WARNING_TRACKING_INVALID = 'tracking_code_invalid';
    public const WARNING_CARRIER_UNKNOWN = 'carrier_unknown';

    /**
     * @param list<array{code: string, trackingUrl: ?string, trackingPattern: ?string, active: bool, adapter?: ?string}> $carriers
     */
    public function __construct(private readonly array $carriers)
    {
    }

    /**
     * @param list<mixed> $codes
     *
     * @return array{codes: list<string>, warnings: list<array<string, mixed>>}
     */
    public static function cleanCodes(array $codes): array
    {
        $valid = [];
        $warnings = [];
        foreach (TrackingMerger::merge([], $codes) as $code) {
            if (self::isValidCode($code)) {
                $valid[] = $code;
            } else {
                $warnings[] = ['code' => self::WARNING_TRACKING_INVALID, 'trackingCode' => $code];
            }
        }

        return ['codes' => $valid, 'warnings' => $warnings];
    }

    public static function isValidCode(string $code): bool
    {
        $compact = preg_replace('/\s+/', '', $code) ?? '';

        return preg_match('/^[A-Za-z0-9-]{5,40}$/', $compact) === 1;
    }

    /**
     * @param list<string> $codes bereinigte Nummern
     *
     * @return array{carrierKey: ?string, warnings: list<array<string, mixed>>}
     */
    public function resolve(?string $carrierKey, array $codes): array
    {
        $carrierKey = $carrierKey !== null ? strtolower(trim($carrierKey)) : null;
        if ($carrierKey !== null && $carrierKey !== '' && $this->find($carrierKey) !== null) {
            return ['carrierKey' => $carrierKey, 'warnings' => []];
        }

        foreach ($codes as $code) {
            $detected = $this->detect($code);
            if ($detected !== null) {
                return ['carrierKey' => $detected, 'warnings' => []];
            }
        }

        return [
            'carrierKey' => null,
            'warnings' => array_map(
                static fn (string $code): array => ['code' => self::WARNING_CARRIER_UNKNOWN, 'trackingCode' => $code],
                $codes,
            ),
        ];
    }

    public function detect(string $code): ?string
    {
        $compact = preg_replace('/\s+/', '', $code) ?? $code;
        foreach ($this->carriers as $carrier) {
            $pattern = trim((string) ($carrier['trackingPattern'] ?? ''));
            if (!$carrier['active'] || $pattern === '') {
                continue;
            }
            $regex = '~' . str_replace('~', '\~', $pattern) . '~i';
            if (@preg_match($regex, $compact) === 1) {
                return strtolower($carrier['code']);
            }
        }

        return null;
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string>
     */
    public function trackingUrls(?string $carrierKey, array $codes): array
    {
        $carrier = $carrierKey !== null ? $this->find(strtolower($carrierKey), false) : null;
        // Testversand (sendungen.md 11.4): Nummern TEST-… verweisen auf die Tracking-Seite im Shop
        if (($carrier['adapter'] ?? null) === SandboxCarrierAdapter::KEY) {
            return array_map(
                static fn (string $code): string => SandboxCarrierAdapter::trackingPageUrl(preg_replace('/\s+/', '', $code) ?? $code),
                $codes,
            );
        }
        $template = trim((string) ($carrier['trackingUrl'] ?? ''));
        if ($template === '') {
            return [];
        }

        return array_map(
            static fn (string $code): string => str_replace('{code}', rawurlencode(preg_replace('/\s+/', '', $code) ?? $code), $template),
            $codes,
        );
    }

    /**
     * @return ?array{code: string, trackingUrl: ?string, trackingPattern: ?string, active: bool}
     */
    private function find(string $code, bool $activeOnly = true): ?array
    {
        foreach ($this->carriers as $carrier) {
            if (strtolower($carrier['code']) === $code && (!$activeOnly || $carrier['active'])) {
                return $carrier;
            }
        }

        return null;
    }
}
