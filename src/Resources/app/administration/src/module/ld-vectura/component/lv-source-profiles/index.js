import {
    PROFILE_LIMITS,
    isValidCutoff,
    isValidProductionDays,
    isValidProfileKey,
    profileState,
} from '../../constants';

/**
 * Produktionszeiten einer Versandquelle (`ld_vectura_production_profile`, Vertrag termine.md 3) im Reiter „Termine“:
 * Liste mit Status und Mensura-Werten, Bearbeiten im Dialog. Änderungen hängen an der Sammlung `productionProfiles`
 * der Quelle und werden mit ihr gespeichert (ein „Speichern“ für die ganze Seite).
 */
export default {
    template: `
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
</mt-card>`,

    inject: ['repositoryFactory'],

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    emits: ['changed'],

    props: {
        /** Versandquelle mit geladener Sammlung `productionProfiles` */
        source: { type: Object, required: true },
        canEdit: { type: Boolean, required: false, default: false },
        /** Annahmeschluss, der ohne eigenen Wert gilt (Quelle, sonst 11:30) */
        fallbackCutoff: { type: String, required: false, default: '11:30' },
    },

    data() {
        return { form: null, errors: {}, deleteProfile: null, revision: 0 };
    },

    computed: {
        profiles() {
            // revision: Sammlung ändert sich ohne neue Referenz
            // eslint-disable-next-line no-unused-expressions
            this.revision;

            return [...(this.source.productionProfiles ?? [])].sort((a, b) => (a.position ?? 0) - (b.position ?? 0)
                || (a.productionDays ?? 0) - (b.productionDays ?? 0));
        },

        limitFields() {
            return PROFILE_LIMITS;
        },
    },

    methods: {
        status(profile) {
            const { state, key } = profileState(profile);
            return { state, label: this.$tc(key) };
        },

        daysLabel(days) {
            const value = Number(days);
            if (value === 0.5) {
                return this.$tc('ld-vectura.profile.halfDay');
            }

            return this.$tc('ld-vectura.profile.days', { days: value }, value);
        },

        cleanKeys(keys) {
            return [...new Set((keys ?? []).map((key) => String(key).trim()).filter((key) => key !== ''))];
        },

        nextPosition() {
            return this.profiles.reduce((max, profile) => Math.max(max, profile.position ?? 0), 0) + 10;
        },

        toForm(profile, isNew) {
            const limits = {};
            PROFILE_LIMITS.forEach((limit) => {
                const value = profile.limits?.[limit];
                limits[limit] = Number.isFinite(value) ? value : null;
            });

            return {
                isNew,
                id: isNew ? null : profile.id,
                key: profile.key ?? '',
                name: profile.name ?? '',
                productionDays: profile.productionDays ?? 1,
                position: profile.position ?? this.nextPosition(),
                cutoff: profile.cutoff ?? '',
                dispatchCutoff: profile.dispatchCutoff ?? '',
                serviceCode: profile.serviceCode ?? '',
                deliveryKeys: [...(profile.deliveryKeys ?? [])],
                limits,
                active: profile.active ?? true,
                notes: profile.notes ?? '',
            };
        },

        openCreate() {
            this.errors = {};
            this.form = this.toForm({ productionDays: 1, active: true }, true);
        },

        openEdit(profile) {
            this.errors = {};
            this.form = this.toForm(profile, false);
        },

        openCopy(profile) {
            this.errors = {};
            this.form = this.toForm({ ...profile, key: '', name: `${profile.name} (${this.$tc('ld-vectura.profile.copySuffix')})`, position: null, deliveryKeys: [] }, true);
        },

        validate() {
            const form = this.form;
            const errors = {};
            const key = String(form.key ?? '').trim().replace(',', '.');
            form.key = key;
            if (!isValidProfileKey(key)) {
                errors.key = { detail: this.$tc('ld-vectura.profile.errorKey') };
            } else if (this.profiles.some((profile) => profile.key === key && profile.id !== form.id)) {
                errors.key = { detail: this.$tc('ld-vectura.profile.errorKeyDuplicate') };
            }
            if (!String(form.name ?? '').trim()) {
                errors.name = { detail: this.$tc('ld-vectura.profile.errorName') };
            }
            if (!isValidProductionDays(form.productionDays)) {
                errors.productionDays = { detail: this.$tc('ld-vectura.profile.errorProductionDays') };
            }
            ['cutoff', 'dispatchCutoff'].forEach((field) => {
                form[field] = String(form[field] ?? '').trim();
                if (!isValidCutoff(form[field])) {
                    errors[field] = { detail: this.$tc('ld-vectura.source.errorCutoff') };
                }
            });
            this.errors = errors;

            return Object.keys(errors).length === 0;
        },

        applyForm() {
            if (!this.validate()) {
                return;
            }
            const form = this.form;
            let profile = form.isNew ? null : this.source.productionProfiles.get(form.id);
            if (!profile) {
                profile = this.repositoryFactory.create('ld_vectura_production_profile').create(Shopware.Context.api);
                profile.sourceId = this.source.id;
                this.source.productionProfiles.add(profile);
            }

            const limits = {};
            PROFILE_LIMITS.forEach((limit) => {
                if (Number.isFinite(form.limits[limit]) && form.limits[limit] > 0) {
                    limits[limit] = form.limits[limit];
                }
            });

            Object.assign(profile, {
                key: form.key,
                name: form.name.trim(),
                productionDays: Number(form.productionDays),
                position: Number.isInteger(form.position) ? form.position : 0,
                cutoff: form.cutoff || null,
                dispatchCutoff: form.dispatchCutoff || null,
                serviceCode: String(form.serviceCode ?? '').trim() || null,
                deliveryKeys: this.cleanKeys(form.deliveryKeys),
                limits: Object.keys(limits).length ? limits : null,
                active: !!form.active,
                notes: String(form.notes ?? '').trim() || null,
            });

            this.form = null;
            this.revision += 1;
            this.$emit('changed');
        },

        removeProfile() {
            this.source.productionProfiles.remove(this.deleteProfile.id);
            this.deleteProfile = null;
            this.revision += 1;
            this.$emit('changed');
        },
    },
};
