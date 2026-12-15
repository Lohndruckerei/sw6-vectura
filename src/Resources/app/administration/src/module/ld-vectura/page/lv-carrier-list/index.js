import { navTabs } from '../../nav-tabs';
import { carrierState } from '../../constants';

const { Criteria } = Shopware.Data;

export default {
    mixins: [navTabs],

    template: `
<ldd-entity-list
    privilege-prefix="ld_vectura"
    default-sort="name"
    :tabs="lvTabs"
    entity="ld_vectura_carrier"
    area="carrier"
    icon="regular-truck"
    snippet="ld-vectura.carrier"
    detail-route="ld.vectura.carrierDetail"
    create-route="ld.vectura.carrierCreate"
    :title="$tc('ld-vectura.areas.carrier.title')"
    :columns="columns"
    :filters="filters"
    :subline-of="(item) => item.code"
    :status-of="status"
>
    <template #column-color="{ item }">
        <ldd-chip :color="item.color" icon="regular-truck" :label="item.name" />
    </template>
    <template #column-trackingUrl="{ item }">
        <span v-if="item.trackingUrl" class="lv-carrier-list__url">{{ item.trackingUrl }}</span>
        <span v-else class="ldd-muted">–</span>
    </template>
    <template #empty-actions><lv-setup-steps :current="carrier" /></template>
</ldd-entity-list>`,

    computed: {
        filters() {
            return [
                { name: 'all', label: this.$tc('ld-vectura.filter.all') },
                { name: 'active', label: this.$tc('ld-vectura.filter.active'), filters: () => [Criteria.equals('active', true)] },
                {
                    name: 'attention',
                    label: this.$tc('ld-vectura.carrier.filterNoTracking'),
                    filters: () => [
                        Criteria.equals('active', true),
                        Criteria.multi('OR', [Criteria.equals('trackingUrl', null), Criteria.equals('trackingUrl', '')]),
                    ],
                },
                { name: 'inactive', label: this.$tc('ld-vectura.filter.inactive'), filters: () => [Criteria.equals('active', false)] },
            ];
        },
    },

    methods: {
        columns() {
            return [
                { property: 'name', label: 'ld-vectura.carrier.labelName', routerLink: 'ld.vectura.carrierDetail', primary: true, allowResize: true },
                { property: 'active', label: 'ld-vectura.general.columnStatus', allowResize: true },
                { property: 'code', label: 'ld-vectura.carrier.labelCode', allowResize: true },
                { property: 'color', label: 'ld-vectura.carrier.labelColor', allowResize: true },
                { property: 'trackingUrl', label: 'ld-vectura.carrier.labelTrackingUrl', allowResize: true },
            ];
        },

        status(item) {
            const { state, key } = carrierState(item);
            return { state, label: this.$tc(key) };
        },
    },
};
