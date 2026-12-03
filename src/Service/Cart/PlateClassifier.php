<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Cart;

/**
 * Ist eine Position Plattenmaterial? Nur Platten zählen für die Format-/Verpackungsstaffel und die Überlänge
 * (KONZEPT 9 Punkt 4, 9.2): Folie geht im Karton oder als Rolle über den normalen Lieferweg.
 *
 * Lose gelesen aus dem Mensura-Payload der Position (`payload.ldMensura`, INTEGRATION.md Abschnitt 1), ohne
 * Abhängigkeit von Mensura. Reihenfolge:
 * 1. Versandklasse `ldMensura.shippingClass` bzw. `ldMensura.material.shippingClass` (mit Mensura abgestimmt,
 *    03.12.2026): `plate` = Platte; `flat`, `roll`, `parcel` = keine Platte; leer oder unbekannt = weiter mit 2. und 3.;
 * 2. Materialschlüssel `ldMensura.material.key` in der Liste „Plattenmaterialien“ der Vectura-Konfiguration;
 * 3. Kalkulation `ldMensura.calculation` in der Liste „Plattenkalkulationen“.
 * Positionen ohne Mensura-Payload (normale Shopware-Produkte) gelten nicht als Platte.
 * Listen: Schlüssel durch Komma, Semikolon oder Zeilenumbruch getrennt, `*` am Ende = Anfang („hartschaum*“).
 *
 * Längste Seite: `ldMensura.longestSide` (mm, von Mensura berechnet) hat Vorrang vor den Maßen der Lieferinformation.
 */
final class PlateClassifier
{
    public const CLASS_PLATE = 'plate';

    /** bekannte Versandklassen aus Mensura; alles andere gilt als „nicht angegeben“ */
    public const CLASSES = [self::CLASS_PLATE, 'flat', 'roll', 'parcel'];

    /**
     * @param list<string> $plateCalculations
     * @param list<string> $plateMaterials
     */
    public function __construct(
        private readonly array $plateCalculations = [],
        private readonly array $plateMaterials = [],
    ) {
    }

    public static function fromConfig(mixed $calculations, mixed $materials): self
    {
        return new self(self::parseList($calculations), self::parseList($materials));
    }

    /**
     * @param array<string, mixed> $payload Payload der Warenkorb- bzw. Bestellposition
     */
    public function isPlate(array $payload): bool
    {
        $mensura = $payload['ldMensura'] ?? null;
        if (!\is_array($mensura)) {
            return false;
        }
        $material = \is_array($mensura['material'] ?? null) ? $mensura['material'] : [];

        foreach ([$material['shippingClass'] ?? null, $mensura['shippingClass'] ?? null] as $class) {
            $class = \is_string($class) ? strtolower(trim($class)) : '';
            if (\in_array($class, self::CLASSES, true)) {
                return $class === self::CLASS_PLATE;
            }
        }

        $materialKey = \is_string($material['key'] ?? null) ? $material['key'] : '';
        if ($materialKey !== '' && self::matchesAny($materialKey, $this->plateMaterials)) {
            return true;
        }

        $calculation = \is_string($mensura['calculation'] ?? null) ? $mensura['calculation'] : '';

        return $calculation !== '' && self::matchesAny($calculation, $this->plateCalculations);
    }

    /**
     * Längste Seite laut Mensura (`ldMensura.longestSide`, mm), null = nicht angegeben.
     *
     * @param array<string, mixed> $payload
     */
    public static function longestSideMm(array $payload): ?int
    {
        $value = \is_array($payload['ldMensura'] ?? null) ? ($payload['ldMensura']['longestSide'] ?? null) : null;
        if (!is_numeric($value) || (float) $value <= 0) {
            return null;
        }

        return (int) ceil((float) $value);
    }

    /**
     * @return list<string>
     */
    public static function parseList(mixed $value): array
    {
        if (\is_array($value)) {
            $value = implode(',', array_filter($value, 'is_string'));
        }
        if (!\is_string($value)) {
            return [];
        }

        $items = preg_split('/[,;\r\n]+/', strtolower($value)) ?: [];

        return array_values(array_unique(array_filter(array_map('trim', $items), static fn (string $item): bool => $item !== '')));
    }

    /**
     * @param list<string> $patterns
     */
    private static function matchesAny(string $key, array $patterns): bool
    {
        $key = strtolower(trim($key));
        foreach ($patterns as $pattern) {
            if (str_ends_with($pattern, '*') ? str_starts_with($key, substr($pattern, 0, -1)) : $key === $pattern) {
                return true;
            }
        }

        return false;
    }
}
