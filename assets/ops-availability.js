(() => {
 'use strict';
 const label={available:'Available',hold:'On hold',reserved:'Reserved',unavailable:'Unavailable',unknown:'Not checked','in use':'In use'};
 const myt=ms=>new Date(ms+28800000).toISOString().slice(0,16);
 const parse=v=>{const ms=Date.parse(v+':00+08:00');return /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(v)&&Number.isFinite(ms)&&myt(ms)===v?ms:NaN;};
 const api=async params=>{const response=await fetch('?'+new URLSearchParams({page:'ops_data',poll:'1',...params}),{cache:'no-store',credentials:'same-origin',headers:{Accept:'application/json'}});const data=await response.json();if(!response.ok)throw Error(data.error||'Availability could not be refreshed.');return data;};
 // Strict Malaysia wall-clock validation. Keep the user's invalid selection visible.
 function periodError(fromValue,toValue,now=Date.now()){
  const from=/^(20|21)\d{2}-/.test(fromValue)?parse(fromValue):NaN,to=/^(20|21)\d{2}-/.test(toValue)?parse(toValue):NaN;
  if(!Number.isFinite(from))return ['Choose a valid start date and time.','start'];
  if(from<=now)return ['The start date and time must be in the future (Malaysia time).','start'];
  if(!Number.isFinite(to))return ['Choose a valid end date and time.','end'];
  if(to<=from)return ['The end date and time must be later than the start.','end'];
  if((Date.parse(toValue.slice(0,10))-Date.parse(fromValue.slice(0,10)))/86400000>61)return ['Choose a period of up to 62 calendar days.','end'];
  if(to-from<7200000)return ['Reservation duration must be at least two hours.','end'];
  return ['',null];
 }
 for(const box of document.querySelectorAll('[data-ops-calendar]')){
  const find=key=>box.querySelector('[data-ops-'+key+']');
  const form=box.closest('form'), application=form?.hasAttribute('data-ops-application');
  const ad=find('start-date'),at=find('start-time'),bd=find('end-date'),bt=find('end-time');
  const days=find('days'),heading=find('month'),live=find('live'),feedback=find('feedback'),periods=find('periods'),request=find('request');
  const checkButton=find('check'),resetButton=find('reset'),sameButton=find('same'),blockButton=find('block'),recordsLink=find('records'),startTarget=find('start-target'),endTarget=find('end-target'),duration=find('duration');
  const value=(date,time)=>date.value&&time.value?date.value+'T'+time.value:'';
  const from=()=>value(ad,at),to=()=>value(bd,bt);
  function setPeriod(a,b){[ad.value,at.value]=a.split('T');[bd.value,bt.value]=b.split('T');}
  const tomorrow=myt(Date.now()+86400000).slice(0,10);
  if(!from()&&!to())setPeriod(tomorrow+'T09:00',tomorrow+'T17:00');
  let month=(/^(20|21)\d{2}-\d{2}-\d{2}$/.test(ad.value)?ad.value:tomorrow).slice(0,7),serial=0,timer,states={},valid=false,target='start',checkedKey='';
  const venue=()=>application?form.querySelector('[name=preferred_venue_id]:checked')?.value:box.dataset.venue;
  const key=()=>[venue(),from(),to()].join('|');
  const invalidate=()=>{valid=false;checkedKey='';box.dataset.valid='0';if(blockButton)blockButton.disabled=true;if(request){request.classList.add('disabled');request.removeAttribute('href');request.setAttribute('aria-disabled','true');}};
  function setTarget(next){target=next;startTarget?.setAttribute('aria-pressed',String(next==='start'));endTarget?.setAttribute('aria-pressed',String(next==='end'));}
  function pending(){feedback.textContent=feedback.dataset.pendingLabel||'Checking your selected period…';feedback.className='ops-unknown';periods.replaceChildren();live.textContent='Checking…';}
  function draw(){
   const [y,m]=month.split('-').map(Number);heading.textContent=new Date(Date.UTC(y,m-1,1)).toLocaleDateString('en',{month:'long',year:'numeric',timeZone:'UTC'});
   days.replaceChildren();for(const d of ['M','T','W','T','F','S','S']){const el=document.createElement('span');el.className='ops-weekday';el.textContent=d;days.append(el);}
   const shift=(new Date(Date.UTC(y,m-1,1)).getUTCDay()+6)%7;for(let i=0;i<shift;i++)days.append(document.createElement('span'));
   for(let i=1;i<=new Date(Date.UTC(y,m,0)).getUTCDate();i++){
    const date=month+'-'+String(i).padStart(2,'0'),state=states[date]||'unknown',btn=document.createElement('button');btn.type='button';btn.className='ops-'+state;btn.textContent=i;btn.title=label[state];
    const start=date===ad.value,end=date===bd.value,inside=!!ad.value&&!!bd.value&&date>=ad.value&&date<=bd.value;
    btn.setAttribute('aria-label',date+' '+label[state]+(start?' · Start':'')+(end?' · End':''));btn.setAttribute('aria-pressed',String(start||end));if(inside)btn.classList.add('ops-in-range');
    if(start)btn.classList.add('ops-range-start');if(end)btn.classList.add('ops-range-end');btn.disabled=date<myt(Date.now()).slice(0,10);
    btn.addEventListener('click',()=>{if(target==='start'){ad.value=date;setTarget('end');}else{bd.value=date;}change();});days.append(btn);
   }
  }
  function sync(){
   if(recordsLink){const p=new URLSearchParams({page:'venue',task:'blocks',calendar_view:'periods',availability_venue:venue()});const span=(Date.parse(bd.value)-Date.parse(ad.value))/86400000;if(ad.value&&bd.value&&span>=0&&span<=61){p.set('from',ad.value);p.set('to',bd.value);}recordsLink.href='?'+p;}
   if(application){form.elements.preferred_start.value=from();form.elements.preferred_end.value=to();form.dispatchEvent(new Event('es:dates'));}
   const diff=parse(to())-parse(from());duration.textContent=Number.isFinite(diff)&&diff>0?'Selected duration: '+Math.floor(diff/3600000)+'h '+Math.floor(diff%3600000/60000)+'m':'';
  }
  function error(){const e=periodError(from(),to());return e[0]?e:!venue()?['Select a venue to check its availability.',null]:['',null];}
  function mark(field){for(const input of [ad,at])input.setAttribute('aria-invalid',String(field==='start'));for(const input of [bd,bt])input.setAttribute('aria-invalid',String(field==='end'));}
  function show(msg,bad){feedback.textContent=msg;feedback.className=bad?'ops-validation-error':'ops-available';}
  async function refresh(){
   const seq=++serial,selectedKey=key();sync();const [err,field]=error();mark(field);
   if(err){invalidate();show(err,true);periods.replaceChildren();}
   if(!venue()){states={};draw();live.textContent='Select a venue';return;}
   live.textContent='Checking…';
   try{
    const params={kind:'venue',venue_id:venue(),month,from:from(),to:to()};if(Number(box.dataset.application))params.application_id=box.dataset.application;
    const data=await api(params);if(seq!==serial||selectedKey!==key())return;
    states=data.days;draw();periods.replaceChildren();
    if(!err)for(const p of data.periods){const el=document.createElement('div');el.textContent=p.from+' – '+p.to+' ('+p.kind+')';periods.append(el);}
    if(err||data.status!=='available'){invalidate();show(err||data.error||'Choose another period.',true);}
    else{valid=true;checkedKey=selectedKey;box.dataset.valid='1';show('Available for your selected period. Rechecked when you submit.',false);if(blockButton)blockButton.disabled=false;if(request){request.href='?'+new URLSearchParams({page:'events',venue_request:venue(),preferred_start:from(),preferred_end:to()});request.classList.remove('disabled');request.setAttribute('aria-disabled','false');}}
    live.textContent='Updated just now';
   }catch(e){if(seq!==serial)return;invalidate();states={};draw();live.textContent='Not refreshed';show(err||'Availability could not be refreshed. Retry or adjust the selection.',true);}
  }
  function change(){++serial;invalidate();sync();draw();const [err,field]=error();mark(field);if(err){show(err,true);periods.replaceChildren();}else pending();clearTimeout(timer);timer=setTimeout(refresh,200);}
  function checkNow(){clearTimeout(timer);invalidate();const [err,field]=error();mark(field);if(err){show(err,true);(field==='start'?ad:field==='end'?bd:null)?.focus();}else pending();refresh();}
  startTarget?.addEventListener('click',()=>setTarget('start'));
  endTarget?.addEventListener('click',()=>setTarget('end'));
  checkButton?.addEventListener('click',checkNow);
  blockButton?.addEventListener('click',()=>{
   if(!valid||checkedKey!==key()||error()[0]){checkNow();return;}
   // GET only pre-fills the admin form; review and CSRF-protected POST commit are required.
   window.location.assign('?'+new URLSearchParams({page:'venue',task:'block_form',venue_id:venue(),period_start:from(),period_end:to()}));
  });
  resetButton?.addEventListener('click',()=>{const day=myt(Date.now()+86400000).slice(0,10);setPeriod(day+'T09:00',day+'T17:00');month=day.slice(0,7);states={};setTarget('start');change();});
  sameButton?.addEventListener('click',()=>{const a=parse(from());if(!Number.isFinite(a)){checkNow();return;}const end=myt(a+7200000);[bd.value,bt.value]=end.split('T');setTarget('end');change();});
  for(const [input,next] of [[ad,'start'],[at,'start'],[bd,'end'],[bt,'end']]){
   input.addEventListener('focus',()=>setTarget(next));
   input.addEventListener('input',()=>{setTarget(next);if((input===ad||input===bd)&&/^(20|21)\d{2}-\d{2}-\d{2}$/.test(input.value)){const nextMonth=input.value.slice(0,7);if(nextMonth!==month){month=nextMonth;states={};}}change();});
  }
  for(const [k,n] of [['prev',-1],['next',1]])find(k).addEventListener('click',()=>{const [y,m]=month.split('-').map(Number);const d=new Date(Date.UTC(y,m-1+n,1));if(d.getUTCFullYear()<2000||d.getUTCFullYear()>2199)return;month=d.toISOString().slice(0,7);states={};change();});
  if(application){form.addEventListener('change',e=>{if(e.target.name==='preferred_venue_id'){states={};change();}});form.addEventListener('submit',e=>{if(!valid||checkedKey!==key()||error()[0]){e.preventDefault();e.stopImmediatePropagation();const [message,field]=error();show(message||'Check venue availability and choose an available period before submitting.',true);(field==='end'?bd:ad).focus();}},true);}
  draw();refresh();setInterval(()=>{if(!document.hidden)refresh();},10000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)refresh();});
 }
 const title=s=>s?s.charAt(0).toUpperCase()+s.slice(1):'Availability not refreshed';
 function setStatus(n,data){const s=n.querySelector('[data-ops-status]');if(s){s.textContent=data?title(data.status)+(data.available!==undefined?' · '+data.available+' available':''):'Availability not refreshed. Check again.';s.className='ops-status '+(data?.open?'ops-success':data?'':'ops-error');}for(const link of n.querySelectorAll('[data-ops-book]'))link.hidden=!data?.open;}
 function applySession(n,data){setStatus(n,data);const count=n.querySelector('[data-ops-count]');if(count)count.textContent=data?data.available:'—';for(const el of n.querySelectorAll('[data-ops-category]')){const qty=data?.categories[el.dataset.opsCategory];el.textContent=qty===undefined?'—':qty+' available';}const form=n.querySelector('form'), status=form?.querySelector('[data-booking-selection]');if(!status)return;status.dataset.opsOpen=data?.open?'1':'0';status.dataset.limit=data?.limit||0;for(const input of form.querySelectorAll('input[name^="qty["]')){const id=input.name.match(/\d+/)?.[0];const max=Math.min(data?.categories[id]||0,data?.limit||0);input.max=String(max);const help=document.getElementById(input.id+'-help');if(help)help.textContent='Maximum '+max;}form.dispatchEvent(new Event('es:availability'));}
 let eventBusy=false;async function eventRefresh(){if(eventBusy)return;eventBusy=true;try{for(const [kind,attr,apply] of [['sessions','opsSession',applySession],['events','opsEvent',setStatus]]){const selector=kind==='sessions'?'[data-ops-session]':'[data-ops-event]',nodes=[...document.querySelectorAll(selector)].filter(n=>{const r=n.getBoundingClientRect();return r.bottom>=-300&&r.top<=innerHeight+300;});for(let i=0;i<nodes.length;i+=20){const group=nodes.slice(i,i+20);try{const data=await api({kind,ids:[...new Set(group.map(n=>n.dataset[attr]))].join(',')});for(const n of group)apply(n,data[kind][n.dataset[attr]]);}catch{for(const n of group)apply(n,null);}}}}finally{eventBusy=false;}}
 if(document.querySelector('[data-ops-session],[data-ops-event]')){window.addEventListener('DOMContentLoaded',eventRefresh,{once:true});setInterval(()=>{if(!document.hidden)eventRefresh();},document.querySelector('[data-ops-count]')?5000:15000);document.addEventListener('visibilitychange',()=>{if(!document.hidden)eventRefresh();});}
 // Public venue cards: status for the current instant, not a future reservation guarantee.
 let venueBusy=false;async function venueNow(){if(venueBusy)return;venueBusy=true;try{const nodes=[...document.querySelectorAll('[data-ops-venue-now]')].filter(n=>{const r=n.getBoundingClientRect();return r.bottom>=-300&&r.top<=innerHeight+300;});for(let i=0;i<nodes.length;i+=20){const group=nodes.slice(i,i+20);try{const data=await api({kind:'venues_now',ids:group.map(n=>n.dataset.opsVenueNow).join(',')});for(const n of group){const s=data.venues[n.dataset.opsVenueNow]||'unknown';n.textContent='Now: '+label[s];n.className='ops-live-label ops-'+(s==='in use'?'reserved':s);}}catch{for(const n of group){n.textContent='Current availability not refreshed';n.className='ops-live-label ops-unknown';}}}}finally{venueBusy=false;}}
 document.addEventListener('es:search-updated',()=>{eventRefresh();venueNow();});
 if(document.querySelector('[data-ops-venue-now]')){venueNow();setInterval(()=>{if(!document.hidden)venueNow();},15000);}
})();
