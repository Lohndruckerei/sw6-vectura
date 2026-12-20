<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Mail;

/**
 * Inhalt der Mail „Ihre Bestellung ist abholbereit“ (Mail-Template-Typ `ld_vectura_pickup_ready`, KONZEPT §9 Punkt 14).
 * Variablen aus dem Flow-Ereignis `ld_vectura.pickup.ready`: `order` (Abholadresse und Hinweis aus
 * `order.customFields.ld_vectura_pickup`) und `positions` (Positionen der Sendungsgruppe, sonst alle Warenpositionen).
 * Ohne gepflegte Abholadresse steht ein Satz, dass wir sie mitteilen.
 *
 * Fassung 2 (06.12.2026, Fund aus dem Opus-Test, Bestellung 10350): Den Abholhinweis aus dem Checkout (`hint`, z. B.
 * „Abholung nach Fertigstellung, wir melden uns.“) zeigt die Mail nicht mehr, er widerspricht „ist abholbereit“;
 * stattdessen „Bitte nennen Sie bei der Abholung Ihre Bestellnummer …“.
 * Fassung 3 (06.12.2026, vec-24-1 b): jede Position mit `positionNumber` „Best.-Nr. - Pos.“ vorweg (sendungen.md 5.5).
 *
 * Bei jeder Textänderung die Prüfsumme der bisherigen Fassung in `PREVIOUS_VERSIONS` aufnehmen und eine Migration
 * anlegen, die nur unveränderte Vorlagen aktualisiert (wie Migration1797120000PickupReadyMailOrderNumber).
 */
final class PickupReadyMailContent
{
    /**
     * SHA-1 über `subject + "\0" + content_html + "\0" + content_plain` der ausgelieferten Fassungen je Sprache.
     */
    public const PREVIOUS_VERSIONS = [
        // Fassung 1 (v0.12.0, kern/sendung-intern), mit Abholhinweis aus dem Checkout; Fassung 2 (v0.13, Bestellnummer)
        'de-DE' => ['b9fba84c17e49f304725ca97e966f0a052b16a88', 'ee09ea3c55f60730a96687cbe693905a0e56208a', 'b93e056c051dda903da33a52ba8d5ff100578c41', '5fb589a9f01113c2072b2bf8f0d5d721e8ac7742', 'cf9ae9ea250daeba5581091c11e0f382033d00e3'],
        'en-GB' => ['cbadcdf5ae78329c7fd14b4c0bfefffff0bb528f', '49a1f484870172b627a5fcc64e9ea0b44283d16a', '3165d349e9a150eb4d55e1af872a229d88c18c2e', '9916b28e91a5f5e4cbed18988ca8dc58089314f2'],
    ];

    /**
     * @param array{subject: string, content_html: string, content_plain: string} $content
     */
    public static function fingerprint(array $content): string
    {
        return sha1($content['subject'] . "\0" . $content['content_html'] . "\0" . $content['content_plain']);
    }

    /**
     * Neue Fassung, wenn die vorhandene unverändert ausgeliefert ist (Sprache über die Prüfsumme), sonst null.
     *
     * @param array{subject: string, content_html: string, content_plain: string} $current
     *
     * @return array{subject: string, description: string, content_html: string, content_plain: string}|null
     */
    public static function replacementFor(array $current): ?array
    {
        $fingerprint = self::fingerprint($current);
        if (\in_array($fingerprint, self::PREVIOUS_VERSIONS['de-DE'], true)) {
            return self::german();
        }
        if (\in_array($fingerprint, self::PREVIOUS_VERSIONS['en-GB'], true)) {
            return self::english();
        }

        return null;
    }

    /**
     * @return array{subject: string, description: string, content_html: string, content_plain: string}
     */
    public static function german(): array
    {
        return [
            'subject' => 'Ihre Bestellung {{ order.orderNumber }} ist abholbereit',
            'description' => 'Abholbereit-Mitteilung mit Abholadresse und Positionen (Vectura)',
            'content_html' => <<<'TWIG'
{% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}
<div style="font-family:Arial, Helvetica, sans-serif; font-size:12px;">
    <p>{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %},</p>
    <p>Ihre Bestellung {{ order.orderNumber }} ist abholbereit.</p>
    {% if positions is defined and positions is not empty %}
        <p>Zur Abholung bereit:</p>
        <ul>
            {% for position in positions %}
                <li>{% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{{ position.quantity }} × {{ position.label }}</li>
            {% endfor %}
        </ul>
    {% endif %}
    <p><strong>Abholadresse:</strong><br/>
    {% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address|nl2br }}{% else %}Die Abholadresse teilen wir Ihnen gesondert mit.{% endif %}</p>
    {% if pickup.hours|default(null) %}<p><strong>Öffnungszeiten:</strong> {{ pickup.hours }}</p>{% endif %}
    <p>Bitte nennen Sie bei der Abholung Ihre Bestellnummer {{ order.orderNumber }}.</p>
    <p>Mit freundlichen Grüßen<br/>Lohndruckerei.eu</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
{% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}
{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %},

Ihre Bestellung {{ order.orderNumber }} ist abholbereit.
{% if positions is defined and positions is not empty %}
Zur Abholung bereit:
{% for position in positions %}- {% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{{ position.quantity }} × {{ position.label }}{{ '' }}
{% endfor %}
{% endif %}

Abholadresse:
{% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address }}{% else %}Die Abholadresse teilen wir Ihnen gesondert mit.{% endif %}{{ '' }}
{% if pickup.hours|default(null) %}Öffnungszeiten: {{ pickup.hours }}{{ '' }}
{% endif %}
Bitte nennen Sie bei der Abholung Ihre Bestellnummer {{ order.orderNumber }}.

Mit freundlichen Grüßen
Lohndruckerei.eu
TWIG,
        ];
    }

    /**
     * @return array{subject: string, description: string, content_html: string, content_plain: string}
     */
    public static function english(): array
    {
        return [
            'subject' => 'Your order {{ order.orderNumber }} is ready for pickup',
            'description' => 'Ready-for-pickup notification with pickup address and items (Vectura)',
            'content_html' => <<<'TWIG'
{% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}
<div style="font-family:Arial, Helvetica, sans-serif; font-size:12px;">
    <p>Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
    <p>Your order {{ order.orderNumber }} is ready for pickup.</p>
    {% if positions is defined and positions is not empty %}
        <p>Ready for pickup:</p>
        <ul>
            {% for position in positions %}
                <li>{% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{{ position.quantity }} × {{ position.label }}</li>
            {% endfor %}
        </ul>
    {% endif %}
    <p><strong>Pickup address:</strong><br/>
    {% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address|nl2br }}{% else %}We will send you the pickup address separately.{% endif %}</p>
    {% if pickup.hours|default(null) %}<p><strong>Opening hours:</strong> {{ pickup.hours }}</p>{% endif %}
    <p>Please quote your order number {{ order.orderNumber }} when collecting.</p>
    <p>Kind regards<br/>Lohndruckerei.eu</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
{% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}
Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

Your order {{ order.orderNumber }} is ready for pickup.
{% if positions is defined and positions is not empty %}
Ready for pickup:
{% for position in positions %}- {% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{{ position.quantity }} × {{ position.label }}{{ '' }}
{% endfor %}
{% endif %}

Pickup address:
{% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address }}{% else %}We will send you the pickup address separately.{% endif %}{{ '' }}
{% if pickup.hours|default(null) %}Opening hours: {{ pickup.hours }}{{ '' }}
{% endif %}
Please quote your order number {{ order.orderNumber }} when collecting.

Kind regards
Lohndruckerei.eu
TWIG,
        ];
    }
}
