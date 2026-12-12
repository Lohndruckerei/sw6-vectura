const{Mixin:l}=Shopware,{Criteria:s}=Shopware.Data,n={template:`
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

    <div class="lv-list ldd-content">
        <ldd-info-card :name="area" :title="$tc(snippet + '.info.title')">
            {{ $tc(snippet + '.info.text') }}
        </ldd-info-card>

        <div class="ldd-filters" role="group">
            <button
                v-for="item in filterItems"
                :key="item.name"
                type="button"
                class="ldd-filter"
                :class="{ 'is--active': filter === item.name }"
                :aria-pressed="filter === item.name ? 'true' : 'false'"
                @click="setFilter(item.name)"
            >
                {{ item.label }}
                <b v-if="item.count !== null">{{ item.count }}</b>
            </button>
        </div>

        <sw-entity-listing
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
            <template #column-name="{ item }">
                <div class="ldd-namecell">
                    <span class="ldd-sicon" :class="{ 'is--off': item.active === false }"><mt-icon :name="icon" size="16px" /></span>
                    <span>
                        <router-link :to="{ name: detailRoute, params: { id: item.id } }">{{ item.name }}</router-link>
                        <small>{{ sublineOf(item) }}</small>
                    </span>
                </div>
            </template>
            <template v-if="statusOf" #column-active="{ item }">
                <ldd-status v-bind="statusOf(item)" />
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

        <sw-modal v-if="deleteItem" :class="lddDesignClass" :title="$tc('global.default.warning')" variant="small" @modal-close="deleteItem = null">
            <p>{{ $tc(snippet + '.confirmDelete', { name: deleteItem.name }, 0) }}</p>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="deleteItem = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="critical" @click="confirmDelete">{{ $tc('global.default.delete') }}</mt-button>
            </template>
        </sw-modal>
    </div>
</lv-page>`,inject:["repositoryFactory","acl"],mixins:[l.getByName("listing"),l.getByName("notification"),l.getByName("ldd-design")],props:{entity:{type:String,required:!0},area:{type:String,required:!0},title:{type:String,required:!0},icon:{type:String,required:!0},snippet:{type:String,required:!0},detailRoute:{type:String,required:!0},createRoute:{type:String,required:!0},columns:{type:Function,required:!0},filters:{type:Array,required:!0},associations:{type:Array,required:!1,default:()=>[]},defaultSort:{type:String,required:!1,default:"name"},sublineOf:{type:Function,required:!1,default:()=>""},statusOf:{type:Function,required:!1,default:null}},data(){return{items:null,isLoading:!0,sortBy:this.defaultSort,sortDirection:"ASC",total:0,filter:"all",counts:{},deleteItem:null}},computed:{repository(){return this.repositoryFactory.create(this.entity)},columnList(){return this.columns()},columnSlots(){return Object.keys(this.$slots).filter(t=>t.startsWith("column-"))},criteria(){const t=new s(this.page,this.limit);return t.setTerm(this.term),t.addSorting(s.sort(this.sortBy,this.sortDirection,this.naturalSorting)),this.associations.forEach(e=>t.addAssociation(e)),this.filtersFor(this.filter).forEach(e=>t.addFilter(e)),t},filterItems(){return this.filters.map(t=>({name:t.name,label:t.label,count:this.counts[t.name]??null}))}},methods:{async getList(){this.isLoading=!0;try{const t=await this.repository.search(this.criteria);this.items=t,this.total=t.total}finally{this.isLoading=!1}this.loadCounts()},filtersFor(t){var e,i;return((i=(e=this.filters.find(a=>a.name===t))==null?void 0:e.filters)==null?void 0:i.call(e))??[]},async loadCounts(){const t=await Promise.all(this.filters.map(async e=>{var a;const i=new s(1,1);i.setTerm(this.term),i.setTotalCountMode(1),(((a=e.filters)==null?void 0:a.call(e))??[]).forEach(r=>i.addFilter(r));try{return[e.name,(await this.repository.searchIds(i)).total]}catch{return[e.name,null]}}));this.counts=Object.fromEntries(t)},setFilter(t){this.filter=this.filter===t&&t!=="all"?"all":t,this.page=1,this.getList()},updateTotal({total:t}){this.total=t},async confirmDelete(){const t=this.deleteItem;this.deleteItem=null;try{await this.repository.delete(t.id,Shopware.Context.api),this.createNotificationSuccess({message:this.$tc("ld-vectura.general.deleted")}),this.getList()}catch{this.createNotificationError({message:this.$tc(`${this.snippet}.deleteError`)})}}}};export{n as default};
