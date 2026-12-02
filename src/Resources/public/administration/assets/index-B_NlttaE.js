import{N as c}from"./ld-vectura-BOU8ZjOt.js";const{Criteria:e}=Shopware.Data,n={tariff:"ld_vectura_tariff",zone:"ld_vectura_zone",source:"ld_vectura_source",carrier:"ld_vectura_carrier"},v={template:`
<lv-page :title="$tc('ld-vectura.areas.overview.title')" active="overview">
    <div class="lv-overview lv-content">
        <lv-info-card name="overview" :title="$tc('ld-vectura.overview.info.title')">
            {{ $tc('ld-vectura.overview.info.text') }}
        </lv-info-card>

        <mt-card position-identifier="lv-overview-setup" :title="$tc('ld-vectura.setup.title')">
            <p class="lv-overview__lead">{{ $tc('ld-vectura.setup.text') }}</p>
            <lv-setup-steps />
        </mt-card>

        <div class="lv-tiles lv-overview__tiles">
            <router-link
                v-for="area in areas"
                :key="area.name"
                class="lv-tile"
                :to="{ name: area.route }"
            >
                <div class="lv-tile__top">
                    <span class="lv-sicon"><mt-icon :name="area.icon" size="18px" /></span>
                    <span>
                        <b>{{ $tc('ld-vectura.areas.' + area.name + '.title') }}</b>
                        <small>{{ $tc('ld-vectura.areas.' + area.name + '.description') }}</small>
                    </span>
                </div>
                <div class="lv-tile__meta">
                    <span>{{ $tc('ld-vectura.overview.entries', { count: counts[area.name] ?? '–' }, counts[area.name] ?? 0) }}</span>
                    <span v-if="warnings[area.name]" class="lv-overview__warn">
                        <mt-icon name="regular-exclamation-triangle" size="12px" />
                        {{ $tc('ld-vectura.overview.attention', { count: warnings[area.name] }, warnings[area.name]) }}
                    </span>
                </div>
            </router-link>
        </div>

        <mt-card position-identifier="lv-overview-next" :title="$tc('ld-vectura.overview.nextTitle')">
            <ul class="lv-overview__next">
                <li v-for="key in nextSteps" :key="key">{{ $tc('ld-vectura.overview.next.' + key) }}</li>
            </ul>
        </mt-card>
    </div>
</lv-page>`,inject:["repositoryFactory"],data(){return{counts:{},warnings:{}}},metaInfo(){return{title:this.$createTitle()}},computed:{areas(){return c.filter(r=>r.name!=="overview")},nextSteps(){return["grouping","cost","neutral","shipments","mailbox","logistics"]}},created(){this.load()},methods:{async total(r,a=[]){const i=new e(1,1);i.setTotalCountMode(1),a.forEach(l=>i.addFilter(l));try{return(await this.repositoryFactory.create(r).searchIds(i)).total}catch{return null}},async load(){const r={tariff:[e.equals("active",!0),e.equals("formatTiers.id",null)],zone:[e.equals("active",!0),e.equals("countries.id",null)],source:[e.equals("active",!0),e.equals("carriers.id",null)],carrier:[e.equals("active",!0),e.equals("trackingUrl",null)]},a=Object.keys(n),[i,l]=await Promise.all([Promise.all(a.map(t=>this.total(n[t]))),Promise.all(a.map(t=>this.total(n[t],r[t])))]);this.counts=Object.fromEntries(a.map((t,s)=>[t,i[s]])),this.warnings=Object.fromEntries(a.map((t,s)=>[t,l[s]||0]))}}};export{v as default};
