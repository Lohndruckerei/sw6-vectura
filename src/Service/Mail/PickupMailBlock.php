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

    /** Fassung 3: Die Vorlage zeigt die Beschreibung der Versandart direkt darüber; hat sie eine, entfällt der Hinweis. */
    private const HINT_SHOWN = "{% set lvPickupHintShown = (order.deliveries.first.shippingMethod.translated.description|default('')|striptags|trim) is not empty %}\n";

    /** Fassung 2: Hinweis nur weggelassen, wenn er wörtlich in der Beschreibung stand (griff bei eigener Beschreibung nicht). */
    private const HINT_SHOWN_V2 = "{% set lvPickupHintShown = lvPickup.hint|default(null) and lvPickup.hint in (order.deliveries.first.shippingMethod.translated.description|default('')|striptags) %}\n";

    private const TEXTS = [
        'de' => ['locale' => 'de-DE', 'title' => 'Abholadresse', 'hours' => 'Öffnungszeiten', 'readyFrom' => 'Abholbereit ab', 'missing' => 'Die Abholadresse teilen wir Ihnen mit, sobald Ihre Bestellung fertig ist.'],
        'en' => ['locale' => 'en-GB', 'title' => 'Pickup address', 'hours' => 'Opening hours', 'readyFrom' => 'Ready for pickup from', 'missing' => 'We will send you the pickup address as soon as your order is ready.'],
    ];

    /**
     * Twig schluckt den Zeilenumbruch direkt nach `%}`; deshalb steht er in den Zweigen hinter `}}` bzw. dem Text.
     *
     * Block für eine Sprache (`de-DE`, `en-GB` …; alles außer Deutsch bekommt Englisch), Fassung 3:
     * - „abholbereit ab …“ aus `date`;
     * - der Hinweis nur, wenn die Versandart keine Beschreibung hat (die Vorlage zeigt sie direkt darüber);
     * - Text-Fassung mit Leerzeile davor und danach.
     */
    public static function html(string $locale): string
    {
        return self::htmlWith($locale, self::HINT_SHOWN, true);
    }

    public static function plain(string $locale): string
    {
        return self::plainWith($locale, self::HINT_SHOWN, true);
    }

    /**
     * Fassung 3 (ohne Öffnungszeiten, Gesamttest G-22 brachte Fassung 4): nur zum Erkennen beim Aktualisieren.
     */
    public static function htmlV3(string $locale): string
    {
        return self::htmlWith($locale, self::HINT_SHOWN, false);
    }

    public static function plainV3(string $locale): string
    {
        return self::plainWith($locale, self::HINT_SHOWN, false);
    }

    /**
     * Fassung 2 (frontend/testbericht-f5-f7, Migration1796774400 vor dem Testlauf): nur zum Erkennen beim Aktualisieren.
     */
    public static function htmlV2(string $locale): string
    {
        return self::htmlWith($locale, self::HINT_SHOWN_V2, false);
    }

    public static function plainV2(string $locale): string
    {
        return self::plainWith($locale, self::HINT_SHOWN_V2, false);
    }

    /**
     * Ältere, unverändert eingefügte Fassungen in einem Inhalt durch die aktuelle ersetzen; null = nichts zu tun.
     *
     * @param 'html'|'plain' $part
     */
    public static function upgradeToCurrent(string $content, string $locale, string $part): ?string
    {
        $current = $part === 'html' ? self::html($locale) : self::plain($locale);
        $previous = $part === 'html'
            ? [self::htmlV1($locale), self::htmlV2($locale), self::htmlV3($locale)]
            : [self::plainV1($locale), self::plainV2($locale), self::plainV3($locale)];
        foreach ($previous as $old) {
            $upgraded = self::upgrade($content, $old, $current);
            if ($upgraded !== null) {
                return $upgraded;
            }
        }

        return null;
    }

    private static function htmlWith(string $locale, string $hintShown, bool $withHours): string
    {
        $text = self::texts($locale);

        return self::MARKER_START . "\n"
            . self::CONDITION
            . $hintShown
            . '            <strong>' . $text['title'] . ":</strong><br>\n"
            . "            {% if lvPickup.address|default(null) %}{{ lvPickup.address|nl2br }}<br>\n{% else %}" . $text['missing'] . "<br>\n{% endif %}\n"
            . ($withHours ? "            {% if lvPickup.hours|default(null) %}" . $text['hours'] . ": {{ lvPickup.hours }}<br>\n{% endif %}\n" : '')
            . "            {% if lvPickup.date|default(null) %}" . $text['readyFrom'] . " {{ lvPickup.date|format_date('medium', locale='" . $text['locale'] . "') }}<br>\n{% endif %}\n"
            . "            {% if lvPickup.hint|default(null) and not lvPickupHintShown %}{{ lvPickup.hint }}<br>\n{% endif %}\n"
            . "            <br>\n"
            . "{% endif %}\n"
            . self::MARKER_END . "\n";
    }

    private static function plainWith(string $locale, string $hintShown, bool $withHours): string
    {
        $text = self::texts($locale);

        return self::MARKER_START . "\n"
            . self::CONDITION
            . $hintShown
            . "\n" . $text['title'] . ":\n"
            . "{% if lvPickup.address|default(null) %}{{ lvPickup.address }}\n{% else %}" . $text['missing'] . "\n{% endif %}\n"
            . ($withHours ? "{% if lvPickup.hours|default(null) %}" . $text['hours'] . ": {{ lvPickup.hours }}\n{% endif %}\n" : '')
            . "{% if lvPickup.date|default(null) %}" . $text['readyFrom'] . " {{ lvPickup.date|format_date('medium', locale='" . $text['locale'] . "') }}\n{% endif %}\n"
            . "{% if lvPickup.hint|default(null) and not lvPickupHintShown %}{{ lvPickup.hint }}\n{% endif %}\n"
            . "\n"
            . "{% endif %}\n"
            . self::MARKER_END . "\n";
    }

    /**
     * Fassung 1 (v0.10.0, Migration1796688000): nur zum Erkennen beim Aktualisieren, nie mehr einfügen.
     */
    public static function htmlV1(string $locale): string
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

    public static function plainV1(string $locale): string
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
     * Ersetzt einen unverändert eingefügten Block durch eine neue Fassung; null = alter Block nicht (genau einmal) da.
     */
    public static function upgrade(string $content, string $oldBlock, string $newBlock): ?string
    {
        if ($oldBlock === $newBlock || substr_count($content, $oldBlock) !== 1) {
            return null;
        }

        return str_replace($oldBlock, $newBlock, $content);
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
     * @return array{locale: string, title: string, hours: string, readyFrom: string, missing: string}
     */
    private static function texts(string $locale): array
    {
        return str_starts_with(strtolower($locale), 'de') ? self::TEXTS['de'] : self::TEXTS['en'];
    }
}
