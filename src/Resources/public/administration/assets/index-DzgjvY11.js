import{z as r}from"./ld-vectura-BOU8ZjOt.js";const{Criteria:l}=Shopware.Data,n={template:`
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
</lv-entity-list>`,methods:{columns(e){return[{property:"name",label:"ld-vectura.zone.labelName",routerLink:"ld.vectura.zoneDetail",primary:!0,allowResize:!0},{property:"active",label:e==="a"?"ld-vectura.general.columnActive":"ld-vectura.general.columnStatus",allowResize:!0,align:e==="a"?"center":"left"},{property:"countries",label:"ld-vectura.zone.labelCountries",sortable:!1,allowResize:!0},{property:"zipPatterns",label:"ld-vectura.zone.labelZipPatterns",sortable:!1,allowResize:!0},{property:"priority",label:"ld-vectura.zone.labelPriority",align:"right",allowResize:!0}]},subline(e){return`${this.$tc("ld-vectura.zone.labelPriority")} ${e.priority}`},status(e){const{state:t,key:a}=r(e);return{state:t,label:this.$tc(a)}},countryNames(e){return[...e.countries??[]].map(t=>{var a;return((a=t.translated)==null?void 0:a.name)??t.name}).join(", ")}},computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all"),icon:"regular-map-marker",variant:"all"},{name:"active",label:this.$tc("ld-vectura.filter.active"),icon:"regular-checkmark-s",variant:"ok",filters:()=>[l.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.zone.filterNoCountry"),icon:"regular-exclamation-triangle",variant:"warn",filters:()=>[l.equals("active",!0),l.equals("countries.id",null)]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),icon:"regular-ban",variant:"off",filters:()=>[l.equals("active",!1)]}]}}};export{n as default};
