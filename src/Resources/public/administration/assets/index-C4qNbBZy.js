const t={template:`
<sw-page class="lv-detail" :class="lvDesignClass">
    <template #smart-bar-header>
        <h2>{{ title }}</h2>
    </template>

    <template #smart-bar-actions>
        <lv-design-switch />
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
        <sw-card-view :class="lvDesignClass">
            <template v-if="!ready">
                <sw-skeleton variant="detail-bold" />
                <sw-skeleton />
            </template>
            <template v-else>
                <div v-if="lvDesign !== 'a'" class="lv-header" :class="'lv-header--' + lvDesign">
                    <span class="lv-header__icon"><mt-icon :name="icon" size="24px" /></span>
                    <div class="lv-header__main">
                        <h3 class="lv-header__title">
                            {{ title }}
                            <lv-status v-if="status" v-bind="status" />
                        </h3>
                        <div class="lv-header__meta"><slot name="header-meta" /></div>
                    </div>
                    <div v-if="lvDesign === 'b'" class="lv-header__chips"><slot name="header-chips" /></div>
                    <div v-else class="lv-header__stats"><slot name="header-stats" /></div>
                </div>

                <mt-tabs
                    v-if="lvDesign === 'a' && tabs.length > 1"
                    :position-identifier="'lv-detail-tabs-' + icon"
                    :items="tabs"
                    :default-item="active"
                    @new-item-active="select"
                />
                <lv-tabs v-else-if="lvDesign === 'b' && tabs.length > 1" :items="tabs" :active="active" :aria-label="title" @select="select" />

                <div :class="{ 'lv-split': lvDesign === 'c' && tabs.length > 1 }">
                    <lv-tabs v-if="lvDesign === 'c' && tabs.length > 1" vertical :items="tabs" :groups="groups" :active="active" :aria-label="title" @select="select" />
                    <div class="lv-detail__panels">
                        <slot :active="active" />
                    </div>
                </div>
            </template>
        </sw-card-view>
    </template>
</sw-page>`,mixins:[Shopware.Mixin.getByName("lv-design")],emits:["save","cancel","update:active","update:saveSuccess"],props:{title:{type:String,required:!0},icon:{type:String,required:!0},status:{type:Object,required:!1,default:null},tabs:{type:Array,required:!1,default:()=>[]},groups:{type:Object,required:!1,default:()=>({})},active:{type:String,required:!1,default:"base"},ready:{type:Boolean,required:!0},isLoading:{type:Boolean,required:!1,default:!1},canEdit:{type:Boolean,required:!1,default:!1},saveSuccess:{type:Boolean,required:!1,default:!1}},computed:{tooltipSave(){return this.canEdit?{message:`${this.$device.getSystemKey()} + S`,appearance:"light"}:{showDelay:300,message:this.$tc("sw-privileges.tooltip.warning"),disabled:this.canEdit,showOnDisabledElements:!0}}},methods:{select(e){this.$emit("update:active",typeof e=="string"?e:(e==null?void 0:e.name)??"base")}}};export{t as default};
