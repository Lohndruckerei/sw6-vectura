/**
 * Hilfsfunktionen des Versand-Arbeitsplatzes bzw. Ausgangskorbs (V1, Stationen Stufe 4), ohne Vue.
 */
import { request, splitTrackingCodes, withTimeoutRetry } from './component/lv-order-shipments/shipments';

export const DISPATCH_ROUTE = 'ld.vectura.dispatch';
// `returns` = Station „Retouren-Eingang“ (Stufe 6, eigener Baustein lv-return-inbox)
export const DISPATCH_AREAS = ['ship', 'pickup', 'done', 'returns'];
export const DEFAULT_AREA = 'ship';
export const URGENCY_STATE = { overdue: 'err', today: 'warn', tomorrow: 'warn', later: 'off', none: 'off' };

/** Stand einer Position im Ausgangskorb: im Korb, fehlt noch, kommt direkt vom Lieferanten, schon versendet */
export const POSITION_ICON = { ready: 'regular-inbox', missing: 'regular-clock', direct: 'regular-truck', shipped: 'regular-checkmark-s' };

const BASE = '/_action/ld-vectura/dispatch';

export function fetchList({ area, term, untilTomorrow }) {
    const query = new URLSearchParams({ area });
    if (term) {
        query.set('term', term);
    }
    if (untilTomorrow) {
        query.set('untilTomorrow', '1');
    }

    return request('get', `${BASE}/list?${query.toString()}`);
}

export function fetchShippedToday() {
    return request('get', `${BASE}/shipped-today`);
}

/**
 * Sammelmeldung: je Eintrag eine Bestellung mit gewählten Positionen (Menge null = ganze offene Menge).
 *
 * @param {Array<{orderId: string, lineItemIds: string[], trackingText: string, notifyCustomer: boolean, externalId: string}>} entries
 */
export async function shipOrders(entries) {
    // Zeitüberschreitung: mit denselben externalId nachfragen, der Server meldet keine Sendung doppelt
    return (await withTimeoutRetry(() => shipOrdersOnce(entries))).data;
}

function shipOrdersOnce(entries) {
    return request('post', `${BASE}/ship`, {
        orders: entries.map((entry) => ({
            orderId: entry.orderId,
            lineItems: entry.lineItemIds.map((orderLineItemId) => ({ orderLineItemId, quantity: null })),
            trackingCodes: splitTrackingCodes(entry.trackingText),
            notifyCustomer: entry.notifyCustomer,
            externalId: entry.externalId,
            ...(entry.carrierName ? { carrierName: entry.carrierName } : {}),
        })),
    });
}

/** Versanddienstleister mit Anbindung (sendungen.md 11.2/11.5): `[{ code, name, available, … }]` */
export function fetchLabelCarriers() {
    return request('get', '/_action/ld-vectura/label/carriers');
}

/**
 * Paketschein über `LabelService::createLabel` (sendungen.md 11.2, Recht `ld_vectura.ship`): `{ reference, carrierKey, lineItems,
 * notifyCustomer }`. Antwort `{ shipmentId, trackingCodes[], labelMediaId, carrierKey, created }`; im Testversand Nummern `TEST-…`.
 */
export async function createLabel(orderId, body) {
    // Zeitüberschreitung: mit derselben Referenz nachfragen, bis der Schein da ist (der Server sperrt je Referenz)
    return (await withTimeoutRetry(() => request('post', `/_action/ld-vectura/order/${orderId}/label`, body))).data;
}

/** Ersatz versenden (R-1, Ordo-Vertrag 1.38.2): Ersatzsendung der Reklamation ohne Position im Korb. */
export async function shipReplacement(entry) {
    return (await withTimeoutRetry(() => shipReplacementOnce(entry))).data;
}

function shipReplacementOnce(entry) {
    return request('post', `${BASE}/ship-replacement`, {
        orderId: entry.orderId,
        complaintId: entry.complaintId,
        orderLineItemId: entry.orderLineItemId,
        quantity: entry.quantity,
        trackingCodes: splitTrackingCodes(entry.trackingText),
        notifyCustomer: entry.notifyCustomer,
        externalId: entry.externalId,
        ...(entry.createLabel ? { createLabel: true, carrierKey: entry.carrierKey, reference: entry.reference } : {}),
    });
}

/** Paketschein stornieren (11.2): `reference` des Scheins; der Dienstleister lehnt nach der Übergabe ab (Antwort mit `errors`). */
export async function cancelLabel(reference) {
    const { data, retried } = await withTimeoutRetry(() => request('post', '/_action/ld-vectura/label/cancel', { reference }));
    // Nach einer Zeitüberschreitung: „schon storniert“ heißt, der erste Aufruf hat es erledigt
    if (retried && data?.success === false && data.errors?.[0]?.code === 'already_cancelled') {
        return { ...data, success: true, cancelled: true, errors: [] };
    }

    return data;
}

/** Idempotenz-Schlüssel der Administration für einen Paketschein (`vectura:<uuid>`, 11.2) */
export function newLabelReference() {
    return `vectura:${Shopware.Utils.createId()}`;
}

/** Abholung: „Abholbereit melden“ für die gewählten Positionen (Mail „Abholbereit“ mit notifyCustomer). */
export function reportPickupReady(orderId, lineItemIds, notifyCustomer) {
    return request('post', `${BASE}/pickup-ready`, { orderId, lineItemIds, notifyCustomer });
}

/**
 * Teillieferung freigeben: Knopf und Vertrag führt Ordo (Konzept 4.7, Ordo-Vertrag 1.24, 5.15.3). Ordo prüft, protokolliert und führt
 * die Freigabe; Vectura liest sie über `ordo.shipping_overview`. Wer im Kundenservice nicht bearbeiten darf (403), stellt stattdessen
 * eine **Anfrage** an den Kundenservice (Recht `ld_vectura.ship`). Versandkosten entscheidet der Kundenservice (hier: keine).
 *
 * @returns {Promise<'released'|'requested'>}
 */
export async function releasePartial(order, positions, reason) {
    const base = `/_action/ld-ordo/order/${order.ordoOrderId}/partial-delivery`;
    const positionIds = positions.map((position) => position.ordoPositionId);
    try {
        await request('post', base, { positionIds, reason, shippingCost: { mode: 'none' } });

        return 'released';
    } catch (error) {
        if (error?.response?.status !== 403) {
            throw error;
        }
        await request('post', `${base}/request`, { positionIds, text: reason });

        return 'requested';
    }
}

/** Positionen, die gerade versendet werden dürfen (vollständig oder Teillieferung), als Menge. */
export function shippableSet(order) {
    return new Set((order?.shippable ?? []).map((id) => String(id).toLowerCase()));
}

/** Eine neue Kennung je Bestellung und Klick: ein Doppelklick liefert dieselbe Sendung (idempotent). */
export function newExternalId() {
    const random = window.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(16).slice(2)}`;

    return `manual:dispatch:${random.replace(/-/g, '')}`;
}

let summary = null;
let pickupSummaryCache = null;

/**
 * Eine leichte Abfrage für Zähler und Hinweise der Leiste (Liste „Zu versenden“); kurz zwischengespeichert,
 * damit `counts` und `notices` im selben Takt nur einmal fragen.
 */
export function dispatchSummary() {
    const now = Date.now();
    if (!summary || now - summary.at > 5000) {
        const promise = fetchList({ area: 'ship', term: '', untilTomorrow: false });
        summary = { at: now, promise };
        promise.catch(() => {
            summary = null;
        });
    }

    return summary.promise;
}

/** Abholung, gleiche Zwischenspeicherung wie `dispatchSummary` */
export function pickupSummary() {
    const now = Date.now();
    if (!pickupSummaryCache || now - pickupSummaryCache.at > 5000) {
        const promise = fetchList({ area: 'pickup', term: '', untilTomorrow: false });
        pickupSummaryCache = { at: now, promise };
        promise.catch(() => {
            pickupSummaryCache = null;
        });
    }

    return pickupSummaryCache.promise;
}

/** Dringlichkeiten der Standardansicht „Heute fällig“ (wie die Liste im Arbeitsplatz) */
export const DEFAULT_VISIBLE_URGENCY = ['overdue', 'today', 'none'];

/** Zähler = alle versandbereiten Aufträge (Gesamttest G-7/G-27); die Warnung `warn` kommt weiter nur von überfälligen (`hasOverdue`). */
export function visibleCount(data) {
    return (data?.orders ?? []).length;
}

export function hasOverdue(data) {
    return (data?.orders ?? []).some((order) => order.urgency === 'overdue');
}
