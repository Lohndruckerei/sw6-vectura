import { isValidCutoff } from '../../constants';
import { toYmd } from '../../component/lv-order-shipments/shipments';

const { Criteria } = Shopware.Data;

const TIMEZONE = 'Europe/Berlin';

/** Bekannte `reason`-Schlüssel (Vertrag termine.md 4.2); Unbekanntes zeigt „nicht erreichbar“. */
const REASONS = ['too_late', 'no_delivery_day', 'holiday', 'past_date', 'no_zone', 'no_transit', 'no_profile',
    'unknown_line_item', 'not_scheduled', 'invalid_input'];

/** Versatz von Europe/Berlin an einem Tag und einer Uhrzeit, z. B. „+01:00“ (Winter) bzw. „+02:00“ (Sommer). */
function berlinOffset(ymd, hm) {
    const probe = new Date(`${ymd}T${hm}:00Z`);
    const name = new Intl.DateTimeFormat('en-US', { timeZone: TIMEZONE, timeZoneName: 'longOffset' })
        .formatToParts(probe)
        .find((part) => part.type === 'timeZoneName')?.value ?? 'GMT+01:00';
    const match = /GMT([+-]\d{2}):?(\d{2})?/.exec(name);

    return match ? `${match[1]}:${match[2] ?? '00'}` : '+01:00';
}

/**
 * Terminrechner (Simulator, TERMINE.md 4, Vertrag termine.md 6): rechnet über die Admin-API
 * `POST /api/_action/ld-vectura/schedule` vorwärts (ab einer Bezugszeit) oder rückwärts (ab einem Wunschtag) und zeigt
 * je Produktionszeit Frist, Produktionsstart, Versand und Zustellung. Rechnet nichts selbst, alles kommt vom Server.
 */
export default {
    template: `
<lv-page :title="$tc('ld-vectura.areas.schedule.title')" active="schedule">
    <template #actions>
        <mt-button variant="primary" size="default" :is-loading="isLoading" :disabled="isLoading || undefined" @click="calculate">
            <mt-icon name="regular-play" size="14px" /> {{ $tc('ld-vectura.simulator.calculate') }}
        </mt-button>
    </template>

    <div class="ldd-content lv-simulator">
        <ldd-info-card name="schedule-simulator" :title="$tc('ld-vectura.simulator.info.title')">
            {{ $tc('ld-vectura.simulator.info.text') }}
        </ldd-info-card>

        <mt-card position-identifier="lv-simulator-input" :title="$tc('ld-vectura.simulator.inputTitle')">
            <div class="lv-simulator__label">
                {{ $tc('ld-vectura.simulator.labelDirection') }}
                <sw-help-text :text="$tc('ld-vectura.simulator.helpDirection')" />
            </div>
            <div class="ldd-filters lv-simulator__direction" role="group" :aria-label="$tc('ld-vectura.simulator.labelDirection')">
                <button
                    v-for="item in directions"
                    :key="item"
                    type="button"
                    class="ldd-filter"
                    :class="{ 'is--active': direction === item }"
                    :aria-pressed="direction === item ? 'true' : 'false'"
                    @click="direction = item"
                >
                    <mt-icon :name="item === 'forward' ? 'regular-long-arrow-right' : 'regular-long-arrow-left'" size="12px" />
                    {{ $tc('ld-vectura.simulator.directions.' + item) }}
                </button>
            </div>

            <sw-container columns="repeat(auto-fit, minmax(240px, 1fr))" gap="0 24px">
                <sw-entity-single-select
                    v-model:value="sourceId"
                    entity="ld_vectura_source"
                    label-property="name"
                    :label="$tc('ld-vectura.simulator.labelSource')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderSource')"
                    :help-text="$tc('ld-vectura.simulator.helpSource')"
                />
                <mt-select
                    v-model="deliveryKey"
                    name="deliveryKey"
                    :options="deliveryKeyOptions"
                    :disabled="!sourceId || undefined"
                    :label="$tc('ld-vectura.simulator.labelDeliveryKey')"
                    :help-text="$tc('ld-vectura.simulator.helpDeliveryKey')"
                />
                <sw-entity-single-select
                    v-model:value="countryId"
                    entity="country"
                    :criteria="countryCriteria"
                    :label="$tc('ld-vectura.simulator.labelCountry')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderCountry')"
                    :help-text="$tc('ld-vectura.simulator.helpCountry')"
                    @update:value="onCountry"
                />
                <mt-text-field
                    v-model="zipcode"
                    name="zipcode"
                    :label="$tc('ld-vectura.simulator.labelZipcode')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderZipcode')"
                    :help-text="$tc('ld-vectura.simulator.helpZipcode')"
                />
                <mt-datepicker
                    v-if="direction === 'backward'"
                    v-model="desiredDate"
                    name="desiredDate"
                    date-type="date"
                    required
                    :label="$tc('ld-vectura.simulator.labelDesiredDate')"
                    :help-text="$tc('ld-vectura.simulator.helpDesiredDate')"
                    :error="errors.desiredDate"
                />
                <mt-datepicker
                    v-model="atDate"
                    name="atDate"
                    date-type="date"
                    :label="$tc('ld-vectura.simulator.labelAtDate')"
                    :help-text="$tc('ld-vectura.simulator.helpAtDate')"
                    :error="errors.at"
                />
                <mt-text-field
                    v-model="atTime"
                    name="atTime"
                    :label="$tc('ld-vectura.simulator.labelAtTime')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderAtTime')"
                    :help-text="$tc('ld-vectura.simulator.helpAtTime')"
                    :error="errors.atTime"
                />
                <sw-entity-single-select
                    v-model:value="salesChannelId"
                    entity="sales_channel"
                    :label="$tc('ld-vectura.simulator.labelSalesChannel')"
                    :placeholder="$tc('ld-vectura.simulator.placeholderSalesChannel')"
                    :help-text="$tc('ld-vectura.simulator.helpSalesChannel')"
                />
            </sw-container>
            <mt-banner v-if="error" variant="critical" icon="regular-times-circle">{{ error }}</mt-banner>
        </mt-card>

        <sw-empty-state
            v-if="!result && !isLoading"
            :title="$tc('ld-vectura.simulator.emptyTitle')"
            :subline="$tc('ld-vectura.simulator.emptyText')"
            icon="regular-clock"
            :absolute="false"
        >
            <template #actions>
                <mt-button variant="primary" @click="calculate">{{ $tc('ld-vectura.simulator.calculate') }}</mt-button>
            </template>
        </sw-empty-state>

        <template v-if="result">
            <div class="ldd-header lv-simulator__summary">
                <span class="ldd-header__icon"><mt-icon name="regular-clock" size="24px" /></span>
                <div class="ldd-header__main">
                    <h3 class="ldd-header__title">
                        {{ summaryTitle }}
                        <ldd-status v-bind="reachState(result.reachable, result.reason)" />
                    </h3>
                    <div class="ldd-header__meta">
                        <span>{{ $tc('ld-vectura.simulator.reference') }}: {{ moment(result.reference) }}</span>
                        <span v-if="result.zone">{{ $tc('ld-vectura.simulator.zone') }}: {{ result.zone.name }}</span>
                        <span v-else>{{ $tc('ld-vectura.simulator.noZone') }}</span>
                        <span v-if="result.deadline">{{ $tc('ld-vectura.simulator.nextChange') }}: {{ moment(result.deadline) }}</span>
                    </div>
                </div>
                <div class="ldd-header__stats">
                    <span v-tooltip="$tc('ld-vectura.simulator.helpEarliest')" class="ldd-header__stat">
                        <b>{{ day(result.earliestDeliveryDate, true) }}</b>
                        {{ $tc('ld-vectura.simulator.earliest') }}
                    </span>
                    <span v-if="result.order" v-tooltip="$tc('ld-vectura.simulator.helpOrderDate')" class="ldd-header__stat">
                        <b>{{ day(result.order.deliveryDate, true) }}</b>
                        {{ $tc('ld-vectura.simulator.orderDate') }}
                    </span>
                </div>
            </div>

            <mt-banner v-if="result.reason" :variant="result.reachable ? 'info' : 'attention'" icon="regular-exclamation-triangle">
                <b>{{ reasonText(result.reason) }}</b> {{ reasonHelp(result.reason) }}
            </mt-banner>

            <mt-card
                v-for="position in result.positions"
                :key="position.key"
                :position-identifier="'lv-simulator-position-' + position.key"
                :title="positionTitle(position)"
            >
                <div class="lv-simulator__position-meta">
                    <ldd-status v-bind="reachState(position.reachable, position.reason)" />
                    <ldd-chip v-if="position.carrier" :color="carrierColor(position.carrier.code)" icon="regular-truck" :label="position.carrier.name" :title="$tc('ld-vectura.simulator.carrierTitle')" />
                    <span v-if="position.selectedKey">{{ $tc('ld-vectura.simulator.selected', { key: position.selectedKey }, 0) }}</span>
                    <span v-if="position.deliveryDate">{{ $tc('ld-vectura.simulator.deliveryDate') }}: <b>{{ day(position.deliveryDate) }}</b></span>
                    <span v-if="position.reason" class="ldd-muted">{{ reasonText(position.reason) }}</span>
                </div>

                <sw-empty-state
                    v-if="!position.profiles.length"
                    :title="$tc('ld-vectura.simulator.noProfilesTitle')"
                    :subline="$tc('ld-vectura.simulator.noProfilesText')"
                    icon="regular-clock"
                    :absolute="false"
                >
                    <template v-if="position.source" #actions>
                        <mt-button variant="primary" @click="$router.push({ name: 'ld.vectura.sourceDetail', params: { id: position.source.id, tab: 'schedule' } })">
                            {{ $tc('ld-vectura.simulator.openSource') }}
                        </mt-button>
                    </template>
                </sw-empty-state>

                <table v-else class="lv-transit lv-simulator__profiles">
                    <thead>
                        <tr>
                            <th>{{ $tc('ld-vectura.simulator.columnProfile') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnDeadline') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnStart') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnShip') }}</th>
                            <th>{{ $tc('ld-vectura.simulator.columnDelivery') }}</th>
                            <th>{{ $tc('ld-vectura.general.columnStatus') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="profile in position.profiles" :key="profile.key" :class="{ 'is--hit': profile.key === position.selectedKey }">
                            <td>
                                <b>{{ profile.label }}</b>
                                <small class="ldd-muted"> · {{ $tc('ld-vectura.simulator.cutoffShort', { time: profile.cutoff }, 0) }}</small>
                            </td>
                            <td class="lv-num">{{ moment(profile.orderDeadline) }}</td>
                            <td class="lv-num">
                                {{ day(profile.productionStart, true) }}
                                <small v-if="direction === 'forward' && !profile.startsToday" class="ldd-muted"> · {{ $tc('ld-vectura.simulator.notToday') }}</small>
                            </td>
                            <td class="lv-num">{{ day(profile.shipDate, true) }}</td>
                            <td class="lv-num">{{ deliveryLabel(profile.delivery) }}</td>
                            <td>
                                <ldd-status v-bind="reachState(profile.reachable, profile.reason)" />
                                <small v-if="profile.reason" class="ldd-muted"> {{ reasonText(profile.reason) }}</small>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </mt-card>

            <mt-card v-if="direction === 'backward'" position-identifier="lv-simulator-closed" :title="$tc('ld-vectura.simulator.closedTitle')">
                <p class="ldd-muted">{{ $tc('ld-vectura.simulator.closedText') }}</p>
                <div v-if="holidays.length" class="lv-simulator__closed">
                    <span v-for="entry in holidays" :key="entry.date" class="lv-code">{{ day(entry.date, true) }} · {{ entry.name || $tc('ld-vectura.simulator.closedReasons.holiday') }}</span>
                </div>
                <p>{{ $tc('ld-vectura.simulator.closedSummary', { weekend: weekendCount, holidays: holidays.length }, 0) }}</p>
            </mt-card>

            <details class="lv-simulator__raw">
                <summary>{{ $tc('ld-vectura.simulator.raw') }}</summary>
                <pre>{{ JSON.stringify(result, null, 2) }}</pre>
            </details>
        </template>
    </div>
</lv-page>`,

    inject: ['repositoryFactory'],

    mixins: [Shopware.Mixin.getByName('ldd-design')],

    data() {
        return {
            direction: 'forward',
            sourceId: this.$route?.query?.sourceId ?? null,
            deliveryKey: '',
            profiles: [],
            countryId: null,
            countryIso: 'DE',
            zipcode: '',
            desiredDate: null,
            atDate: null,
            atTime: '',
            salesChannelId: null,
            result: null,
            error: null,
            errors: {},
            isLoading: false,
        };
    },

    metaInfo() {
        return { title: this.$createTitle(this.$tc('ld-vectura.areas.schedule.title')) };
    },

    computed: {
        directions() {
            return ['forward', 'backward'];
        },

        locale() {
            return Shopware.Store.get('session').currentLocale ?? 'de-DE';
        },

        countryCriteria() {
            const criteria = new Criteria(1, 25);
            criteria.addSorting(Criteria.sort('position', 'ASC'));
            criteria.addSorting(Criteria.sort('name', 'ASC'));

            return criteria;
        },

        deliveryKeyOptions() {
            const options = [{ value: '', label: this.$tc('ld-vectura.simulator.allProfiles') }];
            this.profiles.forEach((profile) => {
                (profile.deliveryKeys ?? []).forEach((key) => {
                    options.push({ value: key, label: `${key} → ${profile.name}` });
                });
            });

            return options;
        },

        summaryTitle() {
            if (!this.result) {
                return '';
            }
            if (this.direction === 'backward') {
                return this.$tc('ld-vectura.simulator.summaryBackward', { date: this.day(this.result.desiredDate, true) }, 0);
            }

            return this.$tc('ld-vectura.simulator.summaryForward', { date: this.moment(this.result.reference) }, 0);
        },

        holidays() {
            return (this.result?.closedDays ?? []).filter((entry) => entry.reason === 'holiday');
        },

        weekendCount() {
            return (this.result?.closedDays ?? []).filter((entry) => entry.reason === 'weekend').length;
        },
    },

    watch: {
        sourceId: {
            immediate: true,
            handler() {
                this.deliveryKey = '';
                this.loadProfiles();
            },
        },
    },

    created() {
        this.loadDefaultCountry();
    },

    methods: {
        async loadDefaultCountry() {
            const criteria = new Criteria(1, 1);
            criteria.addFilter(Criteria.equals('iso', 'DE'));
            try {
                const country = (await this.repositoryFactory.create('country').search(criteria)).first();
                if (country && !this.countryId) {
                    this.countryId = country.id;
                    this.countryIso = country.iso;
                }
            } catch {
                // ohne Leserecht auf Länder bleibt DE als ISO-Code
            }
        },

        async loadProfiles() {
            this.profiles = [];
            if (!this.sourceId) {
                return;
            }
            const criteria = new Criteria(1, 50);
            criteria.addFilter(Criteria.equals('sourceId', this.sourceId));
            criteria.addFilter(Criteria.equals('active', true));
            criteria.addSorting(Criteria.sort('position', 'ASC'));
            try {
                this.profiles = [...await this.repositoryFactory.create('ld_vectura_production_profile').search(criteria)];
            } catch {
                this.profiles = [];
            }
        },

        onCountry(id, item) {
            this.countryIso = id ? (item?.iso ?? this.countryIso) : null;
        },

        body() {
            const errors = {};
            const body = {};
            if (this.countryIso) {
                body.countryIso = this.countryIso;
            }
            if (this.zipcode.trim()) {
                body.zipcode = this.zipcode.trim();
            }
            if (this.salesChannelId) {
                body.salesChannelId = this.salesChannelId;
            }
            if (this.direction === 'backward') {
                const desired = toYmd(this.desiredDate);
                if (!desired) {
                    errors.desiredDate = { detail: this.$tc('ld-vectura.simulator.errorDesiredDate') };
                }
                body.desiredDate = desired;
            }

            const time = this.atTime.trim();
            if (time && !isValidCutoff(time)) {
                errors.atTime = { detail: this.$tc('ld-vectura.simulator.errorAtTime') };
            }
            const atDay = toYmd(this.atDate);
            if (atDay || time) {
                const ymd = atDay ?? toYmd(new Date());
                const hm = time || '00:00';
                body.at = `${ymd}T${hm}:00${berlinOffset(ymd, hm)}`;
            }

            if (this.sourceId && this.deliveryKey) {
                body.positions = [{ id: 'simulator', sourceId: this.sourceId, deliveryKey: this.deliveryKey }];
            } else if (this.sourceId) {
                body.sourceId = this.sourceId;
            }
            this.errors = errors;

            return Object.keys(errors).length ? null : body;
        },

        async calculate() {
            const body = this.body();
            this.error = null;
            if (!body) {
                return;
            }

            this.isLoading = true;
            try {
                const { httpClient } = Shopware.Application.getContainer('init');
                const { data } = await httpClient.post('/_action/ld-vectura/schedule', body, {
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        Authorization: `Bearer ${Shopware.Service('loginService').getToken()}`,
                    },
                });
                this.result = data;
            } catch (exception) {
                this.result = null;
                this.error = this.errorMessage(exception);
            } finally {
                this.isLoading = false;
            }
        },

        errorMessage(exception) {
            const status = exception?.response?.status;
            const apiError = exception?.response?.data?.errors?.[0] ?? null;
            if (status === 403) {
                return this.$tc('ld-vectura.simulator.errorForbidden');
            }
            if (apiError?.meta?.invalidFields) {
                return this.$tc('ld-vectura.simulator.errorInvalid', { fields: apiError.meta.invalidFields.join(', ') }, 0);
            }

            return this.$tc('ld-vectura.simulator.errorUnknown', { status: status ?? '–' }, 0);
        },

        reachState(reachable, reason) {
            if (reachable === null || reason === 'not_scheduled') {
                return { state: 'off', label: this.$tc('ld-vectura.simulator.notScheduled') };
            }
            if (reachable === false) {
                return { state: 'err', label: this.$tc('ld-vectura.simulator.unreachable') };
            }
            if (reason) {
                return { state: 'warn', label: this.$tc('ld-vectura.simulator.reachableWithReason') };
            }

            return { state: 'ok', label: this.$tc('ld-vectura.simulator.reachable') };
        },

        reasonText(reason) {
            return this.$tc(`ld-vectura.simulator.reasons.${REASONS.includes(reason) ? reason : 'unknown'}`);
        },

        reasonHelp(reason) {
            return this.$tc(`ld-vectura.simulator.reasonHelp.${REASONS.includes(reason) ? reason : 'unknown'}`);
        },

        positionTitle(position) {
            const source = position.source?.name ?? this.$tc('ld-vectura.simulator.defaultSource');

            return position.key === 'source' || position.key === 'simulator'
                ? source
                : `${position.key} · ${source}`;
        },

        carrierColor(code) {
            return { gls: 'c1', dpd: 'c2', dhl: 'c3', post: 'c3', ups: 'c4' }[String(code ?? '').toLowerCase()] ?? 'neutral';
        },

        day(value, withWeekday = false) {
            if (!/^\d{4}-\d{2}-\d{2}$/.test(String(value ?? ''))) {
                return '–';
            }
            const options = { day: '2-digit', month: '2-digit', year: 'numeric', timeZone: 'UTC' };
            if (withWeekday) {
                options.weekday = 'short';
            }

            return new Intl.DateTimeFormat(this.locale, options).format(new Date(`${value}T00:00:00Z`));
        },

        moment(value) {
            if (!value) {
                return '–';
            }
            const date = new Date(value);
            if (Number.isNaN(date.getTime())) {
                return '–';
            }

            return new Intl.DateTimeFormat(this.locale, {
                weekday: 'short', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: TIMEZONE,
            }).format(date);
        },

        deliveryLabel(delivery) {
            if (!delivery) {
                return '–';
            }
            if (delivery.earliest === delivery.latest) {
                return this.day(delivery.latest, true);
            }

            return `${this.day(delivery.earliest, true)} – ${this.day(delivery.latest, true)}`;
        },
    },
};
