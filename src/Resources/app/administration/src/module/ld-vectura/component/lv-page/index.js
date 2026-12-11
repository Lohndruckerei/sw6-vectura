import { NAV_ITEMS } from '../../constants';

/**
 * Gemeinsamer Seitenrahmen der Vectura-Bereiche (Muster Mensura lm-page):
 * Smart-Bar mit Titel, Design-Schalter („Markieren“) und Aktionen; Bereichsnavigation als Reiter oben (Design B).
 *
 * Slots: default (Inhalt), actions (weitere Smart-Bar-Buttons), search-bar (Suchleiste der Listen)
 */
export default {
    template: `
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
</sw-page>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    props: {
        title: { type: String, required: true },
        active: { type: String, required: true },
        amount: { type: Number, required: false, default: null },
    },

    computed: {
        navItems() {
            return NAV_ITEMS.map((item) => ({
                name: item.name,
                label: this.$tc(`ld-vectura.areas.${item.name}.title`),
                icon: item.icon,
            }));
        },
    },

    methods: {
        go(name) {
            const item = NAV_ITEMS.find((entry) => entry.name === name);
            if (item && name !== this.active) {
                this.$router.push({ name: item.route });
            }
        },
    },
};
