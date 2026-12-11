// Single click selects; double click opens. Native links remain keyboard accessible.
let oePointer = '';
document.addEventListener('pointerdown', event=>{if(event.target.closest('[data-oe-row]'))oePointer=event.pointerType;});
document.addEventListener('click',event=>{
 const row=event.target.closest('[data-oe-row]'),link=row?.querySelector('.oe-row-link');if(!link||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey||event.button!==0)return;
 if(event.target.closest('a')&&(event.detail===0||oePointer==='touch'))return;
 if(oePointer==='touch'){location.assign(link.href);return;}event.preventDefault();document.querySelectorAll('[data-oe-row]').forEach(other=>other.classList.toggle('oe-selected-row',other===row));
});
document.addEventListener('dblclick',event=>{const link=event.target.closest('[data-oe-row]')?.querySelector('.oe-row-link');if(!link||event.ctrlKey||event.metaKey||event.shiftKey||event.altKey)return;event.preventDefault();location.assign(link.href);});
const oeFilter = document.querySelector('[data-oe-filter]');
if (oeFilter) {
  oeFilter.querySelector('select[name="rows"]')?.addEventListener('change', () => oeFilter.requestSubmit());
}

// The selected format is a normal authorised GET preview. No download occurs until confirmation.
const oePreview = document.querySelector('[data-oe-report-preview]');
if (oePreview && typeof oePreview.showModal === 'function') {
  const cancel = oePreview.querySelector('[data-oe-preview-cancel]');
  oePreview.removeAttribute('open');
  try { oePreview.showModal(); } catch (_) { oePreview.setAttribute('open', ''); }
  oePreview.addEventListener('cancel', event => {
    event.preventDefault();
    if (cancel) window.location.assign(cancel.href);
  });
}
