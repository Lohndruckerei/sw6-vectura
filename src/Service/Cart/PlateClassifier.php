<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Cart;

/**
 * Ist eine Position Plattenmaterial? Nur Platten zählen für die Format-/Verpackungsstaffel und die Überlänge
 * (KONZEPT 9 Punkt 4, 9.2): Folie geht im Karton oder als Rolle über den normalen Lieferweg.
 *
 * Lose gelesen aus dem Mensura-Payload der Position (`payload.ldMensura`, INTEGRATION.md Abschnitt 1), ohne
 * Abhängigkeit von Mensura. Reihenfolge:
 * 1. Kennzeichen `ldMensura.shippingClass` bzw. `ldMensura.material.shippingClass` (Vorschlag an Mensura):
 *    `plate` = Platte, jeder andere Wert (`film`, `roll`, `banner` …) = keine Platte;
 * 2. Materialschlüssel `ldMensura.material.key` in der Liste „Plattenmaterialien“ der Vectura-Konfiguration;
 * 3. Kalkulation `ldMensura.calculation` in der Liste „Plattenkalkulationen“.
 * Positionen ohne Mensura-Payload (normale Shopware-Produkte) gelten nicht als Platte.
 * Listen: Schlüssel durch Komma, Semikolon oder Zeilenumbruch getrennt, `*` am Ende = Anfang („hartschaum*“).
 */
final class PlateClassifier
{
    public const CLASS_PLATE = 'plate';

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
            if (\is_string($class) && trim($class) !== '') {
                return strtolower(trim($class)) === self::CLASS_PLATE;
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
