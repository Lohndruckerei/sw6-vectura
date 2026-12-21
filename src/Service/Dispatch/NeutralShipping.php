<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Dispatch;

/**
 * Angaben zum neutralen Versand einer Bestellung für die Versandkarte (Gesamttest G-26): Kundenabsender, Kunden-Lieferschein,
 * Referenz und Kommission, die das Partnerportal an die Bestellung schreibt (`ld_shipping_sender` mit `source = customer`,
 * `ld_customer_delivery_note`, `ld_partnerportal_reference`, `ld_partnerportal_commission`). Gelesen wird nur über die Namen
 * der Custom Fields, ohne Abhängigkeit vom Partnerportal. Null = normale Bestellung mit Standardabsender, kein Eintrag nötig.
 */
final class NeutralShipping
{
    /**
     * @param array<string, mixed> $custom `order.customFields`
     *
     * @return array{sender: ?array{company: string, name: string, address: string}, deliveryNote: bool, reference: ?string, commission: ?string}|null
     */
    public static function fromCustomFields(array $custom): ?array
    {
        $senderField = \is_array($custom['ld_shipping_sender'] ?? null) ? $custom['ld_shipping_sender'] : [];
        $sender = null;
        if (($senderField['source'] ?? null) === 'customer') {
            $sender = [
                'company' => self::text($senderField['company'] ?? null),
                'name' => self::text($senderField['name'] ?? null),
                'address' => trim(self::text($senderField['street'] ?? null) . ', ' . trim(self::text($senderField['zipcode'] ?? null) . ' ' . self::text($senderField['city'] ?? null)), ' ,'),
            ];
        }
        $note = \is_string($custom['ld_customer_delivery_note'] ?? null) && trim($custom['ld_customer_delivery_note']) !== '';
        $reference = self::text($custom['ld_partnerportal_reference'] ?? null);
        $commissionField = \is_array($custom['ld_partnerportal_commission'] ?? null) ? $custom['ld_partnerportal_commission'] : [];
        $commissionName = self::text($commissionField['name'] ?? null);
        $commissionRef = self::text($commissionField['reference'] ?? null);
        $commission = $commissionName !== '' ? $commissionName . ($commissionRef !== '' ? ' · ' . $commissionRef : '') : ($commissionRef !== '' ? $commissionRef : null);

        if ($sender === null && !$note) {
            return null;
        }

        return ['sender' => $sender, 'deliveryNote' => $note, 'reference' => $reference !== '' ? $reference : null, 'commission' => $commission];
    }

    private static function text(mixed $value): string
    {
        return \is_string($value) ? trim($value) : '';
    }
}
