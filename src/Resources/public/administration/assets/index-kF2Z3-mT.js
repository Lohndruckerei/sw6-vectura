import{g as r,h as n,n as s,w as c,j as o,W as u}from"./constants-BqRITdTe.js";import{d as h}from"./detail-page-CXxoO2qA.js";import{G as y}from"./ld-vectura-CfNYEUg5.js";const g={template:`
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
</ldd-detail-page>`,mixins:[h({entity:"ld_vectura_calendar",idProp:"calendarId",indexRoute:"ld.vectura.calendar",detailRoute:"ld.vectura.calendarDetail",headline:"ld-vectura.calendar.newTitle",associations:["sources"],defaults:{region:"DE",workingDays:r,holidays:[]},tabs:["base","holidays"]})],props:{calendarId:{type:String,required:!1,default:null}},data(){return{holidayRows:[],workingDays:[...r],uid:0}},computed:{weekdays(){return u},region:{get(){var e;return((e=this.entity)==null?void 0:e.region)??""},set(e){this.entity.region=e||null}},regionOptions(){return o.map(e=>({value:e,label:this.$tc(`ld-vectura.calendar.regions.${e||"none"}`)}))},regionLabel(){var e;return this.$tc(`ld-vectura.calendar.regions.${((e=this.entity)==null?void 0:e.region)||"none"}`)},daysLabel(){return c(this.workingDays,e=>this.$tc(`ld-vectura.calendar.weekdaysShort.${e}`))},sources(){var e;return[...((e=this.entity)==null?void 0:e.sources)??[]]},tabItems(){return[{name:"base",label:this.$tc("ld-vectura.calendar.tabs.base"),icon:"regular-file-text"},{name:"holidays",label:this.$tc("ld-vectura.calendar.tabs.holidays"),icon:"regular-calendar",count:this.holidayRows.length}]}},methods:{afterLoad(){this.workingDays=n(this.entity.workingDays),this.holidayRows=s(this.entity.holidays).map(e=>this.row(e.date,e.name??""))},row(e=null,a=""){return this.uid+=1,{uid:this.uid,date:e,name:a,error:null}},addHoliday(){this.holidayRows.push(this.row())},toggleDay(e){if(this.workingDays.includes(e)){this.workingDays.length>1&&(this.workingDays=this.workingDays.filter(a=>a!==e));return}this.workingDays=[...this.workingDays,e].sort((a,d)=>a-d)},beforeSave(){let e=!0;const a=new Set,d=[];return this.holidayRows.forEach(t=>{t.error=null;const l=y(t.date),i=String(t.name??"").trim();if(!(!l&&!i)){if(!l){t.error={detail:this.$tc("ld-vectura.calendar.holidays.errorDate")},e=!1;return}if(a.has(l)){t.error={detail:this.$tc("ld-vectura.calendar.holidays.errorDuplicate")},e=!1;return}a.add(l),d.push({date:l,name:i||null})}}),this.entity.workingDays=n(this.workingDays),this.entity.holidays=d.sort((t,l)=>t.date.localeCompare(l.date)),e||(this.activeTab="holidays"),e}}};export{g as default};
