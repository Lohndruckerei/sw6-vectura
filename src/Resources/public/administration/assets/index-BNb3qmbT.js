import{W as o}from"./ld-vectura-BSR4WWsa.js";const l={template:`
<nav v-if="targets.length" class="lv-workplace-jump" :aria-label="$tc('lv-design.workplaceJump.label')">
    <a
        v-for="target in targets"
        :key="target.key"
        class="lv-workplace-jump__link"
        :href="target.href"
    >
        <mt-icon :name="target.icon" size="14px" />
        <span>{{ $t('lv-design.workplaceJump.open', { name: target.name }) }}</span>
    </a>
</nav>`,props:{orderId:{type:String,default:null},lineItemId:{type:String,default:null},orderNumber:{type:String,default:null},positionNumber:{type:[String,Number],default:null}},computed:{targets(){const t=Shopware.Module.getModuleRegistry(),r={orderId:this.orderId,lineItemId:this.lineItemId,orderNumber:this.orderNumber,positionNumber:this.positionNumber};return o.filter(e=>e.prefix!=="lv"&&t.has(e.module)).map(e=>({place:e,location:e.target(r)})).filter(({location:e})=>e).map(({place:e,location:n})=>({key:e.key,icon:e.icon,name:this.$tc(`lv-design.workplaceJump.names.${e.key}`),href:this.$router.resolve(n).href}))}}};export{l as default};
