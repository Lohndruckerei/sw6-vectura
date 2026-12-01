const{Mixin:l}=Shopware,{Criteria:s}=Shopware.Data,r={template:`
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
</lv-page>`,inject:["repositoryFactory","acl"],mixins:[l.getByName("listing"),l.getByName("notification"),l.getByName("lv-design")],props:{entity:{type:String,required:!0},area:{type:String,required:!0},title:{type:String,required:!0},icon:{type:String,required:!0},snippet:{type:String,required:!0},detailRoute:{type:String,required:!0},createRoute:{type:String,required:!0},columns:{type:Function,required:!0},filters:{type:Array,required:!0},associations:{type:Array,required:!1,default:()=>[]},defaultSort:{type:String,required:!1,default:"name"},sublineOf:{type:Function,required:!1,default:()=>""},statusOf:{type:Function,required:!1,default:null}},data(){return{items:null,isLoading:!0,sortBy:this.defaultSort,sortDirection:"ASC",total:0,filter:"all",counts:{},tileView:!0,deleteItem:null}},computed:{repository(){return this.repositoryFactory.create(this.entity)},columnList(){return this.columns(this.lvDesign)},columnSlots(){return Object.keys(this.$slots).filter(e=>e.startsWith("column-"))},criteria(){const e=new s(this.page,this.limit);return e.setTerm(this.term),e.addSorting(s.sort(this.sortBy,this.sortDirection,this.naturalSorting)),this.associations.forEach(t=>e.addAssociation(t)),this.filtersFor(this.lvDesign==="a"?"all":this.filter).forEach(t=>e.addFilter(t)),e},filterItems(){return this.filters.map(e=>({name:e.name,label:e.label,count:this.counts[e.name]??null}))},kpiItems(){return this.filters.map(e=>({...e,count:this.counts[e.name]??"–"}))},currentFilterLabel(){var e;return((e=this.filters.find(t=>t.name===this.filter))==null?void 0:e.label)??""},showTiles(){return this.lvDesign==="c"&&this.tileView}},watch:{lvDesign(){this.filter="all",this.getList()}},methods:{async getList(){this.isLoading=!0;try{const e=await this.repository.search(this.criteria);this.items=e,this.total=e.total}finally{this.isLoading=!1}this.lvDesign!=="a"&&this.loadCounts()},filtersFor(e){var t,i;return((i=(t=this.filters.find(a=>a.name===e))==null?void 0:t.filters)==null?void 0:i.call(t))??[]},async loadCounts(){const e=await Promise.all(this.filters.map(async t=>{var a;const i=new s(1,1);i.setTerm(this.term),i.setTotalCountMode(1),(((a=t.filters)==null?void 0:a.call(t))??[]).forEach(n=>i.addFilter(n));try{return[t.name,(await this.repository.searchIds(i)).total]}catch{return[t.name,null]}}));this.counts=Object.fromEntries(e)},setFilter(e){this.filter=this.filter===e&&e!=="all"?"all":e,this.page=1,this.getList()},updateTotal({total:e}){this.total=e},async confirmDelete(){const e=this.deleteItem;this.deleteItem=null;try{await this.repository.delete(e.id,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-vectura.general.deleted")}),this.getList()}catch{this.createNotificationError({message:this.$tc(`${this.snippet}.deleteError`)})}}}};export{r as default};
