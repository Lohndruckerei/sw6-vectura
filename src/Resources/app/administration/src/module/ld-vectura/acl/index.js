/**
 * Rechte für Vectura, freigegeben je Rolle unter Einstellungen → Benutzer & Rechte → Rollen.
 *
 * Bereich „Vectura (Versand)“ (Ansehen/Bearbeiten/Anlegen/Löschen, Schlüssel `ld_vectura`): Zonen, Carrier,
 * Versandquellen, Kalender und Produktionszeiten – nur Stammdaten und Kundenpreise. Der Terminrechner (Admin-API
 * schedule) braucht nur Ansehen (`ld_vectura_source:read`). Zusätzliche Rechte (`ld_vectura.<recht>`):
 * - cost   Einkaufskosten (EK-Regeln, Schnappschuss, Deckung) – Entities folgen mit Fahrplan-Schritt 4, serverseitig
 *          geschützt, nie in der Store-API
 * - admin  Postfach-Zugang und Plugin-Einstellungen (Fahrplan-Schritt 6)
 */
const MASTER_DATA = [
    'ld_vectura_zone',
    'ld_vectura_carrier',
    'ld_vectura_source',
    'ld_vectura_tariff',
    // Termine: Kalender (Arbeitstage, Feiertage) der Versandquellen
    'ld_vectura_calendar',
];

/** Unterdaten, die beim Bearbeiten einer Detailseite entstehen oder entfernt werden (Länder, Carrier, Staffelstufen). */
const MAPPINGS = [
    'ld_vectura_zone_country',
    'ld_vectura_source_carrier',
    'ld_vectura_format_tier',
    // Produktionszeiten einer Versandquelle (Reiter „Termine“), gespeichert mit der Quelle
    'ld_vectura_production_profile',
];

const privileges = (entities, ...actions) => entities.flatMap((entity) => actions.map((action) => `${entity}:${action}`));

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'permissions',
    parent: null,
    key: 'ld_vectura',
    roles: {
        viewer: {
            privileges: [
                ...privileges([...MASTER_DATA, ...MAPPINGS], 'read'),
                // Sendungen an der Bestellung (Anlegen und Storno laufen über die Vectura-API mit dem Bestell-Recht)
                'ld_vectura_shipment:read',
                // Schadensfälle „Transportschaden“ (sendungen.md 7); „Als gemeldet markieren“ braucht damage (ohne order:update)
                'ld_vectura_damage_report:read',
                'country:read',
                'shipping_method:read',
                // Lieferantenauswahl der Versandquellen (nur wirksam, wenn LieferLotse installiert ist)
                'ld_supplier:read',
                // Terminrechner: Verkaufskanal für Mensuras Einstellungen (Annahmeschluss, Arbeitstage)
                'sales_channel:read',
                'user_config:read',
                'user_config:create',
                'user_config:update',
            ],
            dependencies: ['ld_vectura.setup_view'],
        },
        editor: {
            privileges: [...privileges(MASTER_DATA, 'update'), ...privileges(MAPPINGS, 'create', 'update', 'delete')],
            dependencies: ['ld_vectura.viewer'],
        },
        creator: {
            privileges: privileges(MASTER_DATA, 'create'),
            dependencies: ['ld_vectura.viewer', 'ld_vectura.editor'],
        },
        deleter: {
            privileges: [...privileges(MASTER_DATA, 'delete'), ...privileges(MAPPINGS, 'delete')],
            dependencies: ['ld_vectura.viewer'],
        },
    },
});

Shopware.Service('privileges').addPrivilegeMappingEntry({
    category: 'additional_permissions',
    parent: null,
    key: 'ld_vectura',
    roles: {
        // Einrichtung ansehen (F3, Benutzer 22.12.2026, Ordo-Vertrag 5.29.2): nur lesen, Überblick, Tarife, Zonen, Quellen, Carrier,
        // Kalender und Terminrechner; ohne `viewer` kein Versand-Arbeitsplatz. Ordo vergibt den Schlüssel an jede Rolle mit Arbeitsplatz.
        setup_view: {
            privileges: [
                ...privileges([...MASTER_DATA, ...MAPPINGS], 'read'),
                'country:read',
                'shipping_method:read',
                'ld_supplier:read',
                'sales_channel:read',
                'user_config:read',
                'user_config:create',
                'user_config:update',
            ],
            dependencies: [],
        },
        cost: {
            privileges: [],
            dependencies: ['ld_vectura.viewer'],
        },
        // Sendungen melden und stornieren (sendungen.md 8, ohne `order:update`); Versandart umstellen braucht das eigene Recht `change_shipping_method`
        ship: {
            privileges: [],
            dependencies: ['ld_vectura.viewer'],
        },
        // Versandart einer Bestellung umstellen (Versandkosten werden neu gerechnet, die Änderung steht im Protokoll an der Bestellung); braucht kein `order:update`
        change_shipping_method: {
            privileges: [],
            dependencies: ['ld_vectura.viewer'],
        },
        // Schaden als gemeldet markieren, schmaler als `editor` (sendungen.md 8.1); zusätzlich `order:update`
        damage: {
            privileges: [],
            dependencies: ['ld_vectura.viewer'],
        },
        admin: {
            privileges: ['system_config:read', 'system_config:create', 'system_config:update'],
            dependencies: ['ld_vectura.viewer', 'ld_vectura.editor'],
        },
    },
});
