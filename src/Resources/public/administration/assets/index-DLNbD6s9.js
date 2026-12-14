import{m as a}from"./ld-vectura-BFV1036u.js";const{Criteria:e}=Shopware.Data,c={template:`
<lv-entity-list
    entity="ld_vectura_carrier"
    area="carrier"
    icon="regular-truck"
    snippet="ld-vectura.carrier"
    detail-route="ld.vectura.carrierDetail"
    create-route="ld.vectura.carrierCreate"
    :title="$tc('ld-vectura.areas.carrier.title')"
    :columns="columns"
    :filters="filters"
    :subline-of="(item) => item.code"
    :status-of="status"
>
    <template #column-color="{ item }">
        <ldd-chip :color="item.color" icon="regular-truck" :label="item.name" />
    </template>
    <template #column-trackingUrl="{ item }">
        <span v-if="item.trackingUrl" class="lv-carrier-list__url">{{ item.trackingUrl }}</span>
        <span v-else class="ldd-muted">–</span>
    </template>
</lv-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all")},{name:"active",label:this.$tc("ld-vectura.filter.active"),filters:()=>[e.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.carrier.filterNoTracking"),filters:()=>[e.equals("active",!0),e.multi("OR",[e.equals("trackingUrl",null),e.equals("trackingUrl","")])]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),filters:()=>[e.equals("active",!1)]}]}},methods:{columns(){return[{property:"name",label:"ld-vectura.carrier.labelName",routerLink:"ld.vectura.carrierDetail",primary:!0,allowResize:!0},{property:"active",label:"ld-vectura.general.columnStatus",allowResize:!0},{property:"code",label:"ld-vectura.carrier.labelCode",allowResize:!0},{property:"color",label:"ld-vectura.carrier.labelColor",allowResize:!0},{property:"trackingUrl",label:"ld-vectura.carrier.labelTrackingUrl",allowResize:!0}]},status(r){const{state:t,key:l}=a(r);return{state:t,label:this.$tc(l)}}}};export{c as default};
