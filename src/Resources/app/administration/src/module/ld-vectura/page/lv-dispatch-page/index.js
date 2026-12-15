import './lv-dispatch-page.scss';
import { apiErrorMessage } from '../../component/lv-order-shipments/shipments';
import {
    DEFAULT_AREA, DISPATCH_AREAS, DISPATCH_ROUTE, POSITION_ICON, URGENCY_STATE, dateLabel, fetchList, fetchShippedToday,
    dateTimeLabel, newExternalId, releasePartial, reportPickupReady, shipOrders, shippableSet, timeLabel,
} from '../../dispatch';

/**
 * Station „Versand“ als **Ausgangskorb** (V1, Stationen Stufe 4, Konzept 4.7) im gemeinsamen Rahmen ldd-workspace-frame (DESIGN 7.12).
 *
 * Bereiche: „Zu versenden“ (Paketversand), „Abholung“, „Heute versendet“. Je Bestellung eine Karte mit **allen** Positionen:
 * im Korb (an der Verpackung quittiert), fehlend grau mit ihrem Stand, direkt vom Lieferanten, schon versendet. Paketschein
 * (Sendungsnummer eintragen und melden) bzw. „Abholbereit melden“ gibt es erst, wenn alles da ist, oder für die Positionen einer
 * Teillieferung (Freigabe über Ordo, mit Grund). Sammelhinweis (E13): weitere Bestellungen desselben Kunden im Korb.
 * Gemeldet wird wie im Reiter „Sendungen“ der Bestellung (Quelle manual); Ordo zieht danach nach (V3). Der Server prüft die
 * Sperre erneut. Suche und Filter stehen in der Adresse.
 */
export default {
    template: `
<ldd-workspace-frame
    class="lv-dispatch"
    route="${DISPATCH_ROUTE}"
    icon="regular-truck"
    :title="$tc('ld-vectura.dispatch.title')"
    :active="activeArea"
    :heading="$tc('ld-vectura.dispatch.areas.' + activeArea + '.title')"
    :info="$tc('ld-vectura.dispatch.areas.' + activeArea + '.info')"
>
    <template #search>
        <mt-text-field
            class="lv-dispatch__search"
            name="term"
            :model-value="term"
            :placeholder="$tc('ld-vectura.dispatch.searchPlaceholder')"
            @update:model-value="onTerm"
        />
    </template>

    <mt-banner v-if="loadError" variant="critical" class="lv-dispatch__banner">{{ loadError }}</mt-banner>
    <mt-banner v-if="data && !data.ordo && activeArea !== 'done' && activeArea !== 'returns'" variant="attention" class="lv-dispatch__banner">
        {{ $tc('ld-vectura.dispatch.noOrdo') }}
    </mt-banner>

    <!-- Ergebnis der letzten Meldung -->
    <mt-banner
        v-for="result in resultMessages"
        :key="result.orderId"
        :variant="result.ok ? 'positive' : 'critical'"
        class="lv-dispatch__banner"
        closable
        @close="dismissResult(result.orderId)"
    >
        {{ result.text }}
    </mt-banner>

    <!-- Station „Retouren-Eingang“ (Stufe 6, Vertrag sendungen.md 10.2) -->
    <lv-return-inbox v-if="activeArea === 'returns'" :term="term" :can-edit="canReceiveReturns" />

    <!-- Bereich „Heute versendet“ -->
    <template v-else-if="activeArea === 'done'">
        <mt-loader v-if="loading && !done" />
        <mt-empty-state
            v-else-if="done && done.shipments.length === 0"
            class="lv-dispatch__empty"
            icon="regular-truck"
            :headline="$tc('ld-vectura.dispatch.done.emptyTitle')"
            :description="$tc('ld-vectura.dispatch.done.emptyText')"
        />
        <table v-else-if="done" class="lv-dispatch__table">
            <thead>
                <tr>
                    <th>{{ $tc('ld-vectura.dispatch.done.time') }}</th>
                    <th>{{ $tc('ld-vectura.dispatch.done.order') }}</th>
                    <th>{{ $tc('ld-vectura.dispatch.done.carrier') }}</th>
                    <th>{{ $tc('ld-vectura.dispatch.done.tracking') }}</th>
                    <th>{{ $tc('ld-vectura.dispatch.done.positions') }}</th>
                    <th>{{ $tc('ld-vectura.dispatch.done.actor') }}</th>
                    <th>{{ $tc('ld-vectura.dispatch.done.status') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="shipment in done.shipments" :key="shipment.shipmentId">
                    <td>{{ timeLabel(shipment.shippedAt) }}</td>
                    <td>
                        <router-link :to="{ name: 'sw.order.detail.general', params: { id: shipment.orderId } }">{{ shipment.orderNumber }}</router-link>
                    </td>
                    <td>{{ shipment.carrierName || '–' }}</td>
                    <td>{{ shipment.trackingCodes.join(', ') || '–' }}</td>
                    <td>{{ shipment.positions }}</td>
                    <td>{{ shipment.actor || '–' }}</td>
                    <td>
                        <ldd-status
                            :state="shipment.status === 'shipped' ? 'ok' : 'off'"
                            :label="$tc('ld-vectura.dispatch.done.status_' + shipment.status)"
                        />
                    </td>
                </tr>
            </tbody>
        </table>
    </template>

    <!-- Bereiche „Zu versenden“ und „Abholung“ -->
    <template v-else>
        <div class="lv-dispatch__toolbar">
            <mt-switch
                name="showAll"
                :model-value="showAll"
                :label="$tc('ld-vectura.dispatch.showAll')"
                :help-text="$tc('ld-vectura.dispatch.showAllHelp')"
                @update:model-value="onShowAll"
            />
            <mt-switch
                name="onlyComplete"
                :model-value="onlyComplete"
                :label="$tc('ld-vectura.dispatch.outbox.onlyComplete')"
                :help-text="$tc('ld-vectura.dispatch.outbox.onlyCompleteHelp')"
                @update:model-value="onOnlyComplete"
            />
            <mt-switch
                v-if="activeArea === 'ship' && !showAll"
                name="untilTomorrow"
                :model-value="untilTomorrow"
                :label="$tc('ld-vectura.dispatch.untilTomorrow')"
                @update:model-value="onUntilTomorrow"
            />
            <span class="lv-dispatch__spacer"></span>
            <mt-button size="small" variant="secondary" :disabled="loading || undefined" @click="reload">
                <mt-icon name="regular-undo" size="14px" />
                {{ $tc('ld-vectura.dispatch.reload') }}
            </mt-button>
            <template v-if="activeArea === 'ship' && canShip">
                <mt-button size="small" variant="secondary" :disabled="orders.length === 0 || undefined" @click="toggleAll">
                    {{ allChecked ? $tc('ld-vectura.dispatch.selectNone') : $tc('ld-vectura.dispatch.selectAll') }}
                </mt-button>
                <mt-button
                    size="small"
                    variant="primary"
                    :disabled="checkedOrders.length === 0 || busy || undefined"
                    @click="askBulk"
                >
                    <mt-icon name="regular-truck" size="14px" />
                    {{ $tc('ld-vectura.dispatch.bulkButton', 0, { count: checkedOrders.length }) }}
                </mt-button>
            </template>
        </div>

        <ldd-help-hint :title="$tc('ld-vectura.dispatch.outbox.helpTitle')">{{ $tc('ld-vectura.dispatch.outbox.help.' + activeArea) }}</ldd-help-hint>

        <p v-if="data && hiddenLater > 0" class="lv-dispatch__hidden">
            {{ $tc('ld-vectura.dispatch.hiddenLater', hiddenLater, { count: hiddenLater }) }}
            <a href="#" @click.prevent="onShowAll(true)">{{ $tc('ld-vectura.dispatch.showAllLink') }}</a>
        </p>

        <mt-loader v-if="loading && !data" />
        <mt-empty-state
            v-else-if="data && orders.length === 0"
            class="lv-dispatch__empty"
            :icon="filtered ? 'regular-search' : 'regular-checkmark'"
            :headline="$tc(filtered ? 'ld-vectura.dispatch.noMatchTitle' : 'ld-vectura.dispatch.areas.' + activeArea + '.emptyTitle')"
            :description="emptyDescription"
            :button-text="emptyButton"
            @button-click="onEmptyButton"
        />

        <section v-for="order in orders" :key="order.orderId" class="lv-dispatch__order" :class="['lv-dispatch__order--' + order.urgency, { 'lv-dispatch__order--incomplete': !order.complete }]">
            <header class="lv-dispatch__order-head">
                <input
                    v-if="activeArea === 'ship' && canShip && order.shippable.length > 0"
                    type="checkbox"
                    class="lv-dispatch__check"
                    :checked="orderChecked(order)"
                    :indeterminate.prop="orderIndeterminate(order)"
                    :aria-label="$tc('ld-vectura.dispatch.selectOrder', 0, { number: order.orderNumber })"
                    @change="toggleOrder(order, $event.target.checked)"
                />
                <router-link class="lv-dispatch__number" :to="{ name: 'sw.order.detail.general', params: { id: order.orderId } }">
                    {{ order.orderNumber }}
                </router-link>
                <span class="lv-dispatch__customer">{{ order.customer || '–' }}</span>
                <span class="lv-dispatch__place">{{ placeLabel(order) }}</span>
                <span class="lv-dispatch__method">{{ order.shippingMethod }}</span>
                <span class="lv-dispatch__spacer"></span>
                <ldd-status
                    :state="order.complete ? 'ok' : 'warn'"
                    :label="order.complete
                        ? $tc('ld-vectura.dispatch.outbox.complete')
                        : $tc('ld-vectura.dispatch.outbox.inBox', 0, { ready: order.summary.ready, total: order.summary.ready + order.summary.missing })"
                />
                <ldd-chip
                    v-if="order.release"
                    color="c2"
                    icon="regular-layer-group"
                    :label="$tc('ld-vectura.dispatch.outbox.releaseChip')"
                    :title="releaseTitle(order)"
                />
                <ldd-chip
                    v-if="order.pickupReadyAt"
                    color="c3"
                    icon="regular-warehouse"
                    :label="$tc('ld-vectura.dispatch.outbox.pickupReadyChip', 0, { date: dateTimeLabel(order.pickupReadyAt) })"
                />
                <span class="lv-dispatch__due">
                    {{ $tc('ld-vectura.dispatch.dueLabel') }} {{ dateLabel(order.deliveryDate) }}
                    <ldd-status :state="urgencyState(order.urgency)" :label="$tc('ld-vectura.dispatch.urgency.' + order.urgency)" />
                </span>
                <ldd-workplace-jump :order-id="order.orderId" :order-number="order.orderNumber" />
                <button
                    v-if="ordoPanel"
                    type="button"
                    class="lv-dispatch__panel-toggle"
                    :aria-expanded="!!panelOpen[order.orderId]"
                    @click="panelOpen[order.orderId] = !panelOpen[order.orderId]"
                >
                    <mt-icon :name="panelOpen[order.orderId] ? 'regular-chevron-up-s' : 'regular-chevron-down-s'" size="14px" />
                    {{ $tc('ld-vectura.dispatch.orderPanel') }}
                </button>
            </header>

            <p v-if="order.related && order.related.length > 0" class="lv-dispatch__related">
                <mt-icon name="regular-lightbulb" size="14px" />
                {{ $tc('ld-vectura.dispatch.outbox.related', order.related.length, { count: order.related.length }) }}
                <template v-for="(other, index) in order.related" :key="other.orderId">
                    <router-link :to="{ name: 'sw.order.detail.general', params: { id: other.orderId } }">{{ other.orderNumber }}</router-link>
                    <span class="lv-dispatch__related-state">({{ other.complete ? $tc('ld-vectura.dispatch.outbox.relatedComplete') : $tc('ld-vectura.dispatch.outbox.relatedIncomplete') }})</span><span v-if="index < order.related.length - 1">, </span>
                </template>
            </p>

            <div v-if="ordoPanel && panelOpen[order.orderId]" class="lv-dispatch__panel">
                <component :is="ordoPanel" :order-id="order.orderId" />
            </div>

            <ul class="lv-dispatch__positions">
                <li
                    v-for="position in order.positions"
                    :key="position.orderLineItemId"
                    class="lv-dispatch__position"
                    :class="'lv-dispatch__position--' + position.status"
                >
                    <input
                        v-if="canShip && isShippable(order, position)"
                        type="checkbox"
                        class="lv-dispatch__check"
                        :checked="!!checked[position.orderLineItemId]"
                        :aria-label="$tc('ld-vectura.dispatch.selectPosition', 0, { number: position.positionNumber || position.label })"
                        @change="toggle(position.orderLineItemId, $event.target.checked)"
                    />
                    <span v-else class="lv-dispatch__pos-icon" :title="$tc('ld-vectura.dispatch.outbox.status.' + position.status)">
                        <mt-icon :name="positionIcon(position)" size="14px" />
                    </span>
                    <span class="lv-dispatch__pos-number">{{ position.positionNumber || '–' }}</span>
                    <span class="lv-dispatch__pos-label">{{ position.label }}</span>
                    <span class="lv-dispatch__pos-qty">
                        <template v-if="position.status === 'ready'">
                            {{ position.open === position.quantity
                                ? $tc('ld-vectura.dispatch.qtyFull', 0, { count: position.quantity })
                                : $tc('ld-vectura.dispatch.qtyPartial', 0, { open: position.open, total: position.quantity }) }}
                            <span v-if="position.pickupReady" class="lv-dispatch__pos-hint">· {{ $tc('ld-vectura.dispatch.outbox.pickupReady') }}</span>
                        </template>
                        <template v-else-if="position.status === 'missing'">
                            {{ $tc('ld-vectura.dispatch.outbox.missing', 0, { stage: stageLabel(position.stage) || stateLabel(position.state) }) }}
                            <span v-if="position.holdReason" class="lv-dispatch__pos-hint">· {{ position.holdReason }}</span>
                        </template>
                        <template v-else>{{ $tc('ld-vectura.dispatch.outbox.status.' + position.status) }}</template>
                    </span>
                    <span class="lv-dispatch__pos-due">{{ position.status === 'shipped' ? '' : dateLabel(position.deliveryDate) }}</span>
                </li>
            </ul>

            <!-- Unvollständig ohne Teillieferung: kein Paketschein, Hinweis und Knopf „Teillieferung“ -->
            <footer v-if="order.shippable.length === 0" class="lv-dispatch__locked">
                <mt-icon name="regular-lock" size="14px" />
                <span>{{ $tc('ld-vectura.dispatch.outbox.locked.' + activeArea) }}</span>
                <span class="lv-dispatch__spacer"></span>
                <mt-button
                    v-if="canShip && partialAvailable"
                    size="small"
                    variant="secondary"
                    :disabled="busy || undefined"
                    @click="openPartial(order)"
                >
                    <mt-icon name="regular-layer-group" size="14px" />
                    {{ $tc('ld-vectura.dispatch.outbox.partialButton') }}
                </mt-button>
            </footer>

            <footer v-else-if="activeArea === 'ship' && canShip" class="lv-dispatch__ship">
                <mt-text-field
                    class="lv-dispatch__tracking"
                    :name="'tracking-' + order.orderId"
                    :model-value="entry(order).tracking"
                    :label="$tc('ld-vectura.dispatch.trackingLabel')"
                    :placeholder="$tc('ld-vectura.dispatch.trackingPlaceholder')"
                    :help-text="$tc('ld-vectura.dispatch.trackingHelp')"
                    @update:model-value="entry(order).tracking = $event"
                />
                <mt-switch
                    :name="'notify-' + order.orderId"
                    :model-value="notifyOf(order)"
                    :label="$tc('ld-vectura.dispatch.notifyLabel')"
                    :help-text="$tc('ld-vectura.dispatch.notifyHelp')"
                    @update:model-value="entry(order).notify = $event"
                />
                <mt-button
                    variant="primary"
                    size="small"
                    :disabled="busy || undefined"
                    @click="shipOne(order)"
                >
                    <mt-icon name="regular-truck" size="14px" />
                    {{ order.complete ? $tc('ld-vectura.dispatch.shipButton') : $tc('ld-vectura.dispatch.outbox.shipPartialButton') }}
                </mt-button>
            </footer>

            <footer v-else-if="activeArea === 'pickup' && canShip" class="lv-dispatch__ship">
                <template v-if="!pickupAllReady(order)">
                    <mt-switch
                        :name="'notify-' + order.orderId"
                        :model-value="entry(order).notify ?? true"
                        :label="$tc('ld-vectura.dispatch.outbox.pickupNotifyLabel')"
                        :help-text="$tc('ld-vectura.dispatch.outbox.pickupNotifyHelp')"
                        @update:model-value="entry(order).notify = $event"
                    />
                    <span class="lv-dispatch__spacer"></span>
                    <mt-button variant="primary" size="small" :disabled="busy || undefined" @click="pickupReady(order)">
                        <mt-icon name="regular-warehouse" size="14px" />
                        {{ $tc('ld-vectura.dispatch.outbox.pickupReadyButton') }}
                    </mt-button>
                </template>
                <template v-else>
                    <span class="lv-dispatch__pickup-note">
                        <mt-icon name="regular-info-circle" size="14px" />
                        {{ $tc('ld-vectura.dispatch.outbox.pickupWaiting') }}
                    </span>
                    <span class="lv-dispatch__spacer"></span>
                    <mt-button variant="primary" size="small" :disabled="busy || undefined" @click="pickedUp(order)">
                        <mt-icon name="regular-checkmark" size="14px" />
                        {{ $tc('ld-vectura.dispatch.outbox.pickedUpButton') }}
                    </mt-button>
                </template>
            </footer>
        </section>
    </template>

    <!-- Sammelaktion bestätigen -->
    <div v-if="bulkOpen" class="lv-dispatch__modal-host">
        <sw-modal
            :class="['lv-dispatch__modal', lddDesignClass]"
            :title="$tc('ld-vectura.dispatch.bulkTitle')"
            variant="small"
            @modal-close="bulkOpen = false"
        >
            <p>{{ $tc('ld-vectura.dispatch.bulkText', checkedOrders.length, { count: checkedOrders.length, positions: checkedCount }) }}</p>
            <mt-banner v-if="withoutTracking > 0" variant="attention">
                {{ $tc('ld-vectura.dispatch.bulkNoTracking', withoutTracking, { count: withoutTracking }) }}
            </mt-banner>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="bulkOpen = false">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" :disabled="busy || undefined" @click="shipBulk">
                    {{ $tc('ld-vectura.dispatch.bulkConfirm') }}
                </mt-button>
            </template>
        </sw-modal>
    </div>

    <!-- Teillieferung: eigener Behälter, weil sw-modal sich in den body verschiebt und Vue sonst `insertBefore` am verschobenen
         Knoten versucht (Konsolenfehler, V4) -->
    <div v-if="partial" class="lv-dispatch__modal-host">
        <!-- Teillieferung: Ordos Dialog (Ordo-Vertrag 1.24, 5.15.3; entscheidet nach Recht zwischen Freigeben und Anfragen) -->
        <component
            :is="ordoPartialModal"
            v-if="partial && ordoPartialModal"
            :ordo-order-id="partial.order.ordoOrderId"
            :line-item-ids="partialCandidates.map((position) => position.orderLineItemId)"
            @released="onOrdoPartial('partialDone')"
            @requested="onOrdoPartial('partialRequested')"
            @close="partial = null"
        />

        <!-- Rückfall ohne Ordos Dialog: eigener Dialog, ruft Ordos Route -->
        <sw-modal
            v-else-if="partial"
            :class="['lv-dispatch__modal', lddDesignClass]"
            :title="$tc('ld-vectura.dispatch.outbox.partialTitle', 0, { number: partial.order.orderNumber })"
            variant="small"
            @modal-close="partial = null"
        >
            <p>{{ $tc('ld-vectura.dispatch.outbox.partialText') }}</p>
            <ul class="lv-dispatch__partial-list">
                <li v-for="position in partialCandidates" :key="position.orderLineItemId">
                    <mt-checkbox
                        :name="'partial-' + position.orderLineItemId"
                        :checked="!!partial.selected[position.orderLineItemId]"
                        :label="(position.positionNumber || '–') + ' · ' + position.label"
                        @update:checked="partial.selected[position.orderLineItemId] = $event"
                    />
                </li>
            </ul>
            <mt-textarea
                name="partialReason"
                :model-value="partial.reason"
                :label="$tc('ld-vectura.dispatch.outbox.partialReason')"
                :placeholder="$tc('ld-vectura.dispatch.outbox.partialReasonPlaceholder')"
                :help-text="$tc('ld-vectura.dispatch.outbox.partialReasonHelp')"
                required
                @update:model-value="partial.reason = $event"
            />
            <mt-banner v-if="partial.error" variant="critical">{{ partial.error }}</mt-banner>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="partial = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" :disabled="!partialValid || busy || undefined" @click="confirmPartial">
                    {{ $tc('ld-vectura.dispatch.outbox.partialConfirm') }}
                </mt-button>
            </template>
        </sw-modal>
    </div>
</ldd-workspace-frame>`,

    // Rahmen des Arbeitsplatzes: `canEdit` ist falsch im reinen Ansehen-Modus (DESIGN 7.12)
    inject: { lddWorkspace: { default: null } },

    props: {
        area: { type: String, default: null },
    },

    data() {
        return {
            data: null,
            done: null,
            loading: false,
            busy: false,
            loadError: null,
            checked: {},
            entries: {},
            results: [],
            bulkOpen: false,
            term: this.$route.query.term ?? '',
            untilTomorrow: this.$route.query.until === '1',
            // Standard: überfällig und heute fällig (B4); „Alle“ zeigt auch später Fälliges
            showAll: this.$route.query.all === '1',
            onlyComplete: this.$route.query.complete === '1',
            partial: null,
            panelOpen: {},
            termTimer: null,
            requestId: 0,
        };
    },

    computed: {
        activeArea() {
            return DISPATCH_AREAS.includes(this.area) ? this.area : DEFAULT_AREA;
        },

        canShip() {
            const acl = Shopware.Service('acl');

            return (this.lddWorkspace?.canEdit ?? true) && acl.can('ld_vectura.ship');
        },

        // Eingang buchen: Recht „Versenden“ (Vertrag 8), ohne Bestellrecht; im Ansehen-Modus nie
        canReceiveReturns() {
            return (this.lddWorkspace?.canEdit ?? true) && Shopware.Service('acl').can('ld_vectura.ship');
        },

        allOrders() {
            return this.data?.orders ?? [];
        },

        // Standardfilter „Heute fällig“: überfällig, heute und ohne Termin; Reihenfolge liefert der Server nach Dringlichkeit
        orders() {
            const all = this.onlyComplete ? this.allOrders.filter((order) => order.shippable.length > 0) : this.allOrders;
            if (this.showAll || this.activeArea === 'done') {
                return all;
            }
            const visible = this.untilTomorrow ? ['overdue', 'today', 'tomorrow', 'none'] : ['overdue', 'today', 'none'];

            return all.filter((order) => visible.includes(order.urgency));
        },

        hiddenLater() {
            const all = this.onlyComplete ? this.allOrders.filter((order) => order.shippable.length > 0) : this.allOrders;

            return all.length - this.orders.length;
        },

        ordoPartialModal() {
            return Shopware.Component.getComponentRegistry().has('lo-partial-delivery-modal') ? 'lo-partial-delivery-modal' : null;
        },

        // Teillieferung führt Ordo (Knopf und Vertrag); ohne Ordo gibt es keinen Korb und keine Sperre
        partialAvailable() {
            return !!this.data?.outbox;
        },

        // Auswählbar sind die Positionen im Korb; was noch fehlt, bleibt im Korb
        partialCandidates() {
            return (this.partial?.order.positions ?? []).filter((position) => position.status === 'ready');
        },

        partialValid() {
            return !!this.partial
                && (this.partial.reason ?? '').trim() !== ''
                && this.partialCandidates.some((position) => this.partial.selected[position.orderLineItemId]);
        },

        // Ordos Seitenleiste „Auftrag“, nur wenn Ordo sie registriert hat (A3)
        ordoPanel() {
            return Shopware.Component.getComponentRegistry().has('lo-order-panel') ? 'lo-order-panel' : null;
        },

        // Filter, die die Liste gerade einschränken (leerer Zustand nennt sie; V3)
        activeFilters() {
            const list = [];
            if (!this.showAll && this.activeArea !== 'done') {
                list.push(this.$tc(this.untilTomorrow ? 'ld-vectura.dispatch.filterUntilTomorrow' : 'ld-vectura.dispatch.filterToday'));
            }
            if (this.onlyComplete) {
                list.push(this.$tc('ld-vectura.dispatch.filterComplete'));
            }
            if (this.term !== '') {
                list.push(this.$tc('ld-vectura.dispatch.filterTerm', 0, { term: this.term }));
            }

            return list;
        },

        // Auch die Datumsansicht „Heute fällig“ zählt, wenn sie etwas ausblendet
        filtered() {
            return this.term !== '' || this.untilTomorrow || this.onlyComplete || this.hiddenLater > 0;
        },

        emptyDescription() {
            if (!this.filtered) {
                return this.$tc('ld-vectura.dispatch.areas.' + this.activeArea + '.emptyText');
            }

            return this.$tc('ld-vectura.dispatch.noMatchText') + ' ' + this.$tc('ld-vectura.dispatch.activeFilter', 0, { filters: this.activeFilters.join(', ') });
        },

        // Nur die Datumsansicht blendet aus: Knopf „Alle anzeigen“, sonst „Filter zurücksetzen“
        emptyButton() {
            if (!this.filtered) {
                return null;
            }

            return this.$tc(this.onlyDateFilter ? 'ld-vectura.dispatch.showAllLink' : 'ld-vectura.dispatch.resetFilter');
        },

        onlyDateFilter() {
            return this.term === '' && !this.untilTomorrow && !this.onlyComplete && this.hiddenLater > 0;
        },

        checkedOrders() {
            return this.orders.filter((order) => this.shippableOf(order).some((position) => this.checked[position.orderLineItemId]));
        },

        checkedCount() {
            return this.checkedOrders.reduce(
                (sum, order) => sum + this.shippableOf(order).filter((position) => this.checked[position.orderLineItemId]).length,
                0,
            );
        },

        shippableOrders() {
            return this.orders.filter((order) => order.shippable.length > 0);
        },

        allChecked() {
            return this.shippableOrders.length > 0 && this.shippableOrders.every((order) => this.orderChecked(order));
        },

        withoutTracking() {
            return this.checkedOrders.filter((order) => (this.entry(order).tracking ?? '').trim() === '').length;
        },

        resultMessages() {
            return this.results;
        },
    },

    watch: {
        area() {
            // Erfolgs- und Fehlermeldungen gehören zum Bereich, in dem gemeldet wurde
            this.results = [];
            this.load();
        },
    },

    created() {
        this.load();
    },

    beforeUnmount() {
        window.clearTimeout(this.termTimer);
    },

    methods: {
        dateLabel,
        timeLabel,
        dateTimeLabel,

        urgencyState(urgency) {
            return URGENCY_STATE[urgency] ?? 'off';
        },

        placeLabel(order) {
            return [[order.zipcode, order.city].filter(Boolean).join(' '), order.country].filter(Boolean).join(', ');
        },

        query() {
            return {
                ...(this.term ? { term: this.term } : {}),
                ...(this.untilTomorrow ? { until: '1' } : {}),
                ...(this.showAll ? { all: '1' } : {}),
                ...(this.onlyComplete ? { complete: '1' } : {}),
            };
        },

        async load() {
            // Retouren-Eingang lädt selbst (lv-return-inbox)
            if (this.activeArea === 'returns') {
                ++this.requestId;
                this.loading = false;

                return;
            }
            const id = ++this.requestId;
            this.loading = true;
            this.loadError = null;
            try {
                if (this.activeArea === 'done') {
                    this.done = await fetchShippedToday();
                    // Zähler der Reiter mitnehmen (ohne Filter)
                    if (!this.data) {
                        this.data = await fetchList({ area: 'ship', term: '', untilTomorrow: false });
                    }
                } else {
                    const data = await fetchList({ area: this.activeArea, term: this.term, untilTomorrow: this.untilTomorrow && this.activeArea === 'ship' });
                    if (id !== this.requestId) {
                        return;
                    }
                    this.data = data;
                    this.pruneChecked();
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

        reload() {
            this.results = [];
            this.load();
        },

        onTerm(value) {
            this.term = value ?? '';
            window.clearTimeout(this.termTimer);
            this.termTimer = window.setTimeout(() => {
                this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: this.query() });
                this.load();
            }, 300);
        },

        onShowAll(value) {
            this.showAll = !!value;
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: this.query() });
        },

        onOnlyComplete(value) {
            this.onlyComplete = !!value;
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: this.query() });
        },

        onUntilTomorrow(value) {
            this.untilTomorrow = !!value;
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: this.query() });
            this.load();
        },

        onEmptyButton() {
            if (this.onlyDateFilter) {
                this.onShowAll(true);

                return;
            }
            this.resetFilter();
        },

        resetFilter() {
            this.term = '';
            this.untilTomorrow = false;
            this.showAll = false;
            this.onlyComplete = false;
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: {} });
            this.load();
        },

        /** Häkchen zu Positionen, die nicht mehr in der Liste stehen, verwerfen. */
        pruneChecked() {
            const ids = new Set(this.orders.flatMap((order) => this.shippableOf(order).map((position) => position.orderLineItemId)));
            Object.keys(this.checked).forEach((id) => {
                if (!ids.has(id)) {
                    delete this.checked[id];
                }
            });
        },

        entry(order) {
            if (!this.entries[order.orderId]) {
                this.entries[order.orderId] = { tracking: '', notify: null };
            }

            return this.entries[order.orderId];
        },

        /** Vorgabe (vec-V1-1 a): Mail an, sobald eine Sendungsnummer eingetragen ist; ein Klick auf den Schalter gilt. */
        notifyOf(order) {
            const entry = this.entry(order);

            return entry.notify ?? (entry.tracking ?? '').trim() !== '';
        },

        toggle(id, value) {
            this.checked[id] = !!value;
        },

        /** Positionen, die gerade raus dürfen (vollständig oder Teillieferung, Server-Feld `shippable`). */
        shippableOf(order) {
            const allowed = shippableSet(order);

            return order.positions.filter((position) => allowed.has(String(position.orderLineItemId).toLowerCase()));
        },

        isShippable(order, position) {
            return shippableSet(order).has(String(position.orderLineItemId).toLowerCase());
        },

        positionIcon(position) {
            return POSITION_ICON[position.status] ?? 'regular-circle';
        },

        /** Ordo-Status als Text, wenn Ordo keinen Stand liefert */
        // Ordo liefert den Stand in der Systemsprache; bekannte Stufen deutsch, Unbekanntes bleibt wie geliefert (V4)
        stageLabel(stage) {
            if (!stage) {
                return '';
            }
            const key = `ld-vectura.dispatch.stageName.${String(stage).toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_|_$/g, '')}`;
            const text = this.$tc(key);

            return text === key ? stage : text;
        },

        stateLabel(state) {
            const key = `ld-vectura.dispatch.outbox.state.${state}`;
            const text = this.$tc(key);

            return text === key ? state : text;
        },

        releaseTitle(order) {
            const release = order.release;

            return release
                ? this.$tc('ld-vectura.dispatch.outbox.releaseTitle', 0, { reason: release.reason, user: release.userName || '–', date: dateTimeLabel(release.at) })
                : null;
        },

        orderChecked(order) {
            const lines = this.shippableOf(order);

            return lines.length > 0 && lines.every((position) => this.checked[position.orderLineItemId]);
        },

        orderIndeterminate(order) {
            return !this.orderChecked(order) && this.shippableOf(order).some((position) => this.checked[position.orderLineItemId]);
        },

        toggleOrder(order, value) {
            this.shippableOf(order).forEach((position) => {
                this.checked[position.orderLineItemId] = !!value;
            });
        },

        toggleAll() {
            const value = !this.allChecked;
            this.shippableOrders.forEach((order) => this.toggleOrder(order, value));
        },

        /** Positionen der Bestellung, die gemeldet werden: die angehakten, sonst alle versendbaren. */
        linesOf(order, onlyChecked = false) {
            const shippable = this.shippableOf(order);
            const checkedLines = shippable.filter((position) => this.checked[position.orderLineItemId]);
            const lines = checkedLines.length > 0 || onlyChecked ? checkedLines : shippable;

            return lines.map((position) => position.orderLineItemId);
        },

        toEntry(order, onlyChecked) {
            const entry = this.entry(order);

            return {
                orderId: order.orderId,
                lineItemIds: this.linesOf(order, onlyChecked),
                trackingText: entry.tracking ?? '',
                notifyCustomer: this.notifyOf(order),
                externalId: newExternalId(),
            };
        },

        shipOne(order) {
            return this.send([this.toEntry(order, false)], [order]);
        },

        askBulk() {
            this.bulkOpen = true;
        },

        shipBulk() {
            this.bulkOpen = false;

            return this.send(this.checkedOrders.map((order) => this.toEntry(order, true)), this.checkedOrders);
        },

        async send(entries, orders) {
            if (this.busy || entries.length === 0) {
                return;
            }
            this.busy = true;
            this.loadError = null;
            try {
                const response = await shipOrders(entries);
                const numbers = Object.fromEntries(orders.map((order) => [order.orderId, order.orderNumber]));
                this.results = (response?.results ?? []).map((result) => ({
                    orderId: result.orderId,
                    ok: result.ok,
                    text: result.ok
                        ? this.$tc('ld-vectura.dispatch.shipped', 0, { number: numbers[result.orderId] ?? result.orderId })
                        : this.$tc('ld-vectura.dispatch.shipFailed', 0, { number: numbers[result.orderId] ?? result.orderId, detail: result.error }),
                }));
                (response?.results ?? []).filter((result) => result.ok).forEach((result) => {
                    delete this.entries[result.orderId];
                });
                await this.load();
                // Zähler der Leiste und Hinweise sofort neu laden
                window.ldAdminWorkspaces?.refresh?.();
            } catch (error) {
                this.loadError = apiErrorMessage(error, this.$tc);
            } finally {
                this.busy = false;
            }
        },

        /** Abholung: alle versendbaren Positionen schon als abholbereit gemeldet? Dann wartet die Bestellung auf „Abgeholt“. */
        pickupAllReady(order) {
            const lines = this.shippableOf(order);

            return lines.length > 0 && lines.every((position) => position.pickupReady);
        },

        async pickupReady(order) {
            if (this.busy) {
                return;
            }
            this.busy = true;
            this.loadError = null;
            try {
                await reportPickupReady(order.orderId, this.linesOf(order), this.entry(order).notify ?? true);
                this.results = [{ orderId: order.orderId, ok: true, text: this.$tc('ld-vectura.dispatch.outbox.pickupReadyDone', 0, { number: order.orderNumber }) }];
                await this.load();
                window.ldAdminWorkspaces?.refresh?.();
            } catch (error) {
                this.results = [{
                    orderId: order.orderId,
                    ok: false,
                    text: this.$tc('ld-vectura.dispatch.shipFailed', 0, { number: order.orderNumber, detail: apiErrorMessage(error, this.$tc) }),
                }];
            } finally {
                this.busy = false;
            }
        },

        /** „Abgeholt“ = Sendung ohne Nummer (Ordo setzt „Versendet“), ohne Mail */
        pickedUp(order) {
            return this.send([{
                orderId: order.orderId,
                lineItemIds: this.linesOf(order),
                trackingText: '',
                notifyCustomer: false,
                externalId: newExternalId(),
                carrierName: this.$tc('ld-vectura.dispatch.outbox.pickupCarrier'),
            }], [order]);
        },

        openPartial(order) {
            const selected = {};
            order.positions.filter((position) => position.status === 'ready').forEach((position) => {
                selected[position.orderLineItemId] = true;
            });
            this.partial = { order, selected, reason: '', error: null };
        },

        async onOrdoPartial(key) {
            const order = this.partial?.order;
            this.partial = null;
            if (order) {
                this.results = [{ orderId: order.orderId, ok: true, text: this.$tc(`ld-vectura.dispatch.outbox.${key}`, 0, { number: order.orderNumber }) }];
            }
            await this.load();
        },

        async confirmPartial() {
            if (!this.partialValid || this.busy) {
                return;
            }
            const { order } = this.partial;
            const positions = this.partialCandidates.filter((position) => this.partial.selected[position.orderLineItemId]);
            this.busy = true;
            this.partial.error = null;
            try {
                const how = await releasePartial(order, positions, this.partial.reason.trim());
                this.partial = null;
                const key = how === 'requested' ? 'partialRequested' : 'partialDone';
                this.results = [{ orderId: order.orderId, ok: true, text: this.$tc(`ld-vectura.dispatch.outbox.${key}`, 0, { number: order.orderNumber }) }];
                await this.load();
            } catch (error) {
                if (this.partial) {
                    this.partial.error = apiErrorMessage(error, this.$tc);
                }
            } finally {
                this.busy = false;
            }
        },

        dismissResult(orderId) {
            this.results = this.results.filter((result) => result.orderId !== orderId);
        },
    },
};
