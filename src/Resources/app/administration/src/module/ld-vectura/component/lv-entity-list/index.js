const { Mixin } = Shopware;
const { Criteria } = Shopware.Data;

/**
 * Gemeinsame Listenseite der Vectura-Bereiche (DESIGN.md 7.7, Muster Mensura lm-entity-list):
 * A = nur Liste, B = Filterchips, C = Kennzahlen als Filter + Kacheln/Liste; Erklärkarte, Löschen, leere Zustände
 * mit Einrichtungsschritten.
 *
 * Spalten-Inhalte über Slots `column-<property>` (an sw-entity-listing durchgereicht), Kachel-Inhalt über `tile`.
 * Texte unter `<snippet>`: placeholderSearch, buttonAdd, emptyTitle, emptySubline, confirmDelete, deleteError,
 * info.title, info.text.
 */
export default {
    template: `
<lv-page :title="title" :active="area" :amount="isLoading ? null : total">
    <template #search-bar>
        <sw-search-bar :initial-search-type="entity" :placeholder="$tc(snippet + '.placeholderSearch')" :initial-search="term" @search="onSearch" />
    </template>

    <template #actions>
        <mt-button
            v-tooltip.bottom="{ message: $tc('sw-privileges.tooltip.warning'), disabled: acl.can('ld_vectura.creator'), showOnDisabledElements: true }"
            :disabled="!acl.can('ld_vectura.creator') || undefined"
            variant="primary"
            size="default"
            @click="$router.push({ name: createRoute })"
        >
            {{ $tc(snippet + '.buttonAdd') }}
        </mt-button>
    </template>

    <div class="lv-list lv-content">
        <lv-info-card :name="area" :title="$tc(snippet + '.info.title')">
            {{ $tc(snippet + '.info.text') }}
        </lv-info-card>

        <div v-if="lvDesign === 'c'" class="lv-kpis">
            <button
                v-for="kpi in kpiItems"
                :key="kpi.name"
                type="button"
                class="lv-kpi"
                :class="['lv-kpi--' + kpi.variant, { 'is--active': filter === kpi.name && kpi.name !== 'all' }]"
                :aria-pressed="filter === kpi.name ? 'true' : 'false'"
                @click="setFilter(kpi.name)"
            >
                <mt-icon :name="kpi.icon" size="20px" />
                <span><b>{{ kpi.count }}</b><small>{{ kpi.label }}</small></span>
            </button>
        </div>

        <div v-if="lvDesign === 'b'" class="lv-filters" role="group">
            <button
                v-for="item in filterItems"
                :key="item.name"
                type="button"
                class="lv-filter"
                :class="{ 'is--active': filter === item.name }"
                :aria-pressed="filter === item.name ? 'true' : 'false'"
                @click="setFilter(item.name)"
            >
                {{ item.label }}
                <b v-if="item.count !== null">{{ item.count }}</b>
            </button>
        </div>

        <div v-if="lvDesign === 'c'" class="lv-toolbar">
            <span class="lv-muted">{{ currentFilterLabel }}</span>
            <div class="lv-seg">
                <button v-tooltip="$tc('ld-vectura.general.viewTiles')" type="button" :class="{ 'is--active': tileView }" :aria-label="$tc('ld-vectura.general.viewTiles')" :aria-pressed="tileView ? 'true' : 'false'" @click="tileView = true">
                    <mt-icon name="regular-view-grid" size="15px" />
                </button>
                <button v-tooltip="$tc('ld-vectura.general.viewList')" type="button" :class="{ 'is--active': !tileView }" :aria-label="$tc('ld-vectura.general.viewList')" :aria-pressed="!tileView ? 'true' : 'false'" @click="tileView = false">
                    <mt-icon name="regular-list" size="15px" />
                </button>
            </div>
        </div>

        <template v-if="showTiles && total > 0">
            <sw-skeleton v-if="isLoading" />
            <div v-else class="lv-tiles">
                <router-link
                    v-for="item in items"
                    :key="item.id"
                    class="lv-tile"
                    :class="{ 'is--inactive': item.active === false }"
                    :to="{ name: detailRoute, params: { id: item.id } }"
                >
                    <div class="lv-tile__top">
                        <span class="lv-sicon" :class="{ 'is--off': item.active === false }"><mt-icon :name="icon" size="18px" /></span>
                        <span><b>{{ item.name }}</b><small>{{ sublineOf(item) }}</small></span>
                        <lv-status v-if="statusOf" class="lv-tile__status" v-bind="statusOf(item)" />
                    </div>
                    <slot name="tile" :item="item" />
                </router-link>
            </div>
            <sw-pagination :page="page" :limit="limit" :total="total" :total-visible="7" @page-change="onPageChange" />
        </template>

        <sw-entity-listing
            v-if="!showTiles"
            :detail-route="detailRoute"
            :identifier="'lv-' + area + '-list'"
            :is-loading="isLoading"
            :columns="columnList"
            :repository="repository"
            :items="items"
            :criteria-limit="limit"
            :sort-by="currentSortBy"
            :sort-direction="sortDirection"
            :disable-data-fetching="true"
            :allow-inline-edit="false"
            :allow-edit="acl.can('ld_vectura.editor') || undefined"
            :allow-delete="acl.can('ld_vectura.deleter') || undefined"
            :show-selections="acl.can('ld_vectura.deleter') || undefined"
            @update-records="updateTotal"
            @page-change="onPageChange"
            @column-sort="onSortColumn"
        >
            <template v-if="lvDesign !== 'a'" #column-name="{ item }">
                <div class="lv-namecell">
                    <span class="lv-sicon" :class="{ 'is--off': item.active === false }"><mt-icon :name="icon" size="16px" /></span>
                    <span>
                        <router-link :to="{ name: detailRoute, params: { id: item.id } }">{{ item.name }}</router-link>
                        <small>{{ sublineOf(item) }}</small>
                    </span>
                </div>
            </template>
            <template v-if="statusOf" #column-active="{ item }">
                <lv-status v-if="lvDesign !== 'a'" v-bind="statusOf(item)" />
                <mt-icon v-else-if="item.active" name="regular-checkmark-xs" size="16px" class="is--active" />
                <mt-icon v-else name="regular-times-s" size="16px" class="is--inactive" />
            </template>
            <template v-for="name in columnSlots" :key="name" #[name]="scope">
                <slot :name="name" v-bind="scope" />
            </template>
            <template #actions="{ item }">
                <!-- Nur-Ansehen-Rollen öffnen die Detailseite schreibgeschützt („Ansehen“ statt gesperrtem „Bearbeiten“) -->
                <sw-context-menu-item @click="$router.push({ name: detailRoute, params: { id: item.id } })">
                    {{ acl.can('ld_vectura.editor') ? $tc('global.default.edit') : $tc('ld-vectura.general.view') }}
                </sw-context-menu-item>
                <sw-context-menu-divider />
                <sw-context-menu-item variant="danger" :disabled="!acl.can('ld_vectura.deleter') || undefined" @click="deleteItem = item">
                    {{ $tc('global.default.delete') }}
                </sw-context-menu-item>
            </template>
        </sw-entity-listing>

        <sw-empty-state v-if="!isLoading && !total && term" :title="$tc('ld-vectura.general.noResultsTitle')" :subline="$tc('ld-vectura.general.noResultsSubline', { term }, 0)" icon="regular-search" :absolute="false" />
        <sw-empty-state v-else-if="!isLoading && !total && filter !== 'all'" :title="$tc('ld-vectura.general.emptyFilterTitle')" :subline="$tc('ld-vectura.general.emptyFilterSubline')" icon="regular-filter" :absolute="false" />
        <sw-empty-state v-else-if="!isLoading && !total" :title="$tc(snippet + '.emptyTitle')" :subline="$tc(snippet + '.emptySubline')" :icon="icon" :absolute="false">
            <template #actions>
                <div class="lv-list__empty-actions">
                    <mt-button variant="primary" :disabled="!acl.can('ld_vectura.creator') || undefined" @click="$router.push({ name: createRoute })">
                        {{ $tc(snippet + '.buttonAdd') }}
                    </mt-button>
                    <lv-setup-steps :current="area" />
                </div>
            </template>
        </sw-empty-state>

        <sw-modal v-if="deleteItem" :title="$tc('global.default.warning')" variant="small" @modal-close="deleteItem = null">
            <p>{{ $tc(snippet + '.confirmDelete', { name: deleteItem.name }, 0) }}</p>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="deleteItem = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="critical" @click="confirmDelete">{{ $tc('global.default.delete') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</lv-page>`,

    inject: ['repositoryFactory', 'acl'],

    mixins: [Mixin.getByName('listing'), Mixin.getByName('notification'), Mixin.getByName('lv-design')],

    props: {
        entity: { type: String, required: true },
        area: { type: String, required: true },
        title: { type: String, required: true },
        icon: { type: String, required: true },
        snippet: { type: String, required: true },
        detailRoute: { type: String, required: true },
        createRoute: { type: String, required: true },
        /** (design) => Spaltenliste für sw-entity-listing; erste Spalte name, Status in Spalte active */
        columns: { type: Function, required: true },
        /** [{ name, label, icon, variant, filters: () => [Criteria…] }] – erster Eintrag „all“ */
        filters: { type: Array, required: true },
        associations: { type: Array, required: false, default: () => [] },
        defaultSort: { type: String, required: false, default: 'name' },
        sublineOf: { type: Function, required: false, default: () => '' },
        statusOf: { type: Function, required: false, default: null },
    },

    data() {
        return {
            items: null,
            isLoading: true,
            sortBy: this.defaultSort,
            sortDirection: 'ASC',
            total: 0,
            filter: 'all',
            counts: {},
            tileView: true,
            deleteItem: null,
        };
    },

    computed: {
        repository() {
            return this.repositoryFactory.create(this.entity);
        },

        columnList() {
            return this.columns(this.lvDesign);
        },

        columnSlots() {
            return Object.keys(this.$slots).filter((name) => name.startsWith('column-'));
        },

        criteria() {
            const criteria = new Criteria(this.page, this.limit);
            criteria.setTerm(this.term);
            criteria.addSorting(Criteria.sort(this.sortBy, this.sortDirection, this.naturalSorting));
            this.associations.forEach((association) => criteria.addAssociation(association));
            this.filtersFor(this.lvDesign === 'a' ? 'all' : this.filter).forEach((filter) => criteria.addFilter(filter));

            return criteria;
        },

        filterItems() {
            return this.filters.map((item) => ({ name: item.name, label: item.label, count: this.counts[item.name] ?? null }));
        },

        kpiItems() {
            return this.filters.map((item) => ({ ...item, count: this.counts[item.name] ?? '–' }));
        },

        currentFilterLabel() {
            return this.filters.find((item) => item.name === this.filter)?.label ?? '';
        },

        showTiles() {
            return this.lvDesign === 'c' && this.tileView;
        },
    },

    watch: {
        lvDesign() {
            this.filter = 'all';
            this.getList();
        },
    },

    methods: {
        async getList() {
            this.isLoading = true;
            try {
                const result = await this.repository.search(this.criteria);
                this.items = result;
                this.total = result.total;
            } finally {
                this.isLoading = false;
            }
            if (this.lvDesign !== 'a') {
                this.loadCounts();
            }
        },

        filtersFor(name) {
            return this.filters.find((item) => item.name === name)?.filters?.() ?? [];
        },

        async loadCounts() {
            const entries = await Promise.all(this.filters.map(async (item) => {
                const criteria = new Criteria(1, 1);
                criteria.setTerm(this.term);
                criteria.setTotalCountMode(1);
                (item.filters?.() ?? []).forEach((filter) => criteria.addFilter(filter));
                try {
                    return [item.name, (await this.repository.searchIds(criteria)).total];
                } catch {
                    return [item.name, null];
                }
            }));
            this.counts = Object.fromEntries(entries);
        },

        setFilter(name) {
            this.filter = this.filter === name && name !== 'all' ? 'all' : name;
            this.page = 1;
            this.getList();
        },

        updateTotal({ total }) {
            this.total = total;
        },

        async confirmDelete() {
            const item = this.deleteItem;
            this.deleteItem = null;
            try {
                await this.repository.delete(item.id, Shopware.Context.api);
                this.createNotificationSuccess({ message: this.$tc('ld-vectura.general.deleted') });
                this.getList();
            } catch {
                this.createNotificationError({ message: this.$tc(`${this.snippet}.deleteError`) });
            }
        },
    },
};
