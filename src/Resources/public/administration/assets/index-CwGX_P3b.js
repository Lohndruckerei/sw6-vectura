import{N as a}from"./ld-vectura-BF5g3VuO.js";const r={template:`
<sw-page class="lv-page" :class="lvDesignClass">
    <template v-if="$slots['search-bar']" #search-bar>
        <slot name="search-bar" />
    </template>

    <template #smart-bar-header>
        <h2>
            {{ title }}
            <span v-if="amount !== null" class="sw-page__smart-bar-amount">({{ amount }})</span>
        </h2>
    </template>

    <template #smart-bar-actions>
        <lv-design-switch />
        <slot name="actions" />
    </template>

    <template #content>
        <div class="lv-page__content" :class="lvDesignClass">
            <lv-tabs
                v-if="lvDesign === 'b'"
                :items="navItems"
                :active="active"
                :aria-label="$tc('ld-vectura.general.mainMenuItem')"
                @select="go"
            />

            <div v-if="lvDesign === 'c'" class="lv-split">
                <lv-tabs
                    vertical
                    :items="navItems"
                    :groups="navGroups"
                    :active="active"
                    :aria-label="$tc('ld-vectura.general.mainMenuItem')"
                    @select="go"
                />
                <div class="lv-page__main">
                    <slot />
                </div>
            </div>

            <slot v-else />
        </div>
    </template>
</sw-page>`,mixins:[Shopware.Mixin.getByName("lv-design")],props:{title:{type:String,required:!0},active:{type:String,required:!0},amount:{type:Number,required:!1,default:null}},computed:{navItems(){return a.map(e=>({name:e.name,label:this.$tc(`ld-vectura.areas.${e.name}.title`),icon:e.icon,group:e.group}))},navGroups(){return{start:this.$tc("ld-vectura.groups.start"),prices:this.$tc("ld-vectura.groups.prices"),setup:this.$tc("ld-vectura.groups.setup")}}},methods:{go(e){const t=a.find(s=>s.name===e);t&&e!==this.active&&this.$router.push({name:t.route})}}};export{r as default};
