'use strict';
// Rebuild only the chart vocabulary. Never insert server markup directly into the live DOM.
function buildSafeAnalyticsSvg(markup) {
  const ns = 'http://www.w3.org/2000/svg';
  if (typeof markup !== 'string' || markup.length > 2000000 || /<!DOCTYPE|<!ENTITY/i.test(markup)) throw new Error('Invalid chart');
  const doc = new DOMParser().parseFromString(markup, 'image/svg+xml');
  const root = doc.documentElement;
  const allowed = new Set(['svg','line','text','polygon','polyline','circle','title','rect']);
  const attrs = new Set(['class','viewBox','role','aria-label','x','y','x1','x2','y1','y2','cx','cy','r','width','height','rx','points','fill','opacity','stroke','stroke-width','stroke-linecap','stroke-linejoin','text-anchor']);
  if (!root || root.localName !== 'svg' || root.namespaceURI !== ns || doc.getElementsByTagName('parsererror').length) throw new Error('Invalid chart');
  let count = 0;
  const copy = (node, depth) => {
    if (++count > 20000 || depth > 8 || node.namespaceURI !== ns || !allowed.has(node.localName) || (depth > 0 && node.localName === 'svg')) throw new Error('Invalid chart element');
    const out = document.createElementNS(ns,node.localName);
    for (const a of node.attributes) {
      if (a.name === 'xmlns' && a.value === ns && depth === 0) continue;
      if (a.namespaceURI || !attrs.has(a.name) || /url\s*\(|javascript:|data:/i.test(a.value)) throw new Error('Invalid chart attribute');
      if ((a.name === 'fill' || a.name === 'stroke') && !/^(none|#[0-9a-f]{3,8})$/i.test(a.value)) throw new Error('Invalid chart color');
      out.setAttribute(a.name,a.value);
    }
    for (const child of node.childNodes) {
      if (child.nodeType === 1) out.appendChild(copy(child,depth+1));
      else if (child.nodeType === 3 && ['text','title'].includes(node.localName)) out.appendChild(document.createTextNode(child.nodeValue));
      else if (child.nodeType !== 3 || child.nodeValue.trim()) throw new Error('Invalid chart content');
    }
    return out;
  };
  return copy(root,0);
}

// Confirm actions that already opt into confirmation. No hidden form submissions.
// Named confirmation dialogs only for explicitly opted-in actions; retain native fallback.
const esConfirmedForms = new WeakSet();
document.addEventListener('submit',event=>{
 const form=event.target;
 if(!form.matches?.('form[data-confirm]')||event.defaultPrevented)return;
 if(esConfirmedForms.delete(form))return;
 if(!form.dataset.esConfirmAction || typeof HTMLDialogElement==='undefined' || typeof HTMLDialogElement.prototype.showModal!=='function'){
  if(!window.confirm(form.dataset.confirm))event.preventDefault();return;
 }
 event.preventDefault();event.stopImmediatePropagation();
 const submitter=event.submitter, previous=document.activeElement;
 const dialog=document.createElement('dialog');dialog.className='es-confirm-dialog';dialog.setAttribute('aria-labelledby','es-confirm-title');dialog.setAttribute('aria-describedby','es-confirm-message');
 const heading=document.createElement('h2');heading.id='es-confirm-title';heading.textContent=form.dataset.esConfirmAction;
 const description=document.createElement('p');description.id='es-confirm-message';description.textContent=form.dataset.confirm;
 const actions=document.createElement('div');actions.className='es-confirm-actions';
 const back=document.createElement('button');back.type='button';back.className='btn btn-outline-secondary';back.textContent=form.dataset.esConfirmBack;
 const confirm=document.createElement('button');confirm.type='button';confirm.className='btn btn-danger';confirm.textContent=form.dataset.esConfirmAction;
 actions.append(back,confirm);dialog.append(heading,description,actions);document.body.append(dialog);
 dialog.addEventListener('close',()=>{const approved=dialog.returnValue==='confirm';dialog.remove();if(approved&&form.isConnected){esConfirmedForms.add(form);try{submitter&&submitter.form===form?form.requestSubmit(submitter):form.requestSubmit();}finally{esConfirmedForms.delete(form);}}else if(previous?.isConnected)previous.focus();},{once:true});
 back.addEventListener('click',()=>dialog.close('back'));confirm.addEventListener('click',()=>dialog.close('confirm'));
 dialog.showModal();back.focus();
});
// Optional QR display. Ticket validity always comes from the live server.
if(window.QRCode)document.querySelectorAll('[data-qr]').forEach(node=>new QRCode(node,{
  text:node.dataset.qr,width:180,height:180,correctLevel:QRCode.CorrectLevel.M
}));

// Floor navigation uses real fragment links, not full-page filter requests.
const floorCollections=document.getElementById('floorCollections');
if(floorCollections){
 const floorTabs=[...document.querySelectorAll('.floor-tabs [data-floor-jump]')];
 const levelSelect=document.getElementById('ven-level');
 const syncFloor=()=>{
  const hash=window.location.hash;
  const match=floorTabs.find(tab=>tab.getAttribute('href')===hash);
  const selected=match ? match.dataset.floorJump : '';
  floorTabs.forEach(tab=>{
   const active=tab.dataset.floorJump===selected;
   tab.classList.toggle('is-active',active);
   if(active)tab.setAttribute('aria-current','location');else tab.removeAttribute('aria-current');
  });
  if(levelSelect)levelSelect.value=selected;
 };
 if(!window.location.hash&&floorCollections.dataset.initialFloor){
  const initial=floorTabs.find(tab=>tab.dataset.floorJump===floorCollections.dataset.initialFloor);
  if(initial){
   const hash=initial.getAttribute('href');
   const target=document.getElementById(hash.slice(1));
   if(target){window.history.replaceState(window.history.state,'',hash);target.scrollIntoView({block:'start'});}
  }
 }
 window.addEventListener('hashchange',syncFloor);
 if(levelSelect)levelSelect.addEventListener('change',()=>{
  const tab=floorTabs.find(item=>item.dataset.floorJump===levelSelect.value);
  if(tab){
   const hash=tab.getAttribute('href');
   if(window.location.hash===hash){document.getElementById(hash.slice(1))?.scrollIntoView({block:'start'});syncFloor();}
   else window.location.hash=hash;
  }
 });
 syncFloor();
}

// In-page SICC venue details: no navigation or new tabs, and no untrusted HTML.
const venueModal=document.getElementById('venueDetailsModal');
const venueDataset=document.getElementById('venueDirectoryData');
if(venueModal&&venueDataset){
 let roomDetails={};
 try { roomDetails=JSON.parse(venueDataset.textContent||'{}'); }catch(_error){roomDetails={};}
 const byId=id=>document.getElementById(id);
 venueModal.addEventListener('show.bs.modal',event=>{
  const key=event.relatedTarget?.getAttribute('data-venue-key');
  const room=key?roomDetails[key]:null;
  if(!room)return;
  byId('venueModalName').textContent=room.name;
  const floorLabel=room.floor_label || `${room.level_label || 'Level'} ${room.display_level ?? room.level}`;
  byId('venueModalLevel').textContent=`${floorLabel} · Sabah International Convention Centre`;
  byId('venueModalCategory').textContent=room.category;
  byId('venueModalDescription').textContent=room.description;
  byId('venueModalUses').textContent=room.uses;
  byId('venueModalLocation').textContent=`${floorLabel}, SICC`;
  byId('venueModalCapacityFact').hidden=Boolean(room.facility);
  byId('venueModalCaveat').hidden=Boolean(room.facility);
  byId('venueModalCapacity').textContent=room.capacity_label || (Array.isArray(room.estimate)
    ? `Approx. ${room.estimate[0].toLocaleString()}–${room.estimate[1].toLocaleString()} people`
    : 'Not estimated (outdoor)');
  const media=byId('venueModalImage');
  media.replaceChildren();
  if(room.image){
   const photo=document.createElement('img');
   photo.src=room.image;
   photo.alt=room.name;
   photo.decoding='async';
   photo.addEventListener('error',()=>{const note=document.createElement('p');note.textContent=room.image_error || 'Image unavailable.';media.replaceChildren(note);},{once:true});
   media.appendChild(photo);
  }else{
   const placeholder=document.createElement('div');
   placeholder.className='room-tile-placeholder';
   const emblem=document.createElement('span');
   emblem.className='room-tile-placeholder-emblem';emblem.textContent='SICC';
   const floor=document.createElement('span');
   floor.className='room-tile-placeholder-level';floor.textContent=`LEVEL ${String(room.display_level ?? room.level).padStart(2,'0')}`;
   placeholder.append(emblem,floor);
   media.appendChild(placeholder);
  }
  const body=venueModal.querySelector('.modal-body');
  if(body)body.scrollTop=0;
 });
}
// Keep custom date inputs hidden until a custom range is selected.
document.querySelectorAll('[data-analytics-range]').forEach(select=>{
 const form=select.closest('.analytics-controls');
 const validated=form?.hasAttribute('data-analytics-date-form');
 const from=form?.querySelector('[name="from"]'),to=form?.querySelector('[name="to"]');
 const validate=()=>{
  if(!validated||!from||!to)return;
  const custom=select.value==='custom';
  from.disabled=to.disabled=!custom;from.required=to.required=custom;
  to.setCustomValidity(custom&&from.value&&to.value&&to.value<from.value?form.dataset.dateOrderError:'');
 };
 const change=()=>{if(form)form.classList.toggle('is-custom',select.value==='custom');validate();};
 if(validated){from?.addEventListener('input',validate);to?.addEventListener('input',validate);
  form.addEventListener('submit',event=>{validate();if(!form.checkValidity()){event.preventDefault();form.reportValidity();}});
 }
 select.addEventListener('change',change);change();
});

// Interactive Admin timeline: zoom around the pointer, drag horizontally to pan,
// and request fresh server aggregates whenever the time resolution changes.
// No third-party analytics service and no fabricated data points.
document.querySelectorAll('[data-analytics-zoom]').forEach(root => {
  const plot = root.querySelector('[data-zoom-plot]');
  const visible = root.querySelector('[data-zoom-visible]');
  const feedback = root.querySelector('[data-zoom-feedback]');
  const table = document.querySelector('[data-analytics-detail-rows]');
  const total = document.querySelector('[data-analytics-total]');
  const filters = document.querySelector('.analytics-controls');
  const rangeSelect = filters?.querySelector('[data-analytics-range]');
  const fromInput = filters?.querySelector('[name="from"]');
  const toInput = filters?.querySelector('[name="to"]');
  if (!plot || !visible || !feedback || !table) return;

  const DAY = 86400000;
  const parse = value => Date.parse(`${value}T00:00:00Z`);
  const format = ms => new Date(ms).toISOString().slice(0, 10);
  const min = parse(root.dataset.min);
  const max = parse(root.dataset.max);
  let from = parse(root.dataset.from);
  let to = parse(root.dataset.to);
  const initial = { from, to };
  let timer = 0;
  let request = null;
  let pointer = null;
  let serial = 0;

  const days = (a, b) => Math.round((b - a) / DAY) + 1;
  const clamp = (proposedStart, length) => {
    const whole = Math.max(1, Math.min(days(min, max), Math.round(length)));
    const latestStart = max - (whole - 1) * DAY;
    const start = Math.max(min, Math.min(latestStart, Math.round(proposedStart / DAY) * DAY));
    return [start, start + (whole - 1) * DAY];
  };
  const updateLabel = () => { visible.textContent = `${format(from)} – ${format(to)}`; };
  const syncControls = () => {
    if (rangeSelect) {
      rangeSelect.value = 'custom';
      rangeSelect.closest('.analytics-controls')?.classList.add('is-custom');
    }
    if (fromInput) fromInput.value = format(from);
    if (toInput) toInput.value = format(to);
    // Keep the Back to dashboard link in the currently visible date window.
    const back = document.querySelector('a[href*="page=dashboard"]');
    if (back) {
      const backUrl = new URL(back.href, window.location.href);
      backUrl.searchParams.set('range', 'custom');
      backUrl.searchParams.set('from', format(from));
      backUrl.searchParams.set('to', format(to));
      back.href = backUrl.href;
    }
    // Language links are server-rendered; carry the live zoom window into them.
    document.querySelectorAll('a.language-option').forEach(link => {
      const languageUrl = new URL(link.href, window.location.href);
      languageUrl.searchParams.set('range', 'custom');
      languageUrl.searchParams.set('from', format(from));
      languageUrl.searchParams.set('to', format(to));
      link.href = languageUrl.href;
    });
    // Browser reload, changing language, or copying the link retains the zoomed range.
    const url = new URL(window.location.href);
    url.searchParams.set('range', 'custom');
    url.searchParams.set('from', format(from));
    url.searchParams.set('to', format(to));
    window.history.replaceState(window.history.state, '', url.href);
  };
  const show = message => { feedback.textContent = message || ''; };
  const refresh = async () => {
    request?.abort();
    request = new AbortController();
    const thisRequest = ++serial;
    const url = new URL('index.php', window.location.href);
    url.searchParams.set('page', 'analytics_data');
    url.searchParams.set('chart', root.dataset.chart);
    url.searchParams.set('event_id', root.dataset.event || '0');
    if (root.dataset.eventGroup) url.searchParams.set('event_group', root.dataset.eventGroup);
    url.searchParams.set('range', 'custom');
    url.searchParams.set('from', format(from));
    url.searchParams.set('to', format(to));
    // Background chart refresh must not extend a privileged session's idle timer.
    url.searchParams.set('poll', '1');
    plot.setAttribute('aria-busy', 'true');
    show(root.dataset.loading || 'Loading chart…');
    const finishLoading=window.esLoading?.begin()||(()=>{});
    try {
      const response = await fetch(url.href, {
        credentials: 'same-origin', cache: 'no-store',
        headers: { Accept: 'application/json' }, signal: request.signal
      });
      const data = await response.json();
      if (!response.ok || data.error) throw new Error(data.error || `HTTP ${response.status}`);
      if (thisRequest !== serial) return;
      // SVG markup is returned only by the same-origin Admin-only PHP renderer,
      // which escapes every dynamic value before including it in the SVG.
      plot.replaceChildren(buildSafeAnalyticsSvg(data.svg));
      if (total) total.textContent = data.total;
      table.replaceChildren();
      (data.rows || []).forEach(row => {
        const tr = document.createElement('tr');
        [row.period, row.value].forEach(value => {
          const td = document.createElement('td'); td.textContent = String(value);
          tr.appendChild(td);
        });
        table.appendChild(tr);
      });
      show(`${data.rows.length} ${root.dataset.buckets || 'time periods'} · ${data.granularity}`);
    } catch (error) {
      if (error.name === 'AbortError') return;
      show(`${root.dataset.error || 'Could not update chart'}: ${error.message}`);
    } finally {
      finishLoading();
      if (thisRequest === serial) plot.removeAttribute('aria-busy');
    }
  };
  const schedule = () => {
    clearTimeout(timer);
    updateLabel();
    syncControls();
    timer = window.setTimeout(refresh, 170);
  };
  const resize = (factor, anchor = 0.5) => {
    const oldLength = days(from, to);
    const newLength = Math.max(1, Math.min(days(min, max), Math.round(oldLength * factor)));
    if (newLength === oldLength) return;
    const origin = from + anchor * (oldLength - 1) * DAY;
    [from, to] = clamp(origin - anchor * (newLength - 1) * DAY, newLength);
    schedule();
  };
  root.querySelectorAll('[data-zoom-action]').forEach(button => {
    button.addEventListener('click', () => {
      const action = button.dataset.zoomAction;
      if (action === 'in') resize(0.55);
      if (action === 'out') resize(1.8);
      if (action === 'reset') { [from, to] = clamp(initial.from, days(initial.from, initial.to)); schedule(); }
      if (action === 'full') { [from, to] = [min, max]; schedule(); }
    });
  });
  plot.addEventListener('wheel', event => {
    // Zoom only when the cursor is over the chart; do not zoom on page scroll elsewhere.
    if (Math.abs(event.deltaY) < 1) return;
    const currentDays = days(from, to);
    if ((event.deltaY < 0 && currentDays <= 1) ||
        (event.deltaY > 0 && currentDays >= days(min, max))) return;
    event.preventDefault();
    const rect = plot.getBoundingClientRect();
    const anchor = Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width));
    resize(event.deltaY < 0 ? 0.75 : 1.35, anchor);
  }, { passive: false });
  plot.addEventListener('dblclick', event => {
    event.preventDefault();
    const rect = plot.getBoundingClientRect();
    resize(0.5, Math.max(0, Math.min(1, (event.clientX - rect.left) / rect.width)));
  });
  // Drag-to-pan is mouse/pen only; phones retain normal vertical touch scrolling.
  plot.addEventListener('pointerdown', event => {
    if (event.button !== 0 || event.pointerType === 'touch') return;
    pointer = { x: event.clientX, from, to, moved: false };
    plot.setPointerCapture(event.pointerId);
    plot.classList.add('is-dragging');
  });
  plot.addEventListener('pointermove', event => {
    if (!pointer) return;
    const delta = event.clientX - pointer.x;
    if (Math.abs(delta) > 4) pointer.moved = true;
    if (!pointer.moved) return;
    const length = days(pointer.from, pointer.to);
    const shift = Math.round(-delta / Math.max(1, plot.clientWidth) * length);
    const [previewFrom, previewTo] = clamp(pointer.from + shift * DAY, length);
    visible.textContent = `${format(previewFrom)} – ${format(previewTo)}`;
  });
  const finishPan = event => {
    if (!pointer) return;
    const previous = pointer; pointer = null;
    plot.classList.remove('is-dragging');
    if (!previous.moved) { updateLabel(); return; }
    const delta = event.clientX - previous.x;
    const length = days(previous.from, previous.to);
    const shift = Math.round(-delta / Math.max(1, plot.clientWidth) * length);
    const next = clamp(previous.from + shift * DAY, length);
    if (next[0] !== from || next[1] !== to) { [from, to] = next; schedule(); }
    else updateLabel();
  };
  plot.addEventListener('pointerup', finishPan);
  plot.addEventListener('pointercancel', () => { pointer = null; plot.classList.remove('is-dragging'); updateLabel(); });
  plot.addEventListener('keydown', event => {
    if (event.key === '+' || event.key === '=') { event.preventDefault(); resize(0.55); }
    if (event.key === '-') { event.preventDefault(); resize(1.8); }
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
      event.preventDefault();
      const length = days(from, to);
      [from, to] = clamp(from + (event.key === 'ArrowRight' ? 1 : -1) * Math.max(1, Math.round(length / 4)) * DAY, length);
      schedule();
    }
  });
  updateLabel();
});


// Customer profile dropdown: hover on desktop, click/tap and keyboard through Bootstrap.
document.querySelectorAll('[data-hover-account-menu]').forEach(root=>{
 const trigger=root.querySelector('[data-bs-toggle="dropdown"]');
 if(!trigger||!window.bootstrap?.Dropdown)return;
 const menu=window.bootstrap.Dropdown.getOrCreateInstance(trigger);
 const capable=()=>window.matchMedia('(hover: hover) and (pointer: fine) and (min-width: 992px)').matches;
 root.addEventListener('mouseenter',()=>{if(capable())menu.show();});
 root.addEventListener('mouseleave',()=>{if(capable())menu.hide();});
});

// Explicit Clear, Cancel/X and Confirm date-time workflow; no native browser picker chrome changes.
const applicationDateModal=document.getElementById('applicationDateModal');
if(applicationDateModal){
 let target=null;
 const dateInput=document.getElementById('applicationDateValue');
 const timeInput=document.getElementById('applicationTimeValue');
 const confirm=applicationDateModal.querySelector('[data-date-confirm]');
 const clear=applicationDateModal.querySelector('[data-date-clear]');
 const buttonLabel=()=>document.querySelector(`[data-date-field="${target?.id||''}"] [data-date-label]`);
 const applyValue=value=>{
  if(!target)return;
  target.value=value;
  const label=buttonLabel();if(label)label.textContent=value?value.replace('T',' at '):(document.querySelector(`[data-date-field="${target?.id||''}"]`)?.dataset.datePlaceholder||'Choose date and time');
  window.bootstrap.Modal.getOrCreateInstance(applicationDateModal).hide();
 };
 applicationDateModal.addEventListener('show.bs.modal',event=>{
  const id=event.relatedTarget?.getAttribute('data-date-field');target=id?document.getElementById(id):null;
  const parts=(target?.value||'').split('T');dateInput.value=parts[0]||'';timeInput.value=parts[1]||'';
  dateInput.setCustomValidity('');timeInput.setCustomValidity('');
 });
 confirm?.addEventListener('click',()=>{
  if(!dateInput.reportValidity()||!timeInput.reportValidity())return;
  applyValue(`${dateInput.value}T${timeInput.value}`);
 });
 clear?.addEventListener('click',()=>applyValue(''));
}
// Venue information stays on the application page; no navigation away from the form.
const appVenueModal=document.getElementById('applicationVenueModal');
if(appVenueModal){
 const fill=(id,value)=>{const el=document.getElementById(id);if(el)el.textContent=value;};
 appVenueModal.addEventListener('show.bs.modal',event=>{
  const b=event.relatedTarget; if(!b)return;
  fill('applicationVenueTitle',b.dataset.venueName||'SICC venue');
  fill('applicationVenueDescription',b.dataset.venueDescription||'');
  fill('applicationVenueFloor',`Level ${b.dataset.venueFloor||'-'}, SICC`);
  fill('applicationVenueCapacity',`${Number(b.dataset.venueCapacity||0).toLocaleString()} people (configured maximum)`);
  fill('applicationVenueFacilities',b.dataset.venueFacilities||'Not specified');
  fill('applicationVenueUses',b.dataset.venueUses||'');
  const media=document.getElementById('applicationVenueImage');
  media?.replaceChildren();
  if(media){
   if(b.dataset.venueImage){const img=document.createElement('img');img.src=b.dataset.venueImage;img.alt=b.dataset.venueName||'Venue photo';img.loading='lazy';media.appendChild(img);}
   else{const blank=document.createElement('p');blank.textContent='Photo unavailable for this venue';media.appendChild(blank);}
  }
 });
}
document.querySelectorAll('[data-staff-choice]').forEach(input=>{
 const qty=document.querySelector(`[data-staff-qty="${input.dataset.staffChoice}"]`);
 if(!qty)return;
 const sync=()=>{qty.disabled=!input.checked;if(!input.checked)qty.value='1';};
 input.addEventListener('change',sync);sync();
});
// Plain client-side feedback. Server validation remains authoritative.
document.querySelectorAll('form:has(.application-date-input)').forEach(form=>{
 form.addEventListener('submit',event=>{
  for(const name of ['preferred_start','preferred_end']){
   const field=form.elements.namedItem(name);
   if(field && !field.value){event.preventDefault();document.getElementById(`dateButton_${name}`)?.focus();alert('Choose both proposed start and end dates using the Confirm selection button.');return;}
  }
 });
});

document.addEventListener('click',event=>{
const button=event.target.closest('[data-session-status-id][data-bs-target="#sessionStatusModal"]');
if(!button)return;
const modal=document.getElementById('sessionStatusModal');
if(!modal)return;
const current=button.dataset.sessionStatusCurrent||'';
const idInput=modal.querySelector('[data-session-status-id]');
if(idInput)idInput.value=button.dataset.sessionStatusId||'';
const eventName=modal.querySelector('[data-session-status-event]');
if(eventName)eventName.textContent=button.dataset.sessionEvent||'';
const label=modal.querySelector('[data-session-status-label]');
if(label)label.textContent=button.dataset.sessionLabel||'';
const schedule=modal.querySelector('[data-session-status-schedule]');
if(schedule)schedule.textContent=[button.dataset.sessionStart,button.dataset.sessionEnd].filter(Boolean).join(' – ');
const venue=modal.querySelector('[data-session-status-venue]');
if(venue)venue.textContent=button.dataset.sessionVenue||'';
const currentBadge=modal.querySelector('[data-session-status-current-badge]');
if(currentBadge){
 const badge=button.closest('td,td')?.querySelector('.session-status-badge');
 currentBadge.innerHTML=badge?badge.outerHTML:'';
}
const select=modal.querySelector('[data-session-status-new]');
if(select){
 select.value=current;
 select.dataset.currentStatus=current;
 select.dispatchEvent(new Event('change',{bubbles:true}));
}
const reason=modal.querySelector('[data-session-status-reason]');
if(reason)reason.value='';
modal.querySelectorAll('[data-session-status-error],[data-session-status-reason-error]').forEach(error=>{error.hidden=true;error.textContent='';});
});

document.addEventListener('change',event=>{
if(!event.target.matches('[data-session-status-new]'))return;
const modal=event.target.closest('.modal');
if(!modal)return;
const current=event.target.dataset.currentStatus||'';
const statusError=modal.querySelector('[data-session-status-error]');
if(statusError){
 if(event.target.value===current){statusError.textContent='Please select a different session status.';statusError.hidden=false;}
 else{statusError.hidden=true;statusError.textContent='';}
}
const warning=modal.querySelector('[data-session-status-warning]');
if(warning){
 const warningText=event.target.value==='cancelled'
  ?'Cancellation may affect existing bookings and tickets. Existing refund workflows will be evaluated.'
  :event.target.value==='archived'
   ?'Archiving will remove this session from normal scheduling and admission workflows.'
   :'';
 warning.hidden=!warningText;
 warning.textContent=warningText;
}
});

document.addEventListener('submit',event=>{
const form=event.target.closest('[data-session-status-form]');
if(!form)return;
 event.preventDefault();
 const select=form.querySelector('[data-session-status-new]');
 const reason=form.querySelector('[data-session-status-reason]');
 const statusError=form.querySelector('[data-session-status-error]');
 const reasonError=form.querySelector('[data-session-status-reason-error]');
 const current=select?.dataset.currentStatus||'';
 let invalid=false;
 if(statusError&&select){
  if(select.value===current){statusError.textContent='Please select a different session status.';statusError.hidden=false;invalid=true;}
  else{statusError.hidden=true;statusError.textContent='';}
 }
 if(reasonError&&reason){
  if(!reason.value.trim()){reasonError.textContent='Please provide a reason for changing the session status.';reasonError.hidden=false;reason.setAttribute('aria-invalid','true');invalid=true;}
  else{reasonError.hidden=true;reasonError.textContent='';reason.removeAttribute('aria-invalid');}
 }
 if(invalid)return;
 const status=select?.value||'';
 if(status==='cancelled'||status==='archived'){
  const warning=status==='cancelled'
   ?'Confirm cancellation? Existing bookings and tickets may be affected and applicable refund requests will be evaluated.'
   :'Confirm archiving? This session will be removed from normal scheduling and admission workflows.';
  if(!window.confirm(warning))return;
 }
 const button=form.querySelector('[data-session-status-confirm]');
 if(button)button.disabled=true;
 form.submit();
});
function syncLifecycle(select){
 const form=select.closest('[data-lifecycle-form]'),reasonBox=form?.querySelector('[data-lifecycle-reason]'),reason=reasonBox?.querySelector('textarea');
 const required=select.value!==select.options[0]?.value&&(select.dataset.reasonWhen||'').split(',').includes(select.value);
 if(reasonBox)reasonBox.hidden=!required;if(reason)reason.required=required;
}
document.querySelectorAll('[data-lifecycle-select]').forEach(syncLifecycle);
document.addEventListener('es:search-updated',()=>document.querySelectorAll('[data-lifecycle-select]').forEach(syncLifecycle));
document.addEventListener('change',event=>{if(event.target.matches?.('[data-lifecycle-select]'))syncLifecycle(event.target);});
document.addEventListener('submit',event=>{
 const form=event.target;if(!form.matches?.('[data-lifecycle-form]'))return;const select=form.querySelector('[data-lifecycle-select]');if(!select)return;
 if(select.value===select.options[0]?.value){event.preventDefault();return;}
 const reason=form.querySelector('[data-lifecycle-reason] textarea');
 let prompt=`Change "${form.dataset.eventName||'record'}" to ${select.selectedOptions[0]?.textContent||select.value}?`;
 if(select.value==='cancelled')prompt+='\n\nThis may affect existing bookings and tickets. Refund requests will be routed for review; no tickets or payments are deleted.';
 if(reason?.value.trim())prompt+=`\n\nReason: ${reason.value.trim()}`;
 if(!window.confirm(prompt)){event.preventDefault();return;}const button=form.querySelector('button[type="submit"]');if(button)button.disabled=true;
});

document.querySelectorAll('[data-review-select]').forEach(select=>{
 const form=select.closest('[data-application-review]');
 const reasonBox=form?.querySelector('[data-review-reason]');
 const reason=reasonBox?.querySelector('textarea');
 const requiredFor=(select.dataset.reasonWhen||'').split(',');
 const update=()=>{
  const required=requiredFor.includes(select.value);
  if(reasonBox)reasonBox.hidden=!required;
  if(reason)reason.required=required;
 };
 select.addEventListener('change',update);update();
 form?.addEventListener('submit',event=>{
  if(!select.value){event.preventDefault();select.focus();return;}
  const label=select.selectedOptions[0]?.textContent||select.value;
  const text=select.value==='rejected'?'Reject this application? The reason will be recorded and sent to the applicant.':`Set application decision to ${label}?`;
  if(!window.confirm(text)){event.preventDefault();return;}
  const button=form.querySelector('button[type="submit"]');if(button)button.disabled=true;
 });
});

document.querySelectorAll('[data-session-reschedule]').forEach(form=>{
 form.addEventListener('submit',event=>{
  const start=form.elements.namedItem('start_at')?.value||'';
  const end=form.elements.namedItem('end_at')?.value||'';
  const reason=form.elements.namedItem('reason')?.value.trim()||'';
  if(!window.confirm(`Reschedule this session to ${start} – ${end}?\n\nReason: ${reason}\n\nExisting bookings and tickets stay linked to this session.`)){event.preventDefault();return;}
  const button=form.querySelector('button[type="submit"]');if(button)button.disabled=true;
 });
});

document.querySelectorAll('form input[name="action"][value="event_reschedule"]').forEach(action=>{
 const form=action.closest('form');
 form?.addEventListener('submit',event=>{
  const start=form.elements.namedItem('start_at')?.value||'';
  const reason=form.elements.namedItem('reason')?.value.trim()||'';
  if(!window.confirm(`Reschedule all active sessions, starting at ${start}? Each session keeps its duration and relative spacing.\n\nReason: ${reason}\n\nExisting bookings and tickets stay linked to their original session records.`)){event.preventDefault();return;}
  const button=form.querySelector('button[type="submit"]');if(button)button.disabled=true;
 });
});

document.querySelectorAll('[data-sicc-carousel]').forEach(carousel=>{
 const track=carousel.querySelector('[data-sicc-track]');
 const previous=carousel.parentElement?.querySelector('[data-carousel-prev]');
 const next=carousel.parentElement?.querySelector('[data-carousel-next]');
 if(!track||!previous||!next)return;
 const slides=[...track.children];
 const update=()=>{
  const maxScroll=track.scrollWidth-track.clientWidth;
  previous.disabled=track.scrollLeft<=3;
  next.disabled=track.scrollLeft>=maxScroll-3;
 };
 const move=direction=>{
  const slide=slides[0];
  if(!slide)return;
  const gap=parseFloat(getComputedStyle(track).columnGap)||0;
  const amount=slide.getBoundingClientRect().width+gap;
  if(window.matchMedia('(prefers-reduced-motion: reduce)').matches)track.scrollLeft+=amount*direction;
  else track.scrollBy({left:amount*direction,behavior:'smooth'});
 };
 previous.addEventListener('click',()=>move(-1));
 next.addEventListener('click',()=>move(1));
 track.addEventListener('scroll',update,{passive:true});
 track.addEventListener('keydown',event=>{
  if(event.target!==track)return;
  if(event.key==='ArrowLeft'){event.preventDefault();move(-1);}
  if(event.key==='ArrowRight'){event.preventDefault();move(1);}
 });
 window.addEventListener('resize',update);
 update();
});
