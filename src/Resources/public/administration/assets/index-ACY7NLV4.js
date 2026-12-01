const{Criteria:n}=Shopware.Data,o={template:`
<div class="lv-empty-steps lv-setup-steps" role="list" :aria-label="$tc('ld-vectura.setup.title')">
    <component
        :is="step.route ? 'router-link' : 'span'"
        v-for="(step, index) in steps"
        :key="step.name"
        role="listitem"
        class="lv-empty-step lv-setup-steps__step"
        :class="{ 'is--done': step.done, 'is--next': step.name === nextStep, 'is--current': step.name === current }"
        :to="step.route ? { name: step.route } : undefined"
    >
        <mt-icon v-if="step.done" name="regular-checkmark-s" size="12px" />
        <b v-else>{{ index + 1 }}</b>
        {{ step.label }}
        <small v-if="step.hint">{{ step.hint }}</small>
    </component>
</div>`,inject:["repositoryFactory"],props:{current:{type:String,required:!1,default:null}},data(){return{counts:{zone:null,source:null}}},computed:{steps(){return[{name:"zone",route:"ld.vectura.zone",label:this.$tc("ld-vectura.setup.zone"),done:this.counts.zone>0},{name:"source",route:"ld.vectura.source",label:this.$tc("ld-vectura.setup.source"),done:this.counts.source>0},{name:"tariff",route:null,label:this.$tc("ld-vectura.setup.tariff"),done:!1,hint:this.$tc("ld-vectura.setup.soon")}]},nextStep(){var e;return((e=this.steps.find(t=>!t.done))==null?void 0:e.name)??null}},created(){this.load()},methods:{async load(){const e=async a=>{const s=new n(1,1);s.setTotalCountMode(1),s.addFilter(n.equals("active",!0));try{return(await this.repositoryFactory.create(a).searchIds(s)).total}catch{return null}},[t,r]=await Promise.all([e("ld_vectura_zone"),e("ld_vectura_source")]);this.counts={zone:t,source:r}}}};export{o as default};
