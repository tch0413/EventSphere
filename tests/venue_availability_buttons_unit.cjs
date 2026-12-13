const assert=require('node:assert/strict');
const fs=require('node:fs');const vm=require('node:vm');
const path=require('node:path');
class El {
 constructor(value=''){this.value=value;this.dataset={};this.attrs={};this.events={};this.children=[];this.disabled=false;this.className='';this.classList={add:(name)=>{this.className+=' '+name;},remove:(name)=>{this.className=this.className.replace(name,'');}};}
 addEventListener(name,fn){(this.events[name]??=[]).push(fn);}
 fire(name){for(const fn of this.events[name]??[])fn({target:this});}
 setAttribute(name,value){this.attrs[name]=value;}
 replaceChildren(){this.children=[];}
 append(el){this.children.push(el);}
 focus(){this.focused=true;}
}
const fields=Object.fromEntries(['start-date','start-time','end-date','end-time','days','month','live','feedback','periods','check','reset','same','block','records','start-target','end-target','duration','prev','next'].map(k=>[k,new El()]));
fields['start-date'].value=fields['end-date'].value='2090-12-18';fields['start-time'].value='09:00';fields['end-time'].value='11:00';fields.block.disabled=true;
const box=new El();box.dataset={venue:'12',application:'0'};box.closest=()=>null;box.querySelector=selector=>fields[selector.slice(10,-1)]??null;
const document={querySelectorAll:s=>s==='[data-ops-calendar]'?[box]:[],querySelector:()=>null,createElement:()=>new El(),addEventListener(){},hidden:false};
let navigated='',lastParams,queue=null;
const context={document,window:{location:{assign:s=>navigated=s},addEventListener(){}},URLSearchParams,Date,Number,Event:class{},console,clearTimeout(){queue=null;},setTimeout:fn=>{queue=fn;return 1;},setInterval(){},fetch:async(url)=>{lastParams=new URLSearchParams(url.slice(1));const reserved=lastParams.get('from').startsWith('2090-12-14');return {ok:true,json:async()=>({days:{'2090-12-14':'reserved','2090-12-18':'available'},status:reserved?'reserved':'available',error:reserved?'Venue unavailable: the selected period overlaps an existing reservation.':'',periods:[]})};}};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../assets/ops-availability.js'),'utf8'),context);
const settle=()=>new Promise(resolve=>setImmediate(resolve));
const check=async()=>{fields.check.fire('click');await settle();};
(async()=>{
 await settle();assert.equal(fields.block.disabled,false);assert.match(fields.feedback.textContent,/Available for your selected period/);console.log('PASS exact two-hour period enables admin action');
 fields.block.fire('click');let p=new URLSearchParams(navigated.slice(1));assert.equal(p.get('venue_id'),'12');assert.equal(p.get('period_start'),'2090-12-18T09:00');assert.equal(p.get('period_end'),'2090-12-18T11:00');console.log('PASS block action carries exact selected period');
 const records=new URLSearchParams(fields.records.href.slice(1));assert.equal(records.get('calendar_view'),'periods');assert.equal(records.get('availability_venue'),'12');assert.equal(records.get('from'),'2090-12-18');assert.equal(records.get('to'),'2090-12-18');console.log('PASS recorded-periods button retains selected dates');
 fields['end-time'].value='10:00';fields['end-time'].fire('input');assert.equal(fields.block.disabled,true);await check();assert.match(fields.feedback.textContent,/at least two hours/);console.log('PASS one-hour input immediately disables block and shows duration error');
 fields['end-time'].value='08:00';fields['end-time'].fire('input');await check();assert.match(fields.feedback.textContent,/later than the start/);assert.equal(fields['end-time'].value,'08:00');console.log('PASS reversed input shows separate error without silently changing times');
 fields.same.fire('click');assert.equal(fields['end-time'].value,'11:00');await check();assert.equal(fields.block.disabled,false);console.log('PASS +2 hours shortcut sets exact minimum duration');
 fields['start-date'].value=fields['end-date'].value='2090-12-14';fields['start-date'].fire('input');await check();assert.equal(fields.block.disabled,true);assert.match(fields.feedback.textContent,/existing reservation/);console.log('PASS overlap prevents unavailable-period creation');
 fields['start-target'].fire('click');fields.days.children.find(e=>e.attrs['aria-label']?.startsWith('2090-12-18')).fire('click');assert.equal(fields['start-date'].value,'2090-12-18');assert.equal(fields['end-target'].attrs['aria-pressed'],'true');fields.days.children.find(e=>e.attrs['aria-label']?.startsWith('2090-12-18')).fire('click');await check();assert.equal(fields.block.disabled,false);console.log('PASS calendar start and end selection');
 fields.reset.fire('click');assert.equal(fields['start-time'].value,'09:00');assert.equal(fields['end-time'].value,'17:00');console.log('PASS reset period');
})().catch(e=>{console.error(e);process.exitCode=1;});
