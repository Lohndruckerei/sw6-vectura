<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Sender;

/**
 * Absender je Bestellung für den neutralen Versand (KONZEPT 7.1). Reine PHP-Klasse.
 *
 * - Hat das Partnerportal einen Kundenabsender in `order.customFields.ld_shipping_sender` geschrieben, bleibt er
 *   (bereinigt, `source: customer`).
 * - Sonst gilt der Standardabsender aus der Plugin-Konfiguration (`source: default`).
 * - Fehlt auch der (Firma und Ansprechpartner leer), gibt es keinen Absender – nie die Lohndruckerei als Rückfall.
 *
 * Felder (Vertrag mit Partnerportal und LieferLotse): company, department, name, street, additionalAddressLine1,
 * zipcode, city, countryIso (Alpha-2), phoneNumber, email, source. Nur einfache Texte.
 */
final class SenderResolver
{
    public const CUSTOM_FIELD = 'ld_shipping_sender';

    public const FIELDS = [
        'company', 'department', 'name', 'street', 'additionalAddressLine1',
        'zipcode', 'city', 'countryIso', 'phoneNumber', 'email',
    ];

    /**
     * @param array<string, mixed>|null $existing Wert aus order.customFields.ld_shipping_sender
     * @param array<string, mixed> $config Plugin-Konfiguration LdVectura.config (Schlüssel senderCompany …)
     *
     * @return array<string, string>|null
     */
    public function resolve(?array $existing, array $config): ?array
    {
        if (\is_array($existing) && self::hasIdentity($existing)) {
            return self::clean($existing) + ['source' => 'customer'];
        }

        $fromConfig = [];
        foreach (self::FIELDS as $field) {
            $fromConfig[$field] = $config['sender' . ucfirst($field)] ?? null;
        }

        if (!self::hasIdentity($fromConfig)) {
            return null;
        }

        return self::clean($fromConfig) + ['source' => 'default'];
    }

    /**
     * Schnappschuss an der Bestellung lesen (Vertrag sender.md): bereinigt wie beim Bestellabschluss, `source` aus dem
     * Schnappschuss (`customer` | `default` …), ohne Angabe `customer` (das Partnerportal schreibt keins). `null` ohne
     * Firma und Ansprechpartner.
     *
     * @param array<string, mixed>|null $snapshot Wert aus order.customFields.ld_shipping_sender
     *
     * @return array<string, string>|null
     */
    public function fromSnapshot(?array $snapshot): ?array
    {
        if (!\is_array($snapshot) || !self::hasIdentity($snapshot)) {
            return null;
        }

        $source = \is_string($snapshot['source'] ?? null) ? strtolower(trim($snapshot['source'])) : '';

        return self::clean($snapshot) + ['source' => preg_match('/^[a-z_]{1,32}$/', $source) === 1 ? $source : 'customer'];
    }

    /**
     * @param array<string, mixed> $sender
     */
    private static function hasIdentity(array $sender): bool
    {
        foreach (['company', 'name'] as $field) {
            if (\is_scalar($sender[$field] ?? null) && trim((string) $sender[$field]) !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $sender
     *
     * @return array<string, string>
     */
    private static function clean(array $sender): array
    {
        $clean = [];
        foreach (self::FIELDS as $field) {
            $value = $sender[$field] ?? null;
            if (!\is_scalar($value)) {
                continue;
            }
            $value = trim((string) $value);
            if ($value === '') {
                continue;
            }
            if ($field === 'countryIso') {
                $value = strtoupper($value);
                if (preg_match('/^[A-Z]{2}$/', $value) !== 1) {
                    continue;
                }
            }
            $clean[$field] = mb_substr($value, 0, 255);
        }

        // Kundenangaben behalten ein bereits gesetztes source nicht – Vectura legt es fest
        return $clean;
    }
}
