import { NAV_ITEMS } from '../../constants';

/**
 * Gemeinsamer Seitenrahmen der Vectura-Bereiche (Muster Mensura lm-page):
 * Smart-Bar mit Titel, Design-Schalter und Aktionen; Bereichsnavigation je Design
 * (A: keine – Shopware-Menü genügt, B: Reiter oben, C: Seitennavigation links).
 *
 * Slots: default (Inhalt), actions (weitere Smart-Bar-Buttons), search-bar (Suchleiste der Listen)
 */
export default {
    template: `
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
</sw-page>`,

    mixins: [Shopware.Mixin.getByName('lv-design')],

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
                group: item.group,
            }));
        },

        navGroups() {
            return {
                start: this.$tc('ld-vectura.groups.start'),
                prices: this.$tc('ld-vectura.groups.prices'),
                setup: this.$tc('ld-vectura.groups.setup'),
            };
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
