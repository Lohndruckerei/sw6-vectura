/**
 * Hilfsfunktionen des Versand-Arbeitsplatzes (V1), ohne Vue.
 */
import { request, splitTrackingCodes } from './component/lv-order-shipments/shipments';

export const DISPATCH_ROUTE = 'ld.vectura.dispatch';
export const DISPATCH_AREAS = ['ship', 'pickup', 'done'];
export const DEFAULT_AREA = 'ship';
export const URGENCY_STATE = { overdue: 'err', today: 'warn', tomorrow: 'warn', later: 'off', none: 'off' };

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
export function shipOrders(entries) {
    return request('post', `${BASE}/ship`, {
        orders: entries.map((entry) => ({
            orderId: entry.orderId,
            lineItems: entry.lineItemIds.map((orderLineItemId) => ({ orderLineItemId, quantity: null })),
            trackingCodes: splitTrackingCodes(entry.trackingText),
            notifyCustomer: entry.notifyCustomer,
            externalId: entry.externalId,
        })),
    });
}

/** Eine neue Kennung je Bestellung und Klick: ein Doppelklick liefert dieselbe Sendung (idempotent). */
export function newExternalId() {
    const random = window.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(16).slice(2)}`;

    return `manual:dispatch:${random.replace(/-/g, '')}`;
}

/** Y-m-d als „09.12.2026“ bzw. „–“ */
export function dateLabel(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(value ?? ''));

    return match ? `${match[3]}.${match[2]}.${match[1]}` : '–';
}

/** ISO-Zeit als Uhrzeit „14:05“ */
export function timeLabel(value) {
    const date = new Date(value);

    return Number.isNaN(date.getTime()) ? '–' : date.toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' });
}

let summary = null;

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

export function hasOverdue(data) {
    return (data?.orders ?? []).some((order) => order.urgency === 'overdue');
}
