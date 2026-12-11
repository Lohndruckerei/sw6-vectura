import{J as l,K as n,L as s,M as o,b as d,O as h,P as u,Q as c,U as p,R as m,V as v}from"./ld-vectura-C8LMq-D2.js";const f={template:`
<lv-workspace-frame
    class="lv-dispatch"
    route="${s}"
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
                        <lv-status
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
                v-if="activeArea === 'ship'"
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
                    <lv-status :state="urgencyState(order.urgency)" :label="$tc('ld-vectura.dispatch.urgency.' + order.urgency)" />
                </span>
                <lv-workplace-jump :order-id="order.orderId" :order-number="order.orderNumber" />
            </header>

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
        :class="['lv-dispatch__modal', lvDesignClass]"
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
</lv-workspace-frame>`,props:{area:{type:String,default:null}},data(){return{data:null,done:null,loading:!1,busy:!1,loadError:null,checked:{},entries:{},results:[],bulkOpen:!1,term:this.$route.query.term??"",untilTomorrow:this.$route.query.until==="1",termTimer:null,requestId:0}},computed:{activeArea(){return v.includes(this.area)?this.area:m},canShip(){const e=Shopware.Service("acl");return e.can("ld_vectura.ship")&&e.can("order:update")},orders(){var e;return((e=this.data)==null?void 0:e.orders)??[]},filtered(){return this.term!==""||this.untilTomorrow},areaItems(){var r,i;const e=((r=this.data)==null?void 0:r.counts)??{},t=this.activeArea==="ship"&&this.orders.some(a=>a.urgency==="overdue");return[{name:"ship",label:this.$tc("ld-vectura.dispatch.areas.ship.tab"),icon:"regular-truck",count:e.ship??void 0,warn:t,warnText:t?this.$tc("ld-vectura.dispatch.overdueWarn"):void 0},{name:"pickup",label:this.$tc("ld-vectura.dispatch.areas.pickup.tab"),icon:"regular-shopping-bag",count:e.pickup??void 0},{name:"done",label:this.$tc("ld-vectura.dispatch.areas.done.tab"),icon:"regular-checkmark",count:((i=this.data)==null?void 0:i.shippedToday)??void 0}]},checkedOrders(){return this.orders.filter(e=>e.positions.some(t=>this.checked[t.orderLineItemId]))},checkedCount(){return this.checkedOrders.reduce((e,t)=>e+t.positions.filter(r=>this.checked[r.orderLineItemId]).length,0)},allChecked(){return this.orders.length>0&&this.orders.every(e=>this.orderChecked(e))},withoutTracking(){return this.checkedOrders.filter(e=>(this.entry(e).tracking??"").trim()==="").length},resultMessages(){return this.results}},watch:{area(){this.load()}},created(){this.load()},beforeUnmount(){window.clearTimeout(this.termTimer)},methods:{dateLabel:n,timeLabel:l,urgencyState(e){return p[e]??"off"},placeLabel(e){return[[e.zipcode,e.city].filter(Boolean).join(" "),e.country].filter(Boolean).join(", ")},selectArea(e){this.$router.push({name:s,params:{area:e},query:this.query()})},query(){return{...this.term?{term:this.term}:{},...this.untilTomorrow?{until:"1"}:{}}},async load(){const e=++this.requestId;this.loading=!0,this.loadError=null;try{if(this.activeArea==="done")this.done=await u(),this.data||(this.data=await c({area:"ship",term:"",untilTomorrow:!1}));else{const t=await c({area:this.activeArea,term:this.term,untilTomorrow:this.untilTomorrow&&this.activeArea==="ship"});if(e!==this.requestId)return;this.data=t,this.pruneChecked()}}catch(t){e===this.requestId&&(this.loadError=this.$tc("ld-vectura.dispatch.loadError",0,{detail:d(t,this.$tc)}))}finally{e===this.requestId&&(this.loading=!1)}},reload(){this.results=[],this.load()},onTerm(e){this.term=e??"",window.clearTimeout(this.termTimer),this.termTimer=window.setTimeout(()=>{this.$router.replace({name:s,params:{area:this.activeArea},query:this.query()}),this.load()},300)},onUntilTomorrow(e){this.untilTomorrow=!!e,this.$router.replace({name:s,params:{area:this.activeArea},query:this.query()}),this.load()},resetFilter(){this.term="",this.untilTomorrow=!1,this.$router.replace({name:s,params:{area:this.activeArea},query:{}}),this.load()},pruneChecked(){const e=new Set(this.orders.flatMap(t=>t.positions.map(r=>r.orderLineItemId)));Object.keys(this.checked).forEach(t=>{e.has(t)||delete this.checked[t]})},entry(e){return this.entries[e.orderId]||(this.entries[e.orderId]={tracking:"",notify:null}),this.entries[e.orderId]},notifyOf(e){const t=this.entry(e);return t.notify??(t.tracking??"").trim()!==""},toggle(e,t){this.checked[e]=!!t},orderChecked(e){return e.positions.every(t=>this.checked[t.orderLineItemId])},orderIndeterminate(e){return!this.orderChecked(e)&&e.positions.some(t=>this.checked[t.orderLineItemId])},toggleOrder(e,t){e.positions.forEach(r=>{this.checked[r.orderLineItemId]=!!t})},toggleAll(){const e=!this.allChecked;this.orders.forEach(t=>this.toggleOrder(t,e))},linesOf(e,t=!1){const r=e.positions.filter(a=>this.checked[a.orderLineItemId]);return(r.length>0||t?r:e.positions).map(a=>a.orderLineItemId)},toEntry(e,t){const r=this.entry(e);return{orderId:e.orderId,lineItemIds:this.linesOf(e,t),trackingText:r.tracking??"",notifyCustomer:this.notifyOf(e),externalId:h()}},shipOne(e){return this.send([this.toEntry(e,!1)],[e])},askBulk(){this.bulkOpen=!0},shipBulk(){return this.bulkOpen=!1,this.send(this.checkedOrders.map(e=>this.toEntry(e,!0)),this.checkedOrders)},async send(e,t){if(!(this.busy||e.length===0)){this.busy=!0,this.loadError=null;try{const r=await o(e),i=Object.fromEntries(t.map(a=>[a.orderId,a.orderNumber]));this.results=((r==null?void 0:r.results)??[]).map(a=>({orderId:a.orderId,ok:a.ok,text:a.ok?this.$tc("ld-vectura.dispatch.shipped",0,{number:i[a.orderId]??a.orderId}):this.$tc("ld-vectura.dispatch.shipFailed",0,{number:i[a.orderId]??a.orderId,detail:a.error})})),((r==null?void 0:r.results)??[]).filter(a=>a.ok).forEach(a=>{delete this.entries[a.orderId]}),await this.load()}catch(r){this.loadError=d(r,this.$tc)}finally{this.busy=!1}}},dismissResult(e){this.results=this.results.filter(t=>t.orderId!==e)}}};export{f as default};
