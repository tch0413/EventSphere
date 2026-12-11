(() => {
 'use strict';
 // Display-only viewer. Never create a payment challenge, submit a form or change a hold.
 if (document.body.classList.contains('es-ticket-print') || document.querySelector('[data-es-qr-viewer]')) return;
 const sources = [...document.querySelectorAll('canvas[data-es-qr-enlarge]')];
 if (!sources.length || typeof HTMLDialogElement === 'undefined' || typeof HTMLDialogElement.prototype.showModal !== 'function') return;
 const dialog = document.createElement('dialog');
 dialog.className = 'es-qr-viewer'; dialog.setAttribute('data-es-qr-viewer','');
 const heading = document.createElement('div'); heading.className = 'es-qr-viewer-heading';
 const title = document.createElement('strong'); title.id = 'es-qr-viewer-title'; dialog.setAttribute('aria-labelledby',title.id);
 const close = document.createElement('button'); close.type = 'button'; close.className = 'es-qr-viewer-close'; close.textContent = '×'; close.autofocus = true;
 heading.append(title,close);
 const content = document.createElement('div'); content.className = 'es-qr-viewer-content';
 const timer = document.createElement('p'); timer.className = 'es-qr-viewer-timer';
 const status = document.createElement('p'); status.className = 'es-qr-viewer-status'; status.setAttribute('role','status');
 dialog.append(heading,content,timer,status); document.body.append(dialog);
 let active = null, observer = null;
 const available = canvas => !canvas.hidden && !canvas.closest('[hidden], details:not([open])') && canvas.width > 0 && canvas.height > 0;
 function reset() {
  observer?.disconnect(); observer = null;
  const source = active; active = null; content.replaceChildren(); timer.textContent = ''; status.textContent = '';
  if(source && available(source)) source.focus({preventScroll:true});
 }
 function open(source) {
  if(dialog.open || !available(source)) return;
  const payment = source.closest('[data-es-qr-frame]');
  const countdown = source.closest('.t4y-pay-qr')?.querySelector('[data-t4y-qr-countdown]');
  const copy = document.createElement('canvas');
  // Integer upscaling preserves exact QR modules. No re-encoding, no new challenge.
  copy.width = source.width * 3; copy.height = source.height * 3;
  const ctx = copy.getContext('2d'); if(!ctx) return;
  ctx.imageSmoothingEnabled = false; ctx.drawImage(source,0,0,copy.width,copy.height);
  copy.setAttribute('role','img'); copy.setAttribute('aria-label',source.dataset.esQrDescription || source.dataset.esQrEnlarge);
  title.textContent = source.dataset.esQrTitle || source.dataset.esQrDescription || source.dataset.esQrEnlarge; close.setAttribute('aria-label',source.dataset.esQrClose || 'Close');
  if(payment) {
   const frame = payment.cloneNode(true); frame.removeAttribute('data-es-qr-frame'); frame.classList.add('es-qr-large-frame');
   frame.querySelector('canvas').replaceWith(copy); frame.querySelector('.es-qr-hint')?.remove();
   content.append(frame);
  } else { content.append(copy); }
  active = source;
  function invalidate() {
   // Remove the enlarged bitmap immediately if the original becomes invalid.
   content.replaceChildren(); timer.textContent = ''; status.textContent = source.dataset.esQrUnavailable || source.dataset.esQrDescription || '';
   observer?.disconnect(); observer = null;
  }
  function update(records = []) {
   if(!available(source) || records.some(r => r.target===source && r.attributeName==='hidden' && r.oldValue===null)) { invalidate(); return; }
   if(countdown) timer.textContent = countdown.parentElement.textContent.trim();
  }
  update();
  observer = new MutationObserver(update);
  observer.observe(source,{attributes:true,attributeFilter:['hidden'],attributeOldValue:true});
  // Watch hidden payment stage or closed booking details, not the entire page.
  const stage = source.closest('[data-t4y-stage]'); const panel = source.closest('[data-t4y-provider-panel]'); const details = source.closest('details');
  if(stage) observer.observe(stage,{attributes:true,attributeFilter:['hidden']});
  if(panel) observer.observe(panel,{attributes:true,attributeFilter:['hidden']});
  if(details) observer.observe(details,{attributes:true,attributeFilter:['open']});
  if(countdown) observer.observe(countdown,{childList:true,characterData:true,subtree:true});
  dialog.showModal();
 }
 for(const source of sources) {
  source.dataset.esQrDescription = source.getAttribute('aria-label') || '';
  source.setAttribute('role','button'); source.setAttribute('tabindex','0');
  source.setAttribute('aria-label',`${source.dataset.esQrEnlarge} — ${source.dataset.esQrDescription}`);
  source.setAttribute('aria-haspopup','dialog');
  source.addEventListener('click',()=>open(source));
  source.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();open(source);}});
 }
 close.addEventListener('click',()=>dialog.close());
 dialog.addEventListener('click',event=>{
  if(event.target!==dialog)return;
  const r=dialog.getBoundingClientRect();
  if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)dialog.close();
 });
 dialog.addEventListener('close',reset);
 window.addEventListener('pagehide',()=>{if(dialog.open)dialog.close();});
})();
