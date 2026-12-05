<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Mail;

/**
 * Inhalt der Mail „Ihre Bestellung ist abholbereit“ (Mail-Template-Typ `ld_vectura_pickup_ready`, KONZEPT §9 Punkt 14).
 * Variablen aus dem Flow-Ereignis `ld_vectura.pickup.ready`: `order` (Abholadresse und Hinweis aus
 * `order.customFields.ld_vectura_pickup`) und `positions` (Positionen der Sendungsgruppe, sonst alle Warenpositionen).
 * Ohne gepflegte Abholadresse steht ein Satz, dass wir sie mitteilen.
 *
 * Bei einer späteren Textänderung wie bei `ShipmentMailContent` die Prüfsumme der bisherigen Fassung festhalten und nur
 * unveränderte Vorlagen aktualisieren.
 */
final class PickupReadyMailContent
{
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
    <p>{% if order.orderCustomer.salutation %}{{ order.orderCustomer.salutation.translated.letterName ~ ' ' }}{% endif %}{{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
    <p>Ihre Bestellung {{ order.orderNumber }} ist abholbereit.</p>
    {% if positions is defined and positions is not empty %}
        <p>Zur Abholung bereit:</p>
        <ul>
            {% for position in positions %}
                <li>{{ position.quantity }} × {{ position.label }}</li>
            {% endfor %}
        </ul>
    {% endif %}
    <p><strong>Abholadresse:</strong><br/>
    {% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address|nl2br }}{% else %}Die Abholadresse teilen wir Ihnen gesondert mit.{% endif %}</p>
    {% if lvPickup and lvPickup.hint|default(null) %}<p>{{ lvPickup.hint }}</p>{% endif %}
    <p>Mit freundlichen Grüßen<br/>Ihr Versand-Team</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
{% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}
{% if order.orderCustomer.salutation %}{{ order.orderCustomer.salutation.translated.letterName ~ ' ' }}{% endif %}{{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

Ihre Bestellung {{ order.orderNumber }} ist abholbereit.
{% if positions is defined and positions is not empty %}
Zur Abholung bereit:
{% for position in positions %}- {{ position.quantity }} × {{ position.label }}{{ '' }}
{% endfor %}
{% endif %}

Abholadresse:
{% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address }}{% else %}Die Abholadresse teilen wir Ihnen gesondert mit.{% endif %}{{ '' }}
{% if lvPickup and lvPickup.hint|default(null) %}

{{ lvPickup.hint }}{{ '' }}
{% endif %}

Mit freundlichen Grüßen
Ihr Versand-Team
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
                <li>{{ position.quantity }} × {{ position.label }}</li>
            {% endfor %}
        </ul>
    {% endif %}
    <p><strong>Pickup address:</strong><br/>
    {% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address|nl2br }}{% else %}We will send you the pickup address separately.{% endif %}</p>
    {% if lvPickup and lvPickup.hint|default(null) %}<p>{{ lvPickup.hint }}</p>{% endif %}
    <p>Kind regards<br/>Your shipping team</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
{% set lvPickup = order.customFields.ld_vectura_pickup|default(null) %}
Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

Your order {{ order.orderNumber }} is ready for pickup.
{% if positions is defined and positions is not empty %}
Ready for pickup:
{% for position in positions %}- {{ position.quantity }} × {{ position.label }}{{ '' }}
{% endfor %}
{% endif %}

Pickup address:
{% if lvPickup and lvPickup.address|default(null) %}{{ lvPickup.address }}{% else %}We will send you the pickup address separately.{% endif %}{{ '' }}
{% if lvPickup and lvPickup.hint|default(null) %}

{{ lvPickup.hint }}{{ '' }}
{% endif %}

Kind regards
Your shipping team
TWIG,
        ];
    }
}
