/**
 * Hilfsfunktionen der Sendungskarte, ohne Vue (lassen sich für sich prüfen).
 */

/** Bekannte Fehlercodes der Sendungs-API (`LD_VECTURA__<CODE>`, ShipmentController::handle). */
export const ERROR_CODES = [
    'ORDER_NOT_FOUND',
    'LINE_ITEM_NOT_FOUND',
    'DELIVERY_NOT_FOUND',
    'SHIPMENT_NOT_FOUND',
    'DAMAGE_REPORT_NOT_FOUND',
    'INVALID_INPUT',
];

/**
 * Admin-API aufrufen, `data` der Antwort zurückgeben.
 */
export async function request(method, url, body = null) {
    const { httpClient } = Shopware.Application.getContainer('init');
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
        // Sprache der Administration, z. B. für den Datenblock der Schadensmeldung (sendungen.md 7.3)
        'Accept-Language': Shopware.Store.get('session').currentLocale ?? 'de-DE',
    };
    const response = method === 'get'
        ? await httpClient.get(url, { headers })
        : await httpClient.post(url, body ?? {}, { headers });

    return response.data?.data;
}

/**
 * Fehler der API als lesbaren Satz: bekannter Code → Snippet (mit Grund der API dahinter), sonst Grund bzw. HTTP-Status.
 */
export function apiErrorMessage(error, tc) {
    const status = error?.response?.status;
    const apiError = error?.response?.data?.errors?.[0] ?? null;
    const code = String(apiError?.code ?? '').replace(/^LD_VECTURA__/, '');
    const detail = apiError?.detail ?? null;

    if (ERROR_CODES.includes(code)) {
        const text = tc(`ld-vectura.shipments.errors.${code}`);

        return code === 'INVALID_INPUT' && detail ? `${text} ${detail}` : text;
    }
    if (status === 403) {
        return tc('ld-vectura.shipments.errors.FORBIDDEN');
    }
    if (detail) {
        return detail;
    }

    return tc('ld-vectura.shipments.errors.UNKNOWN', { status: status ?? '–' }, 0);
}

/**
 * Warnungen der API (Vertrag Sendungen Abschnitt 1 und 5.3) als lesbare Sätze.
 *
 * @param {Array<object>} warnings
 * @param {Object<string, {label: string}>} lineItems Positionen nach ID
 */
export function warningMessages(warnings, lineItems, tc) {
    const label = (id) => lineItems[id]?.label ?? tc('ld-vectura.shipments.unknownLineItem');

    return warnings.map((warning) => {
        switch (warning.code) {
            case 'quantity_exceeded':
                return tc('ld-vectura.shipments.warnings.quantity_exceeded', {
                    label: label(warning.orderLineItemId),
                    ordered: warning.ordered,
                    reported: warning.reported,
                }, 0);
            case 'tracking_code_invalid':
                return tc('ld-vectura.shipments.warnings.tracking_code_invalid', { code: warning.trackingCode }, 0);
            case 'carrier_unknown':
                return tc('ld-vectura.shipments.warnings.carrier_unknown', { code: warning.trackingCode }, 0);
            case 'duplicate_tracking': {
                const added = (warning.addedLineItems ?? []).length;

                return tc('ld-vectura.shipments.warnings.duplicate_tracking', {
                    codes: (warning.trackingCodes ?? []).join(', '),
                }, 0) + (added > 0 ? ` ${tc('ld-vectura.shipments.warnings.duplicate_added', { count: added }, added)}` : '');
            }
            default:
                return tc('ld-vectura.shipments.warnings.other', { code: warning.code ?? '–' }, 0);
        }
    });
}

/**
 * Datum `Y-m-d` (ohne Uhrzeit) in der Schreibweise der Administration, z. B. „09.12.2026“; sonst „–“.
 */
export function dayLabel(value, locale = 'de-DE') {
    if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value ?? ''))) {
        return '–';
    }

    return new Intl.DateTimeFormat(locale, { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' })
        .format(new Date(`${value}T00:00:00Z`));
}

/**
 * Wert eines Datumsfelds (Date, ISO-Zeitpunkt oder `Y-m-d`) als `Y-m-d` in der Ortszeit; null, wenn leer/ungültig.
 */
export function toYmd(value) {
    if (!value) {
        return null;
    }
    if (/^\d{4}-\d{2}-\d{2}$/.test(String(value))) {
        return String(value);
    }
    const date = value instanceof Date ? value : new Date(value);
    if (Number.isNaN(date.getTime())) {
        return null;
    }
    const pad = (number) => String(number).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * Positionsnummer „Best.-Nr. - Pos.“ wie im Kern (sendungen.md 5.5), z. B. „269453 - 1“; null ohne Bestellnummer, bei
 * Position < 1 oder Unterpositionen.
 */
export function positionNumber(orderNumber, position, parentId = null) {
    const number = String(orderNumber ?? '').trim();
    const pos = Number(position);
    if (number === '' || parentId || !Number.isInteger(pos) || pos < 1) {
        return null;
    }

    return `${number} - ${pos}`;
}

/**
 * Sendungsnummern aus der Eingabe: eine je Zeile, auch mit Komma oder Semikolon getrennt; leere und doppelte entfallen.
 */
export function splitTrackingCodes(text) {
    const seen = new Set();

    return String(text ?? '')
        .split(/[\n,;]+/)
        .map((code) => code.trim())
        .filter((code) => {
            const key = code.replace(/\s+/g, '').toLowerCase();
            if (key === '' || seen.has(key)) {
                return false;
            }
            seen.add(key);

            return true;
        });
}

/**
 * Noch offene Menge je Position: bestellt minus Mengen aller nicht stornierten Sendungen ohne Ersatzsendungen, nie unter 0.
 *
 * @return {Object<string, number>}
 */
export function openQuantities(lineItems, shipments) {
    const shipped = {};
    shipments
        // Ersatzsendungen (complaintId, sendungen.md 7.5) zählen nicht zur offenen Menge normaler Sendungen
        .filter((shipment) => shipment.status !== 'cancelled' && !shipment.complaintId)
        .forEach((shipment) => (shipment.lineItems ?? []).forEach((item) => {
            shipped[item.orderLineItemId] = (shipped[item.orderLineItemId] ?? 0) + Number(item.quantity ?? 0);
        }));

    return Object.fromEntries(lineItems.map((item) => [item.id, Math.max(0, item.quantity - (shipped[item.id] ?? 0))]));
}
