import { CARRIER_COLORS, carrierState, isValidRegex, linesToList, listToLines } from '../../constants';
import detailPage from '../../detail-page';

/**
 * Carrier: Tracking-Link, Nummernmuster und Absender der Versandmails (KONZEPT 4.1, 7).
 */
export default {
    template: `
<lv-detail-page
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
        <lv-chip :color="entity.color || 'c1'" icon="regular-truck" :label="entity.name || entity.code || '–'" />
    </template>
    <template #header-stats>
        <span class="lv-header__stat" :class="{ 'is--warn': !entity.trackingUrl }">
            <b>{{ entity.trackingUrl ? $tc('ld-vectura.general.yes') : $tc('ld-vectura.general.no') }}</b>{{ $tc('ld-vectura.carrier.labelTrackingUrl') }}
        </span>
        <span class="lv-header__stat"><b>{{ senderList.length }}</b>{{ $tc('ld-vectura.carrier.labelMailSenders') }}</span>
    </template>

    <lv-info-card name="carrier-detail" :title="$tc('ld-vectura.carrier.info.title')">
        {{ $tc('ld-vectura.carrier.info.detail') }}
    </lv-info-card>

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
                    <lv-status v-if="entity.trackingPattern" v-bind="testStatus" />
                    <a v-if="testLink" :href="testLink" target="_blank" rel="noopener noreferrer">
                        <mt-icon name="regular-external-link" size="12px" />
                        {{ $tc('ld-vectura.carrier.openTracking') }}
                    </a>
                </template>
            </div>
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
</lv-detail-page>`,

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
        return { senderText: '', testCode: '', urlError: null, patternError: null };
    },

    computed: {
        status() {
            if (!this.entity) {
                return null;
            }
            const { state, key } = carrierState(this.entity);
            return { state, label: this.$tc(key) };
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
            this.urlError = null;
            this.patternError = null;
        },

        beforeSave() {
            const url = (this.entity.trackingUrl ?? '').trim();
            this.entity.trackingUrl = url || null;
            this.urlError = url && (!/^https?:\/\//.test(url) || !url.includes('{code}'))
                ? { detail: this.$tc('ld-vectura.carrier.errorTrackingUrl') }
                : null;

            const pattern = (this.entity.trackingPattern ?? '').trim();
            this.entity.trackingPattern = pattern || null;
            this.patternError = isValidRegex(pattern) ? null : { detail: this.$tc('ld-vectura.carrier.patternInvalid') };

            this.entity.code = (this.entity.code ?? '').trim().toLowerCase();
            this.entity.mailSenders = this.senderList;

            return !this.urlError && !this.patternError;
        },
    },
};
