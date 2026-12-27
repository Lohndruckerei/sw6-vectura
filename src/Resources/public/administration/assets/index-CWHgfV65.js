import{f as m,H as I,g as _,M as n,y as w,N as v,O as h,P as D,v as c,Q as C,U as A,V as p,X as x,Y as L,Z as O,_ as T,$ as N,a0 as b,a1 as S,a2 as f,a3 as R,a4 as E,a5 as P,a6 as q}from"./ld-vectura-Bew07u_9.js";import{o as M}from"./move-ByRcjrF1.js";const y="lv.dispatch.labelCarrier",g="lv.dispatch.filters";function u(e){var t;if(["until","all","complete"].some(a=>a in e))return{};try{return JSON.parse(((t=window.localStorage)==null?void 0:t.getItem(g))??"{}")??{}}catch{return{}}}const K={template:`
<ldd-workspace-frame
    class="lv-dispatch"
    route="${n}"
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
</ldd-workspace-frame>`,inject:{lddWorkspace:{default:null}},props:{area:{type:String,default:null}},data(){var e;return{data:null,done:null,loading:!1,busy:!1,loadError:null,checked:{},bulkDialog:null,entries:{},results:[],bulkOpen:!1,term:this.$route.query.term??"",untilTomorrow:this.$route.query.until==="1"||u(this.$route.query).until===!0,showAll:this.$route.query.all==="1"||!("all"in this.$route.query)&&!("until"in this.$route.query)&&u(this.$route.query).all!==!1,onlyComplete:this.$route.query.complete==="1"||u(this.$route.query).complete===!0,partial:null,labelDialog:null,replacementDialog:null,cancelDialog:null,cancelError:null,labelCarriers:[],carrierKey:((e=window.localStorage)==null?void 0:e.getItem(y))??null,termTimer:null,requestId:0}},computed:{activeArea(){return q.includes(this.area)?this.area:P},canShip(){var t;const e=Shopware.Service("acl");return(((t=this.lddWorkspace)==null?void 0:t.canEdit)??!0)&&e.can("ld_vectura.ship")},canReceiveReturns(){var e;return(((e=this.lddWorkspace)==null?void 0:e.canEdit)??!0)&&Shopware.Service("acl").can("ld_vectura.ship")},listArea(){return this.activeArea==="ship"||this.activeArea==="pickup"},canLabel(){return this.canShip&&this.activeArea==="ship"&&this.labelCarriers.length>0},showCarrierPicker(){return this.canLabel},dueFilter(){return this.showAll?"all":this.untilTomorrow&&this.activeArea==="ship"?"tomorrow":"today"},dueOptions(){return[{name:"today",label:this.$tc("ld-vectura.dispatch.filterToday")},...this.activeArea==="ship"?[{name:"tomorrow",label:this.$tc("ld-vectura.dispatch.filterUntilTomorrow")}]:[],{name:"all",label:this.$tc("ld-vectura.dispatch.filterAll")}]},activeFilterCount(){return this.listArea?(this.showAll?0:1)+(this.onlyComplete?1:0):0},filterSummary(){var e;return this.listArea?[this.showAll?null:(e=this.dueOptions.find(t=>t.name===this.dueFilter))==null?void 0:e.label,this.onlyComplete?this.$tc("ld-vectura.dispatch.outbox.onlyComplete"):null].filter(Boolean).join(" · "):""},stationTools(){const e=[],t=this.checkedOrders.length;return this.activeArea==="ship"&&this.canShip&&(this.canLabel&&e.push({key:"labels",label:this.$tc("ld-vectura.dispatch.labelBulk",0,{count:t}),icon:"regular-file-text",disabled:t===0||this.busy,tooltip:t===0?this.$tc("ld-vectura.dispatch.selectFirst"):this.$tc("ld-vectura.dispatch.labelBulkHelp"),edit:!0}),e.push({key:"bulk",label:this.$tc("ld-vectura.dispatch.bulkButton",0,{count:t}),icon:"regular-truck",disabled:t===0||this.busy,tooltip:t===0?this.$tc("ld-vectura.dispatch.selectFirst"):"",edit:!0}),e.push({key:"select",label:this.allChecked?this.$tc("ld-vectura.dispatch.selectNone"):this.$tc("ld-vectura.dispatch.selectAll"),icon:"regular-check-square",disabled:this.shippableOrders.length===0,edit:!0})),this.activeArea!=="returns"&&e.push({key:"reload",label:this.$tc("ld-vectura.dispatch.reload"),icon:"regular-undo",disabled:this.loading}),e},allOrders(){var e;return((e=this.data)==null?void 0:e.orders)??[]},orders(){const e=this.onlyComplete?this.allOrders.filter(a=>a.shippable.length>0):this.allOrders;if(this.showAll||this.activeArea==="done")return e;const t=this.untilTomorrow?["overdue","today","tomorrow","none"]:["overdue","today","none"];return e.filter(a=>t.includes(a.urgency))},hiddenLater(){return(this.onlyComplete?this.allOrders.filter(t=>t.shippable.length>0):this.allOrders).length-this.orders.length},carrierName(){return this.carrierLabelOf(this.carrierKey)},ordoPartialModal(){return Shopware.Component.getComponentRegistry().has("lo-partial-delivery-modal")?"lo-partial-delivery-modal":null},partialAvailable(){var e;return!!((e=this.data)!=null&&e.outbox)},replacements(){var e;return((e=this.data)==null?void 0:e.replacements)??[]},labelDialogValid(){var t,a;const e=(((t=this.labelDialog)==null?void 0:t.lines)??[]).filter(r=>r.selected);return!!((a=this.labelDialog)!=null&&a.carrierKey)&&e.length>0&&e.every(r=>Number.isInteger(Number(r.quantity))&&Number(r.quantity)>=1&&Number(r.quantity)<=r.open)},partialCandidates(){var e;return(((e=this.partial)==null?void 0:e.order.positions)??[]).filter(t=>t.status==="ready")},partialValid(){return!!this.partial&&(this.partial.reason??"").trim()!==""&&this.partialCandidates.some(e=>this.partial.selected[e.orderLineItemId])},ordoPanel(){return Shopware.Component.getComponentRegistry().has("lo-order-panel")?"lo-order-panel":null},activeFilters(){const e=[];return!this.showAll&&this.activeArea!=="done"&&e.push(this.$tc(this.untilTomorrow?"ld-vectura.dispatch.filterUntilTomorrow":"ld-vectura.dispatch.filterToday")),this.onlyComplete&&e.push(this.$tc("ld-vectura.dispatch.filterComplete")),this.term!==""&&e.push(this.$tc("ld-vectura.dispatch.filterTerm",0,{term:this.term})),e},filtered(){return this.term!==""||this.untilTomorrow||this.onlyComplete||this.hiddenLater>0},emptyDescription(){return this.filtered?this.$tc("ld-vectura.dispatch.noMatchText")+" "+this.$tc("ld-vectura.dispatch.activeFilter",0,{filters:this.activeFilters.join(", ")}):this.$tc("ld-vectura.dispatch.areas."+this.activeArea+".emptyText")},emptyButton(){return this.filtered?this.$tc(this.onlyDateFilter?"ld-vectura.dispatch.showAllLink":"ld-vectura.dispatch.resetFilter"):null},onlyDateFilter(){return this.term===""&&!this.untilTomorrow&&!this.onlyComplete&&this.hiddenLater>0},checkedOrders(){return this.orders.filter(e=>this.shippableOf(e).some(t=>this.checked[t.orderLineItemId]))},checkedMovePositions(){return this.orders.flatMap(e=>e.positions.filter(t=>this.checked[t.orderLineItemId]&&this.isMovable(t)))},checkedMoveIds(){return this.checkedMovePositions.map(e=>e.ordoPositionId)},checkedMoveLabels(){return Object.fromEntries(this.checkedMovePositions.map(e=>[e.ordoPositionId,e.positionNumber||e.label]))},checkedCount(){return this.checkedOrders.reduce((e,t)=>e+this.shippableOf(t).filter(a=>this.checked[a.orderLineItemId]).length,0)},shippableOrders(){return this.orders.filter(e=>e.shippable.length>0)},allChecked(){return this.shippableOrders.length>0&&this.shippableOrders.every(e=>this.orderChecked(e))},withoutTracking(){return this.checkedOrders.filter(e=>(this.entry(e).tracking??"").trim()==="").length},resultMessages(){return this.results}},watch:{area(){this.results=[],this.load()}},created(){this.load(),this.loadLabelCarriers(),this.offMoved=M(()=>this.load())},beforeUnmount(){var e;window.clearTimeout(this.termTimer),(e=this.offMoved)==null||e.call(this)},methods:{formatDate:_,formatTime:I,formatDateTime:m,methodChangeCosts(e){const t=a=>a==null?"–":Shopware.Utils.format.currency(Number(a),"EUR");return`${t(e.shippingBefore)} → ${t(e.shippingAfter)}`},async loadLabelCarriers(){var e;if(this.canShip){try{this.labelCarriers=(await E()??[]).filter(t=>t.available)}catch{this.labelCarriers=[]}this.labelCarriers.some(t=>t.code===this.carrierKey)||(this.carrierKey=((e=this.labelCarriers[0])==null?void 0:e.code)??null)}},setCarrier(e){var t;this.carrierKey=e,(t=window.localStorage)==null||t.setItem(y,e)},onTool(e){e==="labels"?this.labelBulk():e==="bulk"?this.askBulk():e==="select"?this.toggleAll():e==="reload"&&this.reload()},cardActions(e){if(!this.canShip)return[];if(e.shippable.length===0)return this.partialAvailable?[{key:"partial",label:this.$tc("ld-vectura.dispatch.outbox.partialButton"),icon:"regular-layer-group",main:!0}]:[];if(this.activeArea==="pickup")return this.pickupAllReady(e)?[{key:"pickedUp",label:this.$tc("ld-vectura.dispatch.outbox.pickedUpButton"),icon:"regular-checkmark",main:!0}]:[{key:"pickupReady",label:this.$tc("ld-vectura.dispatch.outbox.pickupReadyButton"),icon:"regular-warehouse",main:!0}];const t=[{key:"ship",label:e.complete?this.$tc("ld-vectura.dispatch.shipButton"):this.$tc("ld-vectura.dispatch.outbox.shipPartialButton"),icon:"regular-truck",main:!0}];return this.canLabel&&t.push({key:"label",label:this.$tc("ld-vectura.dispatch.labelButton"),icon:"regular-file-text",tooltip:this.$tc("ld-vectura.dispatch.labelHelp",0,{carrier:this.carrierName})}),t},isMovedAway(e){const t=e.moveIn;return!t||t.returnOfMoveId?!1:"toStationId"in t?!0:!!e.holdReason},isMovable(e){return!!e.ordoPositionId&&e.canMove!==!1&&!this.isMovedAway(e)&&(e.status==="ready"||e.status==="missing")},positionMove(e){return this.isMovable(e)?{positionIds:[e.ordoPositionId],labels:{[e.ordoPositionId]:e.positionNumber||e.label}}:null},moveOf(e){const t=e.positions.filter(a=>this.isMovable(a));return!this.canShip||t.length===0?null:{positionIds:t.map(a=>a.ordoPositionId),labels:Object.fromEntries(t.map(a=>[a.ordoPositionId,a.positionNumber||a.label]))}},onCardAction(e,{key:t}){const a={ship:()=>this.shipOne(e),label:()=>this.labelOne(e),partial:()=>this.openPartial(e),pickupReady:()=>this.pickupReady(e),pickedUp:()=>this.pickedUp(e)}[t];return a==null?void 0:a()},orderSummary(e){var a;const t=((a=e.positions)==null?void 0:a.length)??0;return[e.shippingMethod,this.$tc("ld-vectura.dispatch.positionsCount",t,{count:t})].filter(Boolean).join(" · ")},partlyShipped(e){return(e.positions??[]).some(t=>t.status!=="shipped"&&t.open>0&&t.open<t.quantity)},urgencyState(e){return R[e]??"off"},placeLabel(e){return[[e.zipcode,e.city].filter(Boolean).join(" "),e.country].filter(Boolean).join(", ")},query(){var e;return(e=window.localStorage)==null||e.setItem(g,JSON.stringify({until:this.untilTomorrow,all:this.showAll,complete:this.onlyComplete})),{...this.term?{term:this.term}:{},...this.untilTomorrow?{until:"1"}:{},...this.showAll?{all:"1"}:{},...this.onlyComplete?{complete:"1"}:{}}},async load(){if(this.activeArea==="returns"){++this.requestId,this.loading=!1;return}const e=++this.requestId;this.loading=!0,this.loadError=null;try{if(this.activeArea==="done")this.done=await S(),this.data||(this.data=await f({area:"ship",term:"",untilTomorrow:!1}));else{const t=await f({area:this.activeArea,term:this.term,untilTomorrow:this.untilTomorrow&&this.activeArea==="ship"});if(e!==this.requestId)return;this.data=t,this.pruneChecked()}}catch(t){e===this.requestId&&(this.loadError=this.$tc("ld-vectura.dispatch.loadError",0,{detail:c(t,this.$tc)}))}finally{e===this.requestId&&(this.loading=!1)}},reload(){this.results=[],this.load()},onTerm(e){this.term=e??"",window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>{this.$router.replace({name:n,params:{area:this.activeArea},query:this.query()}),this.load()},300)},onShowAll(e){this.showAll=!!e,this.$router.replace({name:n,params:{area:this.activeArea},query:this.query()})},onOnlyComplete(e){this.onlyComplete=!!e,this.$router.replace({name:n,params:{area:this.activeArea},query:this.query()})},onEmptyButton(){if(this.onlyDateFilter){this.onShowAll(!0);return}this.resetFilter()},setDue(e){const t=this.untilTomorrow!==(e==="tomorrow");this.showAll=e==="all",this.untilTomorrow=e==="tomorrow",this.$router.replace({name:n,params:{area:this.activeArea},query:this.query()}),t&&this.load()},resetFilters(){const e=this.untilTomorrow;this.showAll=!0,this.untilTomorrow=!1,this.onlyComplete=!1,this.$router.replace({name:n,params:{area:this.activeArea},query:this.query()}),e&&this.load()},resetFilter(){this.term="",this.untilTomorrow=!1,this.showAll=!1,this.onlyComplete=!1,this.$router.replace({name:n,params:{area:this.activeArea},query:{}}),this.load()},pruneChecked(){const e=new Set(this.orders.flatMap(t=>this.shippableOf(t).map(a=>a.orderLineItemId)));Object.keys(this.checked).forEach(t=>{e.has(t)||delete this.checked[t]})},entry(e){return this.entries[e.orderId]||(this.entries[e.orderId]={tracking:"",notify:null}),this.entries[e.orderId]},notifyOf(e){const t=this.entry(e);return t.notify??(this.canLabel||(t.tracking??"").trim()!=="")},toggle(e,t){this.checked[e]=!!t},shippableOf(e){const t=b(e);return e.positions.filter(a=>t.has(String(a.orderLineItemId).toLowerCase()))},isShippable(e,t){return b(e).has(String(t.orderLineItemId).toLowerCase())},positionIcon(e){return N[e.status]??"regular-circle"},stageLabel(e){if(!e)return"";const t=`ld-vectura.dispatch.stageName.${String(e).toLowerCase().replace(/[^a-z0-9]+/g,"_").replace(/^_|_$/g,"")}`,a=this.$tc(t);return a===t?e:a},stateLabel(e){const t=`ld-vectura.dispatch.outbox.state.${e}`,a=this.$tc(t);return a===t?e:a},releaseTitle(e){const t=e.release;return t?this.$tc("ld-vectura.dispatch.outbox.releaseTitle",0,{reason:t.reason,user:t.userName||"–",date:m(t.at,{short:!0})}):null},orderChecked(e){const t=this.shippableOf(e);return t.length>0&&t.every(a=>this.checked[a.orderLineItemId])},orderIndeterminate(e){return!this.orderChecked(e)&&this.shippableOf(e).some(t=>this.checked[t.orderLineItemId])},toggleOrder(e,t){this.shippableOf(e).forEach(a=>{this.checked[a.orderLineItemId]=!!t})},toggleAll(){const e=!this.allChecked;this.shippableOrders.forEach(t=>this.toggleOrder(t,e))},linesOf(e,t=!1){const a=this.shippableOf(e),r=a.filter(l=>this.checked[l.orderLineItemId]);return(r.length>0||t?r:a).map(l=>l.orderLineItemId)},toEntry(e,t){const a=this.entry(e);return{orderId:e.orderId,lineItemIds:this.linesOf(e,t),trackingText:a.tracking??"",notifyCustomer:this.notifyOf(e),externalId:p()}},shipOne(e){return this.send([this.toEntry(e,!1)],[e])},askBulk(){this.bulkOpen=!0},shipBulk(){return this.bulkOpen=!1,this.send(this.checkedOrders.map(e=>this.toEntry(e,!0)),this.checkedOrders)},async send(e,t,a="shipped"){var r,s;if(!(this.busy||e.length===0)){this.busy=!0,this.loadError=null;try{const l=await T(e),d=Object.fromEntries(t.map(i=>[i.orderId,i.orderNumber]));this.results=((l==null?void 0:l.results)??[]).map(i=>({orderId:i.orderId,ok:i.ok,text:i.ok?this.$tc(`ld-vectura.dispatch.${a}`,0,{number:d[i.orderId]??i.orderId}):this.$tc("ld-vectura.dispatch.shipFailed",0,{number:d[i.orderId]??i.orderId,detail:i.error})})),((l==null?void 0:l.results)??[]).filter(i=>i.ok).forEach(i=>{delete this.entries[i.orderId]}),await this.load(),(s=(r=window.ldAdminWorkspaces)==null?void 0:r.refresh)==null||s.call(r)}catch(l){this.loadError=c(l,this.$tc)}finally{this.busy=!1}}},pickupAllReady(e){const t=this.shippableOf(e);return t.length>0&&t.every(a=>a.pickupReady)},async pickupReady(e){var t,a;if(!this.busy){this.busy=!0,this.loadError=null;try{await O(e.orderId,this.linesOf(e),this.entry(e).notify??!0),this.results=[{orderId:e.orderId,ok:!0,text:this.$tc("ld-vectura.dispatch.outbox.pickupReadyDone",0,{number:e.orderNumber})}],await this.load(),(a=(t=window.ldAdminWorkspaces)==null?void 0:t.refresh)==null||a.call(t)}catch(r){this.results=[{orderId:e.orderId,ok:!1,text:this.$tc("ld-vectura.dispatch.shipFailed",0,{number:e.orderNumber,detail:c(r,this.$tc)})}]}finally{this.busy=!1}}},pickedUp(e){return this.send([{orderId:e.orderId,lineItemIds:this.linesOf(e),trackingText:"",notifyCustomer:!1,externalId:p(),carrierName:this.$tc("ld-vectura.dispatch.outbox.pickupCarrier")}],[e],"pickedUpDone")},openPartial(e){const t={};e.positions.filter(a=>a.status==="ready").forEach(a=>{t[a.orderLineItemId]=!0}),this.partial={order:e,selected:t,reason:"",error:null}},async onOrdoPartial(e){var a;const t=(a=this.partial)==null?void 0:a.order;this.partial=null,t&&(this.results=[{orderId:t.orderId,ok:!0,text:this.$tc(`ld-vectura.dispatch.outbox.${e}`,0,{number:t.orderNumber})}]),await this.load()},async confirmPartial(){if(!this.partialValid||this.busy)return;const{order:e}=this.partial,t=this.partialCandidates.filter(a=>this.partial.selected[a.orderLineItemId]);this.busy=!0,this.partial.error=null;try{const a=await L(e,t,this.partial.reason.trim());this.partial=null;const r=a==="requested"?"partialRequested":"partialDone";this.results=[{orderId:e.orderId,ok:!0,text:this.$tc(`ld-vectura.dispatch.outbox.${r}`,0,{number:e.orderNumber})}],await this.load()}catch(a){this.partial&&(this.partial.error=c(a,this.$tc))}finally{this.busy=!1}},carrierLabelOf(e){var t;return((t=this.labelCarriers.find(a=>a.code===e))==null?void 0:t.name)??e},labelOne(e,t=!1){if(!this.carrierKey)return;const a=new Set(this.linesOf(e,t));this.labelDialog={order:e,reference:h(),carrierKey:this.carrierKey,notify:this.notifyOf(e),error:null,lines:this.shippableOf(e).map(r=>{const s=Math.max(1,Number(r.open??r.quantity??1));return{id:r.orderLineItemId,title:(r.positionNumber||"–")+" · "+r.label,selected:a.has(r.orderLineItemId),open:s,quantity:s}})}},async openDeliveryNote(e){const t=window.open("","_blank");try{const a=await x(e.orderId);t?t.location.href=a:window.open(a,"_blank")}catch{t==null||t.close(),v(this.$tc("ld-vectura.dispatch.neutral.openError"))}},openReplacement(e){const t=this.labelCarriers.length>0&&!!this.carrierKey;this.replacementDialog={item:e,tracking:"",notify:!0,externalId:p(),error:null,createLabel:t,carrierKey:this.carrierKey,reference:h()}},async sendReplacement(){var a,r;const e=this.replacementDialog;if(!e||this.busy)return;const t=e.item;this.busy=!0,e.error=null;try{await A({...t,trackingText:e.tracking,notifyCustomer:e.notify,externalId:e.externalId,createLabel:e.createLabel,carrierKey:e.carrierKey,reference:e.reference}),this.replacementDialog=null,this.results=[{orderId:t.orderId,ok:!0,text:this.$tc("ld-vectura.dispatch.replacement.done",0,{number:t.orderNumber,complaint:t.complaintNumber||"–"})}],await this.load(),(r=(a=window.ldAdminWorkspaces)==null?void 0:a.refresh)==null||r.call(a)}catch(s){e.error=c(s,this.$tc)}finally{this.busy=!1}},async confirmCancelLabel(){var t,a,r,s;const e=this.cancelDialog;if(!(!e||this.busy)){this.busy=!0,this.cancelError=null;try{const l=await C(e.labelReference);if(l&&l.success===!1){this.cancelError=((a=(t=l.errors)==null?void 0:t[0])==null?void 0:a.detail)??this.$tc("ld-vectura.dispatch.cancelLabel.failed");return}this.cancelDialog=null,this.results=[{orderId:e.orderId,ok:!0,text:this.$tc("ld-vectura.dispatch.cancelLabel.done",0,{number:e.orderNumber})}],await this.load(),(s=(r=window.ldAdminWorkspaces)==null?void 0:r.refresh)==null||s.call(r)}catch(l){this.cancelError=c(l,this.$tc)}finally{this.busy=!1}}},async confirmLabel(){const e=this.labelDialog;!e||!this.labelDialogValid||this.busy||(this.labelDialog=null,await this.labels([e.order],!1,{reference:e.reference,carrierKey:e.carrierKey,notify:e.notify,lineItems:e.lines.filter(t=>t.selected).map(t=>({orderLineItemId:t.id,quantity:Number(t.quantity)}))}))},labelBulk(){return this.checkedOrders.length===1?this.labelOne(this.checkedOrders[0],!0):(this.bulkDialog={orders:[...this.checkedOrders]},null)},confirmBulk(){var t;const e=((t=this.bulkDialog)==null?void 0:t.orders)??[];return this.bulkDialog=null,this.labels(e,!0)},async labels(e,t,a=null){var l,d;if(this.busy||e.length===0||!this.carrierKey)return;this.busy=!0,this.loadError=null;const r=[];for(const i of e){const k=this.linesOf(i,t);try{const o=await D(i.orderId,{reference:(a==null?void 0:a.reference)??this.labelReference(i),carrierKey:(a==null?void 0:a.carrierKey)??this.carrierKey,notifyCustomer:a?a.notify:this.notifyOf(i),lineItems:(a==null?void 0:a.lineItems)??k.map($=>({orderLineItemId:$,quantity:null}))});delete this.entries[i.orderId],r.push({orderId:i.orderId,ok:!0,labelMediaId:(o==null?void 0:o.labelMediaId)??null,text:this.$tc("ld-vectura.dispatch.labelDone",0,{number:i.orderNumber,code:((o==null?void 0:o.trackingCodes)??[]).join(", ")||"–",carrier:this.carrierLabelOf((o==null?void 0:o.carrierKey)??this.carrierKey)})})}catch(o){r.push({orderId:i.orderId,ok:!1,text:this.$tc("ld-vectura.dispatch.labelFailed",0,{number:i.orderNumber,detail:c(o,this.$tc)})})}}this.results=r,this.busy=!1,await this.load(),(d=(l=window.ldAdminWorkspaces)==null?void 0:l.refresh)==null||d.call(l);const s=r.filter(i=>i.labelMediaId);s.length===1&&this.openLabel(s[0].labelMediaId)},labelReference(e){const t=this.entry(e);return t.labelReference||(t.labelReference=h()),t.labelReference},async openLabel(e){const t=window.open("","_blank");try{const a=await w(e);t?t.location.href=a:window.open(a,"_blank")}catch{t==null||t.close(),v(this.$tc("ld-vectura.shipments.label.errorPdf"))}},dismissResult(e){this.results=this.results.filter(t=>t.orderId!==e)}}};export{K as default};
