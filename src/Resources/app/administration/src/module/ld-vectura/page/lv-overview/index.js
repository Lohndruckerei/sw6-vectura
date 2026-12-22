import { apiClient } from '../../../../ld-admin-design/api';
import { formatPercent } from '../../../../ld-admin-design/format';
import { navTabs } from '../../nav-tabs';
import { NAV_ITEMS } from '../../constants';

const { Criteria } = Shopware.Data;

const ENTITIES = {
    tariff: 'ld_vectura_tariff',
    zone: 'ld_vectura_zone',
    source: 'ld_vectura_source',
    carrier: 'ld_vectura_carrier',
    calendar: 'ld_vectura_calendar',
};

/** Technischer Name der Versandart „Abholung“ (Kern, v0.6.0). */
const PICKUP_METHOD = 'ld_vectura_pickup';

/** Bestellungen, deren Lieferungen noch ausstehen können (abgeschlossene und stornierte zählen nicht). */
const OPEN_ORDER_STATES = ['open', 'in_progress'];

/** Ausbaustand v0.16.0 (KONZEPT 11, UMSETZUNG 7): vorhanden und geplant, Texte unter ld-vectura.overview.roadmap. */
const ROADMAP = {
    done: ['tariffs', 'shipments', 'shippingMail', 'pickup', 'pickupReady', 'logistics'],
    planned: ['schedule', 'cost', 'neutral', 'labels', 'mailbox'],
};

/**
 * Startseite „Versand“: Kopfkarte mit Kennzahlen (DESIGN 7.5), Einrichtungsschritte, Kacheln je Bereich und
 * Ausbaustand. Kennzahlen zu Bestellungen nur mit `order.viewer`, die Deckung der Logistik nur mit `ld_vectura.cost`
 * (Route logistics/suggestions, nie Store-API).
 */
export default {
    mixins: [navTabs],

    template: `
<ldd-page :tabs="lvTabs" :tabs-label="$tc('ld-vectura.general.mainMenuItem')" :title="$tc('ld-vectura.areas.overview.title')" active="overview">
    <div class="lv-overview ldd-content">
        <ldd-view-note
            v-if="!canViewSetup"
            :action="$tc('ld-vectura.overview.noRightAction')"
            :who="$tc('ld-vectura.overview.noRightWho')"
        />
        <ldd-view-note
            v-else-if="!canEditSetup"
            :station="$tc('ld-vectura.overview.noRightStation')"
            :who="$tc('ld-vectura.overview.noRightWho')"
        />
        <template v-if="canViewSetup">
        <div class="ldd-header">
            <span class="ldd-header__icon"><mt-icon name="regular-truck" size="24px" /></span>
            <div class="ldd-header__main">
                <h3 class="ldd-header__title">
                    {{ $tc('ld-vectura.overview.header.title') }}
                    <ldd-status v-if="headerStatus" v-bind="headerStatus" />
                </h3>
                <div class="ldd-header__meta">{{ $tc('ld-vectura.overview.header.subline') }}</div>
            </div>
            <div class="ldd-header__stats">
                <component
                    :is="stat.route ? 'router-link' : 'span'"
                    v-for="stat in stats"
                    :key="stat.key"
                    v-tooltip="$tc('ld-vectura.overview.kpi.' + stat.key + 'Help')"
                    class="ldd-header__stat"
                    :class="{ 'is--warn': stat.warn }"
                    :to="stat.route ? { name: stat.route } : undefined"
                >
                    <b>{{ stat.value ?? '–' }}</b>
                    {{ $tc('ld-vectura.overview.kpi.' + stat.key, stat.params ?? {}, 0) }}
                </component>
            </div>
        </div>

        <p v-if="noData" class="lv-overview__lead">{{ $tc('ld-vectura.overview.noData') }}</p>

        <ldd-info-card name="overview" :title="$tc('ld-vectura.overview.info.title')">
            {{ $tc('ld-vectura.overview.info.text') }}
        </ldd-info-card>

        <mt-card position-identifier="lv-overview-setup" :title="$tc('ld-vectura.setup.title')">
            <p class="lv-overview__lead">{{ $tc('ld-vectura.setup.text') }}</p>
            <lv-setup-steps />
        </mt-card>

        <div class="lv-overview__tiles">
            <router-link
                v-for="area in areas"
                :key="area.name"
                class="lv-overview__tile"
                :to="{ name: area.route }"
            >
                <div class="lv-overview__tile-top">
                    <span class="ldd-sicon"><mt-icon :name="area.icon" size="18px" /></span>
                    <span>
                        <b>{{ $tc('ld-vectura.areas.' + area.name + '.title') }}</b>
                        <small>{{ $tc('ld-vectura.areas.' + area.name + '.description') }}</small>
                    </span>
                </div>
                <div class="lv-overview__tile-meta">
                    <span v-if="entityAreas.includes(area.name)">{{ $tc('ld-vectura.overview.entries', { count: counts[area.name] ?? '–' }, counts[area.name] ?? 0) }}</span>
                    <span v-else>{{ $tc('ld-vectura.overview.tool') }}</span>
                    <span v-if="warnings[area.name]" class="lv-overview__warn">
                        <mt-icon name="regular-exclamation-triangle" size="12px" />
                        {{ $tc('ld-vectura.overview.attention', { count: warnings[area.name] }, warnings[area.name]) }}
                    </span>
                </div>
            </router-link>
        </div>

        <mt-card position-identifier="lv-overview-roadmap" :title="$tc('ld-vectura.overview.roadmap.title')">
            <p class="lv-overview__lead">{{ $tc('ld-vectura.overview.roadmap.text') }}</p>
            <div class="lv-roadmap">
                <section v-for="(keys, group) in roadmap" :key="group" class="lv-roadmap__group">
                    <h4 class="lv-roadmap__heading">{{ $tc('ld-vectura.overview.roadmap.' + group + 'Title') }}</h4>
                    <ul class="lv-roadmap__list">
                        <li v-for="key in keys" :key="key" class="lv-roadmap__item">
                            <ldd-status
                                :state="group === 'done' ? 'ok' : 'off'"
                                :label="$tc('ld-vectura.overview.roadmap.' + group)"
                            />
                            <span>{{ $tc('ld-vectura.overview.roadmap.items.' + key) }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </mt-card>
        </template>
    </div>
</ldd-page>`,

    inject: ['repositoryFactory', 'acl'],

    data() {
        return {
            counts: {},
            warnings: {},
            active: {},
            shipments: null,
            openDeliveries: null,
            openPickups: null,
            coverage: null,
            isLoading: true,
        };
    },

    metaInfo() {
        return { title: this.$createTitle() };
    },

    computed: {
        areas() {
            return NAV_ITEMS.filter((item) => item.name !== 'overview');
        },

        roadmap() {
            return ROADMAP;
        },

        // Bereiche mit Einträgen; der Terminrechner ist ein Werkzeug ohne eigene Daten
        entityAreas() {
            return Object.keys(ENTITIES);
        },

        // Alle Zählungen fehlgeschlagen: meist fehlt das Leserecht auf die Entitäten
        noData() {
            return !this.isLoading && Object.values(this.counts).length > 0 && Object.values(this.counts).every((count) => count === null);
        },

        canViewSetup() {
            return this.acl.can('ld_vectura.setup_view');
        },

        canEditSetup() {
            return this.acl.can('ld_vectura.editor');
        },

        canSeeOrders() {
            return this.acl.can('order.viewer');
        },

        canSeeCost() {
            return this.acl.can('ld_vectura.cost');
        },

        incomplete() {
            return Object.values(this.warnings).reduce((sum, value) => sum + (value || 0), 0);
        },

        headerStatus() {
            if (this.isLoading) {
                return null;
            }
            if (this.incomplete > 0) {
                return {
                    state: 'warn',
                    label: this.$tc('ld-vectura.overview.header.incomplete', { count: this.incomplete }, this.incomplete),
                };
            }

            return { state: 'ok', label: this.$tc('ld-vectura.overview.header.complete') };
        },

        /** Kennzahlen der Kopfkarte: Schlüssel = Snippet unter ld-vectura.overview.kpi (mit Hilfetext `<key>Help`). */
        stats() {
            const stats = [
                {
                    key: 'tariffs',
                    value: this.active.tariff,
                    params: { total: this.counts.tariff ?? '–' },
                    route: 'ld.vectura.tariff',
                    warn: this.active.tariff === 0,
                },
                {
                    key: 'sources',
                    value: this.active.source,
                    params: { total: this.counts.source ?? '–' },
                    route: 'ld.vectura.source',
                    warn: this.active.source === 0,
                },
                { key: 'shipments', value: this.shipments },
            ];

            if (this.canSeeOrders) {
                stats.push(
                    { key: 'openDeliveries', value: this.openDeliveries, route: 'sw.order.index' },
                    { key: 'openPickups', value: this.openPickups, route: 'sw.order.index' },
                );
            }

            if (this.canSeeCost) {
                stats.push({
                    key: 'coverage',
                    value: this.coverage ? this.percent(this.coverage.value) : null,
                    warn: !!this.coverage && this.coverage.value < this.coverage.min,
                });
            }

            return stats;
        },
    },

    created() {
        if (this.canViewSetup) {
            this.load();
        } else {
            this.isLoading = false;
        }
    },

    methods: {
        async total(entity, filters = []) {
            const criteria = new Criteria(1, 1);
            criteria.setTotalCountMode(1);
            filters.forEach((filter) => criteria.addFilter(filter));
            try {
                return (await this.repositoryFactory.create(entity).searchIds(criteria)).total;
            } catch {
                return null;
            }
        },

        async load() {
            this.isLoading = true;

            const attention = {
                tariff: [Criteria.equals('active', true), Criteria.equals('formatTiers.id', null)],
                zone: [Criteria.equals('active', true), Criteria.equals('countries.id', null)],
                source: [Criteria.equals('active', true), Criteria.equals('carriers.id', null)],
                carrier: [Criteria.equals('active', true), Criteria.equals('trackingUrl', null)],
            };

            const names = Object.keys(ENTITIES);
            const [counts, warnings, activeTariffs, activeSources] = await Promise.all([
                Promise.all(names.map((name) => this.total(ENTITIES[name]))),
                // Bereiche ohne Prüfregel (Kalender) haben keine Warnungen
                Promise.all(names.map((name) => (attention[name] ? this.total(ENTITIES[name], attention[name]) : 0))),
                this.total(ENTITIES.tariff, [Criteria.equals('active', true)]),
                this.total(ENTITIES.source, [Criteria.equals('active', true)]),
                this.loadShipments(),
                this.canSeeOrders ? this.loadDeliveries() : null,
                this.canSeeCost ? this.loadCoverage() : null,
            ]);

            this.counts = Object.fromEntries(names.map((name, index) => [name, counts[index]]));
            this.warnings = Object.fromEntries(names.map((name, index) => [name, warnings[index] || 0]));
            this.active = { tariff: activeTariffs, source: activeSources };
            this.isLoading = false;
        },

        /** Versandte Sendungen der letzten 7 Tage (stornierte zählen nicht). */
        async loadShipments() {
            const since = new Date(Date.now() - 7 * 24 * 60 * 60 * 1000).toISOString();
            this.shipments = await this.total('ld_vectura_shipment', [
                Criteria.equals('status', 'shipped'),
                Criteria.range('shippedAt', { gte: since }),
            ]);
        },

        /** Offene Shopware-Lieferungen laufender Bestellungen, getrennt nach Versand und Abholung. */
        async loadDeliveries() {
            const base = () => [
                Criteria.equals('stateMachineState.technicalName', 'open'),
                Criteria.equalsAny('order.stateMachineState.technicalName', OPEN_ORDER_STATES),
            ];

            const [deliveries, pickups] = await Promise.all([
                this.total('order_delivery', [
                    ...base(),
                    Criteria.not('AND', [Criteria.equals('shippingMethod.technicalName', PICKUP_METHOD)]),
                ]),
                this.total('order_delivery', [...base(), Criteria.equals('shippingMethod.technicalName', PICKUP_METHOD)]),
            ]);

            this.openDeliveries = deliveries;
            this.openPickups = pickups;
        },

        /** Deckung der Lieferanten-Versandkosten der letzten 3 Monate (Vorgabezeitraum der Route). */
        async loadCoverage() {
            try {
                const data = await apiClient('/_action/ld-vectura').get('/logistics/suggestions');
                const summary = data?.summary;
                this.coverage = summary && summary.costs > 0
                    ? { value: Number(summary.coverage), min: Number(data.corridor?.min ?? 1) }
                    : null;
            } catch {
                this.coverage = null;
            }
        },

        percent(value) {
            return formatPercent(Number(value) * 100, { digits: 0 });
        },
    },
};
