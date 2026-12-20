<?php

declare(strict_types=1);

namespace Lohndruckerei\Vectura\Service\Mail;

/**
 * Inhalt der Versandmail „Ihre Sendung ist unterwegs“ (Mail-Template-Typ `ld_vectura_shipment_shipped`). Variablen aus
 * dem Flow-Ereignis `ld_vectura.shipment.shipped`: `order`, `trackingCodes`, `trackingUrls`, `carrierKey`, `shipment`
 * (Vertrags-Inhalt) und `positions` (Positionen dieser Sendung mit Name und Menge, Vertrag sendungen.md 5.2; „weiteres
 * Paket ohne Stückzahl“ ohne Menge: „weiteres Paket zu: …“ / „additional parcel for: …“), jede Position mit `positionNumber` „Best.-Nr. - Pos.“ vorweg (sendungen.md 5.5). Ohne
 * Sendungsnummer (Spedition) entfällt die Liste der Nummern; der Satz zum Link beim Versanddienstleister steht nur, wenn
 * es mindestens einen Tracking-Link gibt (Carrier unbekannt → kein Link, kein Satz).
 *
 * Ersatzsendung zu einer Reklamation (`shipment.complaintId`, sendungen.md 7.5): Betreff und erste Zeile
 * „Ersatzlieferung zu Reklamation …“ / „Replacement delivery for complaint …“.
 *
 * Abschluss-Fassung (`orderCompleted`, Testtag B15): „… ist vollständig versandt“ bei der letzten Sendung, sonst „teilweise unterwegs“.
 *
 * Bei jeder Textänderung die Prüfsumme der bisherigen Fassung in `PREVIOUS_VERSIONS` aufnehmen und eine Migration
 * anlegen, die nur unveränderte Vorlagen aktualisiert (wie Migration1796601600ShipmentMailPositions).
 */
final class ShipmentMailContent
{
    /**
     * SHA-1 über `subject + "\0" + content_html + "\0" + content_plain` der ausgelieferten Fassungen je Sprache.
     */
    public const PREVIOUS_VERSIONS = [
        // v0.6.0 (kern/abholung), ohne Positionen; v0.7 (kern/versandmail-sendung), Link-Satz auch ohne Link
        // v0.13 (kern/sendung-intern, Link-Satz nur mit Link); v0.14 (kern/abholung-wechsel, weiteres Paket ohne Stückzahl);
        // v0.15 (kern/positionsnummer, „Best.-Nr. - Pos.“); kern/reklamation 8668dcb (Testshop, Zeilenumbruch fehlte);
        // Testshop-Fassung mit Begrüßung ohne Herr/Frau bei Firmen (59049c…, de), v0.22 vor kern/abschluss-mail (b76191…, a696b0…)
        'de-DE' => ['658368e82f293a7bd7e3d98b9ca74aed2f20f252', '036610ec6884bbd2c356eef72dc7a1ecd304fda4', 'e90043d60fddb86aefd424922aebe6dc1cdec578', 'ea1746d86da1a6be1ec3b3bb8efa7e4221d48d7c', 'ecef061d8193f2cfd5e5f6507bb633f60a6d99d3', 'b451c12b20d697ccc08f5b0a47eea3a6e69d1d86', '59049c029a4f02a79be567472746f6cc4154a1f8', 'b761919131938a27069b430904636f6ce4bda6f4', '8f5ed01b08ef9a0ba215ae777fa286538da4ba28'],
        'en-GB' => ['a99ea99321784e36709c18fb654b0a6fea9a842e', 'b2dae86e949203945f46686600ac50af2c98e842', '77fca10abc1bfb9d527f1b59711e484740c833b2', 'd2d9c1139816c32012c049a7a777d05d448746ea', '0f29f830c07d6645b9ec941ed6b45f6ffa404a88', 'edc82850eedc059bf43653db4c971ac97a973e86', 'a696b00e9cd4705367f69f42232cac63703acca0', '33c46933e922d360dfe4488c71fec85593e2477a'],
    ];

    /**
     * @param array{subject: string, content_html: string, content_plain: string} $content
     */
    public static function fingerprint(array $content): string
    {
        return sha1($content['subject'] . "\0" . $content['content_html'] . "\0" . $content['content_plain']);
    }

    /**
     * @return array{subject: string, description: string, content_html: string, content_plain: string}
     */
    public static function german(): array
    {
        return [
            'subject' => '{% if complaintId %}Ersatzlieferung zu{{ complaintNumber ? \' Reklamation \' ~ complaintNumber ~ \',\' : \'r\' }} Bestellung {{order.orderNumber}}{% else %}Bestellung Nr. {{order.orderNumber}}: {{ orderCompleted ? \'komplett versandt\' : \'unterwegs\' }}{% endif %}',
            'description' => 'Versandmitteilung mit Sendungsnummern und Tracking-Links (Vectura)',
            'content_html' => <<<'TWIG'
<div style="font-family:Arial, Helvetica, sans-serif; font-size:12px;">
    <p>{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %},</p>
    <p>{% if shipment.complaintId|default(null) %}Ersatzlieferung zu {% if shipment.complaintNumber|default(null) %}Reklamation {{ shipment.complaintNumber }}{% else %}Ihrer Reklamation{% endif %} (Bestellung {{ order.orderNumber }}): Der Ersatz ist unterwegs.{% elseif orderCompleted|default(false) %}Mit dieser Sendung ist Ihre Bestellung Nr. {{ order.orderNumber }} vollständig unterwegs.{% else %}Ihre Bestellung Nr. {{ order.orderNumber }} ist teilweise unterwegs; weitere Sendungen folgen.{% endif %}</p>
    {% if positions is defined and positions is not empty %}
        <p>In dieser Sendung:</p>
        <ul>
            {% for position in positions %}
                <li>{% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{% if position.quantityUnknown|default(false) %}weiteres Paket zu: {{ position.label }}{% else %}{{ position.quantity }} × {{ position.label }}{% endif %}</li>
            {% endfor %}
        </ul>
    {% endif %}
    {% if trackingCodes is not empty %}
        <p>Sendungsnummer{% if trackingCodes|length > 1 %}n{% endif %}:</p>
        <ul>
            {% for code in trackingCodes %}
                <li>{% if trackingUrls[loop.index0] is defined %}<a href="{{ trackingUrls[loop.index0] }}">{{ code }}</a>{% else %}{{ code }}{% endif %}</li>
            {% endfor %}
        </ul>
        {% if trackingUrls is not empty %}<p>Den aktuellen Stand sehen Sie über den Link beim Versanddienstleister.</p>{% endif %}
    {% else %}
        <p>Die Sendung geht per Spedition bzw. ohne Sendungsnummer; wir melden uns bei Fragen zur Zustellung.</p>
    {% endif %}
    <p>Mit freundlichen Grüßen<br/>Lohndruckerei.eu</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
{% if order.orderCustomer.salutation and order.orderCustomer.salutation.salutationKey != 'not_specified' and not order.orderCustomer.company %}{{ order.orderCustomer.salutation.translated.letterName }} {{ order.orderCustomer.lastName }}{% else %}Guten Tag {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }}{% endif %},

{% if shipment.complaintId|default(null) %}Ersatzlieferung zu {% if shipment.complaintNumber|default(null) %}Reklamation {{ shipment.complaintNumber }}{% else %}Ihrer Reklamation{% endif %} (Bestellung {{ order.orderNumber }}): Der Ersatz ist unterwegs.{% elseif orderCompleted|default(false) %}Mit dieser Sendung ist Ihre Bestellung Nr. {{ order.orderNumber }} vollständig unterwegs.{% else %}Ihre Bestellung Nr. {{ order.orderNumber }} ist teilweise unterwegs; weitere Sendungen folgen.{% endif %}{{ '' }}
{% if positions is defined and positions is not empty %}
In dieser Sendung:
{% for position in positions %}- {% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{% if position.quantityUnknown|default(false) %}weiteres Paket zu: {{ position.label }}{% else %}{{ position.quantity }} × {{ position.label }}{% endif %}{{ '' }}
{% endfor %}
{% endif %}
{% if trackingCodes is not empty %}
Sendungsnummer{% if trackingCodes|length > 1 %}n{% endif %}:
{% for code in trackingCodes %}- {{ code }}{% if trackingUrls[loop.index0] is defined %}: {{ trackingUrls[loop.index0] }}{% endif %}{{ '' }}
{% endfor %}
{% else %}
Die Sendung geht per Spedition bzw. ohne Sendungsnummer; wir melden uns bei Fragen zur Zustellung.
{% endif %}{{ '' }}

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
            'subject' => '{% if complaintId %}Replacement delivery for {{ complaintNumber ? \'complaint \' ~ complaintNumber ~ \', \' }}order {{ order.orderNumber }}{% else %}Order no. {{ order.orderNumber }}: {{ orderCompleted ? \'shipped in full\' : \'shipment on its way\' }}{% endif %}',
            'description' => 'Shipping notification with tracking numbers and links (Vectura)',
            'content_html' => <<<'TWIG'
<div style="font-family:Arial, Helvetica, sans-serif; font-size:12px;">
    <p>Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},</p>
    <p>{% if shipment.complaintId|default(null) %}Replacement delivery for {% if shipment.complaintNumber|default(null) %}complaint {{ shipment.complaintNumber }}{% else %}your complaint{% endif %} (order {{ order.orderNumber }}): the replacement is on its way.{% elseif orderCompleted|default(false) %}With this shipment your order no. {{ order.orderNumber }} is on its way in full.{% else %}Your order no. {{ order.orderNumber }} is partly on its way; further shipments will follow.{% endif %}</p>
    {% if positions is defined and positions is not empty %}
        <p>In this shipment:</p>
        <ul>
            {% for position in positions %}
                <li>{% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{% if position.quantityUnknown|default(false) %}additional parcel for: {{ position.label }}{% else %}{{ position.quantity }} × {{ position.label }}{% endif %}</li>
            {% endfor %}
        </ul>
    {% endif %}
    {% if trackingCodes is not empty %}
        <p>Tracking number{% if trackingCodes|length > 1 %}s{% endif %}:</p>
        <ul>
            {% for code in trackingCodes %}
                <li>{% if trackingUrls[loop.index0] is defined %}<a href="{{ trackingUrls[loop.index0] }}">{{ code }}</a>{% else %}{{ code }}{% endif %}</li>
            {% endfor %}
        </ul>
        {% if trackingUrls is not empty %}<p>You can follow the current status via the carrier's link.</p>{% endif %}
    {% else %}
        <p>The shipment travels by freight forwarder or without a tracking number; we will contact you about delivery if needed.</p>
    {% endif %}
    <p>Kind regards<br/>Lohndruckerei.eu</p>
</div>
TWIG,
            'content_plain' => <<<'TWIG'
Dear {{ order.orderCustomer.firstName }} {{ order.orderCustomer.lastName }},

{% if shipment.complaintId|default(null) %}Replacement delivery for {% if shipment.complaintNumber|default(null) %}complaint {{ shipment.complaintNumber }}{% else %}your complaint{% endif %} (order {{ order.orderNumber }}): the replacement is on its way.{% elseif orderCompleted|default(false) %}With this shipment your order no. {{ order.orderNumber }} is on its way in full.{% else %}Your order no. {{ order.orderNumber }} is partly on its way; further shipments will follow.{% endif %}{{ '' }}
{% if positions is defined and positions is not empty %}
In this shipment:
{% for position in positions %}- {% if position.positionNumber|default(null) %}{{ position.positionNumber }}: {% endif %}{% if position.quantityUnknown|default(false) %}additional parcel for: {{ position.label }}{% else %}{{ position.quantity }} × {{ position.label }}{% endif %}{{ '' }}
{% endfor %}
{% endif %}
{% if trackingCodes is not empty %}
Tracking number{% if trackingCodes|length > 1 %}s{% endif %}:
{% for code in trackingCodes %}- {{ code }}{% if trackingUrls[loop.index0] is defined %}: {{ trackingUrls[loop.index0] }}{% endif %}{{ '' }}
{% endfor %}
{% else %}
The shipment travels by freight forwarder or without a tracking number; we will contact you about delivery if needed.
{% endif %}{{ '' }}

Kind regards
Lohndruckerei.eu
TWIG,
        ];
    }
}
