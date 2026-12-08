import{f as m}from"./ld-vectura-BdlGyAWp.js";import{t as n}from"./shipments-DISq5a3J.js";const{Criteria:l}=Shopware.Data,d="Europe/Berlin",u=["too_late","no_delivery_day","holiday","past_date","no_zone","no_transit","no_profile","unknown_line_item","not_scheduled","invalid_input"];function v(t,e){var i;const r=new Date(`${t}T${e}:00Z`),s=((i=new Intl.DateTimeFormat("en-US",{timeZone:d,timeZoneName:"longOffset"}).formatToParts(r).find(o=>o.type==="timeZoneName"))==null?void 0:i.value)??"GMT+01:00",a=/GMT([+-]\d{2}):?(\d{2})?/.exec(s);return a?`${a[1]}:${a[2]??"00"}`:"+01:00"}const y={template:`
<lv-page :title="$tc('ld-vectura.areas.schedule.title')" active="schedule">
    <template #actions>
        <mt-button variant="primary" size="default" :is-loading="isLoading" :disabled="isLoading || undefined" @click="calculate">
            <mt-icon name="regular-play" size="14px" /> {{ $tc('ld-vectura.simulator.calculate') }}
        </mt-button>
    </template>

    <div class="lv-content lv-simulator">
        <lv-info-card name="schedule-simulator" :title="$tc('ld-vectura.simulator.info.title')">
            {{ $tc('ld-vectura.simulator.info.text') }}
        </lv-info-card>

        <mt-card position-identifier="lv-simulator-input" :title="$tc('ld-vectura.simulator.inputTitle')">
            <div class="lv-simulator__label">
                {{ $tc('ld-vectura.simulator.labelDirection') }}
                <sw-help-text :text="$tc('ld-vectura.simulator.helpDirection')" />
            </div>
            <div class="lv-filters lv-simulator__direction" role="group" :aria-label="$tc('ld-vectura.simulator.labelDirection')">
                <button
                    v-for="item in directions"
                    :key="item"
                    type="button"
                    class="lv-filter"
                    :class="{ 'is--active': direction === item }"
                    :aria-pressed="direction === item ? 'true' : 'false'"
                    @click="direction = item"
                >
                    <mt-icon :name="item === 'forward' ? 'regular-long-arrow-right' : 'regular-long-arrow-left'" size="12px" />
                    {{ $tc('ld-vectura.simulator.directions.' + item) }}
                </button>
            </div>

            <sw-container columns="repeat(auto-fit, minmax(240px, 1fr))" gap="0 24px">
                <sw-entity-single-select
                    v-model:value="sourceId"
                    entity="ld_vectura_source"
                    label-property="name"
                    :label="$tc('ld-vectura.simulator.labelSource')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderSource')"
                    :help-text="$tc('ld-vectura.simulator.helpSource')"
                />
                <mt-select
                    v-model="deliveryKey"
                    name="deliveryKey"
                    :options="deliveryKeyOptions"
                    :disabled="!sourceId || undefined"
                    :label="$tc('ld-vectura.simulator.labelDeliveryKey')"
                    :help-text="$tc('ld-vectura.simulator.helpDeliveryKey')"
                />
                <sw-entity-single-select
                    v-model:value="countryId"
                    entity="country"
                    :criteria="countryCriteria"
                    :label="$tc('ld-vectura.simulator.labelCountry')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderCountry')"
                    :help-text="$tc('ld-vectura.simulator.helpCountry')"
                    @update:value="onCountry"
                />
                <mt-text-field
                    v-model="zipcode"
                    name="zipcode"
                    :label="$tc('ld-vectura.simulator.labelZipcode')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderZipcode')"
                    :help-text="$tc('ld-vectura.simulator.helpZipcode')"
                />
                <mt-datepicker
                    v-if="direction === 'backward'"
                    v-model="desiredDate"
                    name="desiredDate"
                    date-type="date"
                    required
                    :label="$tc('ld-vectura.simulator.labelDesiredDate')"
                    :help-text="$tc('ld-vectura.simulator.helpDesiredDate')"
                    :error="errors.desiredDate"
                />
                <mt-datepicker
                    v-model="atDate"
                    name="atDate"
                    date-type="date"
                    :label="$tc('ld-vectura.simulator.labelAtDate')"
                    :help-text="$tc('ld-vectura.simulator.helpAtDate')"
                    :error="errors.at"
                />
                <mt-text-field
                    v-model="atTime"
                    name="atTime"
                    :label="$tc('ld-vectura.simulator.labelAtTime')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderAtTime')"
                    :help-text="$tc('ld-vectura.simulator.helpAtTime')"
                    :error="errors.atTime"
                />
                <sw-entity-single-select
                    v-model:value="salesChannelId"
                    entity="sales_channel"
                    :label="$tc('ld-vectura.simulator.labelSalesChannel')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderSalesChannel')"
                    :help-text="$tc('ld-vectura.simulator.helpSalesChannel')"
                />
            </sw-container>
            <mt-banner v-if="error" variant="critical" icon="regular-times-circle">{{ error }}</mt-banner>
        </mt-card>

        <sw-empty-state
            v-if="!result && !isLoading"
            :title="$tc('ld-vectura.simulator.emptyTitle')"
            :subline="$tc('ld-vectura.simulator.emptyText')"
            icon="regular-clock"
            :absolute="false"
        >
            <template #actions>
                <mt-button variant="primary" @click="calculate">{{ $tc('ld-vectura.simulator.calculate') }}</mt-button>
            </template>
        </sw-empty-state>

        <template v-if="result">
            <div class="lv-header lv-simulator__summary">
                <span class="lv-header__icon"><mt-icon name="regular-clock" size="24px" /></span>
                <div class="lv-header__main">
                    <h3 class="lv-header__title">
                        {{ summaryTitle }}
                        <lv-status v-bind="reachState(result.reachable, result.reason)" />
                    </h3>
                    <div class="lv-header__meta">
                        <span>{{ $tc('ld-vectura.simulator.reference') }}: {{ moment(result.reference) }}</span>
                        <span v-if="result.zone">{{ $tc('ld-vectura.simulator.zone') }}: {{ result.zone.name }}</span>
                        <span v-else>{{ $tc('ld-vectura.simulator.noZone') }}</span>
                        <span v-if="result.deadline">{{ $tc('ld-vectura.simulator.nextChange') }}: {{ moment(result.deadline) }}</span>
                    </div>
                </div>
                <div class="lv-header__stats">
                    <span v-tooltip="$tc('ld-vectura.simulator.helpEarliest')" class="lv-header__stat">
                        <b>{{ day(result.earliestDeliveryDate, true) }}</b>
                        {{ $tc('ld-vectura.simulator.earliest') }}
                    </span>
                    <span v-if="result.order" v-tooltip="$tc('ld-vectura.simulator.helpOrderDate')" class="lv-header__stat">
                        <b>{{ day(result.order.deliveryDate, true) }}</b>
                        {{ $tc('ld-vectura.simulator.orderDate') }}
                    </span>
                </div>
            </div>

            <mt-banner v-if="result.reason" :variant="result.reachable ? 'info' : 'attention'" icon="regular-exclamation-triangle">
                <b>{{ reasonText(result.reason) }}</b> {{ reasonHelp(result.reason) }}
            </mt-banner>

            <mt-card
                v-for="position in result.positions"
                :key="position.key"
                :position-identifier="'lv-simulator-position-' + position.key"
                :title="positionTitle(position)"
            >
                <div class="lv-simulator__position-meta">
                    <lv-status v-bind="reachState(position.reachable, position.reason)" />
                    <lv-chip v-if="position.carrier" :color="carrierColor(position.carrier.code)" icon="regular-truck" :label="position.carrier.name" :title="$tc('ld-vectura.simulator.carrierTitle')" />
                    <span v-if="position.selectedKey">{{ $tc('ld-vectura.simulator.selected', { key: position.selectedKey }, 0) }}</span>
                    <span v-if="position.deliveryDate">{{ $tc('ld-vectura.simulator.deliveryDate') }}: <b>{{ day(position.deliveryDate) }}</b></span>
                    <span v-if="position.reason" class="lv-muted">{{ reasonText(position.reason) }}</span>
                </div>

                <sw-empty-state
                    v-if="!position.profiles.length"
                    :title="$tc('ld-vectura.simulator.noProfilesTitle')"
                    :subline="$tc('ld-vectura.simulator.noProfilesText')"
                    icon="regular-clock"
                    :absolute="false"
                >
                    <template v-if="position.source" #actions>
                        <mt-button variant="primary" @click="$router.push({ name: 'ld.vectura.sourceDetail', params: { id: position.source.id, tab: 'schedule' } })">
                            {{ $tc('ld-vectura.simulator.openSource') }}
                        </mt-button>
                    </template>
                </sw-empty-state>

                <table v-else class="lv-transit lv-simulator__profiles">
                    <thead>
                        <tr>
                            <th>{{ $tc('ld-vectura.simulator.columnProfile') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnDeadline') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnStart') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnShip') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnDelivery') }}</th>
                            <th>{{ $tc('ld-vectura.general.columnStatus') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="profile in position.profiles" :key="profile.key" :class="{ 'is--hit': profile.key === position.selectedKey }">
                            <td>
                                <b>{{ profile.label }}</b>
                                <small class="lv-muted"> · {{ $tc('ld-vectura.simulator.cutoffShort', { time: profile.cutoff }, 0) }}</small>
                            </td>
                            <td class="lv-num">{{ moment(profile.orderDeadline) }}</td>
                            <td class="lv-num">
                                {{ day(profile.productionStart, true) }}
                                <small v-if="direction === 'forward' && !profile.startsToday" class="lv-muted"> · {{ $tc('ld-vectura.simulator.notToday') }}</small>
                            </td>
                            <td class="lv-num">{{ day(profile.shipDate, true) }}</td>
                            <td class="lv-num">{{ deliveryLabel(profile.delivery) }}</td>
                            <td>
                                <lv-status v-bind="reachState(profile.reachable, profile.reason)" />
                                <small v-if="profile.reason" class="lv-muted"> {{ reasonText(profile.reason) }}</small>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </mt-card>

            <mt-card v-if="direction === 'backward'" position-identifier="lv-simulator-closed" :title="$tc('ld-vectura.simulator.closedTitle')">
                <p class="lv-muted">{{ $tc('ld-vectura.simulator.closedText') }}</p>
                <div v-if="holidays.length" class="lv-simulator__closed">
                    <span v-for="entry in holidays" :key="entry.date" class="lv-code">{{ day(entry.date, true) }} · {{ entry.name || $tc('ld-vectura.simulator.closedReasons.holiday') }}</span>
                </div>
                <p>{{ $tc('ld-vectura.simulator.closedSummary', { weekend: weekendCount, holidays: holidays.length }, 0) }}</p>
            </mt-card>

            <details class="lv-simulator__raw">
                <summary>{{ $tc('ld-vectura.simulator.raw') }}</summary>
                <pre>{{ JSON.stringify(result, null, 2) }}</pre>
            </details>
        </template>
    </div>
</lv-page>`,inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("lv-design")],data(){var t,e;return{direction:"forward",sourceId:((e=(t=this.$route)==null?void 0:t.query)==null?void 0:e.sourceId)??null,deliveryKey:"",profiles:[],countryId:null,countryIso:"DE",zipcode:"",desiredDate:null,atDate:null,atTime:"",salesChannelId:null,result:null,error:null,errors:{},isLoading:!1}},metaInfo(){return{title:this.$createTitle(this.$tc("ld-vectura.areas.schedule.title"))}},computed:{directions(){return["forward","backward"]},locale(){return Shopware.Store.get("session").currentLocale??"de-DE"},countryCriteria(){const t=new l(1,25);return t.addSorting(l.sort("position","ASC")),t.addSorting(l.sort("name","ASC")),t},deliveryKeyOptions(){const t=[{value:"",label:this.$tc("ld-vectura.simulator.allProfiles")}];return this.profiles.forEach(e=>{(e.deliveryKeys??[]).forEach(r=>{t.push({value:r,label:`${r} → ${e.name}`})})}),t},summaryTitle(){return this.result?this.direction==="backward"?this.$tc("ld-vectura.simulator.summaryBackward",{date:this.day(this.result.desiredDate,!0)},0):this.$tc("ld-vectura.simulator.summaryForward",{date:this.moment(this.result.reference)},0):""},holidays(){var t;return(((t=this.result)==null?void 0:t.closedDays)??[]).filter(e=>e.reason==="holiday")},weekendCount(){var t;return(((t=this.result)==null?void 0:t.closedDays)??[]).filter(e=>e.reason==="weekend").length}},watch:{sourceId:{immediate:!0,handler(){this.deliveryKey="",this.loadProfiles()}}},created(){this.loadDefaultCountry()},methods:{async loadDefaultCountry(){const t=new l(1,1);t.addFilter(l.equals("iso","DE"));try{const e=(await this.repositoryFactory.create("country").search(t)).first();e&&!this.countryId&&(this.countryId=e.id,this.countryIso=e.iso)}catch{}},async loadProfiles(){if(this.profiles=[],!this.sourceId)return;const t=new l(1,50);t.addFilter(l.equals("sourceId",this.sourceId)),t.addFilter(l.equals("active",!0)),t.addSorting(l.sort("position","ASC"));try{this.profiles=[...await this.repositoryFactory.create("ld_vectura_production_profile").search(t)]}catch{this.profiles=[]}},onCountry(t,e){this.countryIso=t?(e==null?void 0:e.iso)??this.countryIso:null},body(){const t={},e={};if(this.countryIso&&(e.countryIso=this.countryIso),this.zipcode.trim()&&(e.zipcode=this.zipcode.trim()),this.salesChannelId&&(e.salesChannelId=this.salesChannelId),this.direction==="backward"){const a=n(this.desiredDate);a||(t.desiredDate={detail:this.$tc("ld-vectura.simulator.errorDesiredDate")}),e.desiredDate=a}const r=this.atTime.trim();r&&!m(r)&&(t.atTime={detail:this.$tc("ld-vectura.simulator.errorAtTime")});const s=n(this.atDate);if(s||r){const a=s??n(new Date),i=r||"00:00";e.at=`${a}T${i}:00${v(a,i)}`}return this.sourceId&&this.deliveryKey?e.positions=[{id:"simulator",sourceId:this.sourceId,deliveryKey:this.deliveryKey}]:this.sourceId&&(e.sourceId=this.sourceId),this.errors=t,Object.keys(t).length?null:e},async calculate(){const t=this.body();if(this.error=null,!!t){this.isLoading=!0;try{const{httpClient:e}=Shopware.Application.getContainer("init"),{data:r}=await e.post("/_action/ld-vectura/schedule",t,{headers:{Accept:"application/json","Content-Type":"application/json",Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}});this.result=r}catch(e){this.result=null,this.error=this.errorMessage(e)}finally{this.isLoading=!1}}},errorMessage(t){var s,a,i,o,c;const e=(s=t==null?void 0:t.response)==null?void 0:s.status,r=((o=(i=(a=t==null?void 0:t.response)==null?void 0:a.data)==null?void 0:i.errors)==null?void 0:o[0])??null;return e===403?this.$tc("ld-vectura.simulator.errorForbidden"):(c=r==null?void 0:r.meta)!=null&&c.invalidFields?this.$tc("ld-vectura.simulator.errorInvalid",{fields:r.meta.invalidFields.join(", ")},0):this.$tc("ld-vectura.simulator.errorUnknown",{status:e??"–"},0)},reachState(t,e){return t===null||e==="not_scheduled"?{state:"off",label:this.$tc("ld-vectura.simulator.notScheduled")}:t===!1?{state:"err",label:this.$tc("ld-vectura.simulator.unreachable")}:e?{state:"warn",label:this.$tc("ld-vectura.simulator.reachableWithReason")}:{state:"ok",label:this.$tc("ld-vectura.simulator.reachable")}},reasonText(t){return this.$tc(`ld-vectura.simulator.reasons.${u.includes(t)?t:"unknown"}`)},reasonHelp(t){return this.$tc(`ld-vectura.simulator.reasonHelp.${u.includes(t)?t:"unknown"}`)},positionTitle(t){var r;const e=((r=t.source)==null?void 0:r.name)??this.$tc("ld-vectura.simulator.defaultSource");return t.key==="source"||t.key==="simulator"?e:`${t.key} · ${e}`},carrierColor(t){return{gls:"c1",dpd:"c2",dhl:"c3",post:"c3",ups:"c4"}[String(t??"").toLowerCase()]??"neutral"},day(t,e=!1){if(!/^\d{4}-\d{2}-\d{2}$/.test(String(t??"")))return"–";const r={day:"2-digit",month:"2-digit",year:"numeric",timeZone:"UTC"};return e&&(r.weekday="short"),new Intl.DateTimeFormat(this.locale,r).format(new Date(`${t}T00:00:00Z`))},moment(t){if(!t)return"–";const e=new Date(t);return Number.isNaN(e.getTime())?"–":new Intl.DateTimeFormat(this.locale,{weekday:"short",day:"2-digit",month:"2-digit",year:"numeric",hour:"2-digit",minute:"2-digit",timeZone:d}).format(e)},deliveryLabel(t){return t?t.earliest===t.latest?this.day(t.latest,!0):`${this.day(t.earliest,!0)} – ${this.day(t.latest,!0)}`:"–"}}};export{y as default};
