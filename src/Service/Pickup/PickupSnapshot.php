<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Pickup;

use Lohndruckerei\Vectura\Migration\Migration1796428800PickupAndShipmentMail;
use Shopware\Core\Checkout\Cart\LineItem\LineItem;

/**
 * Abholung als festgehaltener Wert (Vertrag docs/contract/README.md, Abschnitt Abholung), reine PHP-Klasse.
 *
 * Form (schema 1), gleich in `order.customFields.ld_vectura_pickup` und in der Page-Extension `lvPickup` der Seiten
 * „Bestellung abschließen“ und „Vielen Dank“:
 * `{ schema: 1, address: ?string, hint: ?string, hintKey: "ldVectura.cart.pickupHint", date: null }`.
 * - `address`: Abholadresse der internen Quelle, mehrzeilig (`\n`), null = nicht gepflegt;
 * - `hint`: Hinweis in der Sprache der Bestellung („Abholung nach Fertigstellung, wir melden uns.“), null = kein Text;
 * - `date`: „abholbereit ab“ (Y-m-d) = spätestes `payload.ldDeliveryDate` der Warenpositionen, null ohne Termin
 *   (abgeholt wird erst, wenn alles fertig ist).
 * Nur bei der Versandart „Abholung“ (`ld_vectura_pickup`); bei anderen Versandarten gibt es keinen Wert.
 */
final class PickupSnapshot
{
    public const CUSTOM_FIELD = 'ld_vectura_pickup';

    public const PAGE_EXTENSION = 'lvPickup';

    public const SCHEMA = 1;

    public const HINT_KEY = 'ldVectura.cart.pickupHint';

    public static function isPickupMethod(?string $shippingMethodId): bool
    {
        return $shippingMethodId !== null && $shippingMethodId === Migration1796428800PickupAndShipmentMail::shippingMethodId();
    }

    /**
     * @param array<string, mixed> $pickup Inhalt der Cart-Extension `lvPickup` (`address`)
     *
     * @return array{schema: int, address: ?string, hint: ?string, hintKey: string, date: ?string}|null
     */
    public static function fromCart(?string $shippingMethodId, array $pickup, ?string $hint, ?string $date = null): ?array
    {
        if (!self::isPickupMethod($shippingMethodId)) {
            return null;
        }

        return [
            'schema' => self::SCHEMA,
            'address' => self::text($pickup['address'] ?? null),
            'hint' => $hint === self::HINT_KEY ? null : self::text($hint),
            'hintKey' => self::HINT_KEY,
            'date' => $date,
        ];
    }

    /**
     * Spätester Positionstermin (`payload.ldDeliveryDate`, Y-m-d) der Warenpositionen, null = keine hat einen Termin.
     * Ungültige Werte zählen nicht.
     *
     * @param iterable<LineItem> $lineItems
     */
    public static function latestDeliveryDate(iterable $lineItems): ?string
    {
        $latest = null;
        foreach ($lineItems as $lineItem) {
            if (!$lineItem->isGood()) {
                continue;
            }
            $value = $lineItem->getPayloadValue('ldDeliveryDate');
            if (!\is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1
                || \DateTimeImmutable::createFromFormat('!Y-m-d', $value)?->format('Y-m-d') !== $value) {
                continue;
            }
            if ($latest === null || $value > $latest) {
                $latest = $value;
            }
        }

        return $latest;
    }

    /**
     * Wert aus den Custom-Fields einer Bestellung, null = keine Abholung (oder unbekannte Form).
     *
     * @param array<string, mixed>|null $customFields
     *
     * @return array<string, mixed>|null
     */
    public static function fromCustomFields(?array $customFields): ?array
    {
        $value = $customFields[self::CUSTOM_FIELD] ?? null;

        return \is_array($value) && ($value['schema'] ?? null) === self::SCHEMA ? $value : null;
    }

    /**
     * Schnappschuss in die Custom-Fields der umgewandelten Bestellung, vorhandene Schlüssel bleiben.
     *
     * @param array<string, mixed> $convertedCart
     * @param array<string, mixed>|null $snapshot
     *
     * @return array<string, mixed>
     */
    public static function intoConvertedCart(array $convertedCart, ?array $snapshot): array
    {
        if ($snapshot === null) {
            return $convertedCart;
        }

        $customFields = \is_array($convertedCart['customFields'] ?? null) ? $convertedCart['customFields'] : [];
        $customFields[self::CUSTOM_FIELD] = $snapshot;
        $convertedCart['customFields'] = $customFields;

        return $convertedCart;
    }

    private static function text(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));

        return $value === '' ? null : $value;
    }
}
