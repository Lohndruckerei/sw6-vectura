import{h as o,t as c}from"./ld-vectura-BF5g3VuO.js";const{Criteria:t}=Shopware.Data,m={template:`
<lv-entity-list
    entity="ld_vectura_tariff"
    area="tariff"
    icon="regular-euro"
    snippet="ld-vectura.tariff"
    detail-route="ld.vectura.tariffDetail"
    create-route="ld.vectura.tariffCreate"
    :title="$tc('ld-vectura.areas.tariff.title')"
    :columns="columns"
    :filters="filters"
    :associations="['zone', 'shippingMethod', 'formatTiers']"
    :subline-of="subline"
    :status-of="status"
>
    <template #column-basePrice="{ item }">
        <span class="lv-num">{{ money(item.basePrice) }}</span>
    </template>
    <template #column-freeFrom="{ item }">
        <span v-if="item.freeFrom" class="lv-num">{{ money(item.freeFrom) }}</span>
        <span v-else class="lv-muted">–</span>
    </template>
    <template #column-formatTiers="{ item }">
        <span v-if="item.formatTiers && item.formatTiers.length">{{ $tc('ld-vectura.tariff.tierCount', { count: item.formatTiers.length }, item.formatTiers.length) }}</span>
        <span v-else class="lv-muted">{{ $tc('ld-vectura.tariff.noTiers') }}</span>
    </template>
    <template #tile="{ item }">
        <div class="lv-tile__meta">
            <span>{{ $tc('ld-vectura.tariff.labelBasePrice') }}: {{ money(item.basePrice) }}</span>
            <span>{{ $tc('ld-vectura.tariff.tierCount', { count: (item.formatTiers || []).length }, (item.formatTiers || []).length) }}</span>
        </div>
    </template>
</lv-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all"),icon:"regular-euro",variant:"all"},{name:"active",label:this.$tc("ld-vectura.filter.active"),icon:"regular-checkmark-s",variant:"ok",filters:()=>[t.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.tariff.filterNoTiers"),icon:"regular-exclamation-triangle",variant:"warn",filters:()=>[t.equals("active",!0),t.equals("formatTiers.id",null)]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),icon:"regular-ban",variant:"off",filters:()=>[t.equals("active",!1)]}]}},methods:{columns(e){return[{property:"name",label:"ld-vectura.tariff.labelName",routerLink:"ld.vectura.tariffDetail",primary:!0,allowResize:!0},{property:"active",label:e==="a"?"ld-vectura.general.columnActive":"ld-vectura.general.columnStatus",allowResize:!0,align:e==="a"?"center":"left"},{property:"basePrice",label:"ld-vectura.tariff.labelBasePrice",align:"right",allowResize:!0},{property:"freeFrom",label:"ld-vectura.tariff.labelFreeFrom",align:"right",allowResize:!0},{property:"formatTiers",label:"ld-vectura.tariff.tabs.tiers",sortable:!1,allowResize:!0}]},subline(e){var l,i,s,n;const a=((l=e.zone)==null?void 0:l.name)??"–",r=((s=(i=e.shippingMethod)==null?void 0:i.translated)==null?void 0:s.name)??((n=e.shippingMethod)==null?void 0:n.name)??"–";return`${a} · ${r}`},status(e){const{state:a,key:r}=c(e);return{state:a,label:this.$tc(r)}},money(e){return o(e)}}};export{m as default};
