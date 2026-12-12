const t={template:`
<sw-page class="lv-detail" :class="lddDesignClass">
    <template #smart-bar-header>
        <h2>{{ title }}</h2>
    </template>

    <template #smart-bar-actions>
        <ldd-design-switch />
        <mt-button v-tooltip.bottom="{ message: 'ESC', appearance: 'light' }" variant="secondary" size="default" :disabled="isLoading || undefined" @click="$emit('cancel')">
            {{ $tc('global.default.cancel') }}
        </mt-button>
        <sw-button-process
            :process-success="saveSuccess"
            v-tooltip.bottom="tooltipSave"
            :is-loading="isLoading"
            :disabled="isLoading || !canEdit || undefined"
            variant="primary"
            @update:process-success="$emit('update:saveSuccess', $event)"
            @click.prevent="$emit('save')"
        >
            {{ $tc('global.default.save') }}
        </sw-button-process>
    </template>

    <template #content>
        <sw-card-view :class="lddDesignClass">
            <template v-if="!ready">
                <sw-skeleton variant="detail-bold" />
                <sw-skeleton />
            </template>
            <template v-else>
                <div class="ldd-header">
                    <span class="ldd-header__icon"><mt-icon :name="icon" size="24px" /></span>
                    <div class="ldd-header__main">
                        <h3 class="ldd-header__title">
                            {{ title }}
                            <ldd-status v-if="status" v-bind="status" />
                        </h3>
                        <div class="ldd-header__meta"><slot name="header-meta" /></div>
                    </div>
                    <div class="ldd-header__chips"><slot name="header-chips" /></div>
                </div>

                <ldd-tabs v-if="tabs.length > 1" :items="tabs" :active="active" :aria-label="title" @select="select" />

                <div class="lv-detail__panels">
                    <slot :active="active" />
                </div>
            </template>
        </sw-card-view>
    </template>
</sw-page>`,mixins:[Shopware.Mixin.getByName("ldd-design")],emits:["save","cancel","update:active","update:saveSuccess"],props:{title:{type:String,required:!0},icon:{type:String,required:!0},status:{type:Object,required:!1,default:null},tabs:{type:Array,required:!1,default:()=>[]},active:{type:String,required:!1,default:"base"},ready:{type:Boolean,required:!0},isLoading:{type:Boolean,required:!1,default:!1},canEdit:{type:Boolean,required:!1,default:!1},saveSuccess:{type:Boolean,required:!1,default:!1}},computed:{tooltipSave(){return this.canEdit?{message:`${this.$device.getSystemKey()} + S`,appearance:"light"}:{showDelay:300,message:this.$tc("sw-privileges.tooltip.warning"),disabled:this.canEdit,showOnDisabledElements:!0}}},methods:{select(e){this.$emit("update:active",typeof e=="string"?e:(e==null?void 0:e.name)??"base")}}};export{t as default};
