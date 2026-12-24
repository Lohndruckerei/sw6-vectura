import{q as u,j as d}from"./ld-vectura-CSgXcZNo.js";import{n as p}from"./nav-tabs-DPoB15MG.js";import{N as h}from"./constants-CP1laP3m.js";const{Criteria:t}=Shopware.Data,s={tariff:"ld_vectura_tariff",zone:"ld_vectura_zone",source:"ld_vectura_source",carrier:"ld_vectura_carrier",calendar:"ld_vectura_calendar"},o="ld_vectura_pickup",m=["open","in_progress"],w={done:["tariffs","shipments","shippingMail","pickup","pickupReady","logistics"],planned:["schedule","cost","neutral","labels","mailbox"]},y={mixins:[p],template:`
<ldd-page :tabs="lvTabs" :tabs-label="$tc('ld-vectura.general.mainMenuItem')" :title="$tc('ld-vectura.areas.overview.title')" active="overview">
    <div class="lv-overview ldd-content">
        <ldd-view-note
            v-if="!canViewSetup"
            :action="$tc('ld-vectura.overview.noRightAction')"
            :who="$tc('ld-vectura.overview.noRightWho')"
        />
        <ldd-view-note
            v-else-if="!canEditSetup"
            :station="$tc('ld-vectura.overview.noRightStation')"
            :who="$tc('ld-vectura.overview.noRightWho')"
        />
        <template v-if="canViewSetup">
        <div class="ldd-header">
            <span class="ldd-header__icon"><mt-icon name="regular-truck" size="24px" /></span>
            <div class="ldd-header__main">
                <h3 class="ldd-header__title">
                    {{ $tc('ld-vectura.overview.header.title') }}
                    <ldd-status v-if="headerStatus" v-bind="headerStatus" />
                </h3>
                <div class="ldd-header__meta">{{ $tc('ld-vectura.overview.header.subline') }}</div>
            </div>
            <div class="ldd-header__stats">
                <component
                    :is="stat.route ? 'router-link' : 'span'"
                    v-for="stat in stats"
                    :key="stat.key"
                    v-tooltip="$tc('ld-vectura.overview.kpi.' + stat.key + 'Help')"
                    class="ldd-header__stat"
                    :class="{ 'is--warn': stat.warn }"
                    :to="stat.route ? { name: stat.route } : undefined"
                >
                    <b>{{ stat.value ?? '–' }}</b>
                    {{ $tc('ld-vectura.overview.kpi.' + stat.key, stat.params ?? {}, 0) }}
                </component>
            </div>
        </div>

        <p v-if="noData" class="lv-overview__lead">{{ $tc('ld-vectura.overview.noData') }}</p>

        <ldd-info-card name="overview" :title="$tc('ld-vectura.overview.info.title')">
            {{ $tc('ld-vectura.overview.info.text') }}
        </ldd-info-card>

        <mt-card position-identifier="lv-overview-setup" :title="$tc('ld-vectura.setup.title')">
            <p class="lv-overview__lead">{{ $tc('ld-vectura.setup.text') }}</p>
            <lv-setup-steps />
        </mt-card>

        <div class="lv-overview__tiles">
            <router-link
                v-for="area in areas"
                :key="area.name"
                class="lv-overview__tile"
                :to="{ name: area.route }"
            >
                <div class="lv-overview__tile-top">
                    <span class="ldd-sicon"><mt-icon :name="area.icon" size="18px" /></span>
                    <span>
                        <b>{{ $tc('ld-vectura.areas.' + area.name + '.title') }}</b>
                        <small>{{ $tc('ld-vectura.areas.' + area.name + '.description') }}</small>
                    </span>
                </div>
                <div class="lv-overview__tile-meta">
                    <span v-if="entityAreas.includes(area.name)">{{ $tc('ld-vectura.overview.entries', { count: counts[area.name] ?? '–' }, counts[area.name] ?? 0) }}</span>
                    <span v-else>{{ $tc('ld-vectura.overview.tool') }}</span>
                    <span v-if="warnings[area.name]" class="lv-overview__warn">
                        <mt-icon name="regular-exclamation-triangle" size="12px" />
                        {{ $tc('ld-vectura.overview.attention', { count: warnings[area.name] }, warnings[area.name]) }}
                    </span>
                </div>
            </router-link>
        </div>

        <mt-card position-identifier="lv-overview-roadmap" :title="$tc('ld-vectura.overview.roadmap.title')">
            <p class="lv-overview__lead">{{ $tc('ld-vectura.overview.roadmap.text') }}</p>
            <div class="lv-roadmap">
                <section v-for="(keys, group) in roadmap" :key="group" class="lv-roadmap__group">
                    <h4 class="lv-roadmap__heading">{{ $tc('ld-vectura.overview.roadmap.' + group + 'Title') }}</h4>
                    <ul class="lv-roadmap__list">
                        <li v-for="key in keys" :key="key" class="lv-roadmap__item">
                            <ldd-status
                                :state="group === 'done' ? 'ok' : 'off'"
                                :label="$tc('ld-vectura.overview.roadmap.' + group)"
                            />
                            <span>{{ $tc('ld-vectura.overview.roadmap.items.' + key) }}</span>
                        </li>
                    </ul>
                </section>
            </div>
        </mt-card>
        </template>
    </div>
</ldd-page>`,inject:["repositoryFactory","acl"],data(){return{counts:{},warnings:{},active:{},shipments:null,openDeliveries:null,openPickups:null,coverage:null,isLoading:!0}},metaInfo(){return{title:this.$createTitle()}},computed:{areas(){return h.filter(e=>e.name!=="overview")},roadmap(){return w},entityAreas(){return Object.keys(s)},noData(){return!this.isLoading&&Object.values(this.counts).length>0&&Object.values(this.counts).every(e=>e===null)},canViewSetup(){return this.acl.can("ld_vectura.setup_view")},canEditSetup(){return this.acl.can("ld_vectura.editor")},canSeeOrders(){return this.acl.can("order.viewer")},canSeeCost(){return this.acl.can("ld_vectura.cost")},incomplete(){return Object.values(this.warnings).reduce((e,a)=>e+(a||0),0)},headerStatus(){return this.isLoading?null:this.incomplete>0?{state:"warn",label:this.$tc("ld-vectura.overview.header.incomplete",{count:this.incomplete},this.incomplete)}:{state:"ok",label:this.$tc("ld-vectura.overview.header.complete")}},stats(){const e=[{key:"tariffs",value:this.active.tariff,params:{total:this.counts.tariff??"–"},route:"ld.vectura.tariff",warn:this.active.tariff===0},{key:"sources",value:this.active.source,params:{total:this.counts.source??"–"},route:"ld.vectura.source",warn:this.active.source===0},{key:"shipments",value:this.shipments}];return this.canSeeOrders&&e.push({key:"openDeliveries",value:this.openDeliveries,route:"sw.order.index"},{key:"openPickups",value:this.openPickups,route:"sw.order.index"}),this.canSeeCost&&e.push({key:"coverage",value:this.coverage?this.percent(this.coverage.value):null,warn:!!this.coverage&&this.coverage.value<this.coverage.min}),e}},created(){this.canViewSetup?this.load():this.isLoading=!1},methods:{async total(e,a=[]){const i=new t(1,1);i.setTotalCountMode(1),a.forEach(l=>i.addFilter(l));try{return(await this.repositoryFactory.create(e).searchIds(i)).total}catch{return null}},async load(){this.isLoading=!0;const e={tariff:[t.equals("active",!0),t.equals("formatTiers.id",null)],zone:[t.equals("active",!0),t.equals("countries.id",null)],source:[t.equals("active",!0),t.equals("carriers.id",null)],carrier:[t.equals("active",!0),t.equals("trackingUrl",null)]},a=Object.keys(s),[i,l,c,v]=await Promise.all([Promise.all(a.map(r=>this.total(s[r]))),Promise.all(a.map(r=>e[r]?this.total(s[r],e[r]):0)),this.total(s.tariff,[t.equals("active",!0)]),this.total(s.source,[t.equals("active",!0)]),this.loadShipments(),this.canSeeOrders?this.loadDeliveries():null,this.canSeeCost?this.loadCoverage():null]);this.counts=Object.fromEntries(a.map((r,n)=>[r,i[n]])),this.warnings=Object.fromEntries(a.map((r,n)=>[r,l[n]||0])),this.active={tariff:c,source:v},this.isLoading=!1},async loadShipments(){const e=new Date(Date.now()-6048e5).toISOString();this.shipments=await this.total("ld_vectura_shipment",[t.equals("status","shipped"),t.range("shippedAt",{gte:e})])},async loadDeliveries(){const e=()=>[t.equals("stateMachineState.technicalName","open"),t.equalsAny("order.stateMachineState.technicalName",m)],[a,i]=await Promise.all([this.total("order_delivery",[...e(),t.not("AND",[t.equals("shippingMethod.technicalName",o)])]),this.total("order_delivery",[...e(),t.equals("shippingMethod.technicalName",o)])]);this.openDeliveries=a,this.openPickups=i},async loadCoverage(){var e;try{const a=await d("/_action/ld-vectura").get("/logistics/suggestions"),i=a==null?void 0:a.summary;this.coverage=i&&i.costs>0?{value:Number(i.coverage),min:Number(((e=a.corridor)==null?void 0:e.min)??1)}:null}catch{this.coverage=null}},percent(e){return u(Number(e)*100,{digits:0})}}};export{y as default};
