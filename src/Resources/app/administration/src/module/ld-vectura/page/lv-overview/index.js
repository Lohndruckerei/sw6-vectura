import { NAV_ITEMS } from '../../constants';

const { Criteria } = Shopware.Data;

const ENTITIES = {
    tariff: 'ld_vectura_tariff',
    zone: 'ld_vectura_zone',
    source: 'ld_vectura_source',
    carrier: 'ld_vectura_carrier',
};

/**
 * Startseite „Versand“: Einrichtungsschritte und Kacheln je Bereich. Kennzahlen zu Erlös, EK und Deckung folgen mit
 * Fahrplan-Schritt 4.
 */
export default {
    template: `
<lv-page :title="$tc('ld-vectura.areas.overview.title')" active="overview">
    <div class="lv-overview lv-content">
        <lv-info-card name="overview" :title="$tc('ld-vectura.overview.info.title')">
            {{ $tc('ld-vectura.overview.info.text') }}
        </lv-info-card>

        <mt-card position-identifier="lv-overview-setup" :title="$tc('ld-vectura.setup.title')">
            <p class="lv-overview__lead">{{ $tc('ld-vectura.setup.text') }}</p>
            <lv-setup-steps />
        </mt-card>

        <div class="lv-tiles lv-overview__tiles">
            <router-link
                v-for="area in areas"
                :key="area.name"
                class="lv-tile"
                :to="{ name: area.route }"
            >
                <div class="lv-tile__top">
                    <span class="lv-sicon"><mt-icon :name="area.icon" size="18px" /></span>
                    <span>
                        <b>{{ $tc('ld-vectura.areas.' + area.name + '.title') }}</b>
                        <small>{{ $tc('ld-vectura.areas.' + area.name + '.description') }}</small>
                    </span>
                </div>
                <div class="lv-tile__meta">
                    <span>{{ $tc('ld-vectura.overview.entries', { count: counts[area.name] ?? '–' }, counts[area.name] ?? 0) }}</span>
                    <span v-if="warnings[area.name]" class="lv-overview__warn">
                        <mt-icon name="regular-exclamation-triangle" size="12px" />
                        {{ $tc('ld-vectura.overview.attention', { count: warnings[area.name] }, warnings[area.name]) }}
                    </span>
                </div>
            </router-link>
        </div>

        <mt-card position-identifier="lv-overview-next" :title="$tc('ld-vectura.overview.nextTitle')">
            <ul class="lv-overview__next">
                <li v-for="key in nextSteps" :key="key">{{ $tc('ld-vectura.overview.next.' + key) }}</li>
            </ul>
        </mt-card>
    </div>
</lv-page>`,

    inject: ['repositoryFactory'],

    data() {
        return { counts: {}, warnings: {} };
    },

    metaInfo() {
        return { title: this.$createTitle() };
    },

    computed: {
        areas() {
            return NAV_ITEMS.filter((item) => item.name !== 'overview');
        },

        nextSteps() {
            return ['grouping', 'cost', 'neutral', 'shipments', 'mailbox', 'logistics'];
        },
    },

    created() {
        this.load();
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
            const attention = {
                tariff: [Criteria.equals('active', true), Criteria.equals('formatTiers.id', null)],
                zone: [Criteria.equals('active', true), Criteria.equals('countries.id', null)],
                source: [Criteria.equals('active', true), Criteria.equals('carriers.id', null)],
                carrier: [Criteria.equals('active', true), Criteria.equals('trackingUrl', null)],
            };

            const names = Object.keys(ENTITIES);
            const [counts, warnings] = await Promise.all([
                Promise.all(names.map((name) => this.total(ENTITIES[name]))),
                Promise.all(names.map((name) => this.total(ENTITIES[name], attention[name]))),
            ]);

            this.counts = Object.fromEntries(names.map((name, index) => [name, counts[index]]));
            this.warnings = Object.fromEntries(names.map((name, index) => [name, warnings[index] || 0]));
        },
    },
};
