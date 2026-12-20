import{n as l}from"./nav-tabs-BcbJCnRb.js";import{a1 as t,a2 as r}from"./ld-vectura-BxfpZ4LD.js";const{Criteria:s}=Shopware.Data,o={mixins:[l],template:`
<ldd-entity-list
    privilege-prefix="ld_vectura"
    default-sort="name"
    :tabs="lvTabs"
    entity="ld_vectura_calendar"
    area="calendar"
    icon="regular-calendar"
    snippet="ld-vectura.calendar"
    detail-route="ld.vectura.calendarDetail"
    create-route="ld.vectura.calendarCreate"
    :title="$tc('ld-vectura.areas.calendar.title')"
    :columns="columns"
    :filters="filters"
    :associations="['sources']"
    :subline-of="subline"
>
    <template #column-region="{ item }">
        <span v-if="item.region">{{ $tc('ld-vectura.calendar.regions.' + item.region) }}</span>
        <span v-else class="ldd-muted">{{ $tc('ld-vectura.calendar.regions.none') }}</span>
    </template>
    <template #column-workingDays="{ item }">
        {{ daysLabel(item) }}
    </template>
    <template #column-holidays="{ item }">
        <span class="lv-num">{{ holidayCount(item) }}</span>
    </template>
    <template #column-sources="{ item }">
        <span v-if="sourcesOf(item).length" class="lv-calendar-list__sources">
            <router-link v-for="source in sourcesOf(item)" :key="source.id" :to="{ name: 'ld.vectura.sourceDetail', params: { id: source.id, tab: 'schedule' } }">{{ source.name }}</router-link>
        </span>
        <span v-else class="ldd-muted">{{ $tc('ld-vectura.calendar.unused') }}</span>
    </template>
    <template #empty-actions><lv-setup-steps :current="calendar" /></template>
</ldd-entity-list>`,computed:{filters(){return[{name:"all",label:this.$tc("ld-vectura.filter.all")},{name:"attention",label:this.$tc("ld-vectura.calendar.filterUnused"),filters:()=>[s.equals("sources.id",null)]}]}},methods:{columns(){return[{property:"name",label:"ld-vectura.calendar.labelName",routerLink:"ld.vectura.calendarDetail",primary:!0,allowResize:!0},{property:"region",label:"ld-vectura.calendar.labelRegion",allowResize:!0},{property:"workingDays",label:"ld-vectura.calendar.labelWorkingDays",sortable:!1,allowResize:!0},{property:"holidays",label:"ld-vectura.calendar.columnHolidays",sortable:!1,allowResize:!0},{property:"sources",label:"ld-vectura.calendar.columnSources",sortable:!1,allowResize:!0}]},subline(e){return e.region?this.$tc(`ld-vectura.calendar.regions.${e.region}`):this.$tc("ld-vectura.calendar.regions.none")},daysLabel(e){return r(e.workingDays,a=>this.$tc(`ld-vectura.calendar.weekdaysShort.${a}`))},holidayCount(e){return t(e.holidays).length},sourcesOf(e){return[...e.sources??[]]}}};export{o as default};
