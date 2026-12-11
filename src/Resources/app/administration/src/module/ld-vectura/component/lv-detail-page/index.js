/**
 * Gemeinsamer Rahmen der Detailseiten (Muster Mensura lm-detail-page / LieferLotse ld-supplier-detail): Smart-Bar mit
 * Design-Schalter („Markieren“), Abbrechen/Speichern, Kopfkarte und Reiter (ldd-tabs, Design B).
 *
 * Slots: default (Inhalt des aktiven Reiters, Prop `active`), header-chips, header-meta.
 */
export default {
    template: `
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
</sw-page>`,

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['save', 'cancel', 'update:active', 'update:saveSuccess'],

    props: {
        title: { type: String, required: true },
        icon: { type: String, required: true },
        status: { type: Object, required: false, default: null },
        tabs: { type: Array, required: false, default: () => [] },
        active: { type: String, required: false, default: 'base' },
        ready: { type: Boolean, required: true },
        isLoading: { type: Boolean, required: false, default: false },
        canEdit: { type: Boolean, required: false, default: false },
        saveSuccess: { type: Boolean, required: false, default: false },
    },

    computed: {
        tooltipSave() {
            if (this.canEdit) {
                return { message: `${this.$device.getSystemKey()} + S`, appearance: 'light' };
            }

            return { showDelay: 300, message: this.$tc('sw-privileges.tooltip.warning'), disabled: this.canEdit, showOnDisabledElements: true };
        },
    },

    methods: {
        select(item) {
            this.$emit('update:active', typeof item === 'string' ? item : item?.name ?? 'base');
        },
    },
};
