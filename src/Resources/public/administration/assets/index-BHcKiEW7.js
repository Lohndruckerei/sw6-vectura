const{Criteria:r}=Shopware.Data,l={template:`
<div class="ldd-empty-steps lv-setup-steps" role="list" :aria-label="$tc('ld-vectura.setup.title')">
    <component
        :is="step.route ? 'router-link' : 'span'"
        v-for="(step, index) in steps"
        :key="step.name"
        role="listitem"
        class="ldd-empty-step lv-setup-steps__step"
        :class="{ 'is--done': step.done, 'is--next': step.name === nextStep, 'is--current': step.name === current }"
        :to="step.route ? { name: step.route } : undefined"
    >
        <mt-icon v-if="step.done" name="regular-checkmark-s" size="12px" />
        <b v-else>{{ index + 1 }}</b>
        {{ step.label }}
        <small v-if="step.hint">{{ step.hint }}</small>
    </component>
</div>`,inject:["repositoryFactory"],props:{current:{type:String,required:!1,default:null}},data(){return{counts:{zone:null,source:null,tariff:null}}},computed:{steps(){return[{name:"zone",route:"ld.vectura.zone",label:this.$tc("ld-vectura.setup.zone"),done:this.counts.zone>0},{name:"source",route:"ld.vectura.source",label:this.$tc("ld-vectura.setup.source"),done:this.counts.source>0},{name:"tariff",route:"ld.vectura.tariff",label:this.$tc("ld-vectura.setup.tariff"),done:this.counts.tariff>0}]},nextStep(){var e;return((e=this.steps.find(t=>!t.done))==null?void 0:e.name)??null}},created(){this.load()},methods:{async load(){const e=async o=>{const s=new r(1,1);s.setTotalCountMode(1),s.addFilter(r.equals("active",!0));try{return(await this.repositoryFactory.create(o).searchIds(s)).total}catch{return null}},[t,a,n]=await Promise.all([e("ld_vectura_zone"),e("ld_vectura_source"),e("ld_vectura_tariff")]);this.counts={zone:t,source:a,tariff:n}}}};export{l as default};
