import './lv-dispatch-page.scss';
import { apiErrorMessage } from '../../component/lv-order-shipments/shipments';
import {
    DEFAULT_AREA, DISPATCH_AREAS, DISPATCH_ROUTE, URGENCY_STATE, dateLabel, fetchList, fetchShippedToday, newExternalId,
    shipOrders, timeLabel,
} from '../../dispatch';

/**
 * Versand-Arbeitsplatz „Heute zu versenden“ (V1) im gemeinsamen Rahmen ldd-workspace-frame (DESIGN 7.12).
 *
 * Bereiche: „Zu versenden“ (in Ordo „Versandbereit“, ohne Abholung), „Abholung“ (nur Anzeige), „Heute versendet“.
 * Je Bestellung eine Karte mit den versandbereiten Positionen, Liefertermin mit Dringlichkeit, Sendungsnummer(n) und
 * „Als versendet melden“; Sammelaktion für alle gewählten Positionen. Gemeldet wird wie im Reiter „Sendungen“ der
 * Bestellung (Quelle manual); Ordo zieht danach nach (V3). Suche und Filter stehen in der Adresse.
 */
export default {
    template: `
<ldd-workspace-frame
    class="lv-dispatch"
    route="${DISPATCH_ROUTE}"
    icon="regular-truck"
    :title="$tc('ld-vectura.dispatch.title')"
    :areas="areaItems"
    :active="activeArea"
    :heading="$tc('ld-vectura.dispatch.areas.' + activeArea + '.title')"
    :info="$tc('ld-vectura.dispatch.areas.' + activeArea + '.info')"
    @select="selectArea"
>
    <mt-banner v-if="loadError" variant="critical" class="lv-dispatch__banner">{{ loadError }}</mt-banner>
    <mt-banner v-if="data && !data.ordo && activeArea !== 'done'" variant="attention" class="lv-dispatch__banner">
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

    <!-- Bereich „Heute versendet“ -->
    <template v-if="activeArea === 'done'">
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
            <mt-text-field
                class="lv-dispatch__search"
                name="term"
                :model-value="term"
                :placeholder="$tc('ld-vectura.dispatch.searchPlaceholder')"
                @update:model-value="onTerm"
            />
            <mt-switch
                name="showAll"
                :model-value="showAll"
                :label="$tc('ld-vectura.dispatch.showAll')"
                :help-text="$tc('ld-vectura.dispatch.showAllHelp')"
                @update:model-value="onShowAll"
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
            :description="$tc(filtered ? 'ld-vectura.dispatch.noMatchText' : 'ld-vectura.dispatch.areas.' + activeArea + '.emptyText')"
            :button-text="filtered ? $tc('ld-vectura.dispatch.resetFilter') : null"
            @button-click="resetFilter"
        />

        <section v-for="order in orders" :key="order.orderId" class="lv-dispatch__order" :class="'lv-dispatch__order--' + order.urgency">
            <header class="lv-dispatch__order-head">
                <input
                    v-if="activeArea === 'ship' && canShip"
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

            <div v-if="ordoPanel && panelOpen[order.orderId]" class="lv-dispatch__panel">
                <component :is="ordoPanel" :order-id="order.orderId" />
            </div>

            <ul class="lv-dispatch__positions">
                <li v-for="position in order.positions" :key="position.orderLineItemId" class="lv-dispatch__position">
                    <input
                        v-if="activeArea === 'ship' && canShip"
                        type="checkbox"
                        class="lv-dispatch__check"
                        :checked="!!checked[position.orderLineItemId]"
                        :aria-label="$tc('ld-vectura.dispatch.selectPosition', 0, { number: position.positionNumber || position.label })"
                        @change="toggle(position.orderLineItemId, $event.target.checked)"
                    />
                    <span class="lv-dispatch__pos-number">{{ position.positionNumber || '–' }}</span>
                    <span class="lv-dispatch__pos-label">{{ position.label }}</span>
                    <span class="lv-dispatch__pos-qty">
                        {{ position.open === position.quantity
                            ? $tc('ld-vectura.dispatch.qtyFull', 0, { count: position.quantity })
                            : $tc('ld-vectura.dispatch.qtyPartial', 0, { open: position.open, total: position.quantity }) }}
                    </span>
                    <span class="lv-dispatch__pos-due">{{ dateLabel(position.deliveryDate) }}</span>
                </li>
            </ul>

            <footer v-if="activeArea === 'ship' && canShip" class="lv-dispatch__ship">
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
                    {{ $tc('ld-vectura.dispatch.shipButton') }}
                </mt-button>
            </footer>
            <footer v-else-if="activeArea === 'pickup'" class="lv-dispatch__pickup-note">
                <mt-icon name="regular-info-circle" size="14px" />
                {{ $tc('ld-vectura.dispatch.pickupNote') }}
            </footer>
        </section>
    </template>

    <!-- Sammelaktion bestätigen -->
    <sw-modal
        v-if="bulkOpen"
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

            return (this.lddWorkspace?.canEdit ?? true) && acl.can('ld_vectura.ship') && acl.can('order:update');
        },

        allOrders() {
            return this.data?.orders ?? [];
        },

        // Standardfilter „Heute fällig“: überfällig, heute und ohne Termin; Reihenfolge liefert der Server nach Dringlichkeit
        orders() {
            if (this.showAll || this.activeArea === 'done') {
                return this.allOrders;
            }
            const visible = this.untilTomorrow ? ['overdue', 'today', 'tomorrow', 'none'] : ['overdue', 'today', 'none'];

            return this.allOrders.filter((order) => visible.includes(order.urgency));
        },

        hiddenLater() {
            return this.allOrders.length - this.orders.length;
        },

        // Ordos Seitenleiste „Auftrag“, nur wenn Ordo sie registriert hat (A3)
        ordoPanel() {
            return Shopware.Component.getComponentRegistry().has('lo-order-panel') ? 'lo-order-panel' : null;
        },

        filtered() {
            return this.term !== '' || this.untilTomorrow;
        },

        areaItems() {
            const counts = this.data?.counts ?? {};
            const overdue = this.activeArea === 'ship' && this.orders.some((order) => order.urgency === 'overdue');

            return [
                {
                    name: 'ship',
                    label: this.$tc('ld-vectura.dispatch.areas.ship.tab'),
                    icon: 'regular-truck',
                    count: counts.ship ?? undefined,
                    warn: overdue,
                    warnText: overdue ? this.$tc('ld-vectura.dispatch.overdueWarn') : undefined,
                },
                {
                    name: 'pickup',
                    label: this.$tc('ld-vectura.dispatch.areas.pickup.tab'),
                    icon: 'regular-shopping-bag',
                    count: counts.pickup ?? undefined,
                },
                {
                    name: 'done',
                    label: this.$tc('ld-vectura.dispatch.areas.done.tab'),
                    icon: 'regular-checkmark',
                    count: this.data?.shippedToday ?? undefined,
                },
            ];
        },

        checkedOrders() {
            return this.orders.filter((order) => order.positions.some((position) => this.checked[position.orderLineItemId]));
        },

        checkedCount() {
            return this.checkedOrders.reduce(
                (sum, order) => sum + order.positions.filter((position) => this.checked[position.orderLineItemId]).length,
                0,
            );
        },

        allChecked() {
            return this.orders.length > 0 && this.orders.every((order) => this.orderChecked(order));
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

        urgencyState(urgency) {
            return URGENCY_STATE[urgency] ?? 'off';
        },

        placeLabel(order) {
            return [[order.zipcode, order.city].filter(Boolean).join(' '), order.country].filter(Boolean).join(', ');
        },

        selectArea(name) {
            this.$router.push({ name: DISPATCH_ROUTE, params: { area: name }, query: this.query() });
        },

        query() {
            return {
                ...(this.term ? { term: this.term } : {}),
                ...(this.untilTomorrow ? { until: '1' } : {}),
                ...(this.showAll ? { all: '1' } : {}),
            };
        },

        async load() {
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

        onUntilTomorrow(value) {
            this.untilTomorrow = !!value;
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: this.query() });
            this.load();
        },

        resetFilter() {
            this.term = '';
            this.untilTomorrow = false;
            this.showAll = false;
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: {} });
            this.load();
        },

        /** Häkchen zu Positionen, die nicht mehr in der Liste stehen, verwerfen. */
        pruneChecked() {
            const ids = new Set(this.orders.flatMap((order) => order.positions.map((position) => position.orderLineItemId)));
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

        orderChecked(order) {
            return order.positions.every((position) => this.checked[position.orderLineItemId]);
        },

        orderIndeterminate(order) {
            return !this.orderChecked(order) && order.positions.some((position) => this.checked[position.orderLineItemId]);
        },

        toggleOrder(order, value) {
            order.positions.forEach((position) => {
                this.checked[position.orderLineItemId] = !!value;
            });
        },

        toggleAll() {
            const value = !this.allChecked;
            this.orders.forEach((order) => this.toggleOrder(order, value));
        },

        /** Positionen der Bestellung, die gemeldet werden: die angehakten, sonst alle. */
        linesOf(order, onlyChecked = false) {
            const checkedLines = order.positions.filter((position) => this.checked[position.orderLineItemId]);
            const lines = checkedLines.length > 0 || onlyChecked ? checkedLines : order.positions;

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
            } catch (error) {
                this.loadError = apiErrorMessage(error, this.$tc);
            } finally {
                this.busy = false;
            }
        },

        dismissResult(orderId) {
            this.results = this.results.filter((result) => result.orderId !== orderId);
        },
    },
};
