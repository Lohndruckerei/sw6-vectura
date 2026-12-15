import{N as u}from"./ld-vectura-C8LWBrF_.js";const{Criteria:t}=Shopware.Data,l={tariff:"ld_vectura_tariff",zone:"ld_vectura_zone",source:"ld_vectura_source",carrier:"ld_vectura_carrier",calendar:"ld_vectura_calendar"},n="ld_vectura_pickup",d=["open","in_progress"],p={done:["tariffs","shipments","shippingMail","pickup","pickupReady","logistics"],planned:["schedule","cost","neutral","labels","mailbox"]},m={template:`
<lv-page :title="$tc('ld-vectura.areas.overview.title')" active="overview">
    <div class="lv-overview ldd-content">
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
    </div>
</lv-page>`,inject:["repositoryFactory","acl"],data(){return{counts:{},warnings:{},active:{},shipments:null,openDeliveries:null,openPickups:null,coverage:null,isLoading:!0}},metaInfo(){return{title:this.$createTitle()}},computed:{areas(){return u.filter(e=>e.name!=="overview")},roadmap(){return p},entityAreas(){return Object.keys(l)},canSeeOrders(){return this.acl.can("order.viewer")},canSeeCost(){return this.acl.can("ld_vectura.cost")},incomplete(){return Object.values(this.warnings).reduce((e,a)=>e+(a||0),0)},headerStatus(){return this.isLoading?null:this.incomplete>0?{state:"warn",label:this.$tc("ld-vectura.overview.header.incomplete",{count:this.incomplete},this.incomplete)}:{state:"ok",label:this.$tc("ld-vectura.overview.header.complete")}},stats(){const e=[{key:"tariffs",value:this.active.tariff,params:{total:this.counts.tariff??"–"},route:"ld.vectura.tariff",warn:this.active.tariff===0},{key:"sources",value:this.active.source,params:{total:this.counts.source??"–"},route:"ld.vectura.source",warn:this.active.source===0},{key:"shipments",value:this.shipments}];return this.canSeeOrders&&e.push({key:"openDeliveries",value:this.openDeliveries,route:"sw.order.index"},{key:"openPickups",value:this.openPickups,route:"sw.order.index"}),this.canSeeCost&&e.push({key:"coverage",value:this.coverage?this.percent(this.coverage.value):null,warn:!!this.coverage&&this.coverage.value<this.coverage.min}),e}},created(){this.load()},methods:{async total(e,a=[]){const r=new t(1,1);r.setTotalCountMode(1),a.forEach(s=>r.addFilter(s));try{return(await this.repositoryFactory.create(e).searchIds(r)).total}catch{return null}},async load(){this.isLoading=!0;const e={tariff:[t.equals("active",!0),t.equals("formatTiers.id",null)],zone:[t.equals("active",!0),t.equals("countries.id",null)],source:[t.equals("active",!0),t.equals("carriers.id",null)],carrier:[t.equals("active",!0),t.equals("trackingUrl",null)]},a=Object.keys(l),[r,s,c,v]=await Promise.all([Promise.all(a.map(i=>this.total(l[i]))),Promise.all(a.map(i=>e[i]?this.total(l[i],e[i]):0)),this.total(l.tariff,[t.equals("active",!0)]),this.total(l.source,[t.equals("active",!0)]),this.loadShipments(),this.canSeeOrders?this.loadDeliveries():null,this.canSeeCost?this.loadCoverage():null]);this.counts=Object.fromEntries(a.map((i,o)=>[i,r[o]])),this.warnings=Object.fromEntries(a.map((i,o)=>[i,s[o]||0])),this.active={tariff:c,source:v},this.isLoading=!1},async loadShipments(){const e=new Date(Date.now()-6048e5).toISOString();this.shipments=await this.total("ld_vectura_shipment",[t.equals("status","shipped"),t.range("shippedAt",{gte:e})])},async loadDeliveries(){const e=()=>[t.equals("stateMachineState.technicalName","open"),t.equalsAny("order.stateMachineState.technicalName",d)],[a,r]=await Promise.all([this.total("order_delivery",[...e(),t.not("AND",[t.equals("shippingMethod.technicalName",n)])]),this.total("order_delivery",[...e(),t.equals("shippingMethod.technicalName",n)])]);this.openDeliveries=a,this.openPickups=r},async loadCoverage(){var e;try{const{httpClient:a}=Shopware.Application.getContainer("init"),{data:r}=await a.get("/_action/ld-vectura/logistics/suggestions",{headers:{Accept:"application/json",Authorization:`Bearer ${Shopware.Service("loginService").getToken()}`}}),s=r==null?void 0:r.summary;this.coverage=s&&s.costs>0?{value:Number(s.coverage),min:Number(((e=r.corridor)==null?void 0:e.min)??1)}:null}catch{this.coverage=null}},percent(e){var a;return new Intl.NumberFormat(((a=this.$i18n)==null?void 0:a.locale)??"de-DE",{style:"percent",maximumFractionDigits:0}).format(e)}}};export{m as default};
