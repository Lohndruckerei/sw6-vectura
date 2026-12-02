import{h as l,j as n,F as s,t as d}from"./ld-vectura-BF5g3VuO.js";import{d as c}from"./detail-page-BUw2iGZ0.js";const m={template:`
<lv-detail-page
    icon="regular-euro"
    :title="pageTitle"
    :status="status"
    :ready="ready"
    :is-loading="isLoading"
    :can-edit="canEdit"
    :tabs="tabItems"
    :groups="{ tariff: $tc('ld-vectura.areas.tariff.title') }"
    v-model:active="activeTab"
    v-model:save-success="isSaveSuccessful"
    @save="onSave"
    @cancel="onCancel"
>
    <template #header-meta>
        <span v-if="entity.zone">{{ entity.zone.name }}</span>
        <span v-if="entity.shippingMethod">{{ entity.shippingMethod.translated?.name || entity.shippingMethod.name }}</span>
        <span>{{ $tc('ld-vectura.tariff.labelBasePrice') }}: {{ money(entity.basePrice) }}</span>
    </template>
    <template #header-chips>
        <lv-chip color="c1" icon="regular-euro" :label="money(entity.basePrice)" />
        <lv-chip v-if="entity.freeFrom" color="c3" icon="regular-star" :label="$tc('ld-vectura.tariff.chipFreeFrom', { amount: money(entity.freeFrom) }, 0)" />
    </template>
    <template #header-stats>
        <span class="lv-header__stat"><b>{{ money(entity.basePrice) }}</b>{{ $tc('ld-vectura.tariff.labelBasePrice') }}</span>
        <span class="lv-header__stat"><b>{{ tiers.length }}</b>{{ $tc('ld-vectura.tariff.tabs.tiers') }}</span>
        <span class="lv-header__stat"><b>{{ entity.freeFrom ? money(entity.freeFrom) : '–' }}</b>{{ $tc('ld-vectura.tariff.labelFreeFrom') }}</span>
    </template>

    <template #default="{ active }">
        <template v-if="active === 'base'">
            <lv-info-card name="tariff-detail" :title="$tc('ld-vectura.tariff.info.title')">
                {{ $tc('ld-vectura.tariff.info.detail') }}
            </lv-info-card>

            <mt-card position-identifier="lv-tariff-detail-base" :title="$tc('ld-vectura.general.cardBase')">
                <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
                    <mt-text-field
                        v-model="entity.name"
                        name="name"
                        :label="$tc('ld-vectura.tariff.labelName')"
                        :placeholder="$tc('ld-vectura.tariff.placeholderName')"
                        :help-text="$tc('ld-vectura.tariff.helpName')"
                        :error="entityNameError"
                        :disabled="!canEdit || undefined"
                        required
                    />
                    <sw-entity-single-select
                        v-model:value="entity.zoneId"
                        entity="ld_vectura_zone"
                        label-property="name"
                        :label="$tc('ld-vectura.tariff.labelZone')"
                        :placeholder="$tc('ld-vectura.tariff.placeholderZone')"
                        :help-text="$tc('ld-vectura.tariff.helpZone')"
                        :error="zoneError"
                        :disabled="!canEdit || undefined"
                        required
                        @update:value="onZoneChange"
                    />
                    <sw-entity-single-select
                        v-model:value="entity.shippingMethodId"
                        entity="shipping_method"
                        label-property="translated.name"
                        :label="$tc('ld-vectura.tariff.labelShippingMethod')"
                        :placeholder="$tc('ld-vectura.tariff.placeholderShippingMethod')"
                        :help-text="$tc('ld-vectura.tariff.helpShippingMethod')"
                        :error="methodError"
                        :disabled="!canEdit || undefined"
                        required
                        @update:value="onMethodChange"
                    />
                </sw-container>
                <mt-switch
                    v-model="entity.active"
                    name="active"
                    bordered
                    :label="$tc('ld-vectura.tariff.labelActive')"
                    :help-text="$tc('ld-vectura.tariff.helpActive')"
                    :disabled="!canEdit || undefined"
                />
            </mt-card>

            <mt-card position-identifier="lv-tariff-detail-price" :title="$tc('ld-vectura.tariff.cardPrice')">
                <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
                    <mt-number-field
                        v-model="entity.basePrice"
                        name="basePrice"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.labelBasePrice')"
                        :help-text="$tc('ld-vectura.tariff.helpBasePrice')"
                        :disabled="!canEdit || undefined"
                        required
                    />
                    <mt-number-field
                        v-model="entity.freeFrom"
                        name="freeFrom"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.labelFreeFrom')"
                        :help-text="$tc('ld-vectura.tariff.helpFreeFrom')"
                        :hint="$tc('ld-vectura.tariff.hintFreeFrom')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-number-field
                        v-model="entity.perAdditionalSource"
                        name="perAdditionalSource"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.labelPerAdditionalSource')"
                        :help-text="$tc('ld-vectura.tariff.helpPerAdditionalSource')"
                        :hint="$tc('ld-vectura.tariff.hintLater')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-select
                        v-model="entity.formatScope"
                        name="formatScope"
                        :options="scopeOptions"
                        :label="$tc('ld-vectura.tariff.labelFormatScope')"
                        :help-text="$tc('ld-vectura.tariff.helpFormatScope')"
                        :disabled="!canEdit || undefined"
                    />
                </sw-container>
                <mt-textarea
                    v-model="entity.notes"
                    name="notes"
                    :label="$tc('ld-vectura.general.labelNotes')"
                    :help-text="$tc('ld-vectura.tariff.helpNotes')"
                    :disabled="!canEdit || undefined"
                />
            </mt-card>
        </template>

        <template v-else-if="active === 'tiers'">
            <lv-info-card name="tariff-tiers" :title="$tc('ld-vectura.tariff.tiers.infoTitle')">
                {{ $tc('ld-vectura.tariff.tiers.infoText') }}
            </lv-info-card>

            <mt-card position-identifier="lv-tariff-detail-preview" :title="$tc('ld-vectura.tariff.preview.title')">
                <sw-container columns="minmax(200px, 260px) 1fr" gap="0 30px" align="center">
                    <mt-number-field
                        v-model="previewMm"
                        name="previewMm"
                        number-type="int"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.preview.label')"
                        :help-text="$tc('ld-vectura.tariff.preview.help')"
                    />
                    <p class="lv-tariff-preview" aria-live="polite">{{ previewText }}</p>
                </sw-container>
            </mt-card>

            <mt-card position-identifier="lv-tariff-detail-tiers" :title="$tc('ld-vectura.tariff.tiers.title')">
                <sw-empty-state
                    v-if="!tiers.length"
                    :title="$tc('ld-vectura.tariff.tiers.emptyTitle')"
                    :subline="$tc('ld-vectura.tariff.tiers.emptyText')"
                    icon="regular-crop"
                    :absolute="false"
                >
                    <template #actions>
                        <mt-button variant="primary" :disabled="!canEdit || undefined" @click="addTier">
                            {{ $tc('ld-vectura.tariff.tiers.add') }}
                        </mt-button>
                    </template>
                </sw-empty-state>

                <template v-else>
                    <table class="lv-transit lv-tiers">
                        <thead>
                            <tr>
                                <th class="is--number">{{ $tc('ld-vectura.tariff.tiers.columnFrom') }}</th>
                                <th class="is--number">{{ $tc('ld-vectura.tariff.tiers.columnPrice') }}</th>
                                <th>{{ $tc('ld-vectura.tariff.tiers.columnLabel') }}</th>
                                <th>{{ $tc('ld-vectura.tariff.tiers.columnRange') }}</th>
                                <th class="is--action"><span class="lv-muted">{{ $tc('ld-vectura.source.transit.columnAction') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(tier, index) in tiers" :key="tier.id" :class="{ 'is--hit': previewTier && previewTier.id === tier.id }">
                                <td class="is--number">
                                    <mt-number-field
                                        v-model="tier.fromMm"
                                        number-type="int"
                                        :min="0"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.columnFrom')"
                                        :error="tierErrors[tier.id]"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td class="is--number">
                                    <mt-number-field
                                        v-model="tier.price"
                                        number-type="float"
                                        :digits="2"
                                        :min="0"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.columnPrice')"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td>
                                    <mt-text-field
                                        v-model="tier.label"
                                        :placeholder="$tc('ld-vectura.tariff.tiers.placeholderLabel')"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.columnLabel')"
                                        :disabled="!canEdit || undefined"
                                    />
                                </td>
                                <td class="lv-muted">{{ rangeText(index) }}</td>
                                <td class="is--action">
                                    <button
                                        v-if="canEdit"
                                        v-tooltip="$tc('ld-vectura.tariff.tiers.remove')"
                                        type="button"
                                        class="lv-transit__clear"
                                        :aria-label="$tc('ld-vectura.tariff.tiers.remove')"
                                        @click="removeTier(tier)"
                                    >
                                        <mt-icon name="regular-trash" size="14px" />
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <div class="lv-tiers__actions">
                        <mt-button variant="secondary" size="small" :disabled="!canEdit || undefined" @click="addTier">
                            <mt-icon name="regular-plus-circle" size="14px" />
                            {{ $tc('ld-vectura.tariff.tiers.add') }}
                        </mt-button>
                    </div>
                </template>
            </mt-card>
        </template>
    </template>
</lv-detail-page>`,mixins:[c({entity:"ld_vectura_tariff",idProp:"tariffId",indexRoute:"ld.vectura.tariff",detailRoute:"ld.vectura.tariffDetail",headline:"ld-vectura.tariff.newTitle",associations:["zone","shippingMethod","formatTiers"],defaults:{active:!0,basePrice:0,perAdditionalSource:0,freeFrom:null,formatScope:"order"},tabs:["base","tiers"],duplicateMessage:"ld-vectura.tariff.errorDuplicate"})],props:{tariffId:{type:String,required:!1,default:null}},data(){return{previewMm:1250,zoneError:null,methodError:null,tierErrors:{},pickedZone:null,pickedMethod:null}},computed:{status(){if(!this.entity)return null;const{state:t,key:e}=d(this.entity);return{state:t,label:this.$tc(e)}},tierRepository(){return this.repositoryFactory.create("ld_vectura_format_tier")},tiers(){var t;return[...((t=this.entity)==null?void 0:t.formatTiers)??[]].sort((e,r)=>(e.fromMm??0)-(r.fromMm??0))},scopeOptions(){return s.map(t=>({value:t,label:this.$tc(`ld-vectura.tariff.scopes.${t}`),disabled:t==="shipment"}))},previewTier(){return n(this.tiers,Number(this.previewMm)||0)},previewText(){var i,a;const t=new Intl.NumberFormat("de-DE").format(Number(this.previewMm)||0),e=((i=this.previewTier)==null?void 0:i.price)??0,r=Number((a=this.entity)==null?void 0:a.basePrice)||0;return!this.previewTier||e<=0?this.$tc("ld-vectura.tariff.preview.none",{length:t,base:this.money(r)},0):this.$tc("ld-vectura.tariff.preview.result",{length:t,from:new Intl.NumberFormat("de-DE").format(this.previewTier.fromMm),base:this.money(r),surcharge:this.money(e),total:this.money(r+e)},0)},tabItems(){return[{name:"base",label:this.$tc("ld-vectura.tariff.tabs.base"),icon:"regular-euro",group:"tariff"},{name:"tiers",label:this.$tc("ld-vectura.tariff.tabs.tiers"),icon:"regular-crop",group:"tariff",count:this.tiers.length}]}},methods:{money(t){return l(t)},afterLoad(){this.zoneError=null,this.methodError=null,this.tierErrors={}},onZoneChange(t,e){var r,i,a;this.zoneError=null,this.pickedZone=(e==null?void 0:e.name)??null,this.suggestName(this.pickedZone??((r=this.entity.zone)==null?void 0:r.name),this.pickedMethod??((a=(i=this.entity.shippingMethod)==null?void 0:i.translated)==null?void 0:a.name))},onMethodChange(t,e){var r,i;this.methodError=null,this.pickedMethod=((r=e==null?void 0:e.translated)==null?void 0:r.name)??(e==null?void 0:e.name)??null,this.suggestName(this.pickedZone??((i=this.entity.zone)==null?void 0:i.name),this.pickedMethod)},suggestName(t,e){!this.entity.name&&t&&e&&(this.entity.name=`${t} · ${e}`)},addTier(){const t=this.tierRepository.create(Shopware.Context.api),e=this.tiers[this.tiers.length-1];t.tariffId=this.entity.id,t.fromMm=e?e.fromMm+100:500,t.price=e?e.price:0,t.label=null,this.entity.formatTiers.add(t)},removeTier(t){this.entity.formatTiers.remove(t.id)},rangeText(t){const e=this.tiers[t],r=this.tiers[t+1],i=a=>new Intl.NumberFormat("de-DE").format(a);return r?this.$tc("ld-vectura.tariff.tiers.range",{from:i(e.fromMm),to:i(r.fromMm-1)},0):this.$tc("ld-vectura.tariff.tiers.rangeOpen",{from:i(e.fromMm)},0)},beforeSave(){this.zoneError=this.entity.zoneId?null:{detail:this.$tc("ld-vectura.tariff.errorZone")},this.methodError=this.entity.shippingMethodId?null:{detail:this.$tc("ld-vectura.tariff.errorShippingMethod")};const t={},e={};return this.tiers.forEach(r=>{!Number.isInteger(r.fromMm)||r.fromMm<0?e[r.id]={detail:this.$tc("ld-vectura.tariff.tiers.errorFrom")}:t[r.fromMm]&&(e[r.id]={detail:this.$tc("ld-vectura.tariff.tiers.errorDuplicate")}),t[r.fromMm]=!0,r.price=Math.max(0,Number(r.price)||0),r.label=(r.label??"").trim()||null}),this.tierErrors=e,this.entity.basePrice=Math.max(0,Number(this.entity.basePrice)||0),this.entity.freeFrom=Number(this.entity.freeFrom)>0?Number(this.entity.freeFrom):null,this.entity.formatScope="order",Object.keys(e).length?this.activeTab="tiers":(this.zoneError||this.methodError)&&(this.activeTab="base"),!this.zoneError&&!this.methodError&&!Object.keys(e).length}}};export{m as default};
