import{al as r,am as s,an as d,M as c,ao as n}from"./ld-vectura-Cgei16yr.js";const u={template:`
<mt-card class="lv-source-profiles" position-identifier="lv-source-detail-profiles" :title="$tc('ld-vectura.profile.title')">
    <template #headerRight>
        <mt-button
            v-if="profiles.length"
            v-tooltip.bottom="{ message: $tc('sw-privileges.tooltip.warning'), disabled: canEdit, showOnDisabledElements: true }"
            variant="secondary"
            size="small"
            :disabled="!canEdit || undefined"
            @click="openCreate"
        >
            <mt-icon name="regular-plus-circle" size="14px" />
            {{ $tc('ld-vectura.profile.add') }}
        </mt-button>
    </template>

    <sw-empty-state
        v-if="!profiles.length"
        :title="$tc('ld-vectura.profile.emptyTitle')"
        :subline="$tc('ld-vectura.profile.emptyText')"
        icon="regular-clock"
        :absolute="false"
    >
        <template #actions>
            <mt-button variant="primary" :disabled="!canEdit || undefined" @click="openCreate">
                {{ $tc('ld-vectura.profile.add') }}
            </mt-button>
        </template>
    </sw-empty-state>

    <table v-else class="lv-transit lv-profiles">
        <thead>
            <tr>
                <th>{{ $tc('ld-vectura.profile.labelName') }}</th>
                <th>{{ $tc('ld-vectura.general.columnStatus') }}</th>
                <th class="is--number">{{ $tc('ld-vectura.profile.labelProductionDays') }}</th>
                <th>{{ $tc('ld-vectura.profile.labelCutoff') }}</th>
                <th>{{ $tc('ld-vectura.profile.labelServiceCode') }}</th>
                <th>{{ $tc('ld-vectura.profile.labelDeliveryKeys') }}</th>
                <th class="is--action"><span class="ldd-muted">{{ $tc('ld-vectura.source.transit.columnAction') }}</span></th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="profile in profiles" :key="profile.id" :class="{ 'is--inactive': !profile.active }">
                <td>
                    <a href="#" class="lv-profiles__name" @click.prevent="openEdit(profile)"><b>{{ profile.name }}</b></a>
                    <small class="ldd-muted"> · {{ $tc('ld-vectura.profile.labelKey') }} {{ profile.key }}</small>
                </td>
                <td><ldd-status v-bind="status(profile)" /></td>
                <td class="is--number">{{ daysLabel(profile.productionDays) }}</td>
                <td class="lv-num">
                    <span v-if="profile.cutoff">{{ profile.cutoff }}</span>
                    <span v-else class="ldd-muted" :title="$tc('ld-vectura.profile.cutoffInherited')">{{ fallbackCutoff }}*</span>
                    <small v-if="profile.dispatchCutoff" class="ldd-muted"> · {{ $tc('ld-vectura.profile.dispatchShort', { time: profile.dispatchCutoff }, 0) }}</small>
                </td>
                <td>
                    <span v-if="profile.serviceCode">{{ profile.serviceCode }}</span>
                    <span v-else class="ldd-muted">–</span>
                </td>
                <td>
                    <span v-for="key in profile.deliveryKeys ?? []" :key="key" class="lv-code">{{ key }}</span>
                    <span v-if="!(profile.deliveryKeys ?? []).length" class="ldd-muted">–</span>
                </td>
                <td class="is--action lv-profiles__actions">
                    <sw-context-button>
                        <sw-context-menu-item @click="openEdit(profile)">
                            {{ canEdit ? $tc('global.default.edit') : $tc('ld-vectura.general.view') }}
                        </sw-context-menu-item>
                        <sw-context-menu-item :disabled="!canEdit || undefined" @click="openCopy(profile)">
                            {{ $tc('ld-vectura.profile.copy') }}
                        </sw-context-menu-item>
                        <sw-context-menu-divider />
                        <sw-context-menu-item variant="danger" :disabled="!canEdit || undefined" @click="deleteProfile = profile">
                            {{ $tc('global.default.delete') }}
                        </sw-context-menu-item>
                    </sw-context-button>
                </td>
            </tr>
        </tbody>
    </table>
    <p v-if="profiles.length" class="ldd-muted lv-profiles__hint">{{ $tc('ld-vectura.profile.listHint', { cutoff: fallbackCutoff }, 0) }}</p>

    <sw-modal
        v-if="form"
        :class="lddDesignClass"
        :title="form.isNew ? $tc('ld-vectura.profile.newTitle') : $tc('ld-vectura.profile.editTitle', { name: form.name }, 0)"
        variant="large"
        @modal-close="form = null"
    >
        <sw-container columns="repeat(auto-fit, minmax(220px, 1fr))" gap="0 24px">
            <mt-text-field
                v-model="form.name"
                name="profileName"
                required
                :label="$tc('ld-vectura.profile.labelName')"
                :placeholder="$tc('ld-vectura.profile.placeholderName')"
                :help-text="$tc('ld-vectura.profile.helpName')"
                :error="errors.name"
                :disabled="!canEdit || undefined"
            />
            <mt-text-field
                v-model="form.key"
                name="profileKey"
                required
                :maxlength="8"
                :label="$tc('ld-vectura.profile.labelKey')"
                :placeholder="$tc('ld-vectura.profile.placeholderKey')"
                :help-text="$tc('ld-vectura.profile.helpKey')"
                :error="errors.key"
                :disabled="!canEdit || undefined"
            />
            <mt-number-field
                v-model="form.productionDays"
                name="productionDays"
                number-type="float"
                :digits="1"
                :step="0.5"
                :min="0.5"
                :max="30"
                required
                :label="$tc('ld-vectura.profile.labelProductionDays')"
                :help-text="$tc('ld-vectura.profile.helpProductionDays')"
                :error="errors.productionDays"
                :disabled="!canEdit || undefined"
            />
            <mt-number-field
                v-model="form.position"
                name="position"
                number-type="int"
                :min="0"
                :label="$tc('ld-vectura.profile.labelPosition')"
                :help-text="$tc('ld-vectura.profile.helpPosition')"
                :disabled="!canEdit || undefined"
            />
            <mt-text-field
                v-model="form.cutoff"
                name="profileCutoff"
                :label="$tc('ld-vectura.profile.labelCutoff')"
                :placeholder="$tc('ld-vectura.profile.placeholderCutoff', { cutoff: fallbackCutoff }, 0)"
                :help-text="$tc('ld-vectura.profile.helpCutoff')"
                :error="errors.cutoff"
                :disabled="!canEdit || undefined"
            />
            <mt-text-field
                v-model="form.dispatchCutoff"
                name="dispatchCutoff"
                :label="$tc('ld-vectura.profile.labelDispatchCutoff')"
                :placeholder="$tc('ld-vectura.profile.placeholderDispatchCutoff')"
                :help-text="$tc('ld-vectura.profile.helpDispatchCutoff')"
                :error="errors.dispatchCutoff"
                :disabled="!canEdit || undefined"
            />
            <mt-text-field
                v-model="form.serviceCode"
                name="serviceCode"
                :maxlength="64"
                :label="$tc('ld-vectura.profile.labelServiceCode')"
                :placeholder="$tc('ld-vectura.profile.placeholderServiceCode')"
                :help-text="$tc('ld-vectura.profile.helpServiceCode')"
                :disabled="!canEdit || undefined"
            />
        </sw-container>

        <sw-multi-tag-select
            :value="form.deliveryKeys"
            :label="$tc('ld-vectura.profile.labelDeliveryKeys')"
            :placeholder="$tc('ld-vectura.profile.placeholderDeliveryKeys')"
            :help-text="$tc('ld-vectura.profile.helpDeliveryKeys')"
            :disabled="!canEdit || undefined"
            @update:value="form.deliveryKeys = cleanKeys($event)"
        />
        <p v-if="!form.deliveryKeys.length" class="ldd-muted">{{ $tc('ld-vectura.profile.noDeliveryKeysHint') }}</p>

        <h4 class="lv-profiles__subtitle">{{ $tc('ld-vectura.profile.limitsTitle') }}</h4>
        <p class="ldd-muted">{{ $tc('ld-vectura.profile.limitsHint') }}</p>
        <sw-container columns="repeat(auto-fit, minmax(200px, 1fr))" gap="0 24px">
            <mt-number-field
                v-for="limit in limitFields"
                :key="limit"
                v-model="form.limits[limit]"
                :name="'limit-' + limit"
                :number-type="limit === 'maxAreaM2' ? 'float' : 'int'"
                :min="0"
                :label="$tc('ld-vectura.profile.limits.' + limit)"
                :help-text="$tc('ld-vectura.profile.limits.' + limit + 'Help')"
                :disabled="!canEdit || undefined"
            />
        </sw-container>

        <mt-switch
            v-model="form.active"
            name="profileActive"
            bordered
            :label="$tc('ld-vectura.profile.labelActive')"
            :help-text="$tc('ld-vectura.profile.helpActive')"
            :disabled="!canEdit || undefined"
        />
        <mt-textarea
            v-model="form.notes"
            name="profileNotes"
            :label="$tc('ld-vectura.general.labelNotes')"
            :help-text="$tc('ld-vectura.profile.helpNotes')"
            :disabled="!canEdit || undefined"
        />

        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="form = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button v-if="canEdit" size="small" variant="primary" @click="applyForm">{{ $tc('ld-vectura.profile.apply') }}</mt-button>
        </template>
    </sw-modal>

    <sw-modal v-if="deleteProfile" :class="lddDesignClass" :title="$tc('global.default.warning')" variant="small" @modal-close="deleteProfile = null">
        <p>{{ $tc('ld-vectura.profile.confirmDelete', { name: deleteProfile.name }, 0) }}</p>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="deleteProfile = null">{{ $tc('global.default.cancel') }}</mt-button>
            <mt-button size="small" variant="critical" @click="removeProfile">{{ $tc('global.default.delete') }}</mt-button>
        </template>
    </sw-modal>
</mt-card>`,inject:["repositoryFactory"],mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["changed"],props:{source:{type:Object,required:!0},canEdit:{type:Boolean,required:!1,default:!1},fallbackCutoff:{type:String,required:!1,default:"11:30"}},data(){return{form:null,errors:{},deleteProfile:null,revision:0}},computed:{profiles(){return this.revision,[...this.source.productionProfiles??[]].sort((e,t)=>(e.position??0)-(t.position??0)||(e.productionDays??0)-(t.productionDays??0))},limitFields(){return r}},methods:{status(e){const{state:t,key:i}=n(e);return{state:t,label:this.$tc(i)}},daysLabel(e){const t=Number(e);return t===.5?this.$tc("ld-vectura.profile.halfDay"):this.$tc("ld-vectura.profile.days",{days:t},t)},cleanKeys(e){return[...new Set((e??[]).map(t=>String(t).trim()).filter(t=>t!==""))]},nextPosition(){return this.profiles.reduce((e,t)=>Math.max(e,t.position??0),0)+10},toForm(e,t){const i={};return r.forEach(l=>{var a;const o=(a=e.limits)==null?void 0:a[l];i[l]=Number.isFinite(o)?o:null}),{isNew:t,id:t?null:e.id,key:e.key??"",name:e.name??"",productionDays:e.productionDays??1,position:e.position??this.nextPosition(),cutoff:e.cutoff??"",dispatchCutoff:e.dispatchCutoff??"",serviceCode:e.serviceCode??"",deliveryKeys:[...e.deliveryKeys??[]],limits:i,active:e.active??!0,notes:e.notes??""}},openCreate(){this.errors={},this.form=this.toForm({productionDays:1,active:!0},!0)},openEdit(e){this.errors={},this.form=this.toForm(e,!1)},openCopy(e){this.errors={},this.form=this.toForm({...e,key:"",name:`${e.name} (${this.$tc("ld-vectura.profile.copySuffix")})`,position:null,deliveryKeys:[]},!0)},validate(){const e=this.form,t={},i=String(e.key??"").trim().replace(",",".");return e.key=i,s(i)?this.profiles.some(l=>l.key===i&&l.id!==e.id)&&(t.key={detail:this.$tc("ld-vectura.profile.errorKeyDuplicate")}):t.key={detail:this.$tc("ld-vectura.profile.errorKey")},String(e.name??"").trim()||(t.name={detail:this.$tc("ld-vectura.profile.errorName")}),d(e.productionDays)||(t.productionDays={detail:this.$tc("ld-vectura.profile.errorProductionDays")}),["cutoff","dispatchCutoff"].forEach(l=>{e[l]=String(e[l]??"").trim(),c(e[l])||(t[l]={detail:this.$tc("ld-vectura.source.errorCutoff")})}),this.errors=t,Object.keys(t).length===0},applyForm(){if(!this.validate())return;const e=this.form;let t=e.isNew?null:this.source.productionProfiles.get(e.id);t||(t=this.repositoryFactory.create("ld_vectura_production_profile").create(Shopware.Context.api),t.sourceId=this.source.id,this.source.productionProfiles.add(t));const i={};r.forEach(l=>{Number.isFinite(e.limits[l])&&e.limits[l]>0&&(i[l]=e.limits[l])}),Object.assign(t,{key:e.key,name:e.name.trim(),productionDays:Number(e.productionDays),position:Number.isInteger(e.position)?e.position:0,cutoff:e.cutoff||null,dispatchCutoff:e.dispatchCutoff||null,serviceCode:String(e.serviceCode??"").trim()||null,deliveryKeys:this.cleanKeys(e.deliveryKeys),limits:Object.keys(i).length?i:null,active:!!e.active,notes:String(e.notes??"").trim()||null}),this.form=null,this.revision+=1,this.$emit("changed")},removeProfile(){this.source.productionProfiles.remove(this.deleteProfile.id),this.deleteProfile=null,this.revision+=1,this.$emit("changed")}}};export{u as default};
