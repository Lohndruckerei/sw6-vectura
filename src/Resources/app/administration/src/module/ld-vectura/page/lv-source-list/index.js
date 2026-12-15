import { navTabs } from '../../nav-tabs';
import { sourceState } from '../../constants';

const { Criteria } = Shopware.Data;

export default {
    mixins: [navTabs],

    template: `
<ldd-entity-list
    privilege-prefix="ld_vectura"
    default-sort="name"
    :tabs="lvTabs"
    entity="ld_vectura_source"
    area="source"
    icon="regular-warehouse"
    snippet="ld-vectura.source"
    detail-route="ld.vectura.sourceDetail"
    create-route="ld.vectura.sourceCreate"
    :title="$tc('ld-vectura.areas.source.title')"
    :columns="columns"
    :filters="filters"
    :associations="['carriers']"
    :subline-of="subline"
    :status-of="status"
>
    <template #column-type="{ item }">
        {{ $tc('ld-vectura.source.types.' + item.type) }}
        <ldd-chip v-if="item.isDefault" class="lv-source-list__default" color="c3" icon="regular-star" :label="$tc('ld-vectura.source.labelIsDefault')" />
    </template>
    <template #column-carriers="{ item }">
        <ldd-chip v-for="carrier in carriersOf(item)" :key="carrier.id" :color="carrier.color" icon="regular-truck" :label="carrier.name" />
        <span v-if="!carriersOf(item).length" class="ldd-muted">–</span>
    </template>
    <template #column-cutoff="{ item }">
        <span v-if="item.cutoff">{{ item.cutoff }}</span>
        <span v-else class="ldd-muted">–</span>
    </template>
    <template #empty-actions><lv-setup-steps :current="source" /></template>
</ldd-entity-list>`,

    computed: {
        filters() {
            return [
                { name: 'all', label: this.$tc('ld-vectura.filter.all') },
                { name: 'active', label: this.$tc('ld-vectura.filter.active'), filters: () => [Criteria.equals('active', true)] },
                {
                    name: 'attention',
                    label: this.$tc('ld-vectura.filter.attention'),
                    filters: () => [
                        Criteria.equals('active', true),
                        Criteria.multi('OR', [
                            Criteria.equals('carriers.id', null),
                            Criteria.multi('AND', [Criteria.equals('type', 'supplier'), Criteria.equals('supplierId', null)]),
                        ]),
                    ],
                },
                { name: 'inactive', label: this.$tc('ld-vectura.filter.inactive'), filters: () => [Criteria.equals('active', false)] },
            ];
        },
    },

    methods: {
        columns() {
            return [
                { property: 'name', label: 'ld-vectura.source.labelName', routerLink: 'ld.vectura.sourceDetail', primary: true, allowResize: true },
                { property: 'active', label: 'ld-vectura.general.columnStatus', allowResize: true },
                { property: 'type', label: 'ld-vectura.source.labelType', allowResize: true },
                { property: 'carriers', label: 'ld-vectura.source.labelCarriers', sortable: false, allowResize: true },
                { property: 'cutoff', label: 'ld-vectura.source.labelCutoff', allowResize: true },
            ];
        },

        subline(item) {
            return this.$tc(`ld-vectura.source.types.${item.type}`);
        },

        status(item) {
            const { state, key } = sourceState(item);
            return { state, label: this.$tc(key) };
        },

        carriersOf(item) {
            return [...(item.carriers ?? [])];
        },
    },
};
