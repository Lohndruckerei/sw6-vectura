/**
 * Hilfsfunktionen der Sendungskarte, ohne Vue (lassen sich für sich prüfen).
 */
import { apiClient, apiError, apiErrorText } from '../../../../ld-admin-design/api';
import { locale } from '../../../../ld-admin-design/format';

/** Bekannte Fehlercodes der Sendungs-API (`LD_VECTURA__<CODE>`, ShipmentController::handle). */
export const ERROR_CODES = [
    'ORDER_NOT_FOUND',
    'LINE_ITEM_NOT_FOUND',
    'DELIVERY_NOT_FOUND',
    'SHIPMENT_NOT_FOUND',
    'DAMAGE_REPORT_NOT_FOUND',
    'INVALID_INPUT',
];

const api = apiClient();

/**
 * Admin-API aufrufen (Helfer der Vorlage, DESIGN.md 7.26), `data` der Antwort zurückgeben. `Accept-Language` = Sprache der
 * Administration, z. B. für den Datenblock der Schadensmeldung (sendungen.md 7.3).
 */
export async function request(method, url, body = null) {
    const options = { headers: { 'Accept-Language': locale() } };
    const response = method === 'get' ? await api.get(url, options) : await api.post(url, body ?? {}, options);

    return response?.data;
}

/**
 * Paketschein-PDF (privater Medienordner, sendungen.md 11.6) über die Admin-API holen; gibt eine Blob-Adresse für ein neues Fenster.
 */
export async function labelPdfUrl(mediaId) {
    const blob = await api.get(`/_action/ld-vectura/label/${mediaId}/pdf`, { responseType: 'blob', headers: { Accept: 'application/pdf' } });

    return URL.createObjectURL(new Blob([blob], { type: 'application/pdf' }));
}

/**
 * Lieferschein des Kunden (neutraler Versand, private Media der Bestellung) über die Admin-API holen; gibt eine Blob-Adresse für ein neues Fenster.
 */
export async function deliveryNoteUrl(orderId) {
    const response = await api.get(`/_action/ld-vectura/order/${orderId}/delivery-note`, { responseType: 'blob' });
    const data = response?.data ?? response;
    const type = response?.headers?.['content-type'] ?? 'application/pdf';

    return URL.createObjectURL(new Blob([data], { type }));
}

/** Zeitüberschreitung der Verbindung (axios `ECONNABORTED`/`ETIMEDOUT` ohne Antwort): der Server arbeitet womöglich noch. */
export function isTimeout(error) {
    if (!error || error.response) {
        return false;
    }

    return error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT' || /timeout/i.test(String(error.message ?? ''));
}

/**
 * Schreibende Anfrage mit stabilem Schlüssel (Referenz bzw. externalId) nach einer Zeitüberschreitung mit demselben Schlüssel
 * wiederholen, begrenzt (Vorgabe 4 Versuche, 5 s Pause). Der Server liefert beim selben Schlüssel dieselbe Sendung (`created = false`),
 * es entsteht nie ein zweiter Schein und keine zweite Mail. Bleibt es bei Zeitüberschreitungen, geht der letzte Fehler weiter;
 * `apiErrorMessage` sagt dann ehrlich, dass es noch läuft. Andere Fehler gehen sofort weiter.
 *
 * @param {() => Promise<any>} call Aufruf mit unverändertem Schlüssel
 * @param {{tries?: number, waitMs?: number, sleep?: (ms: number) => Promise<void>}} [options]
 * @returns {Promise<{data: any, retried: boolean}>}
 */
export async function withTimeoutRetry(call, options = {}) {
    const tries = options.tries ?? 4;
    const waitMs = options.waitMs ?? 5000;
    const sleep = options.sleep ?? ((ms) => new Promise((resolve) => setTimeout(resolve, ms)));
    let retried = false;
    for (let attempt = 1; ; attempt += 1) {
        try {
            return { data: await call(), retried };
        } catch (error) {
            if (!isTimeout(error) || attempt >= tries) {
                throw error;
            }
            retried = true;
            await sleep(waitMs);
        }
    }
}

/**
 * Fehler der API als lesbaren Satz: bekannter Vectura-Code → Snippet (mit Grund der API dahinter), sonst Text nach `apiErrorText`
 * der Vorlage (403, offline, Grund vom Server) bzw. HTTP-Status.
 */
export function apiErrorMessage(error, tc) {
    if (isTimeout(error)) {
        return tc('ld-vectura.shipments.errors.PENDING');
    }
    const failure = apiError(error);
    const code = String(failure.code ?? '').replace(/^LD_VECTURA__/, '');

    if (ERROR_CODES.includes(code)) {
        const text = tc(`ld-vectura.shipments.errors.${code}`);

        return code === 'INVALID_INPUT' && failure.detail ? `${text} ${failure.detail}` : text;
    }

    return apiErrorText(error, tc('ld-vectura.shipments.errors.UNKNOWN', { status: failure.status || '–' }, 0));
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
