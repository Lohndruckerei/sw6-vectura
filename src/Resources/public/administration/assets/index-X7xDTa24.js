import{s as l}from"./ld-vectura--_hOymaD.js";const{Criteria:t}=Shopware.Data,c={template:`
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
</lv-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all"),icon:"regular-warehouse",variant:"all"},{name:"active",label:this.$tc("ld-vectura.filter.active"),icon:"regular-checkmark-s",variant:"ok",filters:()=>[t.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.filter.attention"),icon:"regular-exclamation-triangle",variant:"warn",filters:()=>[t.equals("active",!0),t.multi("OR",[t.equals("carriers.id",null),t.multi("AND",[t.equals("type","supplier"),t.equals("supplierId",null)])])]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),icon:"regular-ban",variant:"off",filters:()=>[t.equals("active",!1)]}]}},methods:{columns(e){return[{property:"name",label:"ld-vectura.source.labelName",routerLink:"ld.vectura.sourceDetail",primary:!0,allowResize:!0},{property:"active",label:e==="a"?"ld-vectura.general.columnActive":"ld-vectura.general.columnStatus",allowResize:!0,align:e==="a"?"center":"left"},{property:"type",label:"ld-vectura.source.labelType",allowResize:!0},{property:"carriers",label:"ld-vectura.source.labelCarriers",sortable:!1,allowResize:!0},{property:"cutoff",label:"ld-vectura.source.labelCutoff",allowResize:!0}]},subline(e){return this.$tc(`ld-vectura.source.types.${e.type}`)},status(e){const{state:r,key:a}=l(e);return{state:r,label:this.$tc(a)}},carriersOf(e){return[...e.carriers??[]]}}};export{c as default};
