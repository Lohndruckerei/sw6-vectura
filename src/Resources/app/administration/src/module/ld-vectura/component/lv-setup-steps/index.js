const { Criteria } = Shopware.Data;

/**
 * Einrichtungsschritte (DESIGN.md 7.8): 1 Zonen → 2 Versandquellen → 3 Kundentarif.
 * Erledigte Schritte mit Häkchen, der nächste offene hervorgehoben; Schritt 3 folgt mit Fahrplan-Schritt 2.
 */
export default {
    template: `
<div class="ldd-empty-steps lv-setup-steps" role="list" :aria-label="$tc('ld-vectura.setup.title')">
    <component
        :is="step.route ? 'router-link' : 'span'"
        v-for="(step, index) in steps"
        :key="step.name"
        role="listitem"
        class="ldd-empty-step lv-setup-steps__step"
        :class="{ 'is--done': step.done, 'is--next': step.name === nextStep, 'is--current': step.name === current }"
        :to="step.route ? { name: step.route } : undefined"
    >
        <mt-icon v-if="step.done" name="regular-checkmark-s" size="12px" />
        <b v-else>{{ index + 1 }}</b>
        {{ step.label }}
        <small v-if="step.hint">{{ step.hint }}</small>
    </component>
</div>`,

    inject: ['repositoryFactory'],

    props: {
        current: { type: String, required: false, default: null },
    },

    data() {
        return { counts: { zone: null, source: null, tariff: null } };
    },

    computed: {
        steps() {
            return [
                { name: 'zone', route: 'ld.vectura.zone', label: this.$tc('ld-vectura.setup.zone'), done: this.counts.zone > 0 },
                { name: 'source', route: 'ld.vectura.source', label: this.$tc('ld-vectura.setup.source'), done: this.counts.source > 0 },
                { name: 'tariff', route: 'ld.vectura.tariff', label: this.$tc('ld-vectura.setup.tariff'), done: this.counts.tariff > 0 },
            ];
        },

        nextStep() {
            return this.steps.find((step) => !step.done)?.name ?? null;
        },
    },

    created() {
        this.load();
    },

    methods: {
        async load() {
            const count = async (entity) => {
                const criteria = new Criteria(1, 1);
                criteria.setTotalCountMode(1);
                criteria.addFilter(Criteria.equals('active', true));
                try {
                    return (await this.repositoryFactory.create(entity).searchIds(criteria)).total;
                } catch {
                    return null;
                }
            };

            const [zone, source, tariff] = await Promise.all([
                count('ld_vectura_zone'),
                count('ld_vectura_source'),
                count('ld_vectura_tariff'),
            ]);
            this.counts = { zone, source, tariff };
        },
    },
};
