import './lv-dispatch-page.scss';
import { apiErrorMessage, deliveryNoteUrl, labelPdfUrl } from '../../component/lv-order-shipments/shipments';
import {
    DEFAULT_AREA, DISPATCH_AREAS, DISPATCH_ROUTE, POSITION_ICON, URGENCY_STATE, cancelLabel, createLabel, shipReplacement, fetchLabelCarriers, fetchList,
    fetchShippedToday, newExternalId, newLabelReference, releasePartial, reportPickupReady, shipOrders, shippableSet,
} from '../../dispatch';
import { formatDate, formatDateTime, formatTime } from '../../../../ld-admin-design/format';
import { notifyError } from '../../../../ld-admin-design/api';
import { onMoved } from '../../../../ld-admin-design/move';

const CARRIER_STORAGE = 'lv.dispatch.labelCarrier';
const FILTER_STORAGE = 'lv.dispatch.filters';

/** Zuletzt gewählte Filter (A4): gelten, wenn die Adresse selbst keinen Filter nennt. */
function storedFilters(query) {
    if (['until', 'all', 'complete'].some((key) => key in query)) {
        return {};
    }
    try {
        return JSON.parse(window.localStorage?.getItem(FILTER_STORAGE) ?? '{}') ?? {};
    } catch {
        return {};
    }
}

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
    <!-- Stationsleiste (DESIGN 7.30): links Filter und Suche, rechts Paketdienst, Etikett drucken, Sammelmeldung -->
    <template #station-bar>
        <ldd-station-bar
            name="vectura-versand"
            :active-filters="activeFilterCount"
            :filter-summary="filterSummary"
            :tools="stationTools"
            @tool="onTool"
            @reset-filters="resetFilters"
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
            <template v-if="listArea" #filters>
                <div class="lv-dispatch__filter-group">
                    <span class="lv-dispatch__filter-label">{{ $tc('ld-vectura.dispatch.filterDue') }}</span>
                    <div class="ldd-filters" role="group" :aria-label="$tc('ld-vectura.dispatch.filterDue')">
                        <button
                            v-for="option in dueOptions"
                            :key="option.name"
                            type="button"
                            class="ldd-filter"
                            :class="{ 'is--active': dueFilter === option.name }"
                            :aria-pressed="dueFilter === option.name ? 'true' : 'false'"
                            @click="setDue(option.name)"
                        >{{ option.label }}</button>
                    </div>
                </div>
                <div class="lv-dispatch__filter-group">
                    <span class="lv-dispatch__filter-label">{{ $tc('ld-vectura.dispatch.filterState') }}</span>
                    <div class="ldd-filters" role="group" :aria-label="$tc('ld-vectura.dispatch.filterState')">
                        <button
                            type="button"
                            class="ldd-filter"
                            :class="{ 'is--active': !onlyComplete }"
                            :aria-pressed="!onlyComplete ? 'true' : 'false'"
                            @click="onOnlyComplete(false)"
                        >{{ $tc('ld-vectura.dispatch.filterAll') }}</button>
                        <button
                            type="button"
                            class="ldd-filter"
                            :class="{ 'is--active': onlyComplete }"
                            :aria-pressed="onlyComplete ? 'true' : 'false'"
                            v-tooltip="$tc('ld-vectura.dispatch.outbox.onlyCompleteHelp')"
                            @click="onOnlyComplete(true)"
                        >{{ $tc('ld-vectura.dispatch.outbox.onlyComplete') }}</button>
                    </div>
                </div>
            </template>
            <template v-if="showCarrierPicker" #tools>
                <label class="lv-dispatch__carrier">
                    <span>{{ $tc('ld-vectura.dispatch.carrierLabel') }}</span>
                    <select
                        :value="carrierKey"
                        :title="$tc('ld-vectura.dispatch.carrierHelp')"
                        @change="setCarrier($event.target.value)"
                    >
                        <option v-for="carrier in labelCarriers" :key="carrier.code" :value="carrier.code">{{ carrier.name }}</option>
                    </select>
                </label>
            </template>
        </ldd-station-bar>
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
        <mt-button
            v-if="result.labelMediaId"
            class="lv-dispatch__banner-action"
            size="small"
            variant="secondary"
            @click="openLabel(result.labelMediaId)"
        >
            <mt-icon name="regular-file-text" size="14px" />
            {{ $tc('ld-vectura.dispatch.labelPrint') }}
        </mt-button>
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
                    <th v-if="canShip"></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="shipment in done.shipments" :key="shipment.shipmentId">
                    <td>{{ formatTime(shipment.shippedAt) }}</td>
                    <td>
                        <router-link :to="{ name: 'sw.order.detail.general', params: { id: shipment.orderId } }">{{ shipment.orderNumber }}</router-link>
                    </td>
                    <td>{{ shipment.carrierName || '–' }}</td>
                    <td>{{ shipment.trackingCodes.join(', ') || '–' }}</td>
                    <td>{{ shipment.positions }}</td>
                    <td>{{ shipment.actor === 'Ordo' ? $tc('ld-vectura.dispatch.done.actorAuto') : (shipment.actor || '–') }}</td>
                    <td>
                        <ldd-status
                            :state="shipment.status === 'shipped' ? 'ok' : 'off'"
                            :label="$tc('ld-vectura.dispatch.done.status_' + shipment.status)"
                        />
                    </td>
                    <td v-if="canShip">
                        <mt-button
                            v-if="shipment.labelReference && shipment.status === 'shipped'"
                            size="small"
                            variant="secondary"
                            :disabled="busy || undefined"
                            @click="cancelDialog = shipment"
                        >{{ $tc('ld-vectura.dispatch.cancelLabel.button') }}</mt-button>
                    </td>
                </tr>
            </tbody>
        </table>
    </template>

    <!-- Bereiche „Zu versenden“ und „Abholung“ -->
    <template v-else>
        <ldd-help-hint :title="$tc('ld-vectura.dispatch.outbox.helpTitle')">{{ $tc('ld-vectura.dispatch.outbox.help.' + activeArea) }}</ldd-help-hint>

        <p v-if="data && hiddenLater > 0" class="lv-dispatch__hidden">
            {{ $tc('ld-vectura.dispatch.hiddenLater', hiddenLater, { count: hiddenLater }) }}
            <a href="#" @click.prevent="onShowAll(true)">{{ $tc('ld-vectura.dispatch.showAllLink') }}</a>
        </p>

        <!-- Ersatz aus Neuproduktion (R-1): versandbereit, aber ohne Position im Korb; Versand als Ersatzsendung der Reklamation -->
        <section v-if="replacements.length > 0" class="lv-dispatch__replacements">
            <h3 class="lv-dispatch__replacements-title">{{ $tc('ld-vectura.dispatch.replacement.title', replacements.length, { count: replacements.length }) }}</h3>
            <div v-for="item in replacements" :key="item.complaintId + item.orderLineItemId" class="lv-dispatch__replacement">
                <ldd-chip color="c2" icon="regular-sync" :label="$tc('ld-vectura.dispatch.replacement.chip', 0, { number: item.complaintNumber || '–' })" />
                <router-link :to="{ name: 'sw.order.detail.general', params: { id: item.orderId } }" class="lv-dispatch__order-number">{{ item.orderNumber }}</router-link>
                <span class="lv-dispatch__pos-label">{{ (item.positionNumber ? item.positionNumber + ' · ' : '') + item.quantity + ' × ' + item.label }}</span>
                <ldd-urgency-chip v-if="item.dueDate" :due="item.dueDate" />
                <span class="lv-dispatch__spacer"></span>
                <mt-button size="small" variant="primary" :disabled="busy || !canShip || undefined" @click="openReplacement(item)">
                    {{ $tc('ld-vectura.dispatch.replacement.send') }}
                </mt-button>
            </div>
        </section>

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

        <!-- Mehrfachauswahl: markierte Positionen gemeinsam verschieben (DESIGN 7.51) -->
        <div v-if="checkedMoveIds.length" class="lv-dispatch__bulkmove">
            <span>{{ $tc('ld-vectura.dispatch.move.picked', checkedMoveIds.length, { count: checkedMoveIds.length }) }}</span>
            <ldd-position-tools :move="{ positionIds: checkedMoveIds, labels: checkedMoveLabels }" @moved="load" />
        </div>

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
                <lv-order-shipping-method
                    class="lv-dispatch__change-method"
                    :order-id="order.orderId"
                    standalone
                    @changed="load"
                />
                <span class="lv-dispatch__spacer"></span>
                <ldd-status
                    :state="order.complete ? 'ok' : 'warn'"
                    :label="order.complete
                        ? $tc(partlyShipped(order) ? 'ld-vectura.dispatch.outbox.completeRest' : 'ld-vectura.dispatch.outbox.complete')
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
                    :label="$tc('ld-vectura.dispatch.outbox.pickupReadyChip', 0, { date: formatDateTime(order.pickupReadyAt, { short: true }) })"
                />
                <span class="lv-dispatch__due">
                    {{ $tc('ld-vectura.dispatch.dueLabel') }} {{ formatDate(order.deliveryDate) }}
                    <ldd-status :state="urgencyState(order.urgency)" :label="$tc('ld-vectura.dispatch.urgency.' + order.urgency)" />
                </span>
                <ldd-workplace-jump :order-id="order.orderId" :order-number="order.orderNumber" />
            </header>

            <div v-if="order.neutral" class="lv-dispatch__neutral">
                <mt-icon name="regular-box-alt" size="14px" />
                <strong>{{ $tc('ld-vectura.dispatch.neutral.title') }}</strong>
                <span v-if="order.neutral.sender">
                    {{ $tc('ld-vectura.dispatch.neutral.sender') }}: {{ [order.neutral.sender.company, order.neutral.sender.name, order.neutral.sender.address].filter(Boolean).join(', ') }}
                </span>
                <ldd-chip v-if="order.neutral.deliveryNote" color="c2" icon="regular-file-text" :label="$tc('ld-vectura.dispatch.neutral.deliveryNote')" />
                <a v-if="order.neutral.deliveryNote" href="#" class="lv-dispatch__note-link" @click.prevent="openDeliveryNote(order)">{{ $tc('ld-vectura.dispatch.neutral.open') }}</a>
                <span v-if="order.neutral.reference">{{ $tc('ld-vectura.dispatch.neutral.reference') }}: {{ order.neutral.reference }}</span>
                <span v-if="order.neutral.commission">{{ $tc('ld-vectura.dispatch.neutral.commission') }}: {{ order.neutral.commission }}</span>
            </div>

            <p v-if="order.methodChange" class="lv-dispatch__method-change">
                <mt-icon name="regular-exchange-s" size="14px" />
                {{ $tc('ld-vectura.dispatch.methodChange', 0, {
                    from: order.methodChange.fromName || '–',
                    to: order.methodChange.toName || '–',
                    costs: methodChangeCosts(order.methodChange),
                    user: order.methodChange.userName || '–',
                    date: formatDateTime(order.methodChange.at),
                }) }}
            </p>

            <p v-if="order.related && order.related.length > 0" class="lv-dispatch__related">
                <mt-icon name="regular-lightbulb" size="14px" />
                {{ $tc('ld-vectura.dispatch.outbox.related', order.related.length, { count: order.related.length }) }}
                <template v-for="(other, index) in order.related" :key="other.orderId">
                    <router-link :to="{ name: 'sw.order.detail.general', params: { id: other.orderId } }">{{ other.orderNumber }}</router-link>
                    <span class="lv-dispatch__related-state">({{ other.complete ? $tc('ld-vectura.dispatch.outbox.relatedComplete') : $tc('ld-vectura.dispatch.outbox.relatedIncomplete') }})</span><span v-if="index < order.related.length - 1">, </span>
                </template>
            </p>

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
                        <template v-else>
                            {{ $tc('ld-vectura.dispatch.outbox.status.' + position.status) }}
                            <span v-if="position.status === 'shipped' && position.ordoPositionId && canShip" class="lv-dispatch__pos-hint">· {{ $tc('ld-vectura.dispatch.move.shippedHint') }}</span>
                        </template>
                    </span>
                    <span class="lv-dispatch__pos-due">{{ position.status === 'shipped' ? '' : formatDate(position.deliveryDate) }}</span>
                    <ldd-urgency-chip v-if="position.status !== 'shipped' && position.deliveryDate" :due="position.deliveryDate" />
                    <!-- Werkzeugkasten „Position bewegen“ an der Position, vorletzte Stelle (DESIGN 7.53) -->
                    <ldd-position-tools
                        v-if="canShip && position.ordoPositionId && position.status !== 'shipped'"
                        compact
                        class="lv-dispatch__pos-tools"
                        :move="positionMove(position)"
                        :move-button="position.moveButton"
                        :return-button="position.returnButton"
                        :move-in="position.moveIn"
                        @moved="load"
                    />
                    <!-- Kennzeichen „von <Arbeitsplatz>, <Name>: <Grund>“ (DESIGN 7.51); nur noch „Rückgängig“ -->
                    <ldd-move-note v-if="position.moveIn && !isMovedAway(position) && position.status !== 'shipped'" class="lv-dispatch__pos-move" :move-in="position.moveIn" @changed="load" />
                </li>
            </ul>

            <!-- Unvollständig ohne Teillieferung: kein Paketschein, Hinweis; Hauptschritt „Teillieferung“ -->
            <footer v-if="order.shippable.length === 0" class="lv-dispatch__locked">
                <mt-icon name="regular-lock" size="14px" />
                <span>{{ $tc('ld-vectura.dispatch.outbox.locked.' + activeArea) }}</span>
                <span class="lv-dispatch__spacer"></span>
                <ldd-station-actions compact :actions="cardActions(order)" :move="moveOf(order)" :busy="busy" @action="onCardAction(order, $event)" />
            </footer>

            <!-- Zu versenden: Sendungsnummer und Mail, Hauptschritt Melden bzw. Paketschein (Aktionsleiste, DESIGN 7.20) -->
            <footer v-else-if="activeArea === 'ship' && canShip" class="lv-dispatch__ship">
                <mt-text-field
                    class="lv-dispatch__tracking"
                    :name="'tracking-' + order.orderId"
                    :model-value="entry(order).tracking"
                    :label="$tc('ld-vectura.dispatch.trackingLabel')"
                    :placeholder="$tc('ld-vectura.dispatch.trackingPlaceholder')"
                    :help-text="$tc(canLabel ? 'ld-vectura.dispatch.trackingHelpLabel' : 'ld-vectura.dispatch.trackingHelp')"
                    @update:model-value="entry(order).tracking = $event"
                />
                <mt-switch
                    :name="'notify-' + order.orderId"
                    :model-value="notifyOf(order)"
                    :label="$tc('ld-vectura.dispatch.notifyLabel')"
                    :help-text="$tc('ld-vectura.dispatch.notifyHelp')"
                    @update:model-value="entry(order).notify = $event"
                />
                <span class="lv-dispatch__spacer"></span>
                <ldd-station-actions compact :actions="cardActions(order)" :move="moveOf(order)" :busy="busy" @action="onCardAction(order, $event)" />
            </footer>

            <!-- Abholung: Abholbereit melden bzw. Abgeholt -->
            <footer v-else-if="activeArea === 'pickup' && canShip" class="lv-dispatch__ship">
                <mt-switch
                    v-if="!pickupAllReady(order)"
                    :name="'notify-' + order.orderId"
                    :model-value="entry(order).notify ?? true"
                    :label="$tc('ld-vectura.dispatch.outbox.pickupNotifyLabel')"
                    :help-text="$tc('ld-vectura.dispatch.outbox.pickupNotifyHelp')"
                    @update:model-value="entry(order).notify = $event"
                />
                <span v-else class="lv-dispatch__pickup-note">
                    <mt-icon name="regular-info-circle" size="14px" />
                    {{ $tc('ld-vectura.dispatch.outbox.pickupWaiting') }}
                </span>
                <span class="lv-dispatch__spacer"></span>
                <ldd-station-actions compact :actions="cardActions(order)" :move="moveOf(order)" :busy="busy" @action="onCardAction(order, $event)" />
            </footer>

            <!-- Zusatzinfos eingeklappt (DESIGN 7.31): Ordos Auftragspanel erst beim Öffnen laden -->
            <ldd-sections v-if="ordoPanel" plain class="lv-dispatch__sections">
                <ldd-section kind="order" name="vectura-versand" :summary="orderSummary(order)">
                    <component :is="ordoPanel" :order-id="order.orderId" />
                </ldd-section>
            </ldd-sections>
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

    <!-- Teillieferung: eigener Behälter, weil sw-modal sich in den body verschiebt und Vue sonst insertBefore am verschobenen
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

    <!-- Ersatz versenden (R-1): gleicher Aufbau wie der Paketschein-Dialog, Sendungsnummer und Kundenmail vor dem Versand -->
    <div v-if="replacementDialog" class="lv-dispatch__modal-host">
        <sw-modal
            :class="['lv-dispatch__modal', lddDesignClass]"
            :title="$tc('ld-vectura.dispatch.replacement.dialogTitle', 0, { number: replacementDialog.item.orderNumber })"
            variant="small"
            @modal-close="replacementDialog = null"
        >
            <p>{{ $tc('ld-vectura.dispatch.replacement.dialogText', 0, { complaint: replacementDialog.item.complaintNumber || '–' }) }}</p>
            <ul class="lv-dispatch__partial-list">
                <li>{{ (replacementDialog.item.positionNumber ? replacementDialog.item.positionNumber + ' · ' : '') + replacementDialog.item.quantity + ' × ' + replacementDialog.item.label }}</li>
            </ul>
            <p>{{ $tc(replacementDialog.createLabel ? 'ld-vectura.dispatch.replacement.numberAuto' : 'ld-vectura.dispatch.replacement.numberManual') }}</p>
            <template v-if="labelCarriers.length > 0">
                <mt-switch
                    name="replacementLabel"
                    :model-value="replacementDialog.createLabel"
                    :label="$tc('ld-vectura.dispatch.replacement.labelSwitch')"
                    :help-text="$tc('ld-vectura.dispatch.replacement.labelHelp')"
                    @update:model-value="replacementDialog.createLabel = $event"
                />
                <label v-if="replacementDialog.createLabel" class="lv-dispatch__label-carrier">
                    <span>{{ $tc('ld-vectura.dispatch.labelDialog.carrier') }}</span>
                    <select v-model="replacementDialog.carrierKey">
                        <option v-for="carrier in labelCarriers" :key="carrier.code" :value="carrier.code">{{ carrier.name }}</option>
                    </select>
                </label>
            </template>
            <mt-text-field
                v-if="!replacementDialog.createLabel"
                name="replacementTracking"
                :model-value="replacementDialog.tracking"
                :label="$tc('ld-vectura.dispatch.trackingLabel')"
                :placeholder="$tc('ld-vectura.dispatch.trackingPlaceholder')"
                :help-text="$tc('ld-vectura.dispatch.trackingHelp')"
                @update:model-value="replacementDialog.tracking = $event"
            />
            <mt-switch
                name="replacementNotify"
                :model-value="replacementDialog.notify"
                :label="$tc('ld-vectura.dispatch.notifyLabel')"
                :help-text="$tc('ld-vectura.dispatch.notifyHelp')"
                @update:model-value="replacementDialog.notify = $event"
            />
            <mt-banner v-if="replacementDialog.error" variant="critical">{{ replacementDialog.error }}</mt-banner>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="replacementDialog = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" :disabled="busy || undefined" @click="sendReplacement">
                    {{ $tc('ld-vectura.dispatch.replacement.send') }}
                </mt-button>
            </template>
        </sw-modal>
    </div>

    <!-- Paketschein stornieren (B16): im Arbeitsplatz, ohne Umweg über die Shopware-Bestellung -->
    <div v-if="cancelDialog" class="lv-dispatch__modal-host">
        <sw-modal
            :class="['lv-dispatch__modal', lddDesignClass]"
            :title="$tc('ld-vectura.dispatch.cancelLabel.title', 0, { number: cancelDialog.orderNumber })"
            variant="small"
            @modal-close="cancelDialog = null"
        >
            <p>{{ $tc('ld-vectura.dispatch.cancelLabel.text', 0, { code: cancelDialog.trackingCodes.join(', ') || '–' }) }}</p>
            <mt-banner v-if="cancelError" variant="critical">{{ cancelError }}</mt-banner>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="cancelDialog = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="critical" :disabled="busy || undefined" @click="confirmCancelLabel">
                    {{ $tc('ld-vectura.dispatch.cancelLabel.confirm') }}
                </mt-button>
            </template>
        </sw-modal>
    </div>

    <!-- Paketschein erstellen (B16): Positionen und Mengen, Paketdienst und Kundenmail vor dem Erstellen wählen -->
    <div v-if="labelDialog" class="lv-dispatch__modal-host">
        <sw-modal
            :class="['lv-dispatch__modal', lddDesignClass]"
            :title="$tc('ld-vectura.dispatch.labelDialog.title', 0, { number: labelDialog.order.orderNumber })"
            variant="small"
            @modal-close="labelDialog = null"
        >
            <p>{{ $tc('ld-vectura.dispatch.labelDialog.text') }}</p>
            <ul class="lv-dispatch__partial-list lv-dispatch__label-list">
                <li v-for="line in labelDialog.lines" :key="line.id">
                    <mt-checkbox
                        :name="'label-' + line.id"
                        :checked="line.selected"
                        :label="line.title"
                        @update:checked="line.selected = $event"
                    />
                    <label class="lv-dispatch__label-qty">
                        <input
                            type="number"
                            min="1"
                            :max="line.open"
                            :disabled="!line.selected || undefined"
                            :value="line.quantity"
                            :aria-label="$tc('ld-vectura.dispatch.labelDialog.quantity')"
                            @input="line.quantity = $event.target.value"
                        />
                        {{ $tc('ld-vectura.dispatch.labelDialog.ofOpen', 0, { open: line.open }) }}
                    </label>
                </li>
            </ul>
            <label class="lv-dispatch__label-carrier">
                <span>{{ $tc('ld-vectura.dispatch.labelDialog.carrier') }}</span>
                <select v-model="labelDialog.carrierKey">
                    <option v-for="carrier in labelCarriers" :key="carrier.code" :value="carrier.code">{{ carrier.name }}</option>
                </select>
            </label>
            <mt-switch
                name="labelNotify"
                :model-value="labelDialog.notify"
                :label="$tc('ld-vectura.dispatch.notifyLabel')"
                :help-text="$tc('ld-vectura.dispatch.notifyHelp')"
                @update:model-value="labelDialog.notify = $event"
            />
            <mt-banner v-if="labelDialog.error" variant="critical">{{ labelDialog.error }}</mt-banner>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="labelDialog = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" :disabled="!labelDialogValid || busy || undefined" @click="confirmLabel">
                    {{ $tc('ld-vectura.dispatch.labelDialog.confirm') }}
                </mt-button>
            </template>
        </sw-modal>
    </div>
    <!-- Mehrere Paketscheine auf einmal: Zusammenfassung und Bestätigung (V-3) -->
    <div v-if="bulkDialog" class="lv-dispatch__modal-host">
        <sw-modal
            :class="['lv-dispatch__modal', lddDesignClass]"
            :title="$tc('ld-vectura.dispatch.bulkDialog.title', bulkDialog.orders.length, { count: bulkDialog.orders.length })"
            variant="small"
            @modal-close="bulkDialog = null"
        >
            <p>{{ $tc('ld-vectura.dispatch.bulkDialog.text', bulkDialog.orders.length, { count: bulkDialog.orders.length }) }}</p>
            <ul class="lv-dispatch__partial-list">
                <li v-for="order in bulkDialog.orders" :key="order.orderId">
                    {{ order.orderNumber }} · {{ order.customer || '–' }}
                </li>
            </ul>
            <template #modal-footer>
                <mt-button size="small" variant="secondary" @click="bulkDialog = null">{{ $tc('global.default.cancel') }}</mt-button>
                <mt-button size="small" variant="primary" :disabled="busy || undefined" @click="confirmBulk">
                    {{ $tc('ld-vectura.dispatch.bulkDialog.confirm', bulkDialog.orders.length, { count: bulkDialog.orders.length }) }}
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
            bulkDialog: null,
            entries: {},
            results: [],
            bulkOpen: false,
            term: this.$route.query.term ?? '',
            untilTomorrow: this.$route.query.until === '1' || storedFilters(this.$route.query).until === true,
            // Standard: überfällig und heute fällig (B4); „Alle“ zeigt auch später Fälliges
            // Vorgabe seit Gesamttest G-7: alle versandbereiten Aufträge zeigen, nichts hinter „Heute fällig“ verstecken (gemerkte Wahl und Adresse gelten weiter)
            showAll: this.$route.query.all === '1'
                || (!('all' in this.$route.query) && !('until' in this.$route.query) && storedFilters(this.$route.query).all !== false),
            onlyComplete: this.$route.query.complete === '1' || storedFilters(this.$route.query).complete === true,
            partial: null,
            labelDialog: null,
            replacementDialog: null,
            cancelDialog: null,
            cancelError: null,
            // Paketschein (sendungen.md 11.2): Versanddienstleister mit nutzbarer Anbindung, gewählter Paketdienst
            labelCarriers: [],
            carrierKey: window.localStorage?.getItem(CARRIER_STORAGE) ?? null,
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

        // Zu versenden und Abholung: Karten mit Filtern; Heute versendet und Retouren ohne
        listArea() {
            return this.activeArea === 'ship' || this.activeArea === 'pickup';
        },

        // Paketschein im Versand-Arbeitsplatz: Recht „Versenden“ und mindestens eine nutzbare Anbindung (z. B. Testversand)
        canLabel() {
            return this.canShip && this.activeArea === 'ship' && this.labelCarriers.length > 0;
        },

        showCarrierPicker() {
            return this.canLabel;
        },

        dueFilter() {
            if (this.showAll) {
                return 'all';
            }

            return this.untilTomorrow && this.activeArea === 'ship' ? 'tomorrow' : 'today';
        },

        dueOptions() {
            return [
                { name: 'today', label: this.$tc('ld-vectura.dispatch.filterToday') },
                ...(this.activeArea === 'ship' ? [{ name: 'tomorrow', label: this.$tc('ld-vectura.dispatch.filterUntilTomorrow') }] : []),
                { name: 'all', label: this.$tc('ld-vectura.dispatch.filterAll') },
            ];
        },

        // Vorfilter „Heute fällig“ zählt wie jeder andere Filter (DESIGN 7.30)
        activeFilterCount() {
            if (!this.listArea) {
                return 0;
            }

            return (this.showAll ? 0 : 1) + (this.onlyComplete ? 1 : 0);
        },

        filterSummary() {
            if (!this.listArea) {
                return '';
            }

            return [
                this.showAll ? null : this.dueOptions.find((option) => option.name === this.dueFilter)?.label,
                this.onlyComplete ? this.$tc('ld-vectura.dispatch.outbox.onlyComplete') : null,
            ].filter(Boolean).join(' · ');
        },

        /** Sonderfunktionen rechts: Etikett drucken und Sammelmeldung für die Auswahl, dazu Auswahl und Neu laden im Menü. */
        stationTools() {
            const tools = [];
            const count = this.checkedOrders.length;
            if (this.activeArea === 'ship' && this.canShip) {
                if (this.canLabel) {
                    tools.push({
                        key: 'labels',
                        label: this.$tc('ld-vectura.dispatch.labelBulk', 0, { count }),
                        icon: 'regular-file-text',
                        disabled: count === 0 || this.busy,
                        tooltip: count === 0 ? this.$tc('ld-vectura.dispatch.selectFirst') : this.$tc('ld-vectura.dispatch.labelBulkHelp'),
                        edit: true,
                    });
                }
                tools.push({
                    key: 'bulk',
                    label: this.$tc('ld-vectura.dispatch.bulkButton', 0, { count }),
                    icon: 'regular-truck',
                    disabled: count === 0 || this.busy,
                    tooltip: count === 0 ? this.$tc('ld-vectura.dispatch.selectFirst') : '',
                    edit: true,
                });
                tools.push({
                    key: 'select',
                    label: this.allChecked ? this.$tc('ld-vectura.dispatch.selectNone') : this.$tc('ld-vectura.dispatch.selectAll'),
                    icon: 'regular-check-square',
                    disabled: this.shippableOrders.length === 0,
                    edit: true,
                });
            }
            if (this.activeArea !== 'returns') {
                tools.push({ key: 'reload', label: this.$tc('ld-vectura.dispatch.reload'), icon: 'regular-undo', disabled: this.loading });
            }

            return tools;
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

        carrierName() {
            return this.carrierLabelOf(this.carrierKey);
        },

        ordoPartialModal() {
            return Shopware.Component.getComponentRegistry().has('lo-partial-delivery-modal') ? 'lo-partial-delivery-modal' : null;
        },

        // Teillieferung führt Ordo (Knopf und Vertrag); ohne Ordo gibt es keinen Korb und keine Sperre
        partialAvailable() {
            return !!this.data?.outbox;
        },

        // Auswählbar sind die Positionen im Korb; was noch fehlt, bleibt im Korb
        replacements() {
            return this.data?.replacements ?? [];
        },

        labelDialogValid() {
            const lines = (this.labelDialog?.lines ?? []).filter((line) => line.selected);

            return !!this.labelDialog?.carrierKey && lines.length > 0
                && lines.every((line) => Number.isInteger(Number(line.quantity)) && Number(line.quantity) >= 1 && Number(line.quantity) <= line.open);
        },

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

        /** Ordo-Positionen der markierten Zeilen (nur noch nicht versendete) für „Verschieben“ */
        checkedMovePositions() {
            return this.orders.flatMap((order) => order.positions.filter((position) => this.checked[position.orderLineItemId] && this.isMovable(position)));
        },

        checkedMoveIds() {
            return this.checkedMovePositions.map((position) => position.ordoPositionId);
        },

        checkedMoveLabels() {
            return Object.fromEntries(this.checkedMovePositions.map((position) => [position.ordoPositionId, position.positionNumber || position.label]));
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
        this.loadLabelCarriers();
        // auch nach „Rückgängig“ und „Zurück an Absender“ neu laden (DESIGN 7.51)
        this.offMoved = onMoved(() => this.load());
    },

    beforeUnmount() {
        window.clearTimeout(this.termTimer);
        this.offMoved?.();
    },

    methods: {
        formatDate,
        formatTime,
        formatDateTime,
        methodChangeCosts(change) {
            const money = (value) => (value === null || value === undefined ? '–' : Shopware.Utils.format.currency(Number(value), 'EUR'));

            return `${money(change.shippingBefore)} → ${money(change.shippingAfter)}`;
        },

        /** Versanddienstleister mit nutzbarer Anbindung; ohne Recht oder Anbindung bleibt der Paketschein aus. */
        async loadLabelCarriers() {
            if (!this.canShip) {
                return;
            }
            try {
                this.labelCarriers = ((await fetchLabelCarriers()) ?? []).filter((carrier) => carrier.available);
            } catch {
                this.labelCarriers = [];
            }
            if (!this.labelCarriers.some((carrier) => carrier.code === this.carrierKey)) {
                this.carrierKey = this.labelCarriers[0]?.code ?? null;
            }
        },

        setCarrier(code) {
            this.carrierKey = code;
            window.localStorage?.setItem(CARRIER_STORAGE, code);
        },

        onTool(key) {
            if (key === 'labels') {
                this.labelBulk();
            } else if (key === 'bulk') {
                this.askBulk();
            } else if (key === 'select') {
                this.toggleAll();
            } else if (key === 'reload') {
                this.reload();
            }
        },

        /**
         * Aktionsleiste einer Karte (DESIGN 7.20, kompakt): Hauptschritt zuerst. Nur, was der Benutzer darf; ohne Recht keine Knöpfe.
         * Zu versenden: „Melden“ (Sendungsnummer von Hand) ist der Hauptschritt; mit Anbindung daneben „Paketschein erstellen“.
         */
        cardActions(order) {
            if (!this.canShip) {
                return [];
            }
            if (order.shippable.length === 0) {
                return this.partialAvailable
                    ? [{ key: 'partial', label: this.$tc('ld-vectura.dispatch.outbox.partialButton'), icon: 'regular-layer-group', main: true }]
                    : [];
            }
            if (this.activeArea === 'pickup') {
                return this.pickupAllReady(order)
                    ? [{ key: 'pickedUp', label: this.$tc('ld-vectura.dispatch.outbox.pickedUpButton'), icon: 'regular-checkmark', main: true }]
                    : [{ key: 'pickupReady', label: this.$tc('ld-vectura.dispatch.outbox.pickupReadyButton'), icon: 'regular-warehouse', main: true }];
            }
            const actions = [{
                key: 'ship',
                label: order.complete ? this.$tc('ld-vectura.dispatch.shipButton') : this.$tc('ld-vectura.dispatch.outbox.shipPartialButton'),
                icon: 'regular-truck',
                main: true,
            }];
            if (this.canLabel) {
                actions.push({
                    key: 'label',
                    label: this.$tc('ld-vectura.dispatch.labelButton'),
                    icon: 'regular-file-text',
                    tooltip: this.$tc('ld-vectura.dispatch.labelHelp', 0, { carrier: this.carrierName }),
                });
            }

            return actions;
        },

        /**
         * Von uns weggeschickt: Ordo liefert `moveIn` für jede offene Verschiebung, auch für die, die wir selbst ausgelöst haben.
         * Dann hält die Position (`holdReason` „Verschoben an …“) und ist nicht mehr hier. Eine an uns zurückgegebene Position
         * hat ein offenes `moveIn` ohne Halt und trägt das Kennzeichen „von …: Grund“ (Ordo erlaubt die Rückgabe an die Ursprungsstation).
         */
        isMovedAway(position) {
            const moveIn = position.moveIn;
            if (!moveIn) {
                return false;
            }
            if (moveIn.returnOfMoveId) {
                return false;
            }

            // Ordo 1.53.6: `toStationId` benennt das Ziel; ohne dieses Feld (älteres Ordo) entscheidet der Halt
            return 'toStationId' in moveIn ? true : !!position.holdReason;
        },

        /**
         * Eine Position kann nur verschoben werden, wenn sie eine Ordo-Position hat, noch nicht versendet ist (Ordo sperrt den Rest)
         * und nicht schon weggeschickt wurde (sie bliebe grau auf der Karte und sperrte sonst alle Ziele).
         */
        isMovable(position) {
            return !!position.ordoPositionId && position.canMove !== false && !this.isMovedAway(position) && (position.status === 'ready' || position.status === 'missing');
        },

        /** Props für `ldd-position-tools` an einer Position; null, wenn sie nicht verschiebbar ist (der Kasten zeigt dann den Grund grau) */
        positionMove(position) {
            if (!this.isMovable(position)) {
                return null;
            }

            return {
                positionIds: [position.ordoPositionId],
                labels: { [position.ordoPositionId]: position.positionNumber || position.label },
            };
        },

        /**
         * Props für `ldd-move` an der Karte (DESIGN 7.51): alle noch nicht versendeten Positionen der Bestellung. Ziele, Sperren und
         * Rechte liefert Ordo; ohne Ordo oder ohne Recht `ld_ordo.move` erscheint kein Knopf. Ein Paketschein macht die Position für
         * Ordo „versendet“: erst stornieren, dann lässt sie sich verschieben.
         */
        moveOf(order) {
            const positions = order.positions.filter((position) => this.isMovable(position));
            if (!this.canShip || positions.length === 0) {
                return null;
            }

            return {
                positionIds: positions.map((position) => position.ordoPositionId),
                labels: Object.fromEntries(positions.map((position) => [position.ordoPositionId, position.positionNumber || position.label])),
            };
        },

        onCardAction(order, { key }) {
            const run = {
                ship: () => this.shipOne(order),
                label: () => this.labelOne(order),
                partial: () => this.openPartial(order),
                pickupReady: () => this.pickupReady(order),
                pickedUp: () => this.pickedUp(order),
            }[key];

            return run?.();
        },

        /** Kurzzeile für den eingeklappten Abschnitt „Auftrag & Positionen“ */
        orderSummary(order) {
            const positions = order.positions?.length ?? 0;

            return [order.shippingMethod, this.$tc('ld-vectura.dispatch.positionsCount', positions, { count: positions })].filter(Boolean).join(' · ');
        },

        /** Teilmenge schon versendet („1 von 3 offen“): der Kartenkopf sagt dann „Rest vollständig“ statt „Vollständig“. */
        partlyShipped(order) {
            return (order.positions ?? []).some((position) => position.status !== 'shipped' && position.open > 0 && position.open < position.quantity);
        },

        urgencyState(urgency) {
            return URGENCY_STATE[urgency] ?? 'off';
        },

        placeLabel(order) {
            return [[order.zipcode, order.city].filter(Boolean).join(' '), order.country].filter(Boolean).join(', ');
        },

        query() {
            window.localStorage?.setItem(FILTER_STORAGE, JSON.stringify({
                until: this.untilTomorrow,
                all: this.showAll,
                complete: this.onlyComplete,
            }));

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

        onEmptyButton() {
            if (this.onlyDateFilter) {
                this.onShowAll(true);

                return;
            }
            this.resetFilter();
        },

        setDue(name) {
            const reload = this.untilTomorrow !== (name === 'tomorrow');
            this.showAll = name === 'all';
            this.untilTomorrow = name === 'tomorrow';
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: this.query() });
            if (reload) {
                this.load();
            }
        },

        /** „Zurücksetzen“ der Stationsleiste: alle Filter aus (auch „Heute fällig“), die Suche bleibt. */
        resetFilters() {
            const reload = this.untilTomorrow;
            this.showAll = true;
            this.untilTomorrow = false;
            this.onlyComplete = false;
            this.$router.replace({ name: DISPATCH_ROUTE, params: { area: this.activeArea }, query: this.query() });
            if (reload) {
                this.load();
            }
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

            return entry.notify ?? (this.canLabel || (entry.tracking ?? '').trim() !== '');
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
                ? this.$tc('ld-vectura.dispatch.outbox.releaseTitle', 0, { reason: release.reason, user: release.userName || '–', date: formatDateTime(release.at, { short: true }) })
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

        async send(entries, orders, doneKey = 'shipped') {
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
                        ? this.$tc(`ld-vectura.dispatch.${doneKey}`, 0, { number: numbers[result.orderId] ?? result.orderId })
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
            }], [order], 'pickedUpDone');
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

        carrierLabelOf(code) {
            return this.labelCarriers.find((carrier) => carrier.code === code)?.name ?? code;
        },

        /** Paketschein für eine Karte (sendungen.md 11.2, B16): erst der Dialog mit Positionen, Mengen, Paketdienst und Kundenmail. */
        labelOne(order, onlyChecked = false) {
            if (!this.carrierKey) {
                return;
            }
            const preselected = new Set(this.linesOf(order, onlyChecked));
            this.labelDialog = {
                order,
                reference: newLabelReference(),
                carrierKey: this.carrierKey,
                notify: this.notifyOf(order),
                error: null,
                lines: this.shippableOf(order).map((position) => {
                    const open = Math.max(1, Number(position.open ?? position.quantity ?? 1));

                    return {
                        id: position.orderLineItemId,
                        title: (position.positionNumber || '–') + ' · ' + position.label,
                        selected: preselected.has(position.orderLineItemId),
                        open,
                        quantity: open,
                    };
                }),
            };
        },

        /** Kunden-Lieferschein (private Media) über die Admin-API holen und in einem neuen Fenster öffnen (G-26). */
        async openDeliveryNote(order) {
            const win = window.open('', '_blank');
            try {
                const url = await deliveryNoteUrl(order.orderId);
                if (win) {
                    win.location.href = url;
                } else {
                    window.open(url, '_blank');
                }
            } catch (error) {
                win?.close();
                notifyError(this.$tc('ld-vectura.dispatch.neutral.openError'));
            }
        },

        openReplacement(item) {
            const canLabel = this.labelCarriers.length > 0 && !!this.carrierKey;
            this.replacementDialog = {
                item, tracking: '', notify: true, externalId: newExternalId(), error: null,
                createLabel: canLabel, carrierKey: this.carrierKey, reference: newLabelReference(),
            };
        },

        async sendReplacement() {
            const dialog = this.replacementDialog;
            if (!dialog || this.busy) {
                return;
            }
            const item = dialog.item;
            this.busy = true;
            dialog.error = null;
            try {
                await shipReplacement({
                    ...item, trackingText: dialog.tracking, notifyCustomer: dialog.notify, externalId: dialog.externalId,
                    createLabel: dialog.createLabel, carrierKey: dialog.carrierKey, reference: dialog.reference,
                });
                this.replacementDialog = null;
                this.results = [{ orderId: item.orderId, ok: true, text: this.$tc('ld-vectura.dispatch.replacement.done', 0, { number: item.orderNumber, complaint: item.complaintNumber || '–' }) }];
                await this.load();
                window.ldAdminWorkspaces?.refresh?.();
            } catch (error) {
                dialog.error = apiErrorMessage(error, this.$tc);
            } finally {
                this.busy = false;
            }
        },

        async confirmCancelLabel() {
            const shipment = this.cancelDialog;
            if (!shipment || this.busy) {
                return;
            }
            this.busy = true;
            this.cancelError = null;
            try {
                const data = await cancelLabel(shipment.labelReference);
                if (data && data.success === false) {
                    this.cancelError = data.errors?.[0]?.detail ?? this.$tc('ld-vectura.dispatch.cancelLabel.failed');
                    return;
                }
                this.cancelDialog = null;
                this.results = [{ orderId: shipment.orderId, ok: true, text: this.$tc('ld-vectura.dispatch.cancelLabel.done', 0, { number: shipment.orderNumber }) }];
                await this.load();
                window.ldAdminWorkspaces?.refresh?.();
            } catch (error) {
                this.cancelError = apiErrorMessage(error, this.$tc);
            } finally {
                this.busy = false;
            }
        },

        async confirmLabel() {
            const dialog = this.labelDialog;
            if (!dialog || !this.labelDialogValid || this.busy) {
                return;
            }
            this.labelDialog = null;
            await this.labels([dialog.order], false, {
                reference: dialog.reference,
                carrierKey: dialog.carrierKey,
                notify: dialog.notify,
                lineItems: dialog.lines.filter((line) => line.selected).map((line) => ({ orderLineItemId: line.id, quantity: Number(line.quantity) })),
            });
        },

        /** „Etikett drucken“ der Stationsleiste: je ausgewählter Bestellung ein Paketschein mit den angehakten Positionen. */
        labelBulk() {
            // genau eine Bestellung: erst der Dialog (Mengen, Paketdienst, Kundenmail), nicht sofort erstellen (G-8)
            if (this.checkedOrders.length === 1) {
                return this.labelOne(this.checkedOrders[0], true);
            }

            // mehrere Bestellungen: erst zusammenfassen und bestätigen lassen (V-3), nicht sofort je Bestellung eine Sendung
            this.bulkDialog = { orders: [...this.checkedOrders] };

            return null;
        },

        confirmBulk() {
            const orders = this.bulkDialog?.orders ?? [];
            this.bulkDialog = null;

            return this.labels(orders, true);
        },

        async labels(orders, onlyChecked, custom = null) {
            if (this.busy || orders.length === 0 || !this.carrierKey) {
                return;
            }
            this.busy = true;
            this.loadError = null;
            const results = [];
            // Nacheinander: jeder Schein ist eine eigene Sendung; ein Fehler hält die übrigen nicht auf
            for (const order of orders) {
                const lineItemIds = this.linesOf(order, onlyChecked);
                try {
                    const data = await createLabel(order.orderId, {
                        reference: custom?.reference ?? this.labelReference(order),
                        carrierKey: custom?.carrierKey ?? this.carrierKey,
                        notifyCustomer: custom ? custom.notify : this.notifyOf(order),
                        lineItems: custom?.lineItems ?? lineItemIds.map((orderLineItemId) => ({ orderLineItemId, quantity: null })),
                    });
                    delete this.entries[order.orderId];
                    results.push({
                        orderId: order.orderId,
                        ok: true,
                        labelMediaId: data?.labelMediaId ?? null,
                        text: this.$tc('ld-vectura.dispatch.labelDone', 0, {
                            number: order.orderNumber,
                            code: (data?.trackingCodes ?? []).join(', ') || '–',
                            carrier: this.carrierLabelOf(data?.carrierKey ?? this.carrierKey),
                        }),
                    });
                } catch (error) {
                    results.push({
                        orderId: order.orderId,
                        ok: false,
                        text: this.$tc('ld-vectura.dispatch.labelFailed', 0, { number: order.orderNumber, detail: apiErrorMessage(error, this.$tc) }),
                    });
                }
            }
            this.results = results;
            this.busy = false;
            await this.load();
            window.ldAdminWorkspaces?.refresh?.();
            // Ein einzelner Schein öffnet sich gleich zum Drucken; sonst über „Paketschein drucken“ im Ergebnis
            const printable = results.filter((result) => result.labelMediaId);
            if (printable.length === 1) {
                this.openLabel(printable[0].labelMediaId);
            }
        },

        /** Ein Schlüssel je Bestellung, bis der Schein da ist: ein Doppelklick liefert denselben Schein (Idempotenz, 11.2). */
        labelReference(order) {
            const entry = this.entry(order);
            if (!entry.labelReference) {
                entry.labelReference = newLabelReference();
            }

            return entry.labelReference;
        },

        /** PDF über die Admin-API (privater Medienordner) in einem neuen Fenster zum Drucken. */
        async openLabel(mediaId) {
            const win = window.open('', '_blank');
            try {
                const url = await labelPdfUrl(mediaId);
                if (win) {
                    win.location.href = url;
                } else {
                    window.open(url, '_blank');
                }
            } catch {
                win?.close();
                notifyError(this.$tc('ld-vectura.shipments.label.errorPdf'));
            }
        },

        dismissResult(orderId) {
            this.results = this.results.filter((result) => result.orderId !== orderId);
        },
    },
};
