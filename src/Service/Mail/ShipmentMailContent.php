<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Mail;

/**
 * Inhalt der Versandmail „Ihre Sendung ist unterwegs“ (Mail-Template-Typ `ld_vectura_shipment_shipped`). Variablen aus
 * dem Flow-Ereignis `ld_vectura.shipment.shipped`: `order`, `trackingCodes`, `trackingUrls`, `carrierKey`, `shipment`
 * (Vertrags-Inhalt). Ohne Sendungsnummer (Spedition) entfällt die Liste.
 */
final class ShipmentMailContent
{
    /**
     * @return array{subject: string, description: string, content_html: string, content_plain: string}
     */
    public static function german(): array
    {
        return [
            'subject' => 'Ihre Sendung zur Bestellung {{ order.orderNumber }} ist unterwegs',
            'description' => 'Versandmitteilung mit Sendungsnummern und Tracking-Links (Vectura)',
            'content_html' => <<<'TWIG'
<div style="font-family:Arial, Helvetica, sans-serif; font-size:12px;">
    <p>{% if order.orderCustomer.salutation %}{{ order.orderCustomer.salutation.translated.letterName ~ ' ' }}{% endif %}{{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
    <p>Ihre Bestellung {{ order.orderNumber }} ist ganz oder teilweise unterwegs.</p>
    {% if trackingCodes is not empty %}
        <p>Sendungsnummer{% if trackingCodes|length > 1 %}n{% endif %}:</p>
        <ul>
            {% for code in trackingCodes %}
                <li>{% if trackingUrls[loop.index0] is defined %}<a href="{{ trackingUrls[loop.index0] }}">{{ code }}</a>{% else %}{{ code }}{% endif %}</li>
            {% endfor %}
        </ul>
        <p>Den aktuellen Stand sehen Sie über den Link beim Versanddienstleister.</p>
    {% else %}
        <p>Die Sendung geht per Spedition bzw. ohne Sendungsnummer; wir melden uns bei Fragen zur Zustellung.</p>
    {% endif %}
    <p>Mit freundlichen Grüßen<br/>Ihr Versand-Team</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
{% if order.orderCustomer.salutation %}{{ order.orderCustomer.salutation.translated.letterName ~ ' ' }}{% endif %}{{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

Ihre Bestellung {{ order.orderNumber }} ist ganz oder teilweise unterwegs.
{% if trackingCodes is not empty %}
Sendungsnummer{% if trackingCodes|length > 1 %}n{% endif %}:
{% for code in trackingCodes %}- {{ code }}{% if trackingUrls[loop.index0] is defined %}: {{ trackingUrls[loop.index0] }}{% endif %}{{ '' }}
{% endfor %}
{% else %}
Die Sendung geht per Spedition bzw. ohne Sendungsnummer; wir melden uns bei Fragen zur Zustellung.
{% endif %}{{ '' }}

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
            'subject' => 'Your shipment for order {{ order.orderNumber }} is on its way',
            'description' => 'Shipping notification with tracking numbers and links (Vectura)',
            'content_html' => <<<'TWIG'
<div style="font-family:Arial, Helvetica, sans-serif; font-size:12px;">
    <p>Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
    <p>Your order {{ order.orderNumber }} has been shipped in full or in part.</p>
    {% if trackingCodes is not empty %}
        <p>Tracking number{% if trackingCodes|length > 1 %}s{% endif %}:</p>
        <ul>
            {% for code in trackingCodes %}
                <li>{% if trackingUrls[loop.index0] is defined %}<a href="{{ trackingUrls[loop.index0] }}">{{ code }}</a>{% else %}{{ code }}{% endif %}</li>
            {% endfor %}
        </ul>
        <p>You can follow the current status via the carrier's link.</p>
    {% else %}
        <p>The shipment travels by freight forwarder or without a tracking number; we will contact you about delivery if needed.</p>
    {% endif %}
    <p>Kind regards<br/>Your shipping team</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

Your order {{ order.orderNumber }} has been shipped in full or in part.
{% if trackingCodes is not empty %}
Tracking number{% if trackingCodes|length > 1 %}s{% endif %}:
{% for code in trackingCodes %}- {{ code }}{% if trackingUrls[loop.index0] is defined %}: {{ trackingUrls[loop.index0] }}{% endif %}{{ '' }}
{% endfor %}
{% else %}
The shipment travels by freight forwarder or without a tracking number; we will contact you about delivery if needed.
{% endif %}{{ '' }}

Kind regards
Your shipping team
TWIG,
        ];
    }
}
