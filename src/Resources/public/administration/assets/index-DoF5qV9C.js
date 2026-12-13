import{N as a}from"./ld-vectura-D6ZHunLG.js";const n={template:`
<sw-page class="lv-page" :class="lddDesignClass">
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
        <ldd-design-switch />
        <slot name="actions" />
    </template>

    <template #content>
        <div class="lv-page__content" :class="lddDesignClass">
            <ldd-tabs
                :items="navItems"
                :active="active"
                :aria-label="$tc('ld-vectura.general.mainMenuItem')"
                @select="go"
            />

            <slot />
        </div>
    </template>
</sw-page>`,mixins:[Shopware.Mixin.getByName("ldd-design")],props:{title:{type:String,required:!0},active:{type:String,required:!0},amount:{type:Number,required:!1,default:null}},computed:{navItems(){return a.map(e=>({name:e.name,label:this.$tc(`ld-vectura.areas.${e.name}.title`),icon:e.icon}))}},methods:{go(e){const t=a.find(s=>s.name===e);t&&e!==this.active&&this.$router.push({name:t.route})}}};export{n as default};
