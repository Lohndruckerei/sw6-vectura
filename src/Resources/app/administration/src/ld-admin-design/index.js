/* GENERIERT aus ld-admin-design 1.4.0 (bc12432) – nicht hier ändern, sondern in ~/projekte/sw6-entwicklung-lohndruckerei/ld-admin-design/vorlage und ./sync.sh ausführen. */
/**
 * Lohndruckerei Admin-Design (Richtung B · Druckbogen) für LdVectura.
 *
 * Komponenten nutzen das Mixin `lv-design` (`lvDesign`, `lvDesignClass`) und setzen
 * `lvDesignClass` an ihr Wurzelelement. `lvDesign` ist immer 'b'; die Wahl A/B/C über
 * `LdVectura.config.adminDesign` und user_config `ld-vectura.admin-design` gibt es nicht mehr.
 * Bausteine: lv-design-switch (nur noch „Markieren“), lv-status, lv-chip, lv-transport-chip,
 * lv-tabs, lv-info-card, lv-tile-board, lv-picker, lv-workspace-frame (mit workspace.js); Klassen siehe design.scss und DESIGN.md.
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

Shopware.Component.register('lv-design-switch', () => import('./component/design-switch'));
Shopware.Component.register('lv-status', () => import('./component/status'));
Shopware.Component.register('lv-chip', () => import('./component/chip'));
Shopware.Component.register('lv-transport-chip', () => import('./component/transport-chip'));
Shopware.Component.register('lv-tabs', () => import('./component/tabs'));
Shopware.Component.register('lv-info-card', () => import('./component/info-card'));
Shopware.Component.register('lv-tile-board', () => import('./component/tile-board'));
Shopware.Component.register('lv-picker', () => import('./component/picker'));
// Vollbild-Arbeitsplatz (DESIGN.md 7.12); Routen und Guard: import { registerWorkspace, workspaceRoutes } from './ld-admin-design/workspace'
Shopware.Component.register('lv-workspace-frame', () => import('./component/workspace-frame'));
