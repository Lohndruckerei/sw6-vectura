<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Tracking;

use Lohndruckerei\Vectura\Event\ShipmentStatusEvent;

/**
 * Stände der Sendungsverfolgung (sendungen.md 11.3, reine PHP-Klasse, getestet). Gleich für jeden Versanddienstleister;
 * ein Adapter bildet die Stände seines Dienstleisters darauf ab.
 *
 * Regelweg: label_created → handed_over → in_transit → delivered. Ab handed_over jederzeit `delivery_failed`
 * (Zustellung fehlgeschlagen; danach neuer Versuch über in_transit) oder `returned` (Rücksendung an den Absender).
 * `delivered` und `returned` sind Endstände.
 */
final class TrackingStatus
{
    public const LABEL_CREATED = 'label_created';
    public const HANDED_OVER = 'handed_over';
    public const IN_TRANSIT = 'in_transit';
    public const DELIVERED = 'delivered';
    public const DELIVERY_FAILED = 'delivery_failed';
    public const RETURNED = 'returned';

    public const ALL = [
        self::LABEL_CREATED, self::HANDED_OVER, self::IN_TRANSIT, self::DELIVERED, self::DELIVERY_FAILED, self::RETURNED,
    ];

    public const FINAL = [self::DELIVERED, self::RETURNED];

    /** Texte für Tracking-Seite und Protokoll (Deutsch; die Administration übersetzt selbst) */
    public const LABELS = [
        self::LABEL_CREATED => 'Paketschein erstellt',
        self::HANDED_OVER => 'An den Versanddienstleister übergeben',
        self::IN_TRANSIT => 'Unterwegs',
        self::DELIVERED => 'Zugestellt',
        self::DELIVERY_FAILED => 'Zustellung fehlgeschlagen',
        self::RETURNED => 'Rücksendung an den Absender',
    ];

    public static function isValid(?string $status): bool
    {
        return \is_string($status) && \in_array($status, self::ALL, true);
    }

    public static function isFinal(?string $status): bool
    {
        return \in_array($status, self::FINAL, true);
    }

    /**
     * Nächster Stand auf dem Regelweg; null = Endstand (bzw. unbekannt).
     */
    public static function next(?string $current): ?string
    {
        return match ($current) {
            null, '' => self::LABEL_CREATED,
            self::LABEL_CREATED => self::HANDED_OVER,
            self::HANDED_OVER, self::DELIVERY_FAILED => self::IN_TRANSIT,
            self::IN_TRANSIT => self::DELIVERED,
            default => null,
        };
    }

    /**
     * Darf die Sendung von `$current` nach `$target`? Gleicher Stand ist kein Übergang (false).
     */
    public static function allowed(?string $current, string $target): bool
    {
        if (!self::isValid($target) || $current === $target || self::isFinal($current)) {
            return false;
        }
        if ($target === self::DELIVERY_FAILED || $target === self::RETURNED) {
            return \in_array($current, [self::HANDED_OVER, self::IN_TRANSIT, self::DELIVERY_FAILED], true);
        }
        if ($target === self::LABEL_CREATED) {
            return $current === null || $current === '';
        }
        // Regelweg vorwärts, Stände dürfen übersprungen werden (ein echter Dienstleister meldet nicht jeden)
        $order = [self::LABEL_CREATED => 0, self::HANDED_OVER => 1, self::DELIVERY_FAILED => 2, self::IN_TRANSIT => 2, self::DELIVERED => 3];
        $from = ($current === null || $current === '') ? -1 : ($order[$current] ?? -1);

        return ($order[$target] ?? -1) > $from || ($current === self::DELIVERY_FAILED && $target === self::IN_TRANSIT);
    }

    /**
     * Ereignis-Schlüssel (sendungen.md 11.3) zu einem Stand; null = kein Ereignis (Paketschein erstellt: dafür gibt es
     * `ld_vectura.shipment.shipped` und `ld_vectura.label.created`).
     */
    public static function eventKey(string $status): ?string
    {
        return match ($status) {
            self::HANDED_OVER, self::IN_TRANSIT => ShipmentStatusEvent::IN_TRANSIT,
            self::DELIVERED => ShipmentStatusEvent::DELIVERED,
            self::DELIVERY_FAILED, self::RETURNED => ShipmentStatusEvent::EXCEPTION,
            default => null,
        };
    }

    public static function label(?string $status): string
    {
        return self::LABELS[$status] ?? '–';
    }
}
