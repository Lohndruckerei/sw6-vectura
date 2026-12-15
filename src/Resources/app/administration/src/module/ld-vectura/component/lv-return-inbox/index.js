import './lv-return-inbox.scss';
import { apiErrorMessage } from '../lv-order-shipments/shipments';
import { formatDateTime, formatTime } from '../../../../ld-admin-design/format';
import { CONDITION_STATE, RETURN_CONDITIONS, fetchReturnInbox, receiveReturn, singleMatch } from '../../returns';

/**
 * Station „Retouren-Eingang“ im Versand-Arbeitsplatz (Stationen Stufe 6, Vertrag sendungen.md 10.2): erwartete Retouren aus Ordo
 * (angenommen bzw. Schein beim Kunden) und die heute gebuchten Eingänge. „Eingang buchen“ mit Zustand und Notiz löst
 * `vectura.return.received` aus; Ordo übernimmt sofort. Ein eindeutiger Treffer der Suche (Scanner) öffnet das Buchen von selbst.
 */
export default {
    template: `
<div class="lv-returns">
    <mt-banner v-if="loadError" variant="critical" class="lv-returns__banner">{{ loadError }}</mt-banner>
    <mt-banner v-if="data && !data.ordo" variant="attention" class="lv-returns__banner">{{ $tc('ld-vectura.dispatch.returns.noOrdo') }}</mt-banner>
    <mt-banner
        v-if="result"
        :variant="result.ok ? 'positive' : 'critical'"
        class="lv-returns__banner"
        closable
        @close="result = null"
    >{{ result.text }}</mt-banner>

    <ldd-help-hint :title="$tc('ld-vectura.dispatch.returns.helpTitle')">{{ $tc('ld-vectura.dispatch.returns.help') }}</ldd-help-hint>

    <div class="lv-returns__toolbar">
        <h3 class="lv-returns__heading">{{ $tc('ld-vectura.dispatch.returns.expected') }}</h3>
        <span class="lv-returns__spacer"></span>
        <mt-button size="small" variant="secondary" :disabled="loading || undefined" @click="load">
            <mt-icon name="regular-undo" size="14px" />
            {{ $tc('ld-vectura.dispatch.reload') }}
        </mt-button>
    </div>

    <mt-loader v-if="loading && !data" />
    <mt-empty-state
        v-else-if="data && expected.length === 0"
        class="lv-returns__empty"
        icon="regular-undo"
        :headline="$tc(term ? 'ld-vectura.dispatch.returns.noMatchTitle' : 'ld-vectura.dispatch.areas.returns.emptyTitle')"
        :description="$tc(term ? 'ld-vectura.dispatch.returns.noMatchText' : 'ld-vectura.dispatch.areas.returns.emptyText')"
    />
    <table v-else-if="data" class="lv-returns__table">
        <thead>
            <tr>
                <th>{{ $tc('ld-vectura.dispatch.returns.number') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.order') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.positions') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.reason') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.label') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.since') }}</th>
                <th v-if="canEdit"></th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="item in expected" :key="item.returnId">
                <td>
                    <strong class="lv-returns__number">{{ item.number }}</strong>
                    <ldd-status :state="item.state === 'label_sent' ? 'ok' : 'warn'" :label="$tc('ld-vectura.dispatch.returns.state.' + item.state)" />
                </td>
                <td>
                    <router-link v-if="item.orderId" :to="{ name: 'sw.order.detail.general', params: { id: item.orderId } }">{{ item.orderNumber || '–' }}</router-link>
                    <span v-else>–</span>
                    <div class="lv-returns__sub">{{ item.customerName || '–' }}</div>
                </td>
                <td>
                    <ul class="lv-returns__positions">
                        <li v-for="(position, index) in item.positions" :key="index">
                            {{ position.quantity }} × {{ position.positionNumber ? position.positionNumber + ' · ' : '' }}{{ position.label }}
                            <ldd-chip
                                v-if="position.custom"
                                color="neutral"
                                icon="regular-pencil"
                                :label="$tc('ld-vectura.dispatch.returns.custom')"
                                :title="$tc('ld-vectura.dispatch.returns.custom')"
                            />
                        </li>
                    </ul>
                    <div v-if="item.note" class="lv-returns__sub">{{ item.note }}</div>
                </td>
                <td>{{ $tc('ld-vectura.dispatch.returns.reasons.' + item.reason) }}</td>
                <td>
                    <template v-if="item.label">
                        {{ [item.label.carrier, item.label.trackingCode].filter(Boolean).join(' · ') || $tc('ld-vectura.dispatch.returns.labelManual') }}
                    </template>
                    <span v-else class="lv-returns__sub">{{ $tc('ld-vectura.dispatch.returns.labelNone') }}</span>
                </td>
                <td>{{ formatDateTime(item.since, { short: true }) }}</td>
                <td v-if="canEdit" class="lv-returns__action">
                    <mt-button size="small" variant="primary" :disabled="busy || undefined" @click="open(item)">
                        <mt-icon name="regular-inbox" size="14px" />
                        {{ $tc('ld-vectura.dispatch.returns.receiveButton') }}
                    </mt-button>
                </td>
            </tr>
        </tbody>
    </table>

    <h3 class="lv-returns__heading lv-returns__heading--received">{{ $tc('ld-vectura.dispatch.returns.receivedToday') }}</h3>
    <p v-if="data && received.length === 0" class="lv-returns__sub">{{ $tc('ld-vectura.dispatch.returns.receivedEmpty') }}</p>
    <table v-else-if="data" class="lv-returns__table">
        <thead>
            <tr>
                <th>{{ $tc('ld-vectura.dispatch.returns.time') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.number') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.order') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.condition') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.note') }}</th>
                <th>{{ $tc('ld-vectura.dispatch.returns.actor') }}</th>
            </tr>
        </thead>
        <tbody>
            <tr v-for="entry in received" :key="entry.returnId">
                <td>{{ formatTime(entry.receivedAt) }}</td>
                <td><strong>{{ entry.number }}</strong></td>
                <td>
                    <router-link v-if="entry.orderId" :to="{ name: 'sw.order.detail.general', params: { id: entry.orderId } }">{{ entry.orderNumber || '–' }}</router-link>
                    <span v-else>–</span>
                </td>
                <td><ldd-status :state="conditionState(entry.condition)" :label="$tc('ld-vectura.dispatch.returns.conditions.' + entry.condition)" /></td>
                <td>{{ entry.note || '–' }}</td>
                <td>{{ entry.actor || '–' }}</td>
            </tr>
        </tbody>
    </table>

    <sw-modal
        v-if="booking"
        :class="['lv-returns__modal', lddDesignClass]"
        :title="$tc('ld-vectura.dispatch.returns.receiveTitle', 0, { number: booking.item.number })"
        variant="small"
        @modal-close="booking = null"
    >
        <p>{{ $tc('ld-vectura.dispatch.returns.receiveText') }}</p>
        <ul class="lv-returns__positions">
            <li v-for="(position, index) in booking.item.positions" :key="index">
                {{ position.quantity }} × {{ position.positionNumber ? position.positionNumber + ' · ' : '' }}{{ position.label }}
            </li>
        </ul>
        <mt-select
            name="returnCondition"
            :model-value="booking.condition"
            :options="conditionOptions"
            :label="$tc('ld-vectura.dispatch.returns.conditionLabel')"
            :help-text="$tc('ld-vectura.dispatch.returns.conditionHelp')"
            required
            @update:model-value="booking.condition = $event"
        />
        <mt-textarea
            name="returnNote"
            :model-value="booking.note"
            :label="$tc('ld-vectura.dispatch.returns.noteLabel')"
            :help-text="$tc('ld-vectura.dispatch.returns.noteHelp')"
            :maxlength="1000"
            @update:model-value="booking.note = $event"
        />
        <mt-banner v-if="booking.error" variant="critical">{{ booking.error }}</mt-banner>
        <template #modal-footer>
            <mt-button size="small" variant="secondary" @click="booking = null">{{ $tc('ld-vectura.dispatch.returns.cancel') }}</mt-button>
            <mt-button size="small" variant="primary" :disabled="!booking.condition || busy || undefined" @click="confirm">
                {{ $tc('ld-vectura.dispatch.returns.confirm') }}
            </mt-button>
        </template>
    </sw-modal>
</div>`,

    props: {
        term: { type: String, default: '' },
        canEdit: { type: Boolean, default: false },
    },

    data() {
        return { data: null, loading: false, loadError: null, booking: null, busy: false, result: null, requestId: 0 };
    },

    computed: {
        expected() {
            return this.data?.expected ?? [];
        },

        received() {
            return this.data?.received ?? [];
        },

        conditionOptions() {
            return RETURN_CONDITIONS.map((value) => ({ value, label: this.$tc(`ld-vectura.dispatch.returns.conditions.${value}`) }));
        },
    },

    watch: {
        term() {
            this.load();
        },
    },

    created() {
        this.load();
    },

    methods: {
        formatDateTime,
        formatTime,

        conditionState(condition) {
            return CONDITION_STATE[condition] ?? 'off';
        },

        async load() {
            const id = ++this.requestId;
            this.loading = true;
            this.loadError = null;
            try {
                const data = await fetchReturnInbox(this.term);
                if (id !== this.requestId) {
                    return;
                }
                this.data = data;
                const match = singleMatch(this.term, data?.expected);
                if (match && this.canEdit && !this.booking) {
                    this.open(match);
                }
            } catch (error) {
                if (id === this.requestId) {
                    this.loadError = this.$tc('ld-vectura.dispatch.loadError', 0, { detail: apiErrorMessage(error, this.$tc) });
                }
            } finally {
                if (id === this.requestId) {
                    this.loading = false;
                }
            }
        },

        open(item) {
            this.booking = { item, condition: 'ok', note: '', error: null };
        },

        async confirm() {
            if (!this.booking || this.busy) {
                return;
            }
            const { item, condition, note } = this.booking;
            this.busy = true;
            this.booking.error = null;
            try {
                const response = await receiveReturn(item.returnId, condition, note);
                this.booking = null;
                this.result = response?.state === 'received'
                    ? { ok: true, text: this.$tc('ld-vectura.dispatch.returns.received', 0, { number: item.number }) }
                    : {
                        ok: true,
                        text: this.$tc('ld-vectura.dispatch.returns.receivedPending', 0, {
                            number: item.number,
                            state: response?.state ?? '–',
                        }),
                    };
                await this.load();
            } catch (error) {
                if (this.booking) {
                    this.booking.error = this.$tc('ld-vectura.dispatch.returns.failed', 0, { detail: apiErrorMessage(error, this.$tc) });
                }
            } finally {
                this.busy = false;
            }
        },
    },
};
