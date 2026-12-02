/**
 * Bereiche des Moduls „Versand“ (KONZEPT 8). Weitere Bereiche (Kundentarife, Simulator, Sendungen …) folgen mit den
 * nächsten Fahrplan-Schritten.
 */
export const NAV_ITEMS = [
    { name: 'overview', route: 'ld.vectura.overview', icon: 'regular-dashboard', group: 'start' },
    { name: 'tariff', route: 'ld.vectura.tariff', icon: 'regular-euro', group: 'prices' },
    { name: 'zone', route: 'ld.vectura.zone', icon: 'regular-map-marker', group: 'setup' },
    { name: 'source', route: 'ld.vectura.source', icon: 'regular-warehouse', group: 'setup' },
    { name: 'carrier', route: 'ld.vectura.carrier', icon: 'regular-truck', group: 'setup' },
];

export const CARRIER_COLORS = ['c1', 'c2', 'c3', 'c4'];

export const FORMAT_SCOPES = ['order', 'shipment'];

/**
 * Stufe der Format-Staffel für eine längste Seite: größtes „ab“ ≤ Länge (gleiche Regel wie TariffCalculator in PHP).
 */
export function tierFor(tiers, longestMm) {
    let best = null;
    (tiers ?? []).forEach((tier) => {
        if (Number.isFinite(tier.fromMm) && tier.fromMm <= longestMm && (best === null || tier.fromMm > best.fromMm)) {
            best = tier;
        }
    });

    return best;
}

export function tariffState(tariff) {
    if (!tariff.active) {
        return { state: 'off', key: 'lv-design.states.off' };
    }
    if (!tariff.zoneId || !tariff.shippingMethodId) {
        return { state: 'warn', key: 'ld-vectura.tariff.state.incomplete' };
    }

    return { state: 'ok', key: 'lv-design.states.ok' };
}

export function formatMoney(value, locale = 'de-DE') {
    return new Intl.NumberFormat(locale, { style: 'currency', currency: 'EUR' }).format(Number(value) || 0);
}

export const SOURCE_TYPES = ['internal', 'supplier'];

/**
 * Zustand für lv-status: { state: ok|warn|off, key: Snippet }.
 * Warnung, wenn etwas fehlt, ohne das Vectura den Eintrag nicht sinnvoll nutzen kann.
 */
export function zoneState(zone) {
    if (!zone.active) {
        return { state: 'off', key: 'lv-design.states.off' };
    }
    if (!zone.countries || zone.countries.length === 0) {
        return { state: 'warn', key: 'ld-vectura.zone.state.noCountry' };
    }

    return { state: 'ok', key: 'lv-design.states.ok' };
}

export function carrierState(carrier) {
    if (!carrier.active) {
        return { state: 'off', key: 'lv-design.states.off' };
    }
    if (!carrier.trackingUrl) {
        return { state: 'warn', key: 'ld-vectura.carrier.state.noTrackingUrl' };
    }

    return { state: 'ok', key: 'lv-design.states.ok' };
}

export function sourceState(source) {
    if (!source.active) {
        return { state: 'off', key: 'lv-design.states.off' };
    }
    if (source.type === 'supplier' && !source.supplierId) {
        return { state: 'warn', key: 'ld-vectura.source.state.noSupplier' };
    }
    if (!source.carriers || source.carriers.length === 0) {
        return { state: 'warn', key: 'ld-vectura.source.state.noCarrier' };
    }

    return { state: 'ok', key: 'lv-design.states.ok' };
}

/**
 * PLZ-Liste: Textfeld (eine Angabe je Zeile oder durch Komma getrennt) ↔ Liste.
 */
export function linesToList(text) {
    return [...new Set(String(text ?? '')
        .split(/[\n,;]+/)
        .map((entry) => entry.trim())
        .filter((entry) => entry !== ''))];
}

export function listToLines(list) {
    return (list ?? []).join('\n');
}

/**
 * Prüft PLZ-Angaben: Ziffern/Buchstaben, Bereich „von-bis“ oder Präfix mit „*“. Gibt die ungültigen Einträge zurück.
 */
export function invalidZipPatterns(list) {
    return (list ?? []).filter((entry) => !/^([0-9A-Za-z]+|[0-9]+-[0-9]+|[0-9A-Za-z]+\*)$/.test(entry));
}

export function isValidRegex(pattern) {
    if (!pattern) {
        return true;
    }
    try {
        // eslint-disable-next-line no-new
        new RegExp(pattern);
        return true;
    } catch {
        return false;
    }
}

export function isValidCutoff(value) {
    return !value || /^([01][0-9]|2[0-3]):[0-5][0-9]$/.test(value);
}
