import{n as o}from"./nav-tabs-B-SqZsBX.js";import{t as f}from"./constants-BqRITdTe.js";import{r as m}from"./ld-vectura-BTqMmWkq.js";const{Criteria:t}=Shopware.Data,d={mixins:[o],template:`
<ldd-entity-list
    privilege-prefix="ld_vectura"
    default-sort="name"
    :tabs="lvTabs"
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
        <span v-else class="ldd-muted">–</span>
    </template>
    <template #column-formatTiers="{ item }">
        <span v-if="item.formatTiers && item.formatTiers.length">{{ $tc('ld-vectura.tariff.tierCount', { count: item.formatTiers.length }, item.formatTiers.length) }}</span>
        <span v-else class="ldd-muted">{{ $tc('ld-vectura.tariff.noTiers') }}</span>
    </template>
    <template #empty-actions><lv-setup-steps :current="tariff" /></template>
</ldd-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all")},{name:"active",label:this.$tc("ld-vectura.filter.active"),filters:()=>[t.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.tariff.filterNoTiers"),filters:()=>[t.equals("active",!0),t.equals("formatTiers.id",null)]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),filters:()=>[t.equals("active",!1)]}]}},methods:{columns(){return[{property:"name",label:"ld-vectura.tariff.labelName",routerLink:"ld.vectura.tariffDetail",primary:!0,allowResize:!0},{property:"active",label:"ld-vectura.general.columnStatus",allowResize:!0},{property:"basePrice",label:"ld-vectura.tariff.labelBasePrice",align:"right",allowResize:!0},{property:"freeFrom",label:"ld-vectura.tariff.labelFreeFrom",align:"right",allowResize:!0},{property:"formatTiers",label:"ld-vectura.tariff.tabs.tiers",sortable:!1,allowResize:!0}]},subline(e){var l,i,s,n;const a=((l=e.zone)==null?void 0:l.name)??"–",r=((s=(i=e.shippingMethod)==null?void 0:i.translated)==null?void 0:s.name)??((n=e.shippingMethod)==null?void 0:n.name)??"–";return`${a} · ${r}`},status(e){const{state:a,key:r}=f(e);return{state:a,label:this.$tc(r)}},money(e){return m(e)}}};export{d as default};
