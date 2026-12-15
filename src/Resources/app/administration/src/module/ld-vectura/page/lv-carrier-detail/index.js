import { CARRIER_COLORS, carrierState, isValidRegex, linesToList, listToLines } from '../../constants';
import detailPage from '../../detail-page';

/**
 * Carrier: Tracking-Link, Nummernmuster und Absender der Versandmails (KONZEPT 4.1, 7).
 */
export default {
    template: `
<ldd-detail-page
    :language-switch="false"
    icon="regular-truck"
    :title="pageTitle"
    :status="status"
    :ready="ready"
    :is-loading="isLoading"
    :can-edit="canEdit"
    v-model:save-success="isSaveSuccessful"
    @save="onSave"
    @cancel="onCancel"
>
    <template #header-meta>
        <span v-if="entity.code">{{ entity.code }}</span>
        <span v-if="entity.trackingUrl">{{ entity.trackingUrl }}</span>
    </template>
    <template #header-chips>
        <ldd-chip :color="entity.color || 'c1'" icon="regular-truck" :label="entity.name || entity.code || '–'" />
    </template>

    <ldd-info-card name="carrier-detail" :title="$tc('ld-vectura.carrier.info.title')">
        {{ $tc('ld-vectura.carrier.info.detail') }}
    </ldd-info-card>

    <mt-card position-identifier="lv-carrier-detail-base" :title="$tc('ld-vectura.general.cardBase')">
        <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
            <mt-text-field
                v-model="entity.name"
                name="name"
                :label="$tc('ld-vectura.carrier.labelName')"
                :placeholder="$tc('ld-vectura.carrier.placeholderName')"
                :help-text="$tc('ld-vectura.carrier.helpName')"
                :error="entityNameError"
                :disabled="!canEdit || undefined"
                required
            />
            <mt-text-field
                v-model="entity.code"
                name="code"
                :label="$tc('ld-vectura.carrier.labelCode')"
                :placeholder="$tc('ld-vectura.carrier.placeholderCode')"
                :help-text="$tc('ld-vectura.carrier.helpCode')"
                :error="entityCodeError"
                :disabled="!canEdit || undefined"
                required
            />
            <mt-select
                v-model="entity.color"
                name="color"
                :options="colorOptions"
                :label="$tc('ld-vectura.carrier.labelColor')"
                :help-text="$tc('ld-vectura.carrier.helpColor')"
                :disabled="!canEdit || undefined"
            />
        </sw-container>
        <mt-switch
            v-model="entity.active"
            name="active"
            bordered
            :label="$tc('ld-vectura.carrier.labelActive')"
            :help-text="$tc('ld-vectura.carrier.helpActive')"
            :disabled="!canEdit || undefined"
        />
    </mt-card>

    <mt-card position-identifier="lv-carrier-detail-tracking" :title="$tc('ld-vectura.carrier.cardTracking')">
        <mt-text-field
            v-model="entity.trackingUrl"
            name="trackingUrl"
            :label="$tc('ld-vectura.carrier.labelTrackingUrl')"
            :placeholder="$tc('ld-vectura.carrier.placeholderTrackingUrl')"
            :help-text="$tc('ld-vectura.carrier.helpTrackingUrl')"
            :error="urlError"
            :disabled="!canEdit || undefined"
        />
        <mt-text-field
            v-model="entity.trackingPattern"
            name="trackingPattern"
            :label="$tc('ld-vectura.carrier.labelTrackingPattern')"
            :placeholder="$tc('ld-vectura.carrier.placeholderTrackingPattern')"
            :help-text="$tc('ld-vectura.carrier.helpTrackingPattern')"
            :error="patternError"
            :disabled="!canEdit || undefined"
        />
        <mt-select
            v-model="entity.adapter"
            name="adapter"
            :options="adapterOptions"
            :label="$tc('ld-vectura.carrier.labelAdapter')"
            :help-text="$tc('ld-vectura.carrier.helpAdapter')"
            :disabled="!canEdit || undefined"
        />
        <sw-container columns="repeat(auto-fit, minmax(250px, 1fr))" gap="0 30px">
            <mt-text-field
                v-model="testCode"
                name="testCode"
                :label="$tc('ld-vectura.carrier.labelTestCode')"
                :placeholder="$tc('ld-vectura.carrier.placeholderTestCode')"
                :help-text="$tc('ld-vectura.carrier.helpTestCode')"
            />
            <div class="lv-carrier-detail__test" aria-live="polite">
                <template v-if="testCode">
                    <ldd-status v-if="entity.trackingPattern" v-bind="testStatus" />
                    <a v-if="testLink" :href="testLink" target="_blank" rel="noopener noreferrer">
                        <mt-icon name="regular-external-link" size="12px" />
                        {{ $tc('ld-vectura.carrier.openTracking') }}
                    </a>
                </template>
            </div>
        </sw-container>
    </mt-card>

    <mt-card position-identifier="lv-carrier-detail-damage" :title="$tc('ld-vectura.carrier.cardDamage')">
        <sw-container columns="minmax(160px, 1fr) 3fr" gap="0 30px">
            <mt-text-field
                v-model="damageDaysText"
                name="damageClaimDays"
                :label="$tc('ld-vectura.carrier.labelDamageClaimDays')"
                :placeholder="$tc('ld-vectura.carrier.placeholderDamageClaimDays')"
                :help-text="$tc('ld-vectura.carrier.helpDamageClaimDays')"
                :hint="damageDaysHint"
                :error="damageDaysError"
                :disabled="!canEdit || undefined"
            />
            <mt-text-field
                v-model="entity.damageClaimUrl"
                name="damageClaimUrl"
                :label="$tc('ld-vectura.carrier.labelDamageClaimUrl')"
                :placeholder="$tc('ld-vectura.carrier.placeholderDamageClaimUrl')"
                :help-text="$tc('ld-vectura.carrier.helpDamageClaimUrl')"
                :error="damageUrlError"
                :disabled="!canEdit || undefined"
            />
        </sw-container>
    </mt-card>

    <mt-card position-identifier="lv-carrier-detail-mail" :title="$tc('ld-vectura.carrier.cardMail')">
        <mt-textarea
            v-model="senderText"
            name="mailSenders"
            :label="$tc('ld-vectura.carrier.labelMailSenders')"
            :placeholder="$tc('ld-vectura.carrier.placeholderMailSenders')"
            :help-text="$tc('ld-vectura.carrier.helpMailSenders')"
            :hint="$tc('ld-vectura.carrier.hintMailSenders')"
            :disabled="!canEdit || undefined"
        />
        <mt-textarea
            v-model="entity.notes"
            name="notes"
            :label="$tc('ld-vectura.general.labelNotes')"
            :help-text="$tc('ld-vectura.carrier.helpNotes')"
            :disabled="!canEdit || undefined"
        />
    </mt-card>
</ldd-detail-page>`,

    mixins: [detailPage({
        entity: 'ld_vectura_carrier',
        idProp: 'carrierId',
        indexRoute: 'ld.vectura.carrier',
        detailRoute: 'ld.vectura.carrierDetail',
        headline: 'ld-vectura.carrier.newTitle',
        defaults: { active: true, color: 'c1', mailSenders: [] },
    })],

    props: {
        carrierId: { type: String, required: false, default: null },
    },

    data() {
        return {
            senderText: '',
            testCode: '',
            urlError: null,
            patternError: null,
            damageDaysText: '',
            damageDaysError: null,
            damageUrlError: null,
        };
    },

    computed: {
        status() {
            if (!this.entity) {
                return null;
            }
            const { state, key } = carrierState(this.entity);
            return { state, label: this.$tc(key) };
        },

        /** Anbindung (sendungen.md 11.1): keine bzw. Testversand; weitere Adapter kommen hier dazu */
        adapterOptions() {
            return ['', 'sandbox'].map((value) => ({
                value,
                label: this.$tc(`ld-vectura.carrier.adapters.${value || 'none'}`),
            }));
        },

        colorOptions() {
            return CARRIER_COLORS.map((color) => ({ value: color, label: this.$tc(`ld-vectura.carrier.colors.${color}`) }));
        },

        senderList() {
            return linesToList(this.senderText);
        },

        testMatches() {
            if (!this.testCode || !this.entity.trackingPattern || !isValidRegex(this.entity.trackingPattern)) {
                return null;
            }

            return new RegExp(this.entity.trackingPattern).test(this.testCode.trim());
        },

        testStatus() {
            if (this.testMatches === null) {
                return { state: 'err', label: this.$tc('ld-vectura.carrier.patternInvalid') };
            }

            return this.testMatches
                ? { state: 'ok', label: this.$tc('ld-vectura.carrier.patternMatch') }
                : { state: 'warn', label: this.$tc('ld-vectura.carrier.patternNoMatch') };
        },

        /** Schadensfrist leer = nicht gepflegt, 0 = unverzüglich, sonst Tage ab Versanddatum (Vertrag sendungen.md 7.1). */
        damageDaysHint() {
            const text = String(this.damageDaysText ?? '').trim();
            if (text === '') {
                return this.$tc('ld-vectura.carrier.hintDamageClaimDaysEmpty');
            }
            if (text === '0') {
                return this.$tc('ld-vectura.carrier.hintDamageClaimDaysImmediately');
            }

            return this.$tc('ld-vectura.carrier.hintDamageClaimDays');
        },

        testLink() {
            const url = this.entity.trackingUrl;
            if (!url || !this.testCode || !/^https?:\/\//.test(url)) {
                return null;
            }

            return url.replace('{code}', encodeURIComponent(this.testCode.trim()));
        },
    },

    methods: {
        afterLoad() {
            this.senderText = listToLines(this.entity.mailSenders);
            this.damageDaysText = this.entity.damageClaimDays === null || this.entity.damageClaimDays === undefined
                ? ''
                : String(this.entity.damageClaimDays);
            this.damageDaysError = null;
            this.damageUrlError = null;
            this.urlError = null;
            this.patternError = null;
        },

        beforeSave() {
            const url = (this.entity.trackingUrl ?? '').trim();
            this.entity.trackingUrl = url || null;
            this.urlError = url && (!/^https?:\/\//.test(url) || !url.includes('{code}'))
                ? { detail: this.$tc('ld-vectura.carrier.errorTrackingUrl') }
                : null;

            this.entity.adapter = this.entity.adapter || null;
            const pattern = (this.entity.trackingPattern ?? '').trim();
            this.entity.trackingPattern = pattern || null;
            this.patternError = isValidRegex(pattern) ? null : { detail: this.$tc('ld-vectura.carrier.patternInvalid') };

            this.entity.code = (this.entity.code ?? '').trim().toLowerCase();
            this.entity.mailSenders = this.senderList;

            const days = String(this.damageDaysText ?? '').trim();
            this.damageDaysError = days !== '' && (!/^\d{1,3}$/.test(days) || Number(days) > 365)
                ? { detail: this.$tc('ld-vectura.carrier.errorDamageClaimDays') }
                : null;
            if (!this.damageDaysError) {
                this.entity.damageClaimDays = days === '' ? null : Number(days);
            }

            const damageUrl = (this.entity.damageClaimUrl ?? '').trim();
            this.entity.damageClaimUrl = damageUrl || null;
            this.damageUrlError = damageUrl && (!/^https?:\/\//.test(damageUrl) || damageUrl.length > 500)
                ? { detail: this.$tc('ld-vectura.carrier.errorDamageClaimUrl') }
                : null;

            return !this.urlError && !this.patternError && !this.damageDaysError && !this.damageUrlError;
        },
    },
};
