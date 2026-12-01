import { zoneState } from '../../constants';

const { Criteria } = Shopware.Data;

export default {
    template: `
<lv-entity-list
    entity="ld_vectura_zone"
    area="zone"
    icon="regular-map-marker"
    snippet="ld-vectura.zone"
    detail-route="ld.vectura.zoneDetail"
    create-route="ld.vectura.zoneCreate"
    :title="$tc('ld-vectura.areas.zone.title')"
    :columns="columns"
    :filters="filters"
    :associations="['countries']"
    :subline-of="subline"
    :status-of="status"
>
    <template #column-countries="{ item }">
        <span v-if="item.countries && item.countries.length">{{ countryNames(item) }}</span>
        <span v-else class="lv-muted">–</span>
    </template>
    <template #column-zipPatterns="{ item }">
        <span v-if="item.zipPatterns && item.zipPatterns.length">{{ $tc('ld-vectura.zone.zipCount', { count: item.zipPatterns.length }, item.zipPatterns.length) }}</span>
        <span v-else class="lv-muted">{{ $tc('ld-vectura.zone.wholeCountry') }}</span>
    </template>
    <template #tile="{ item }">
        <div class="lv-tile__meta">
            <span>{{ countryNames(item) || '–' }}</span>
            <span>{{ $tc('ld-vectura.zone.labelPriority') }}: {{ item.priority }}</span>
        </div>
    </template>
</lv-entity-list>`,

    methods: {
        columns(design) {
            const name = { property: 'name', label: 'ld-vectura.zone.labelName', routerLink: 'ld.vectura.zoneDetail', primary: true, allowResize: true };
            return [
                name,
                { property: 'active', label: design === 'a' ? 'ld-vectura.general.columnActive' : 'ld-vectura.general.columnStatus', allowResize: true, align: design === 'a' ? 'center' : 'left' },
                { property: 'countries', label: 'ld-vectura.zone.labelCountries', sortable: false, allowResize: true },
                { property: 'zipPatterns', label: 'ld-vectura.zone.labelZipPatterns', sortable: false, allowResize: true },
                { property: 'priority', label: 'ld-vectura.zone.labelPriority', align: 'right', allowResize: true },
            ];
        },

        subline(item) {
            return `${this.$tc('ld-vectura.zone.labelPriority')} ${item.priority}`;
        },

        status(item) {
            const { state, key } = zoneState(item);
            return { state, label: this.$tc(key) };
        },

        countryNames(item) {
            return [...(item.countries ?? [])].map((country) => country.translated?.name ?? country.name).join(', ');
        },
    },

    computed: {
        filters() {
            return [
                { name: 'all', label: this.$tc('ld-vectura.filter.all'), icon: 'regular-map-marker', variant: 'all' },
                { name: 'active', label: this.$tc('ld-vectura.filter.active'), icon: 'regular-checkmark-s', variant: 'ok', filters: () => [Criteria.equals('active', true)] },
                {
                    name: 'attention',
                    label: this.$tc('ld-vectura.zone.filterNoCountry'),
                    icon: 'regular-exclamation-triangle',
                    variant: 'warn',
                    filters: () => [Criteria.equals('active', true), Criteria.equals('countries.id', null)],
                },
                { name: 'inactive', label: this.$tc('ld-vectura.filter.inactive'), icon: 'regular-ban', variant: 'off', filters: () => [Criteria.equals('active', false)] },
            ];
        },
    },
};
