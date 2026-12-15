<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Carrier;

/**
 * Anbindung eines Versanddienstleisters (sendungen.md 11.1). Der erste Adapter ist „Testversand (Sandbox)“; ein echter
 * Dienstleister (DHL, GLS …) kommt später nur als weiterer Adapter dazu. Abläufe, Ereignisse und Oberfläche bleiben gleich:
 * LabelService, ReturnLabelService und TrackingService rufen nur diese Schnittstelle.
 *
 * Ein Adapter wird als Dienst mit dem Tag `ld_vectura.carrier_adapter` registriert; welcher Versanddienstleister ihn
 * nutzt, steht in `ld_vectura_carrier.adapter` (= getKey()).
 * Fehler meldet ein Adapter als CarrierAdapterException mit einem Code aus sendungen.md 11.2.
 */
interface CarrierAdapterInterface
{
    /** Schlüssel in `ld_vectura_carrier.adapter`, z. B. `sandbox` */
    public function getKey(): string;

    /** Anzeigename, z. B. „Testversand (Sandbox)“ */
    public function getName(): string;

    /**
     * Bereit? Sonst der Grund als CarrierAdapterException (z. B. Zugangsdaten fehlen, Sandbox ausgeschaltet).
     *
     * @throws CarrierAdapterException
     */
    public function assertAvailable(): void;

    /**
     * Paketschein beim Dienstleister bestellen.
     *
     * @param array{reference: string, orderNumber: ?string, carrierKey: string, carrierName: string,
     *     sender: array<string, ?string>, recipient: array<string, ?string>, packages: list<array<string, mixed>>,
     *     lineItems: list<array<string, mixed>>} $request
     *
     * @return array{trackingCodes: list<string>, pdf: string, fileName: string}
     *
     * @throws CarrierAdapterException
     */
    public function createLabel(array $request): array;

    /**
     * Paketschein stornieren (nur vor der Übergabe möglich).
     *
     * @param list<string> $trackingCodes
     *
     * @throws CarrierAdapterException
     */
    public function cancelLabel(array $trackingCodes, ?string $trackingStatus): void;

    /**
     * Rücksendeschein bestellen (Dienst `vectura.return_label`, sendungen.md 10.1/11.5).
     *
     * @param array{returnNumber: ?string, orderNumber: ?string, carrierKey: string, carrierName: string,
     *     sender: array<string, ?string>, recipient: array<string, ?string>, positions: list<array<string, mixed>>} $request
     *     sender = Kunde (Absender der Retoure), recipient = Rücksendeanschrift
     *
     * @return array{trackingCode: string, pdf: string, fileName: string}
     *
     * @throws CarrierAdapterException
     */
    public function createReturnLabel(array $request): array;

    /**
     * Status abfragen (Abfrage-Weg): neue Stände seit `$currentStatus`, jeder `{status, occurredAt?, text?, location?}`
     * mit `status` aus TrackingStatus::ALL. Ein Adapter, dessen Dienstleister Stände selbst schickt (Webhook), gibt []
     * zurück und meldet über TrackingService::apply (Empfangs-Weg).
     *
     * @return list<array{status: string, occurredAt?: ?string, text?: ?string, location?: ?string}>
     */
    public function fetchTracking(string $trackingCode, ?string $currentStatus): array;

    /**
     * Minuten bis zur nächsten Abfrage nach dem Stand `$status`; null = nicht mehr abfragen.
     */
    public function nextPollMinutes(?string $status): ?int;

    /** Link zur Sendungsverfolgung; null = Vorlage des Versanddienstleisters (`trackingUrl`) verwenden */
    public function trackingUrl(string $trackingCode): ?string;
}
