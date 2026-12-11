/* Event application only. Malaysia wall-clock dates, independent of browser timezone. */
(() => {
 const submit = document.getElementById('applicationSubmit');
 if (!submit) return;
 const form = submit.form, feedback = document.getElementById('applicationFeedback');
 const start = form.elements.namedItem('preferred_start'), end = form.elements.namedItem('preferred_end');
 const attendance = form.elements.namedItem('expected_attendance');
 const duration = document.getElementById('applicationDuration');
 const modal = document.getElementById('applicationDateModal');
 const date = document.getElementById('applicationDateValue'), time = document.getElementById('applicationTimeValue');
 const confirm = modal.querySelector('[data-date-confirm]');
 const parse = value => {
  if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(value)) return NaN;
  const ms = Date.parse(value + ':00+08:00');
  return Number.isFinite(ms) && format(ms) === value ? ms : NaN;
 };
 const format = ms => new Date(ms + 8 * 3600000).toISOString().slice(0,16);
 const minimum = () => Math.floor(Date.now()/60000)*60000+60000;
 const periodError = (a,b,now=Date.now()) => {
  if (!Number.isFinite(a)) return 'Choose a proposed start date and time.';
  if (a <= now) return 'The proposed start must be in the future (Malaysia time).';
  if (!Number.isFinite(b)) return 'Choose a proposed end date and time.';
  if (b <= a) return 'The proposed end must be later than the start.';
  if (b-a < 7200000) return 'The minimum venue booking duration is 2 hours.';
  return '';
 };
 const show = (msg, focus=false) => { feedback.textContent=msg; feedback.classList.toggle('d-none',!msg); if(msg && focus) feedback.focus(); };
 const update = () => {
  const selected = form.querySelector('input[name="preferred_venue_id"]:checked');
  const n = Number(attendance.value), capacity = Number(selected?.dataset.capacity);
  attendance.setCustomValidity(selected && n>capacity ? 'Expected attendance exceeds this venue’s capacity.' : '');
  const a=parse(start.value), b=parse(end.value), error=periodError(a,b);
  duration.textContent = Number.isFinite(a)&&Number.isFinite(b) ? (error || `Booking duration: ${Math.floor((b-a)/3600000)}h ${Math.floor((b-a)%3600000/60000)}m`) : '';
  duration.classList.toggle('text-danger',!!error && !!start.value && !!end.value);
  for(const checkbox of form.querySelectorAll('[data-staff-choice]')) {
   const qty=form.querySelector(`[data-staff-qty="${checkbox.dataset.staffChoice}"]`);
   qty.required=checkbox.checked;
  }
 };
 let target = '';
 const updateBounds = () => {
  const a=parse(start.value);
  const floor=target==='f_preferred_end' && Number.isFinite(a) ? Math.max(minimum(),a+7200000) : minimum();
  const [d,t]=format(floor).split('T');
  date.min=d; time.min=date.value===d?t:'00:00';
 };
 modal.addEventListener('show.bs.modal',event=>{
  target=event.relatedTarget?.dataset.dateField || '';
  updateBounds();
 });
 for(const input of [date,time]) input.addEventListener('input',()=>{date.setCustomValidity('');time.setCustomValidity('');updateBounds();});
 // Capture before the existing calendar confirm handler writes the hidden value.
 confirm.addEventListener('click',event=>{
  date.setCustomValidity('');time.setCustomValidity('');updateBounds();
  const value=parse(`${date.value}T${time.value}`), a=parse(start.value);
  let error='';
  if(!Number.isFinite(value)) error='Choose a valid date and time.';
  else if(target==='f_preferred_end') error=periodError(a,value);
  else if(value<=Date.now()) error='Choose a future start date and time.';
  if(error || !date.checkValidity() || !time.checkValidity()){
   event.preventDefault();event.stopImmediatePropagation();
   if(error)time.setCustomValidity(error);
   if(!date.reportValidity())return;time.reportValidity();
  }
 },true);
 modal.addEventListener('hidden.bs.modal',()=>{date.setCustomValidity('');time.setCustomValidity('');update();});
 form.addEventListener('input',()=>{show('');update();});
 form.addEventListener('change',update);
 form.addEventListener('es:dates',update);
 form.addEventListener('submit',event=>{
  update();
  let error='';
  const venue=form.querySelector('input[name="preferred_venue_id"]:checked');
  if(!venue) error='Select an active SICC venue before submitting.';
  else if(Number(attendance.value)>Number(venue.dataset.capacity)) error='Expected attendance exceeds the selected venue capacity.';
  else error=periodError(parse(start.value),parse(end.value));
  if(!error){
   const phone=form.elements.namedItem('contact_phone').value.trim();
   const digits=phone.replace(/[^0-9]/g,'');
   if(!/^\+?[0-9][0-9 ()-]*$/.test(phone)||digits.length<7||digits.length>15)error='Enter a valid contact phone number with 7 to 15 digits.';
  }
  if(!error){
   let total=0;
   for(const checkbox of form.querySelectorAll('[data-staff-choice]:checked')){
    const qty=Number(form.querySelector(`[data-staff-qty="${checkbox.dataset.staffChoice}"]`).value);
    if(!Number.isInteger(qty)||qty<1||qty>100){error='Each requested staff category must have 1 to 100 staff.';break;}
    total+=qty;
   }
   if(total>200)error='Maximum 200 requested staff across categories.';
  }
  if(error){event.preventDefault();event.stopImmediatePropagation();show(error,true);}
  else if(!form.reportValidity()){event.preventDefault();event.stopImmediatePropagation();}
  else {
   event.preventDefault();event.stopImmediatePropagation();
   const calendar=form.querySelector('[data-ops-calendar]');if(calendar?.dataset.valid!=='1'){show('Check venue availability before submitting.',true);return;}
   submit.disabled=true;show('Submitting your request…');
   fetch(location.href,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{'X-ES-Inline':'1',Accept:'application/json'}}).then(async response=>{let data;try{data=await response.json();}catch{throw Error('Request could not be saved. Check your connection or sign in again; your entered details are still on this page.');}if(!response.ok||!data.ok)throw Error(data.error||'Request could not be saved.');location.assign(data.redirect);}).catch(error=>{show(error.message||'Request could not be saved. Check your connection and retry.',true);submit.disabled=false;});
  }
 },true);
 window.addEventListener('pageshow',()=>{submit.disabled=!form.querySelector('input[name="preferred_venue_id"]');update();});
 update();
})();
