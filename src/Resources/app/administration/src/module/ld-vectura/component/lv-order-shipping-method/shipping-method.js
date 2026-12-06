/**
 * Hilfsfunktionen für „Versandart umstellen“ (Vertrag docs/contract/README.md, „Versandart umstellen per Admin-API“),
 * ohne Vue (lassen sich für sich prüfen).
 */

/**
 * ID der Versandart „Abholung“, die Vectura anlegt: `Uuid::fromStringToHex('vectura.shipping-method.pickup')`
 * (Migration1796428800PickupAndShipmentMail, PickupSnapshot::isPickupMethod).
 */
export const PICKUP_SHIPPING_METHOD_ID = 'e3fae0ac08af5aed407cd5ba3c2121c8';

/** Vermerk an der Bestellung nach einem Wechsel mit Sendungen bzw. „Abholbereit“ (PickupChange::NOTE_FIELD). */
export const NOTE_FIELD = 'ld_vectura_pickup_changed';

/** Merker „Abholbereit ausgelöst“ (PickupChange::READY_FIELD). */
export const READY_FIELD = 'ld_vectura_pickup_ready';

/** Bekannte Fehlercodes des Endpunkts (`LD_VECTURA__<CODE>`). */
export const ERROR_CODES = [
    'ORDER_NOT_FOUND',
    'DELIVERY_NOT_FOUND',
    'SHIPPING_METHOD_NOT_FOUND',
    'UNCHANGED',
    'INVALID_INPUT',
];

/** Cart-Fehler-Stufen von Shopware (`level`): 0 Hinweis, 10 Warnung, 20 Fehler. */
const LEVELS = { 0: 'notice', 10: 'warning', 20: 'error' };

export function isPickup(shippingMethodId) {
    return shippingMethodId === PICKUP_SHIPPING_METHOD_ID;
}

/**
 * Lieferung, die der Endpunkt ohne `orderDeliveryId` umstellt: Hauptlieferung, sonst die erste.
 */
export function primaryDelivery(order) {
    const deliveries = [...(order?.deliveries ?? [])];
    if (deliveries.length === 0) {
        return null;
    }

    return deliveries.find((delivery) => delivery.id === order.primaryOrderDeliveryId) ?? deliveries[0];
}

/**
 * Fehler der API als lesbarer Satz (bekannter Code → Snippet, sonst Grund bzw. HTTP-Status).
 */
export function changeErrorMessage(error, tc) {
    const status = error?.response?.status;
    const apiError = error?.response?.data?.errors?.[0] ?? null;
    const code = String(apiError?.code ?? '').replace(/^LD_VECTURA__/, '');
    const detail = apiError?.detail ?? null;

    if (ERROR_CODES.includes(code)) {
        const text = tc(`ld-vectura.shippingMethod.errors.${code}`);

        return code === 'INVALID_INPUT' && detail ? `${text} ${detail}` : text;
    }
    if (status === 403) {
        return tc('ld-vectura.shippingMethod.errors.FORBIDDEN');
    }
    if (detail) {
        return detail;
    }

    return tc('ld-vectura.shippingMethod.errors.UNKNOWN', { status: status ?? '–' }, 0);
}

/** Warnungen, deren Text im Ergebnis in der Vergangenheit steht und in der Vorschau eine eigene Form hat. */
export const PREVIEW_WORDING = ['manual_shipping_costs', 'shipping_method_blocked'];

/**
 * Warnungen der Antwort (Objekte mit `code`) als Einträge `{ variant, text, details[] }` für Banner.
 * `cart_errors` bringt Shopwares Meldungen (Englisch) als Einzelzeilen mit. `preview` = Trockenlauf: Texte im
 * Konjunktiv („würde umgestellt“), es ist noch nichts passiert.
 */
export function changeWarnings(warnings, tc, preview = false) {
    const text = (code) => tc(`ld-vectura.shippingMethod.${preview && PREVIEW_WORDING.includes(code) ? 'warningsPreview' : 'warnings'}.${code}`);

    return (warnings ?? []).map((warning) => {
        const code = typeof warning === 'string' ? warning : warning?.code;
        switch (code) {
            case 'had_shipments':
            case 'pickup_ready_sent':
            case 'manual_shipping_costs':
                return { variant: 'attention', text: text(code), details: [] };
            case 'shipping_method_blocked':
                return {
                    variant: 'attention',
                    text: text('shipping_method_blocked'),
                    details: warning.reason
                        ? [tc('ld-vectura.shippingMethod.warnings.reason', { reason: warning.reason }, 0)]
                        : [],
                };
            case 'cart_errors':
                return {
                    variant: (warning.errors ?? []).some((error) => Number(error.level) >= 20) ? 'critical' : 'attention',
                    text: tc('ld-vectura.shippingMethod.warnings.cart_errors'),
                    details: (warning.errors ?? []).map((error) => {
                        const level = LEVELS[Number(error.level)] ?? 'notice';

                        return `${tc(`ld-vectura.shippingMethod.levels.${level}`)}: ${error.message || error.key || '–'}`;
                    }),
                };
            default:
                return {
                    variant: 'info',
                    text: tc('ld-vectura.shippingMethod.warnings.other', { code: code ?? '–' }, 0),
                    details: [],
                };
        }
    });
}

/**
 * Vermerk `ld_vectura_pickup_changed` lesbar: `{ at, direction, checks[] }` oder null (kein bzw. unbekannter Vermerk).
 * `direction` = Snippet-Schlüssel (toPickup / toShipping), `checks` = was geprüft werden soll.
 */
export function pickupNote(customFields) {
    const note = customFields?.[NOTE_FIELD];
    if (!note || typeof note !== 'object') {
        return null;
    }

    const checks = [];
    if (note.hadShipments) {
        checks.push('hadShipments');
    }
    if (note.pickupReady) {
        checks.push('pickupReady');
    }

    return {
        at: note.at ?? null,
        direction: note.pickup ? 'toPickup' : 'toShipping',
        checks,
    };
}
