<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Mail;

/**
 * Abholungs-Block in der Mail „Bestellbestätigung“ (`order_confirmation_mail`, Entscheidung A-1 c), reine PHP-Klasse.
 *
 * Der Block liest `order.customFields.ld_vectura_pickup` (Vertrag docs/contract/README.md, Abschnitt Abholung) und
 * steht zwischen den Markern `ld-vectura-pickup:start` und `ld-vectura-pickup:end` (Twig-Kommentare, unsichtbar in der
 * Mail). Eingefügt wird er vor dem Anker `{% set billingAddress … %}`, also nach der gewählten Versandart.
 *
 * Eingefügt wird nur, wenn der Marker fehlt und der Anker genau einmal vorkommt; ob eine Vorlage von Hand angepasst
 * wurde, prüft der Aufrufer (`updated_at IS NULL`, Migration1796688000PickupOrderConfirmationMail).
 */
final class PickupMailBlock
{
    public const MAIL_TYPE = 'order_confirmation_mail';

    public const MARKER_START = '{# ld-vectura-pickup:start (LdVectura, Abholadresse) #}';

    public const MARKER_END = '{# ld-vectura-pickup:end #}';

    public const ANCHOR = '{% set billingAddress = order.addresses.get(order.billingAddressId) %}';

    private const CONDITION = "{% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}\n"
        . "{% set lvPickupMethod = order.deliveries.first.shippingMethod.technicalName|default('ld_vectura_pickup') %}\n"
        . "{% if lvPickup and lvPickup.schema|default(0) == 1 and lvPickupMethod == 'ld_vectura_pickup' %}\n";

    private const TEXTS = [
        'de' => ['title' => 'Abholadresse', 'missing' => 'Die Abholadresse teilen wir Ihnen mit, sobald Ihre Bestellung fertig ist.'],
        'en' => ['title' => 'Pickup address', 'missing' => 'We will send you the pickup address as soon as your order is ready.'],
    ];

    /**
     * Twig schluckt den Zeilenumbruch direkt nach `%}`; deshalb steht er in den Zweigen hinter `}}` bzw. dem Text.
     *
     * Block für eine Sprache (`de-DE`, `en-GB` …; alles außer Deutsch bekommt Englisch).
     */
    public static function html(string $locale): string
    {
        $text = self::texts($locale);

        return self::MARKER_START . "\n"
            . self::CONDITION
            . '            <strong>' . $text['title'] . ":</strong><br>\n"
            . "            {% if lvPickup.address|default(null) %}{{ lvPickup.address|nl2br }}<br>\n{% else %}" . $text['missing'] . "<br>\n{% endif %}\n"
            . "            {% if lvPickup.hint|default(null) %}{{ lvPickup.hint }}<br>\n{% endif %}\n"
            . "            <br>\n"
            . "{% endif %}\n"
            . self::MARKER_END . "\n";
    }

    public static function plain(string $locale): string
    {
        $text = self::texts($locale);

        return self::MARKER_START . "\n"
            . self::CONDITION
            . $text['title'] . ":\n"
            . "{% if lvPickup.address|default(null) %}{{ lvPickup.address }}\n{% else %}" . $text['missing'] . "\n{% endif %}\n"
            . "{% if lvPickup.hint|default(null) %}{{ lvPickup.hint }}\n{% endif %}\n"
            . "{% endif %}\n"
            . self::MARKER_END . "\n";
    }

    /**
     * Inhalt mit Block vor dem Anker; null = nichts zu tun (Marker schon da, Anker fehlt oder ist mehrdeutig).
     */
    public static function insert(string $content, string $block): ?string
    {
        if (str_contains($content, 'ld-vectura-pickup:start') || substr_count($content, self::ANCHOR) !== 1) {
            return null;
        }

        $position = strpos($content, self::ANCHOR);
        \assert($position !== false);
        // Einrückung der Ankerzeile übernehmen, damit der Anker an seiner Stelle stehen bleibt
        $lineStart = strrpos(substr($content, 0, $position), "\n");
        $lineStart = $lineStart === false ? 0 : $lineStart + 1;
        $indent = substr($content, $lineStart, $position - $lineStart);
        if (trim($indent) !== '') {
            $lineStart = $position;
            $indent = '';
        }

        return substr($content, 0, $lineStart) . $block . $indent . substr($content, $lineStart + \strlen($indent));
    }

    /**
     * Inhalt ohne den markierten Block (einschließlich Marker); null = kein vollständiger Block vorhanden.
     */
    public static function remove(string $content): ?string
    {
        $start = strpos($content, self::MARKER_START);
        if ($start === false) {
            return null;
        }
        $end = strpos($content, self::MARKER_END, $start);
        if ($end === false) {
            return null;
        }
        $end += \strlen(self::MARKER_END);
        if (($content[$end] ?? '') === "\n") {
            ++$end;
        }

        return substr($content, 0, $start) . substr($content, $end);
    }

    /**
     * @return array{title: string, missing: string}
     */
    private static function texts(string $locale): array
    {
        return str_starts_with(strtolower($locale), 'de') ? self::TEXTS['de'] : self::TEXTS['en'];
    }
}
