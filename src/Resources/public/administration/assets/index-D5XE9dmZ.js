import{n as l}from"./nav-tabs-BFt0rxnu.js";import{O as i}from"./ld-vectura-CSa0pzSG.js";const{Criteria:e}=Shopware.Data,u={mixins:[l],template:`
<ldd-entity-list
    privilege-prefix="ld_vectura"
    default-sort="name"
    :tabs="lvTabs"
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
    <template #empty-actions><lv-setup-steps :current="carrier" /></template>
</ldd-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all")},{name:"active",label:this.$tc("ld-vectura.filter.active"),filters:()=>[e.equals("active",!0)]},{name:"attention",label:this.$tc("ld-vectura.carrier.filterNoTracking"),filters:()=>[e.equals("active",!0),e.multi("OR",[e.equals("trackingUrl",null),e.equals("trackingUrl","")])]},{name:"inactive",label:this.$tc("ld-vectura.filter.inactive"),filters:()=>[e.equals("active",!1)]}]}},methods:{columns(){return[{property:"name",label:"ld-vectura.carrier.labelName",routerLink:"ld.vectura.carrierDetail",primary:!0,allowResize:!0},{property:"active",label:"ld-vectura.general.columnStatus",allowResize:!0},{property:"code",label:"ld-vectura.carrier.labelCode",allowResize:!0},{property:"color",label:"ld-vectura.carrier.labelColor",allowResize:!0},{property:"trackingUrl",label:"ld-vectura.carrier.labelTrackingUrl",allowResize:!0}]},status(t){const{state:r,key:a}=i(t);return{state:r,label:this.$tc(a)}}}};export{u as default};
