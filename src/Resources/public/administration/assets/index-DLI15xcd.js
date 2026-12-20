import{n as r}from"./nav-tabs-BFt0rxnu.js";import{J as i}from"./ld-vectura-CSa0pzSG.js";const{Criteria:l}=Shopware.Data,o={mixins:[r],template:`
<ldd-entity-list
    privilege-prefix="ld_vectura"
    default-sort="name"
    :tabs="lvTabs"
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
        <span v-else class="ldd-muted">–</span>
    </template>
    <template #column-zipPatterns="{ item }">
        <span v-if="item.zipPatterns && item.zipPatterns.length">{{ $tc('ld-vectura.zone.zipCount', { count: item.zipPatterns.length }, item.zipPatterns.length) }}</span>
        <span v-else class="ldd-muted">{{ $tc('ld-vectura.zone.wholeCountry') }}</span>
    </template>
    <template #empty-actions><lv-setup-steps :current="zone" /></template>
</ldd-entity-list>`,methods:{columns(){return[{property:"name",label:"ld-vectura.zone.labelName",routerLink:"ld.vectura.zoneDetail",primary:!0,allowResize:!0},{property:"active",label:"ld-vectura.general.columnStatus",allowResize:!0},{property:"countries",label:"ld-vectura.zone.labelCountries",sortable:!1,allowResize:!0},{property:"zipPatterns",label:"ld-vectura.zone.labelZipPatterns",sortable:!1,allowResize:!0},{property:"priority",label:"ld-vectura.zone.labelPriority",align:"right",allowResize:!0}]},subline(e){return`${this.$tc("ld-vectura.zone.labelPriority")} ${e.priority}`},status(e){const{state:t,key:a}=i(e);return{state:t,label:this.$tc(a)}},countryNames(e){return[...e.countries??[]].map(t=>{var a;return((a=t.translated)==null?void 0:a.name)??t.name}).join(", ")}},computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all")},{name:"active",label:this.$tc("ld-vectura.filter.active"),filters:()=>[l.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.zone.filterNoCountry"),filters:()=>[l.equals("active",!0),l.equals("countries.id",null)]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),filters:()=>[l.equals("active",!1)]}]}}};export{o as default};
