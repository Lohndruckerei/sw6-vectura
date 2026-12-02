import { formatMoney, tariffState } from '../../constants';

const { Criteria } = Shopware.Data;

export default {
    template: `
<lv-entity-list
    entity="ld_vectura_tariff"
    area="tariff"
    icon="regular-euro"
    snippet="ld-vectura.tariff"
    detail-route="ld.vectura.tariffDetail"
    create-route="ld.vectura.tariffCreate"
    :title="$tc('ld-vectura.areas.tariff.title')"
    :columns="columns"
    :filters="filters"
    :associations="['zone', 'shippingMethod', 'formatTiers']"
    :subline-of="subline"
    :status-of="status"
>
    <template #column-basePrice="{ item }">
        <span class="lv-num">{{ money(item.basePrice) }}</span>
    </template>
    <template #column-freeFrom="{ item }">
        <span v-if="item.freeFrom" class="lv-num">{{ money(item.freeFrom) }}</span>
        <span v-else class="lv-muted">–</span>
    </template>
    <template #column-formatTiers="{ item }">
        <span v-if="item.formatTiers && item.formatTiers.length">{{ $tc('ld-vectura.tariff.tierCount', { count: item.formatTiers.length }, item.formatTiers.length) }}</span>
        <span v-else class="lv-muted">{{ $tc('ld-vectura.tariff.noTiers') }}</span>
    </template>
    <template #tile="{ item }">
        <div class="lv-tile__meta">
            <span>{{ $tc('ld-vectura.tariff.labelBasePrice') }}: {{ money(item.basePrice) }}</span>
            <span>{{ $tc('ld-vectura.tariff.tierCount', { count: (item.formatTiers || []).length }, (item.formatTiers || []).length) }}</span>
        </div>
    </template>
</lv-entity-list>`,

    computed: {
        filters() {
            return [
                { name: 'all', label: this.$tc('ld-vectura.filter.all'), icon: 'regular-euro', variant: 'all' },
                { name: 'active', label: this.$tc('ld-vectura.filter.active'), icon: 'regular-checkmark-s', variant: 'ok', filters: () => [Criteria.equals('active', true)] },
                {
                    name: 'attention',
                    label: this.$tc('ld-vectura.tariff.filterNoTiers'),
                    icon: 'regular-exclamation-triangle',
                    variant: 'warn',
                    filters: () => [Criteria.equals('active', true), Criteria.equals('formatTiers.id', null)],
                },
                { name: 'inactive', label: this.$tc('ld-vectura.filter.inactive'), icon: 'regular-ban', variant: 'off', filters: () => [Criteria.equals('active', false)] },
            ];
        },
    },

    methods: {
        columns(design) {
            return [
                { property: 'name', label: 'ld-vectura.tariff.labelName', routerLink: 'ld.vectura.tariffDetail', primary: true, allowResize: true },
                { property: 'active', label: design === 'a' ? 'ld-vectura.general.columnActive' : 'ld-vectura.general.columnStatus', allowResize: true, align: design === 'a' ? 'center' : 'left' },
                { property: 'basePrice', label: 'ld-vectura.tariff.labelBasePrice', align: 'right', allowResize: true },
                { property: 'freeFrom', label: 'ld-vectura.tariff.labelFreeFrom', align: 'right', allowResize: true },
                { property: 'formatTiers', label: 'ld-vectura.tariff.tabs.tiers', sortable: false, allowResize: true },
            ];
        },

        subline(item) {
            const zone = item.zone?.name ?? '–';
            const method = item.shippingMethod?.translated?.name ?? item.shippingMethod?.name ?? '–';

            return `${zone} · ${method}`;
        },

        status(item) {
            const { state, key } = tariffState(item);
            return { state, label: this.$tc(key) };
        },

        money(value) {
            return formatMoney(value);
        },
    },
};
