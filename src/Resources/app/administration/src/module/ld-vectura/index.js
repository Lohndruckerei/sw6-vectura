import './acl';
import './vectura.scss';
import { NAV_ITEMS } from './constants';
import { registerWorkspace, workspaceRoutes } from '../../ld-admin-design/workspace';
import { DISPATCH_ROUTE, dispatchSummary, hasOverdue, pickupSummary, visibleCount } from './dispatch';
import { returnSummary } from './returns';

// Bausteine
Shopware.Component.register('lv-page', () => import('./component/lv-page'));
Shopware.Component.register('lv-entity-list', () => import('./component/lv-entity-list'));
Shopware.Component.register('lv-detail-page', () => import('./component/lv-detail-page'));
Shopware.Component.register('lv-setup-steps', () => import('./component/lv-setup-steps'));
Shopware.Component.register('lv-order-shipments', () => import('./component/lv-order-shipments'));
Shopware.Component.register('lv-order-damage-reports', () => import('./component/lv-order-damage-reports'));
Shopware.Component.register('lv-order-shipping-method', () => import('./component/lv-order-shipping-method'));
Shopware.Component.register('lv-return-inbox', () => import('./component/lv-return-inbox'));

// Seiten
Shopware.Component.register('lv-overview', () => import('./page/lv-overview'));
Shopware.Component.register('lv-zone-list', () => import('./page/lv-zone-list'));
Shopware.Component.register('lv-zone-detail', () => import('./page/lv-zone-detail'));
Shopware.Component.register('lv-carrier-list', () => import('./page/lv-carrier-list'));
Shopware.Component.register('lv-carrier-detail', () => import('./page/lv-carrier-detail'));
Shopware.Component.register('lv-source-list', () => import('./page/lv-source-list'));
Shopware.Component.register('lv-source-detail', () => import('./page/lv-source-detail'));
Shopware.Component.register('lv-tariff-list', () => import('./page/lv-tariff-list'));
Shopware.Component.register('lv-tariff-detail', () => import('./page/lv-tariff-detail'));
Shopware.Component.register('lv-calendar-list', () => import('./page/lv-calendar-list'));
Shopware.Component.register('lv-calendar-detail', () => import('./page/lv-calendar-detail'));
Shopware.Component.register('lv-schedule-simulator', () => import('./page/lv-schedule-simulator'));
Shopware.Component.register('lv-dispatch-page', () => import('./page/lv-dispatch-page'));
Shopware.Component.register('lv-source-profiles', () => import('./component/lv-source-profiles'));

const COLOR = '#0B6E79';

const viewer = { parentPath: 'ld.vectura.overview', privilege: 'ld_vectura.viewer' };

/**
 * Routen eines Bereichs: Liste, Neuanlage, Detail (ID als Prop, optionaler Reiter in der Adresse, DESIGN 7.4).
 */
function areaRoutes(name, list, detail, propName) {
    return {
        [name]: { component: list, path: name, meta: viewer },
        [`${name}Create`]: {
            component: detail,
            path: `${name}/create`,
            meta: { parentPath: `ld.vectura.${name}`, privilege: 'ld_vectura.creator' },
        },
        [`${name}Detail`]: {
            component: detail,
            path: `${name}/detail/:id/:tab?`,
            props: { default: (route) => ({ [propName]: route.params.id.toLowerCase(), tab: route.params.tab ?? null }) },
            meta: { parentPath: `ld.vectura.${name}`, privilege: 'ld_vectura.viewer' },
        },
    };
}

/**
 * Eigener Hauptmenüpunkt „Versand“ mit Untermenüs (DESIGN 7.4, wie Mensura). Shopware lässt Plugin-Module
 * (type: 'plugin') nicht auf die erste Menüebene, deshalb type 'core'.
 */
Shopware.Module.register('ld-vectura', {
    type: 'core',
    name: 'ld-vectura',
    title: 'ld-vectura.general.mainMenuItem',
    description: 'ld-vectura.general.description',
    color: COLOR,
    icon: 'regular-truck',

    routes: {
        overview: {
            component: 'lv-overview',
            path: 'overview',
            meta: { privilege: 'ld_vectura.viewer' },
        },
        ...areaRoutes('tariff', 'lv-tariff-list', 'lv-tariff-detail', 'tariffId'),
        ...areaRoutes('zone', 'lv-zone-list', 'lv-zone-detail', 'zoneId'),
        ...areaRoutes('source', 'lv-source-list', 'lv-source-detail', 'sourceId'),
        ...areaRoutes('carrier', 'lv-carrier-list', 'lv-carrier-detail', 'carrierId'),
        ...areaRoutes('calendar', 'lv-calendar-list', 'lv-calendar-detail', 'calendarId'),
        // Terminrechner (Simulator): Admin-API schedule, Recht ld_vectura_source:read; ?sourceId= wählt die Quelle vor
        schedule: { component: 'lv-schedule-simulator', path: 'schedule', meta: viewer },
        // Versand-Arbeitsplatz (V1): Vollbild ohne Shopware-Menü, Routen ld.vectura.dispatch und ld.vectura.dispatchFile
        ...workspaceRoutes({ component: 'lv-dispatch-page', path: '/versand', privilege: 'ld_vectura.viewer', name: 'dispatch' }),
    },

    navigation: [
        {
            id: 'ld-vectura',
            label: 'ld-vectura.general.mainMenuItem',
            color: COLOR,
            icon: 'regular-truck',
            position: 46,
        },
        ...NAV_ITEMS.map((item, index) => ({
            id: `ld-vectura-${item.name}`,
            parent: 'ld-vectura',
            path: item.route,
            label: `ld-vectura.areas.${item.name}.title`,
            color: COLOR,
            privilege: 'ld_vectura.viewer',
            position: (index + 1) * 10,
        })),
    ],
});

// Hinweistexte sind fertige Texte (kein Snippet-Schlüssel): außerhalb einer Komponente über das globale i18n übersetzen
function translate(key, fallback) {
    try {
        const text = Shopware.Application.view?.i18n?.global?.t?.(key);

        return text && text !== key ? text : fallback;
    } catch {
        return fallback;
    }
}

registerWorkspace({
    route: DISPATCH_ROUTE,
    privilege: 'ld_vectura.viewer',
    privilegePrefix: 'ld_vectura.',
    // Ohne Recht „Versenden“ nur Ansehen: Aktionen sind ausgeblendet (Vertrag 8, kein neues Recht)
    editPrivilege: 'ld_vectura.ship',
    // 4.4: Einrichtung in der Leiste nur mit Bearbeiten-Recht (Logistik mit „Versenden“ sieht sie nicht); Name „Vectura“ statt „Versand-Arbeitsplatz“
    setupPrivilege: 'ld_vectura.editor',
    setupTitle: 'ld-vectura.dispatch.setupTitle',
    // Bestellansicht (Karte „Sendungen“, Versandart, Schadensfälle) bleibt für reine Arbeitsplatz-Benutzer erreichbar
    routes: ['sw.order.detail', 'sw.order.detail.general', 'sw.order.detail.details', 'sw.order.detail.documents'],
    // `order.viewer` öffnet die Bestellansicht (Shopware sperrt die Route sonst selbst); Schreiben bleibt an `order:update`
    allowedForeign: ['order.viewer'],
    title: 'ld-vectura.dispatch.title',
    icon: 'regular-truck',
    adminRoute: 'ld.vectura.overview',
    order: 40,
    // Einträge der Leiste (DESIGN 7.18): die früheren Reiter; Einrichtung unter „Einrichtung“
    entries: [
        { name: 'ship', label: 'ld-vectura.dispatch.areas.ship.tab', icon: 'regular-truck' },
        { name: 'pickup', label: 'ld-vectura.dispatch.areas.pickup.tab', icon: 'regular-shopping-bag' },
        { name: 'done', label: 'ld-vectura.dispatch.areas.done.tab', icon: 'regular-checkmark' },
        // Station „Retouren-Eingang“ (Stufe 6, Vertrag sendungen.md 10.2): Typ list:ld.vectura.dispatch/returns
        { name: 'returns', label: 'ld-vectura.dispatch.areas.returns.tab', icon: 'regular-undo' },
        {
            name: 'setup',
            label: 'ld-vectura.dispatch.setupEntry',
            icon: 'regular-cog',
            setup: true,
            to: { name: 'ld.vectura.overview' },
        },
    ],
    // Zähler und Warnton aller Einträge in einer Abfrage (Liste „Zu versenden“; die Zahlen liefert der Server mit)
    counts: async () => {
        const [data, pickup, returns] = await Promise.all([dispatchSummary(), pickupSummary().catch(() => null), returnSummary().catch(() => null)]);

        return {
            returns: { count: returns?.counts?.expected ?? 0 },
            ship: { count: visibleCount(data), warn: hasOverdue(data) },
            pickup: { count: visibleCount(pickup) },
            done: { count: data?.shippedToday ?? 0 },
        };
    },
    // Hinweise für Streifen und Glocke (Text ohne Zahl, damit der Streifen nicht ständig zurückkehrt)
    notices: async () => {
        const data = await dispatchSummary();

        return hasOverdue(data)
            ? [{
                key: 'vectura.overdue',
                level: 'warn',
                text: translate('ld-vectura.dispatch.overdueWarn', 'Überfällige Lieferungen'),
                to: { name: DISPATCH_ROUTE, params: { area: 'ship' } },
            }]
            : [];
    },
});
