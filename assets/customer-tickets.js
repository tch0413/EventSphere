(() => {
 'use strict';
 function draw(root) {
  root.querySelectorAll('canvas[data-admission-qr]').forEach(canvas => {
   if(root===document && (canvas.closest('dialog') || canvas.closest('details:not([open])')))return;
   try { window.eventSphereDrawAdmissionQr(canvas, canvas.dataset.admissionQr); canvas.hidden=false; }
   catch (_) { canvas.hidden = true; }
  });
 }
 draw(document);
 const printButton=document.querySelector('[data-ticket-print]');
 function preparePrint(){
  draw(document);
  if(!printButton)return true;
  for(const canvas of document.querySelectorAll('canvas[data-admission-qr]')){
   if(canvas.hidden)return false;
   let image=canvas.parentElement.querySelector('img.es-ticket-print-qr');
   if(!image){image=document.createElement('img');image.className='es-ticket-print-qr';image.alt=canvas.getAttribute('aria-label')||'Admission QR';canvas.after(image);}
   image.src=canvas.toDataURL('image/png');
  }
  return true;
 }
 if(printButton){printButton.disabled=!preparePrint();if(printButton.disabled){const warning=document.createElement('p');warning.textContent='The admission QR could not be rendered. Refresh before printing.';printButton.parentElement.after(warning);}}

 document.addEventListener('toggle', event => {
  const details=event.target;
  if(!details.matches?.('[data-booking-tickets]') || !details.open)return;
  document.querySelectorAll('[data-booking-tickets][open]').forEach(other=>{if(other!==details)other.open=false;});
  draw(details);
 }, true);
 document.addEventListener('click', async event => {
  const expand=event.target.closest('[data-ticket-expand]');
  if(expand){const dialog=document.getElementById(expand.dataset.ticketExpand);if(dialog && typeof dialog.showModal==='function'){dialog.showModal();draw(dialog);}return;}
  const close=event.target.closest('[data-ticket-close]');if(close){close.closest('dialog')?.close();return;}
  const copy=event.target.closest('[data-ticket-copy]');
  if(copy){try{await navigator.clipboard.writeText(copy.dataset.ticketCopy);copy.textContent=copy.dataset.copied;}catch(_){const code=copy.closest('.es-receipt-code,.es-ticket-manual')?.querySelector('code');if(code){const range=document.createRange();range.selectNodeContents(code);const selection=window.getSelection();selection.removeAllRanges();selection.addRange(range);}}return;}
  if(event.target.closest('[data-ticket-print]')){if(!preparePrint())return;await Promise.all([...document.querySelectorAll('.es-ticket-print-qr')].map(img=>img.decode().catch(()=>{})));if(document.fonts)await document.fonts.ready;window.print();}
 });
})();
