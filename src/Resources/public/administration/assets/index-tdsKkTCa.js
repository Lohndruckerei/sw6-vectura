const e={template:`
<nav
    class="lv-tabs"
    :aria-label="ariaLabel"
>
    <button
        v-for="item in items"
        :key="item.name"
        type="button"
        class="lv-tabs__item"
        :class="{ 'is--active': item.name === active, 'is--warn': item.warn }"
        :aria-current="item.name === active ? 'page' : undefined"
        @click="$emit('select', item.name)"
    >
        <mt-icon
            class="lv-tabs__icon"
            :name="item.icon"
            size="16px"
        />
        <span class="lv-tabs__label">{{ item.label }}</span>
        <span
            v-if="item.count !== undefined && item.count !== null"
            class="lv-tabs__count"
        >
            {{ item.count }}
        </span>
        <span
            v-if="item.urgent"
            class="lv-tabs__urgent"
        >
            · {{ item.urgent }} {{ item.urgentLabel || $tc('lv-design.tabs.urgent') }}
        </span>
        <mt-icon
            v-if="item.warn"
            v-tooltip="item.warnText || ''"
            class="lv-tabs__warn"
            name="regular-exclamation-triangle"
            size="12px"
        />
    </button>
</nav>`,emits:["select"],props:{items:{type:Array,required:!0},active:{type:String,required:!0},ariaLabel:{type:String,required:!1,default:null}}};export{e as default};
