const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm'),path=require('node:path');
const script=fs.readFileSync(path.join(__dirname,'../assets/venue-availability.js'),'utf8');
for(const required of ['Reason is required.','Cancellation reason is required.']){
 const handlers={},formHandlers={},inline={hidden:true,textContent:''};
 const reason={value:'',dataset:{requiredMessage:required},validationMessage:'Required',setAttribute(k,v){this[k]=v;},setCustomValidity(v){this.custom=v;},addEventListener(k,fn){handlers[k]=fn;}};
 const form={elements:{namedItem:k=>k==='reason'?reason:null},dataset:{},addEventListener(k,fn){formHandlers[k]=fn;}};
 const document={getElementById:k=>k==='va-reason-error'?inline:k==='va-reason-help'?{textContent:'Invalid reason'}:null,querySelectorAll:s=>s==='[data-period-form],[data-availability-filter]'?[form]:[]};
 vm.runInNewContext(script,{document,window:{addEventListener(){}},TextEncoder});
 handlers.invalid();assert.equal(inline.textContent,required);assert.equal(inline.hidden,false);assert.equal(reason['aria-invalid'],'true');
 reason.value='  ';handlers.input();formHandlers.input();assert.equal(reason.custom,required);assert.equal(inline.hidden,false);
 reason.value='Maintenance rescheduled';handlers.input();formHandlers.input();assert.equal(reason.custom,'');assert.equal(inline.hidden,true);assert.equal(reason['aria-invalid'],'false');console.log('PASS '+required+' visible for blank/whitespace and clears on correction');
}
