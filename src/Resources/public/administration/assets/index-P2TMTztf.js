import{D as a}from"./ld-vectura-CWqB8BNb.js";const{Criteria:e}=Shopware.Data,i={template:`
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
</lv-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all")},{name:"active",label:this.$tc("ld-vectura.filter.active"),filters:()=>[e.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.filter.attention"),filters:()=>[e.equals("active",!0),e.multi("OR",[e.equals("carriers.id",null),e.multi("AND",[e.equals("type","supplier"),e.equals("supplierId",null)])])]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),filters:()=>[e.equals("active",!1)]}]}},methods:{columns(){return[{property:"name",label:"ld-vectura.source.labelName",routerLink:"ld.vectura.sourceDetail",primary:!0,allowResize:!0},{property:"active",label:"ld-vectura.general.columnStatus",allowResize:!0},{property:"type",label:"ld-vectura.source.labelType",allowResize:!0},{property:"carriers",label:"ld-vectura.source.labelCarriers",sortable:!1,allowResize:!0},{property:"cutoff",label:"ld-vectura.source.labelCutoff",allowResize:!0}]},subline(t){return this.$tc(`ld-vectura.source.types.${t.type}`)},status(t){const{state:r,key:l}=a(t);return{state:r,label:this.$tc(l)}},carriersOf(t){return[...t.carriers??[]]}}};export{i as default};
