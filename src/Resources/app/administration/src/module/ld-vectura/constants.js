/**
 * Bereiche des Moduls „Versand“ (KONZEPT 8). Weitere Bereiche (Kundentarife, Simulator, Sendungen …) folgen mit den
 * nächsten Fahrplan-Schritten.
 */
export const NAV_ITEMS = [
    { name: 'overview', route: 'ld.vectura.overview', icon: 'regular-dashboard' },
    { name: 'tariff', route: 'ld.vectura.tariff', icon: 'regular-euro' },
    { name: 'zone', route: 'ld.vectura.zone', icon: 'regular-map-marker' },
    { name: 'source', route: 'ld.vectura.source', icon: 'regular-warehouse' },
    { name: 'carrier', route: 'ld.vectura.carrier', icon: 'regular-truck' },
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

export const DEFAULT_PACKAGE_MAX_WEIGHT = 31.5;

/**
 * Versand je Sendungsgruppe wie TariffCalculator in PHP (nur Vorschau, der Warenkorb rechnet serverseitig):
 * Grundpreis bzw. Gewichtsstufe + Zuschlag je weiterem Paket + Überlänge (nie versandfrei).
 */
export function shippingFor(tariff, { goodsNet = 0, longestPlateMm = 0, weightKg = 0 } = {}) {
    const num = (value) => (value === null || value === undefined || value === '' ? null : Number(value));
    const weight = Math.max(0, Number(weightKg) || 0);
    const longest = Math.max(0, Number(longestPlateMm) || 0);
    const maxWeight = num(tariff.packageMaxWeight) > 0 ? num(tariff.packageMaxWeight) : DEFAULT_PACKAGE_MAX_WEIGHT;
    const packages = weight > 0 ? Math.max(1, Math.ceil(Math.round((weight / maxWeight) * 1e6) / 1e6)) : 1;
    const freeFrom = num(tariff.freeFrom);
    const free = freeFrom !== null && freeFrom > 0 && Number(goodsNet) >= freeFrom;
    const weightFrom = num(tariff.weightFromKg);
    const weightTier = weightFrom !== null && weightFrom > 0 && num(tariff.weightBasePrice) !== null && weight >= weightFrom;
    const oversizeFrom = num(tariff.oversizeFromMm);
    const oversize = oversizeFrom !== null && oversizeFrom > 0 && num(tariff.oversizePrice) > 0 && longest >= oversizeFrom;

    const base = free ? 0 : Math.max(0, weightTier ? num(tariff.weightBasePrice) : Number(tariff.basePrice) || 0);
    const packageSurcharge = free ? 0 : Math.max(0, num(tariff.perAdditionalPackage) || 0) * (packages - 1);
    const oversizeSurcharge = oversize ? num(tariff.oversizePrice) : 0;

    return {
        free,
        weightTier,
        packages,
        base,
        packageSurcharge,
        oversize,
        oversizeSurcharge,
        shipping: Math.round((base + packageSurcharge + oversizeSurcharge) * 100) / 100,
    };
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
