import{u as n,x as s,y as l,F as o,v as c,D as d}from"./ld-vectura-B3e_641S.js";import{d as m}from"./detail-page-CXxoO2qA.js";const h={template:`
<lv-detail-page
    icon="regular-euro"
    :title="pageTitle"
    :status="status"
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
        <span v-if="entity.zone">{{ entity.zone.name }}</span>
        <span v-if="entity.shippingMethod">{{ entity.shippingMethod.translated?.name || entity.shippingMethod.name }}</span>
        <span>{{ $tc('ld-vectura.tariff.labelBasePrice') }}: {{ money(entity.basePrice) }}</span>
    </template>
    <template #header-chips>
        <ldd-chip color="c1" icon="regular-euro" :label="money(entity.basePrice)" />
        <ldd-chip v-if="entity.freeFrom" color="c3" icon="regular-star" :label="$tc('ld-vectura.tariff.chipFreeFrom', { amount: money(entity.freeFrom) }, 0)" />
        <ldd-chip v-if="entity.oversizeFromMm && entity.oversizePrice" color="c2" icon="regular-crop" :label="$tc('ld-vectura.tariff.chipOversize', { from: mm(entity.oversizeFromMm), amount: money(entity.oversizePrice) }, 0)" />
        <ldd-chip v-if="entity.weightFromKg && entity.weightBasePrice !== null && entity.weightBasePrice !== undefined" color="c4" icon="regular-layer-group" :label="$tc('ld-vectura.tariff.chipWeight', { from: kg(entity.weightFromKg), amount: money(entity.weightBasePrice) }, 0)" />
    </template>

    <template #default="{ active }">
        <template v-if="active === 'base'">
            <ldd-info-card name="tariff-detail" :title="$tc('ld-vectura.tariff.info.title')">
                {{ $tc('ld-vectura.tariff.info.detail') }}
            </ldd-info-card>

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

            <mt-card position-identifier="lv-tariff-detail-surcharges" :title="$tc('ld-vectura.tariff.surcharges.title')">
                <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 30px">
                    <mt-number-field
                        v-model="entity.weightFromKg"
                        name="weightFromKg"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.surcharges.labelWeightFrom')"
                        :help-text="$tc('ld-vectura.tariff.surcharges.helpWeightFrom')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-number-field
                        v-model="entity.weightBasePrice"
                        name="weightBasePrice"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.surcharges.labelWeightBasePrice')"
                        :help-text="$tc('ld-vectura.tariff.surcharges.helpWeightBasePrice')"
                        :error="weightError"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-number-field
                        v-model="entity.perAdditionalPackage"
                        name="perAdditionalPackage"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.surcharges.labelPerPackage')"
                        :help-text="$tc('ld-vectura.tariff.surcharges.helpPerPackage')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-number-field
                        v-model="entity.packageMaxWeight"
                        name="packageMaxWeight"
                        number-type="float"
                        :digits="1"
                        :min="0"
                        :placeholder="kg(defaultPackageMaxWeight)"
                        :label="$tc('ld-vectura.tariff.surcharges.labelPackageMaxWeight')"
                        :help-text="$tc('ld-vectura.tariff.surcharges.helpPackageMaxWeight')"
                        :hint="$tc('ld-vectura.tariff.surcharges.hintPackageMaxWeight')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-number-field
                        v-model="entity.oversizeFromMm"
                        name="oversizeFromMm"
                        number-type="int"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.surcharges.labelOversizeFrom')"
                        :help-text="$tc('ld-vectura.tariff.surcharges.helpOversizeFrom')"
                        :disabled="!canEdit || undefined"
                    />
                    <mt-number-field
                        v-model="entity.oversizePrice"
                        name="oversizePrice"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.surcharges.labelOversizePrice')"
                        :help-text="$tc('ld-vectura.tariff.surcharges.helpOversizePrice')"
                        :hint="$tc('ld-vectura.tariff.surcharges.hintOversizePrice')"
                        :error="oversizeError"
                        :disabled="!canEdit || undefined"
                    />
                </sw-container>
            </mt-card>

            <mt-card position-identifier="lv-tariff-detail-simulator" :title="$tc('ld-vectura.tariff.simulator.title')">
                <sw-container columns="repeat(auto-fit, minmax(180px, 1fr))" gap="0 30px">
                    <mt-number-field
                        v-model="simGoods"
                        name="simGoods"
                        number-type="float"
                        :digits="2"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.simulator.labelGoods')"
                        :help-text="$tc('ld-vectura.tariff.simulator.helpGoods')"
                    />
                    <mt-number-field
                        v-model="simLongest"
                        name="simLongest"
                        number-type="int"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.simulator.labelLongest')"
                        :help-text="$tc('ld-vectura.tariff.simulator.helpLongest')"
                    />
                    <mt-number-field
                        v-model="simWeight"
                        name="simWeight"
                        number-type="float"
                        :digits="1"
                        :min="0"
                        :label="$tc('ld-vectura.tariff.simulator.labelWeight')"
                        :help-text="$tc('ld-vectura.tariff.simulator.helpWeight')"
                    />
                </sw-container>
                <p class="lv-tariff-preview" aria-live="polite">{{ simulatorText }}</p>
            </mt-card>
        </template>

        <template v-else-if="active === 'tiers'">
            <ldd-info-card name="tariff-tiers" :title="$tc('ld-vectura.tariff.tiers.infoTitle')">
                {{ $tc('ld-vectura.tariff.tiers.infoText') }}
            </ldd-info-card>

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
                                <th class="is--action"><span class="ldd-muted">{{ $tc('ld-vectura.source.transit.columnAction') }}</span></th>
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
                                <td class="ldd-muted">{{ rangeText(index) }}</td>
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
</lv-detail-page>`,mixins:[m({entity:"ld_vectura_tariff",idProp:"tariffId",indexRoute:"ld.vectura.tariff",detailRoute:"ld.vectura.tariffDetail",headline:"ld-vectura.tariff.newTitle",associations:["zone","shippingMethod","formatTiers"],defaults:{active:!0,basePrice:0,perAdditionalSource:0,freeFrom:null,formatScope:"order",oversizeFromMm:null,oversizePrice:null,weightFromKg:null,weightBasePrice:null,perAdditionalPackage:null,packageMaxWeight:null},tabs:["base","tiers"],duplicateMessage:"ld-vectura.tariff.errorDuplicate"})],props:{tariffId:{type:String,required:!1,default:null}},data(){return{previewMm:1250,simGoods:150,simLongest:1250,simWeight:8,zoneError:null,methodError:null,weightError:null,oversizeError:null,tierErrors:{},pickedZone:null,pickedMethod:null,defaultPackageMaxWeight:d}},watch:{tariffId(e,t){e!==t&&(this.pickedZone=null,this.pickedMethod=null,this.afterLoad())}},computed:{status(){if(!this.entity)return null;const{state:e,key:t}=c(this.entity);return{state:e,label:this.$tc(t)}},tierRepository(){return this.repositoryFactory.create("ld_vectura_format_tier")},tiers(){var e;return[...((e=this.entity)==null?void 0:e.formatTiers)??[]].sort((t,r)=>(t.fromMm??0)-(r.fromMm??0))},scopeOptions(){return o.map(e=>({value:e,label:this.$tc(`ld-vectura.tariff.scopes.${e}`),disabled:e==="shipment"}))},previewTier(){return l(this.tiers,Number(this.previewMm)||0)},previewText(){var a,i;const e=new Intl.NumberFormat("de-DE").format(Number(this.previewMm)||0),t=((a=this.previewTier)==null?void 0:a.price)??0,r=Number((i=this.entity)==null?void 0:i.basePrice)||0;return!this.previewTier||t<=0?this.$tc("ld-vectura.tariff.preview.none",{length:e,base:this.money(r)},0):this.$tc("ld-vectura.tariff.preview.result",{length:e,from:new Intl.NumberFormat("de-DE").format(this.previewTier.fromMm),base:this.money(r),surcharge:this.money(t),total:this.money(r+t)},0)},simulatorText(){if(!this.entity)return"";const e=s(this.entity,{goodsNet:this.simGoods,longestPlateMm:this.simLongest,weightKg:this.simWeight}),t=l(this.tiers,Number(this.simLongest)||0),r=(t==null?void 0:t.price)??0,a=[e.free?this.$tc("ld-vectura.tariff.simulator.partFree"):this.$tc(e.weightTier?"ld-vectura.tariff.simulator.partWeightBase":"ld-vectura.tariff.simulator.partBase",{amount:this.money(e.base)},0)];return e.packageSurcharge>0&&a.push(this.$tc("ld-vectura.tariff.simulator.partPackages",{count:e.packages-1,amount:this.money(e.packageSurcharge)},0)),e.oversize&&a.push(this.$tc("ld-vectura.tariff.simulator.partOversize",{amount:this.money(e.oversizeSurcharge)},0)),this.$tc("ld-vectura.tariff.simulator.result",{packages:e.packages,parts:a.join(" + "),shipping:this.money(e.shipping),packaging:this.money(r),total:this.money(e.shipping+r)},0)},tabItems(){return[{name:"base",label:this.$tc("ld-vectura.tariff.tabs.base"),icon:"regular-euro"},{name:"tiers",label:this.$tc("ld-vectura.tariff.tabs.tiers"),icon:"regular-crop",count:this.tiers.length}]}},methods:{money(e){return n(e)},mm(e){return new Intl.NumberFormat("de-DE").format(Number(e)||0)},kg(e){return`${new Intl.NumberFormat("de-DE",{maximumFractionDigits:2}).format(Number(e)||0)} kg`},afterLoad(){this.zoneError=null,this.methodError=null,this.weightError=null,this.oversizeError=null,this.tierErrors={}},onZoneChange(e,t){var r,a,i;this.zoneError=null,this.pickedZone=(t==null?void 0:t.name)??null,this.suggestName(this.pickedZone??((r=this.entity.zone)==null?void 0:r.name),this.pickedMethod??((i=(a=this.entity.shippingMethod)==null?void 0:a.translated)==null?void 0:i.name))},onMethodChange(e,t){var r,a;this.methodError=null,this.pickedMethod=((r=t==null?void 0:t.translated)==null?void 0:r.name)??(t==null?void 0:t.name)??null,this.suggestName(this.pickedZone??((a=this.entity.zone)==null?void 0:a.name),this.pickedMethod)},suggestName(e,t){!this.entity.name&&e&&t&&(this.entity.name=`${e} · ${t}`)},addTier(){const e=this.tierRepository.create(Shopware.Context.api),t=this.tiers[this.tiers.length-1];e.tariffId=this.entity.id,e.fromMm=t?t.fromMm+100:500,e.price=t?t.price:0,e.label=null,this.entity.formatTiers.add(e)},removeTier(e){this.entity.formatTiers.remove(e.id)},rangeText(e){const t=this.tiers[e],r=this.tiers[e+1],a=i=>new Intl.NumberFormat("de-DE").format(i);return r?this.$tc("ld-vectura.tariff.tiers.range",{from:a(t.fromMm),to:a(r.fromMm-1)},0):this.$tc("ld-vectura.tariff.tiers.rangeOpen",{from:a(t.fromMm)},0)},beforeSave(){this.zoneError=this.entity.zoneId?null:{detail:this.$tc("ld-vectura.tariff.errorZone")},this.methodError=this.entity.shippingMethodId?null:{detail:this.$tc("ld-vectura.tariff.errorShippingMethod")};const e={},t={};this.tiers.forEach(i=>{!Number.isInteger(i.fromMm)||i.fromMm<0?t[i.id]={detail:this.$tc("ld-vectura.tariff.tiers.errorFrom")}:e[i.fromMm]&&(t[i.id]={detail:this.$tc("ld-vectura.tariff.tiers.errorDuplicate")}),e[i.fromMm]=!0,i.price=Math.max(0,Number(i.price)||0),i.label=(i.label??"").trim()||null}),this.tierErrors=t,this.entity.basePrice=Math.max(0,Number(this.entity.basePrice)||0),this.entity.freeFrom=Number(this.entity.freeFrom)>0?Number(this.entity.freeFrom):null;const r=i=>Number(i)>0?Number(i):null,a=i=>i==null||i===""?null:Math.max(0,Number(i)||0);return this.entity.weightFromKg=r(this.entity.weightFromKg),this.entity.weightBasePrice=a(this.entity.weightBasePrice),this.entity.perAdditionalPackage=r(this.entity.perAdditionalPackage),this.entity.packageMaxWeight=r(this.entity.packageMaxWeight),this.entity.oversizeFromMm=Number(this.entity.oversizeFromMm)>0?Math.round(Number(this.entity.oversizeFromMm)):null,this.entity.oversizePrice=r(this.entity.oversizePrice),this.weightError=this.entity.weightFromKg===null==(this.entity.weightBasePrice===null)?null:{detail:this.$tc("ld-vectura.tariff.surcharges.errorWeightPair")},this.oversizeError=this.entity.oversizeFromMm===null==(this.entity.oversizePrice===null)?null:{detail:this.$tc("ld-vectura.tariff.surcharges.errorOversizePair")},this.entity.formatScope="order",Object.keys(t).length?this.activeTab="tiers":(this.zoneError||this.methodError||this.weightError||this.oversizeError)&&(this.activeTab="base"),!this.zoneError&&!this.methodError&&!this.weightError&&!this.oversizeError&&!Object.keys(t).length}}};export{h as default};
