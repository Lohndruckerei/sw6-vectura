import{m as n,l as u,_ as m,$ as o,a0 as v,g as d,a1 as c,a2 as b,a3 as f,a4 as y,a5 as p,a6 as k,a7 as h,a8 as g,a9 as $,aa as _}from"./ld-vectura-B1xZE9-l.js";const w={template:`
<ldd-workspace-frame
    class="lv-dispatch"
    route="${o}"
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
</ldd-workspace-frame>`,inject:{lddWorkspace:{default:null}},props:{area:{type:String,default:null}},data(){return{data:null,done:null,loading:!1,busy:!1,loadError:null,checked:{},entries:{},results:[],bulkOpen:!1,term:this.$route.query.term??"",untilTomorrow:this.$route.query.until==="1",showAll:this.$route.query.all==="1",onlyComplete:this.$route.query.complete==="1",partial:null,panelOpen:{},termTimer:null,requestId:0}},computed:{activeArea(){return _.includes(this.area)?this.area:$},canShip(){var t;const e=Shopware.Service("acl");return(((t=this.lddWorkspace)==null?void 0:t.canEdit)??!0)&&e.can("ld_vectura.ship")},canReceiveReturns(){var e;return(((e=this.lddWorkspace)==null?void 0:e.canEdit)??!0)&&Shopware.Service("acl").can("ld_vectura.ship")},allOrders(){var e;return((e=this.data)==null?void 0:e.orders)??[]},orders(){const e=this.onlyComplete?this.allOrders.filter(r=>r.shippable.length>0):this.allOrders;if(this.showAll||this.activeArea==="done")return e;const t=this.untilTomorrow?["overdue","today","tomorrow","none"]:["overdue","today","none"];return e.filter(r=>t.includes(r.urgency))},hiddenLater(){return(this.onlyComplete?this.allOrders.filter(t=>t.shippable.length>0):this.allOrders).length-this.orders.length},ordoPartialModal(){return Shopware.Component.getComponentRegistry().has("lo-partial-delivery-modal")?"lo-partial-delivery-modal":null},partialAvailable(){var e;return!!((e=this.data)!=null&&e.outbox)},partialCandidates(){var e;return(((e=this.partial)==null?void 0:e.order.positions)??[]).filter(t=>t.status==="ready")},partialValid(){return!!this.partial&&(this.partial.reason??"").trim()!==""&&this.partialCandidates.some(e=>this.partial.selected[e.orderLineItemId])},ordoPanel(){return Shopware.Component.getComponentRegistry().has("lo-order-panel")?"lo-order-panel":null},activeFilters(){const e=[];return!this.showAll&&this.activeArea!=="done"&&e.push(this.$tc(this.untilTomorrow?"ld-vectura.dispatch.filterUntilTomorrow":"ld-vectura.dispatch.filterToday")),this.onlyComplete&&e.push(this.$tc("ld-vectura.dispatch.filterComplete")),this.term!==""&&e.push(this.$tc("ld-vectura.dispatch.filterTerm",0,{term:this.term})),e},filtered(){return this.term!==""||this.untilTomorrow||this.onlyComplete||this.hiddenLater>0},emptyDescription(){return this.filtered?this.$tc("ld-vectura.dispatch.noMatchText")+" "+this.$tc("ld-vectura.dispatch.activeFilter",0,{filters:this.activeFilters.join(", ")}):this.$tc("ld-vectura.dispatch.areas."+this.activeArea+".emptyText")},emptyButton(){return this.filtered?this.$tc(this.onlyDateFilter?"ld-vectura.dispatch.showAllLink":"ld-vectura.dispatch.resetFilter"):null},onlyDateFilter(){return this.term===""&&!this.untilTomorrow&&!this.onlyComplete&&this.hiddenLater>0},checkedOrders(){return this.orders.filter(e=>this.shippableOf(e).some(t=>this.checked[t.orderLineItemId]))},checkedCount(){return this.checkedOrders.reduce((e,t)=>e+this.shippableOf(t).filter(r=>this.checked[r.orderLineItemId]).length,0)},shippableOrders(){return this.orders.filter(e=>e.shippable.length>0)},allChecked(){return this.shippableOrders.length>0&&this.shippableOrders.every(e=>this.orderChecked(e))},withoutTracking(){return this.checkedOrders.filter(e=>(this.entry(e).tracking??"").trim()==="").length},resultMessages(){return this.results}},watch:{area(){this.results=[],this.load()}},created(){this.load()},beforeUnmount(){window.clearTimeout(this.termTimer)},methods:{dateLabel:m,timeLabel:u,dateTimeLabel:n,urgencyState(e){return g[e]??"off"},placeLabel(e){return[[e.zipcode,e.city].filter(Boolean).join(" "),e.country].filter(Boolean).join(", ")},query(){return{...this.term?{term:this.term}:{},...this.untilTomorrow?{until:"1"}:{},...this.showAll?{all:"1"}:{},...this.onlyComplete?{complete:"1"}:{}}},async load(){if(this.activeArea==="returns"){++this.requestId,this.loading=!1;return}const e=++this.requestId;this.loading=!0,this.loadError=null;try{if(this.activeArea==="done")this.done=await k(),this.data||(this.data=await h({area:"ship",term:"",untilTomorrow:!1}));else{const t=await h({area:this.activeArea,term:this.term,untilTomorrow:this.untilTomorrow&&this.activeArea==="ship"});if(e!==this.requestId)return;this.data=t,this.pruneChecked()}}catch(t){e===this.requestId&&(this.loadError=this.$tc("ld-vectura.dispatch.loadError",0,{detail:d(t,this.$tc)}))}finally{e===this.requestId&&(this.loading=!1)}},reload(){this.results=[],this.load()},onTerm(e){this.term=e??"",window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>{this.$router.replace({name:o,params:{area:this.activeArea},query:this.query()}),this.load()},300)},onShowAll(e){this.showAll=!!e,this.$router.replace({name:o,params:{area:this.activeArea},query:this.query()})},onOnlyComplete(e){this.onlyComplete=!!e,this.$router.replace({name:o,params:{area:this.activeArea},query:this.query()})},onUntilTomorrow(e){this.untilTomorrow=!!e,this.$router.replace({name:o,params:{area:this.activeArea},query:this.query()}),this.load()},onEmptyButton(){if(this.onlyDateFilter){this.onShowAll(!0);return}this.resetFilter()},resetFilter(){this.term="",this.untilTomorrow=!1,this.showAll=!1,this.onlyComplete=!1,this.$router.replace({name:o,params:{area:this.activeArea},query:{}}),this.load()},pruneChecked(){const e=new Set(this.orders.flatMap(t=>this.shippableOf(t).map(r=>r.orderLineItemId)));Object.keys(this.checked).forEach(t=>{e.has(t)||delete this.checked[t]})},entry(e){return this.entries[e.orderId]||(this.entries[e.orderId]={tracking:"",notify:null}),this.entries[e.orderId]},notifyOf(e){const t=this.entry(e);return t.notify??(t.tracking??"").trim()!==""},toggle(e,t){this.checked[e]=!!t},shippableOf(e){const t=p(e);return e.positions.filter(r=>t.has(String(r.orderLineItemId).toLowerCase()))},isShippable(e,t){return p(e).has(String(t.orderLineItemId).toLowerCase())},positionIcon(e){return y[e.status]??"regular-circle"},stageLabel(e){if(!e)return"";const t=`ld-vectura.dispatch.stageName.${String(e).toLowerCase().replace(/[^a-z0-9]+/g,"_").replace(/^_|_$/g,"")}`,r=this.$tc(t);return r===t?e:r},stateLabel(e){const t=`ld-vectura.dispatch.outbox.state.${e}`,r=this.$tc(t);return r===t?e:r},releaseTitle(e){const t=e.release;return t?this.$tc("ld-vectura.dispatch.outbox.releaseTitle",0,{reason:t.reason,user:t.userName||"–",date:n(t.at)}):null},orderChecked(e){const t=this.shippableOf(e);return t.length>0&&t.every(r=>this.checked[r.orderLineItemId])},orderIndeterminate(e){return!this.orderChecked(e)&&this.shippableOf(e).some(t=>this.checked[t.orderLineItemId])},toggleOrder(e,t){this.shippableOf(e).forEach(r=>{this.checked[r.orderLineItemId]=!!t})},toggleAll(){const e=!this.allChecked;this.shippableOrders.forEach(t=>this.toggleOrder(t,e))},linesOf(e,t=!1){const r=this.shippableOf(e),i=r.filter(l=>this.checked[l.orderLineItemId]);return(i.length>0||t?i:r).map(l=>l.orderLineItemId)},toEntry(e,t){const r=this.entry(e);return{orderId:e.orderId,lineItemIds:this.linesOf(e,t),trackingText:r.tracking??"",notifyCustomer:this.notifyOf(e),externalId:c()}},shipOne(e){return this.send([this.toEntry(e,!1)],[e])},askBulk(){this.bulkOpen=!0},shipBulk(){return this.bulkOpen=!1,this.send(this.checkedOrders.map(e=>this.toEntry(e,!0)),this.checkedOrders)},async send(e,t){var r,i;if(!(this.busy||e.length===0)){this.busy=!0,this.loadError=null;try{const s=await f(e),l=Object.fromEntries(t.map(a=>[a.orderId,a.orderNumber]));this.results=((s==null?void 0:s.results)??[]).map(a=>({orderId:a.orderId,ok:a.ok,text:a.ok?this.$tc("ld-vectura.dispatch.shipped",0,{number:l[a.orderId]??a.orderId}):this.$tc("ld-vectura.dispatch.shipFailed",0,{number:l[a.orderId]??a.orderId,detail:a.error})})),((s==null?void 0:s.results)??[]).filter(a=>a.ok).forEach(a=>{delete this.entries[a.orderId]}),await this.load(),(i=(r=window.ldAdminWorkspaces)==null?void 0:r.refresh)==null||i.call(r)}catch(s){this.loadError=d(s,this.$tc)}finally{this.busy=!1}}},pickupAllReady(e){const t=this.shippableOf(e);return t.length>0&&t.every(r=>r.pickupReady)},async pickupReady(e){var t,r;if(!this.busy){this.busy=!0,this.loadError=null;try{await b(e.orderId,this.linesOf(e),this.entry(e).notify??!0),this.results=[{orderId:e.orderId,ok:!0,text:this.$tc("ld-vectura.dispatch.outbox.pickupReadyDone",0,{number:e.orderNumber})}],await this.load(),(r=(t=window.ldAdminWorkspaces)==null?void 0:t.refresh)==null||r.call(t)}catch(i){this.results=[{orderId:e.orderId,ok:!1,text:this.$tc("ld-vectura.dispatch.shipFailed",0,{number:e.orderNumber,detail:d(i,this.$tc)})}]}finally{this.busy=!1}}},pickedUp(e){return this.send([{orderId:e.orderId,lineItemIds:this.linesOf(e),trackingText:"",notifyCustomer:!1,externalId:c(),carrierName:this.$tc("ld-vectura.dispatch.outbox.pickupCarrier")}],[e])},openPartial(e){const t={};e.positions.filter(r=>r.status==="ready").forEach(r=>{t[r.orderLineItemId]=!0}),this.partial={order:e,selected:t,reason:"",error:null}},async onOrdoPartial(e){var r;const t=(r=this.partial)==null?void 0:r.order;this.partial=null,t&&(this.results=[{orderId:t.orderId,ok:!0,text:this.$tc(`ld-vectura.dispatch.outbox.${e}`,0,{number:t.orderNumber})}]),await this.load()},async confirmPartial(){if(!this.partialValid||this.busy)return;const{order:e}=this.partial,t=this.partialCandidates.filter(r=>this.partial.selected[r.orderLineItemId]);this.busy=!0,this.partial.error=null;try{const r=await v(e,t,this.partial.reason.trim());this.partial=null;const i=r==="requested"?"partialRequested":"partialDone";this.results=[{orderId:e.orderId,ok:!0,text:this.$tc(`ld-vectura.dispatch.outbox.${i}`,0,{number:e.orderNumber})}],await this.load()}catch(r){this.partial&&(this.partial.error=d(r,this.$tc))}finally{this.busy=!1}},dismissResult(e){this.results=this.results.filter(t=>t.orderId!==e)}}};export{w as default};
