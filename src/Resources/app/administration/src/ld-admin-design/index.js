/* GENERIERT aus ld-admin-design 1.8.0 (7de9e5c) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Lohndruckerei Admin-Design (Richtung B · Druckbogen) für LdVectura.
 *
 * Seiten mit metaInfo nutzen das Mixin `lv-page-title` (Tab-Titel beim Verlassen zurücksetzen).
 * Komponenten nutzen das Mixin `lv-design` (`lvDesign`, `lvDesignClass`) und setzen
 * `lvDesignClass` an ihr Wurzelelement. `lvDesign` ist immer 'b'; die Wahl A/B/C über
 * `LdVectura.config.adminDesign` und user_config `ld-vectura.admin-design` gibt es nicht mehr.
 * Bausteine: lv-design-switch (nur noch „Markieren“), lv-status, lv-chip, lv-transport-chip,
 * lv-tabs, lv-info-card, lv-tile-board, lv-picker, lv-workplace-jump, lv-workspace-frame (mit workspace.js); Klassen siehe design.scss und DESIGN.md.
 */
import './design.scss';
import deDE from './snippet/de-DE.json';
import enGB from './snippet/en-GB.json';
import { DEFAULT_DESIGN } from './constants';
import registerMarker from './marker';

const STORE_ID = 'lvDesign';

Shopware.Locale.extend('de-DE', deDE);
Shopware.Locale.extend('en-GB', enGB);

// Plugin-Markierung (Testmodus, Alt+Umschalt+M) – gemeinsam für alle Lohndruckerei-Plugins.
registerMarker();

// Shopwares Hauptmenü fragt den Shop-Namen (core.basicInformation) ab; ohne system_config:read antwortet die API
// mit 403, und Shopware zeigt „Fehlende Berechtigungen“ – z. B. für Arbeitsplatz-Benutzer nach dem Login.
// Ohne das Recht gleich Shopwares eigenen Rückfallwert nehmen (DESIGN.md 7.12). Nur einmal für alle Plugins.
if (!window.ldAdminShopNameFix) {
    window.ldAdminShopNameFix = true;
    Shopware.Component.override('sw-admin-menu', {
        methods: {
            loadShopName() {
                if (!Shopware.Service('acl')?.can('system_config:read')) {
                    this.shopName = 'Shopware';

                    return;
                }

                this.$super('loadShopName');
            },
        },
    });
}

// Feste Richtung B. Der Store bleibt mit gleicher Form, damit Plugins, die ihn lesen oder
// ensureLoaded()/setDesign() aufrufen, unverändert laufen; es wird nichts mehr geladen oder gespeichert.
Shopware.Store.register({
    id: STORE_ID,

    state: () => ({
        design: DEFAULT_DESIGN,
        defaultDesign: DEFAULT_DESIGN,
        userDesign: null,
    }),

    actions: {
        ensureLoaded() {
            return Promise.resolve();
        },

        /** Veraltet: Es gibt nur noch Richtung B. */
        setDesign() {
            return Promise.resolve();
        },
    },
});

Shopware.Mixin.register('lv-design', {
    computed: {
        lvDesign() {
            return Shopware.Store.get(STORE_ID).design;
        },

        lvDesignClass() {
            return ['lv-design', `lv-design--${this.lvDesign}`];
        },
    },
});

// Tab-Titel zurücksetzen (DESIGN.md 7.12): Shopwares metaInfo() setzt nur document.title und stellt beim Verlassen
// nichts zurück; Seiten ohne eigenes metaInfo behielten sonst den alten Titel (z. B. „Datenprüfung“). Das Mixin merkt
// sich den Titel vor der Seite und setzt ihn beim Verlassen zurück, sofern er noch der eigene ist. Für jede Seite mit
// metaInfo: mixins: [Shopware.Mixin.getByName('lv-page-title')]. lv-workspace-frame nutzt es schon.
const previousTitles = new WeakMap();
Shopware.Mixin.register('lv-page-title', {
    beforeCreate() {
        previousTitles.set(this, document.title);
    },

    beforeUnmount() {
        const own = typeof this.$options.metaInfo === 'function' ? this.$options.metaInfo.call(this)?.title : null;
        if (own && document.title === own && previousTitles.has(this)) {
            document.title = previousTitles.get(this);
        }
        previousTitles.delete(this);
    },
});

Shopware.Component.register('lv-design-switch', () => import('./component/design-switch'));
Shopware.Component.register('lv-status', () => import('./component/status'));
Shopware.Component.register('lv-chip', () => import('./component/chip'));
Shopware.Component.register('lv-transport-chip', () => import('./component/transport-chip'));
Shopware.Component.register('lv-tabs', () => import('./component/tabs'));
Shopware.Component.register('lv-info-card', () => import('./component/info-card'));
Shopware.Component.register('lv-tile-board', () => import('./component/tile-board'));
Shopware.Component.register('lv-picker', () => import('./component/picker'));
Shopware.Component.register('lv-workplace-jump', () => import('./component/workplace-jump'));
// Vollbild-Arbeitsplatz (DESIGN.md 7.12); Routen und Guard: import { registerWorkspace, workspaceRoutes } from './ld-admin-design/workspace'
Shopware.Component.register('lv-workspace-frame', () => import('./component/workspace-frame'));
