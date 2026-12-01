import { sourceState } from '../../constants';

const { Criteria } = Shopware.Data;

export default {
    template: `
<lv-entity-list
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
        <lv-chip v-if="item.isDefault" class="lv-source-list__default" color="c3" icon="regular-star" :label="$tc('ld-vectura.source.labelIsDefault')" />
    </template>
    <template #column-carriers="{ item }">
        <lv-chip v-for="carrier in carriersOf(item)" :key="carrier.id" :color="carrier.color" icon="regular-truck" :label="carrier.name" />
        <span v-if="!carriersOf(item).length" class="lv-muted">–</span>
    </template>
    <template #column-cutoff="{ item }">
        <span v-if="item.cutoff">{{ item.cutoff }}</span>
        <span v-else class="lv-muted">–</span>
    </template>
    <template #tile="{ item }">
        <div>
            <lv-chip v-for="carrier in carriersOf(item)" :key="carrier.id" :color="carrier.color" icon="regular-truck" :label="carrier.name" />
        </div>
        <div class="lv-tile__meta">
            <span v-if="item.cutoff">{{ $tc('ld-vectura.source.labelCutoff') }}: {{ item.cutoff }}</span>
            <span v-if="item.isDefault">{{ $tc('ld-vectura.source.labelIsDefault') }}</span>
        </div>
    </template>
</lv-entity-list>`,

    computed: {
        filters() {
            return [
                { name: 'all', label: this.$tc('ld-vectura.filter.all'), icon: 'regular-warehouse', variant: 'all' },
                { name: 'active', label: this.$tc('ld-vectura.filter.active'), icon: 'regular-checkmark-s', variant: 'ok', filters: () => [Criteria.equals('active', true)] },
                {
                    name: 'attention',
                    label: this.$tc('ld-vectura.filter.attention'),
                    icon: 'regular-exclamation-triangle',
                    variant: 'warn',
                    filters: () => [
                        Criteria.equals('active', true),
                        Criteria.multi('OR', [
                            Criteria.equals('carriers.id', null),
                            Criteria.multi('AND', [Criteria.equals('type', 'supplier'), Criteria.equals('supplierId', null)]),
                        ]),
                    ],
                },
                { name: 'inactive', label: this.$tc('ld-vectura.filter.inactive'), icon: 'regular-ban', variant: 'off', filters: () => [Criteria.equals('active', false)] },
            ];
        },
    },

    methods: {
        columns(design) {
            return [
                { property: 'name', label: 'ld-vectura.source.labelName', routerLink: 'ld.vectura.sourceDetail', primary: true, allowResize: true },
                { property: 'active', label: design === 'a' ? 'ld-vectura.general.columnActive' : 'ld-vectura.general.columnStatus', allowResize: true, align: design === 'a' ? 'center' : 'left' },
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
