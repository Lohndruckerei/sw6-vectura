<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

/**
 * Darf der Warenkorb abgeholt werden? (KONZEPT 9 Punkt 14, reine PHP-Klasse, getestet)
 *
 * Nur wenn **alle** Warenpositionen abholbar sind (`ldMensura.pickupAllowed === true`, Mensura INTEGRATION 1) **und**
 * aus der internen Produktion kommen. Positionen ohne Mensura-Payload (normale Shopware-Produkte) sind nicht abholbar;
 * ein leerer Warenkorb auch nicht. Gemischte Bestellungen (Abholung je Sendungsgruppe) kommen später.
 *
 * Intern heißt: Der Standard-Lieferant des Materials im LieferLotse ist intern (`ld_supplier.internal`) bzw. hat eine
 * Vectura-Versandquelle vom Typ `internal`; ohne Lieferanten-Zuordnung (bzw. ohne LieferLotse) entscheidet die
 * Standard-Versandquelle von Vectura.
 */
final class PickupRule
{
    public const REASON_EMPTY = 'empty';
    public const REASON_NOT_ALLOWED = 'not_allowed';
    public const REASON_NOT_INTERNAL = 'not_internal';

    public const SOURCE_INTERNAL = 'internal';

    /**
     * @param list<array{pickupAllowed: mixed, internal: bool}> $positions Warenpositionen
     *
     * @return array{allowed: bool, reason: ?string}
     */
    public static function evaluate(array $positions): array
    {
        if ($positions === []) {
            return ['allowed' => false, 'reason' => self::REASON_EMPTY];
        }
        foreach ($positions as $position) {
            if ($position['pickupAllowed'] !== true) {
                return ['allowed' => false, 'reason' => self::REASON_NOT_ALLOWED];
            }
        }
        foreach ($positions as $position) {
            if (!$position['internal']) {
                return ['allowed' => false, 'reason' => self::REASON_NOT_INTERNAL];
            }
        }

        return ['allowed' => true, 'reason' => null];
    }

    /**
     * `ldMensura.pickupAllowed` der Position, nur echtes `true` zählt.
     *
     * @param array<string, mixed> $payload
     */
    public static function pickupAllowed(array $payload): bool
    {
        return \is_array($payload['ldMensura'] ?? null) && ($payload['ldMensura']['pickupAllowed'] ?? null) === true;
    }

    /**
     * Mensura-Material-ID der Position (hex, klein) oder null.
     *
     * @param array<string, mixed> $payload
     */
    public static function materialId(array $payload): ?string
    {
        $id = \is_array($payload['ldMensura'] ?? null) && \is_array($payload['ldMensura']['material'] ?? null)
            ? ($payload['ldMensura']['material']['id'] ?? null) : null;

        return \is_string($id) && preg_match('/^[0-9a-f]{32}$/i', $id) === 1 ? strtolower($id) : null;
    }

    /**
     * @param ?string $supplierId Standard-Lieferant des Materials (LieferLotse), null = keiner
     * @param bool $supplierInternal Lieferant ist laut LieferLotse intern
     * @param array<string, string> $sourceTypeBySupplier Vectura-Versandquellen: Lieferanten-ID => Typ
     * @param ?string $defaultSourceType Typ der Vectura-Standardquelle, null = keine
     */
    public static function isInternal(?string $supplierId, bool $supplierInternal, array $sourceTypeBySupplier, ?string $defaultSourceType): bool
    {
        if ($supplierId === null) {
            return $defaultSourceType === self::SOURCE_INTERNAL;
        }

        return $supplierInternal || ($sourceTypeBySupplier[strtolower($supplierId)] ?? null) === self::SOURCE_INTERNAL;
    }
}
