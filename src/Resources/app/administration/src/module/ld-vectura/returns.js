/**
 * Station „Retouren-Eingang“ (Stationen Stufe 6, Vertrag sendungen.md 10.2), Hilfen ohne Vue.
 */
import { request } from './component/lv-order-shipments/shipments';

export const RETURN_AREA = 'returns';
export const RETURN_CONDITIONS = ['ok', 'damaged', 'incomplete'];
/** Status-Baustein je Zustand der Ware */
export const CONDITION_STATE = { ok: 'ok', damaged: 'err', incomplete: 'warn' };

const BASE = '/_action/ld-vectura/returns';

export function fetchReturnInbox(term) {
    const query = new URLSearchParams();
    if (term) {
        query.set('term', term);
    }
    const suffix = query.toString();

    return request('get', `${BASE}/inbox${suffix ? `?${suffix}` : ''}`);
}

export function receiveReturn(returnId, condition, note) {
    return request('post', `${BASE}/${returnId}/receive`, { condition, note: note || null });
}

/** Zähler des Eintrags: erwartete Retouren (höchstens eine Anfrage je 5 Sekunden) */
let summary = null;
export function returnSummary() {
    const now = Date.now();
    if (!summary || now - summary.at > 5000) {
        const promise = fetchReturnInbox('');
        summary = { at: now, promise };
        promise.catch(() => {
            summary = null;
        });
    }

    return summary.promise;
}

/** Genau ein Treffer bei einer Suche (Scanner) → diese Retoure, sonst null */
export function singleMatch(term, expected) {
    return term && Array.isArray(expected) && expected.length === 1 ? expected[0] : null;
}
