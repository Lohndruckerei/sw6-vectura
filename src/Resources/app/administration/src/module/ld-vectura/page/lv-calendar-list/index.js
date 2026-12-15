import { navTabs } from '../../nav-tabs';
import { normalizeHolidays, workingDaysLabel } from '../../constants';

const { Criteria } = Shopware.Data;

/**
 * Kalender der Versandquellen (Modul Termine, Vertrag termine.md 3): Arbeitstage, gesetzliche Feiertage einer Region,
 * zusätzliche freie Tage. Ein Kalender gilt für Produktion und Laufzeit der Quellen, denen er zugewiesen ist.
 */
export default {
    mixins: [navTabs],

    template: `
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
</ldd-entity-list>`,

    computed: {
        filters() {
            return [
                { name: 'all', label: this.$tc('ld-vectura.filter.all') },
                {
                    name: 'attention',
                    label: this.$tc('ld-vectura.calendar.filterUnused'),
                    filters: () => [Criteria.equals('sources.id', null)],
                },
            ];
        },
    },

    methods: {
        columns() {
            return [
                { property: 'name', label: 'ld-vectura.calendar.labelName', routerLink: 'ld.vectura.calendarDetail', primary: true, allowResize: true },
                { property: 'region', label: 'ld-vectura.calendar.labelRegion', allowResize: true },
                { property: 'workingDays', label: 'ld-vectura.calendar.labelWorkingDays', sortable: false, allowResize: true },
                { property: 'holidays', label: 'ld-vectura.calendar.columnHolidays', sortable: false, allowResize: true },
                { property: 'sources', label: 'ld-vectura.calendar.columnSources', sortable: false, allowResize: true },
            ];
        },

        subline(item) {
            return item.region ? this.$tc(`ld-vectura.calendar.regions.${item.region}`) : this.$tc('ld-vectura.calendar.regions.none');
        },

        daysLabel(item) {
            return workingDaysLabel(item.workingDays, (day) => this.$tc(`ld-vectura.calendar.weekdaysShort.${day}`));
        },

        holidayCount(item) {
            return normalizeHolidays(item.holidays).length;
        },

        sourcesOf(item) {
            return [...(item.sources ?? [])];
        },
    },
};
