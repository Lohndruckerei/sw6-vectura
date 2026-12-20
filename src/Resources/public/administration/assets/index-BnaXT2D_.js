import{a3 as r,B as s,a4 as n,a1 as c,a2 as o,a5 as u,a6 as h}from"./ld-vectura-BSlwg89z.js";import{d as y}from"./detail-page-CXxoO2qA.js";const p={template:`
<ldd-detail-page
    :language-switch="false"
    icon="regular-calendar"
    :title="pageTitle"
    :ready="ready"
    :is-loading="isLoading"
    :can-edit="canEdit"
    :tabs="tabItems"
    v-model:active="activeTab"
    v-model:save-success="isSaveSuccessful"
    @save="onSave"
    @cancel="onCancel"
>
    <template #header-meta>
        <span>{{ regionLabel }}</span>
        <span>{{ $tc('ld-vectura.calendar.labelWorkingDays') }}: {{ daysLabel }}</span>
        <span v-if="sources.length">{{ $tc('ld-vectura.calendar.usedBy', { names: sources.map((source) => source.name).join(', ') }, sources.length) }}</span>
        <span v-else-if="!isNew">{{ $tc('ld-vectura.calendar.unused') }}</span>
    </template>

    <template #default="{ active }">
        <template v-if="active === 'base'">
            <ldd-info-card name="calendar-detail" :title="$tc('ld-vectura.calendar.info.title')">
                {{ $tc('ld-vectura.calendar.info.detail') }}
            </ldd-info-card>

            <mt-card position-identifier="lv-calendar-detail-base" :title="$tc('ld-vectura.general.cardBase')">
                <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
                    <mt-text-field
                        v-model="entity.name"
                        name="name"
                        :label="$tc('ld-vectura.calendar.labelName')"
                        :placeholder="$tc('ld-vectura.calendar.placeholderName')"
                        :help-text="$tc('ld-vectura.calendar.helpName')"
                        :error="entityNameError"
                        :disabled="!canEdit || undefined"
                        required
                    />
                    <mt-select
                        v-model="region"
                        name="region"
                        :options="regionOptions"
                        :label="$tc('ld-vectura.calendar.labelRegion')"
                        :help-text="$tc('ld-vectura.calendar.helpRegion')"
                        :disabled="!canEdit || undefined"
                    />
                </sw-container>
                <p class="ldd-muted lv-calendar-detail__region-hint">{{ $tc('ld-vectura.calendar.regionHolidays.' + (region || 'none')) }}</p>
            </mt-card>

            <mt-card position-identifier="lv-calendar-detail-days" :title="$tc('ld-vectura.calendar.labelWorkingDays')">
                <div class="lv-calendar-detail__label">
                    {{ $tc('ld-vectura.calendar.labelWorkingDays') }}
                    <sw-help-text :text="$tc('ld-vectura.calendar.helpWorkingDays')" />
                </div>
                <div class="ldd-filters lv-weekdays" role="group" :aria-label="$tc('ld-vectura.calendar.labelWorkingDays')">
                    <button
                        v-for="day in weekdays"
                        :key="day"
                        type="button"
                        class="ldd-filter"
                        :class="{ 'is--active': workingDays.includes(day) }"
                        :aria-pressed="workingDays.includes(day) ? 'true' : 'false'"
                        :disabled="!canEdit || undefined"
                        @click="toggleDay(day)"
                    >
                        <mt-icon v-if="workingDays.includes(day)" name="regular-checkmark-xs" size="12px" />
                        {{ $tc('ld-vectura.calendar.weekdays.' + day) }}
                    </button>
                </div>
                <p class="ldd-muted">{{ $tc('ld-vectura.calendar.workingDaysHint') }}</p>
                <mt-textarea
                    v-model="entity.notes"
                    name="notes"
                    :label="$tc('ld-vectura.general.labelNotes')"
                    :help-text="$tc('ld-vectura.calendar.helpNotes')"
                    :disabled="!canEdit || undefined"
                />
            </mt-card>
        </template>

        <template v-else-if="active === 'holidays'">
            <ldd-info-card name="calendar-holidays" :title="$tc('ld-vectura.calendar.holidays.infoTitle')">
                {{ $tc('ld-vectura.calendar.holidays.infoText') }}
            </ldd-info-card>

            <mt-card position-identifier="lv-calendar-detail-holidays" :title="$tc('ld-vectura.calendar.holidays.title')">
                <sw-empty-state
                    v-if="!holidayRows.length"
                    :title="$tc('ld-vectura.calendar.holidays.emptyTitle')"
                    :subline="$tc('ld-vectura.calendar.holidays.emptyText')"
                    icon="regular-calendar"
                    :absolute="false"
                >
                    <template #actions>
                        <mt-button variant="primary" :disabled="!canEdit || undefined" @click="addHoliday">
                            {{ $tc('ld-vectura.calendar.holidays.add') }}
                        </mt-button>
                    </template>
                </sw-empty-state>

                <template v-else>
                    <table class="lv-transit lv-holidays">
                        <thead>
                            <tr>
                                <th>{{ $tc('ld-vectura.calendar.holidays.columnDate') }} <sw-help-text :text="$tc('ld-vectura.calendar.holidays.helpDate')" /></th>
                                <th>{{ $tc('ld-vectura.calendar.holidays.columnName') }} <sw-help-text :text="$tc('ld-vectura.calendar.holidays.helpName')" /></th>
                                <th class="is--action"><span class="ldd-muted">{{ $tc('ld-vectura.source.transit.columnAction') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(row, index) in holidayRows" :key="row.uid">
                                <td class="lv-holidays__date">
                                    <mt-datepicker
                                        v-model="row.date"
                                        date-type="date"
                                        :aria-label="$tc('ld-vectura.calendar.holidays.columnDate')"
                                        :error="row.error"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td>
                                    <mt-text-field
                                        v-model="row.name"
                                        :placeholder="$tc('ld-vectura.calendar.holidays.placeholderName')"
                                        :aria-label="$tc('ld-vectura.calendar.holidays.columnName')"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td class="is--action">
                                    <button
                                        v-if="canEdit"
                                        v-tooltip="$tc('ld-vectura.calendar.holidays.remove')"
                                        type="button"
                                        class="lv-transit__clear"
                                        :aria-label="$tc('ld-vectura.calendar.holidays.remove')"
                                        @click="holidayRows.splice(index, 1)"
                                    >
                                        <mt-icon name="regular-trash" size="14px" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="lv-tiers__actions">
                        <mt-button variant="secondary" size="small" :disabled="!canEdit || undefined" @click="addHoliday">
                            <mt-icon name="regular-plus-circle" size="14px" />
                            {{ $tc('ld-vectura.calendar.holidays.add') }}
                        </mt-button>
                    </div>
                </template>
            </mt-card>
        </template>
    </template>
</ldd-detail-page>`,mixins:[y({entity:"ld_vectura_calendar",idProp:"calendarId",indexRoute:"ld.vectura.calendar",detailRoute:"ld.vectura.calendarDetail",headline:"ld-vectura.calendar.newTitle",associations:["sources"],defaults:{region:"DE",workingDays:r,holidays:[]},tabs:["base","holidays"]})],props:{calendarId:{type:String,required:!1,default:null}},data(){return{holidayRows:[],workingDays:[...r],uid:0}},computed:{weekdays(){return h},region:{get(){var a;return((a=this.entity)==null?void 0:a.region)??""},set(a){this.entity.region=a||null}},regionOptions(){return u.map(a=>({value:a,label:this.$tc(`ld-vectura.calendar.regions.${a||"none"}`)}))},regionLabel(){var a;return this.$tc(`ld-vectura.calendar.regions.${((a=this.entity)==null?void 0:a.region)||"none"}`)},daysLabel(){return o(this.workingDays,a=>this.$tc(`ld-vectura.calendar.weekdaysShort.${a}`))},sources(){var a;return[...((a=this.entity)==null?void 0:a.sources)??[]]},tabItems(){return[{name:"base",label:this.$tc("ld-vectura.calendar.tabs.base"),icon:"regular-file-text"},{name:"holidays",label:this.$tc("ld-vectura.calendar.tabs.holidays"),icon:"regular-calendar",count:this.holidayRows.length}]}},methods:{afterLoad(){this.workingDays=n(this.entity.workingDays),this.holidayRows=c(this.entity.holidays).map(a=>this.row(a.date,a.name??""))},row(a=null,e=""){return this.uid+=1,{uid:this.uid,date:a,name:e,error:null}},addHoliday(){this.holidayRows.push(this.row())},toggleDay(a){if(this.workingDays.includes(a)){this.workingDays.length>1&&(this.workingDays=this.workingDays.filter(e=>e!==a));return}this.workingDays=[...this.workingDays,a].sort((e,d)=>e-d)},beforeSave(){let a=!0;const e=new Set,d=[];return this.holidayRows.forEach(t=>{t.error=null;const l=s(t.date),i=String(t.name??"").trim();if(!(!l&&!i)){if(!l){t.error={detail:this.$tc("ld-vectura.calendar.holidays.errorDate")},a=!1;return}if(e.has(l)){t.error={detail:this.$tc("ld-vectura.calendar.holidays.errorDuplicate")},a=!1;return}e.add(l),d.push({date:l,name:i||null})}}),this.entity.workingDays=n(this.workingDays),this.entity.holidays=d.sort((t,l)=>t.date.localeCompare(l.date)),a||(this.activeTab="holidays"),a}}};export{p as default};
