(() => {
  'use strict';
  document.getElementById('va-errors')?.focus();
  document.querySelectorAll('[data-period-form],[data-availability-filter]').forEach(form => {
    const field = name => form.elements.namedItem(name);
    const check = () => {
      const start = field('start_at') || field('from');
      const end = field('end_at') || field('to');
      if (start && end) {
        const invalid=start.value && end.value && (field('end_at') ? end.value <= start.value : end.value < start.value || (Date.parse(end.value)-Date.parse(start.value))/86400000>61);
        end.setCustomValidity(invalid ? (document.getElementById('va-end_at-help')?.textContent || end.getAttribute('data-range-error')) : '');
      }
      const reason = field('reason');
      if (reason) reason.setCustomValidity(!reason.value.trim() || new TextEncoder().encode(reason.value.trim()).length > 255 || /[\x00-\x1f\x7f]/.test(reason.value) ? document.getElementById('va-reason-help').textContent : '');
    };
    form.addEventListener('input', check);
    form.addEventListener('submit', event => {
      if (event.defaultPrevented || event.submitter?.formNoValidate) return;
      if (form.dataset.submitting === '1') { event.preventDefault(); return; }
      check();if (!form.reportValidity()) {event.preventDefault();return;}
      if(event.submitter?.value === 'confirm' && !window.confirm(form.dataset.confirmMessage)){event.preventDefault();return;}
      if(form.hasAttribute('data-period-form')){form.dataset.submitting='1';form.setAttribute('aria-busy','true');}
    });
  });
  window.addEventListener('pageshow',()=>document.querySelectorAll('[data-period-form]').forEach(f=>{delete f.dataset.submitting;f.removeAttribute('aria-busy');}));
  const days=Array.from(document.querySelectorAll('[data-calendar-day]'));
  days.forEach((day,index)=>day.addEventListener('keydown',event=>{const offset={ArrowLeft:-1,ArrowRight:1,ArrowUp:-7,ArrowDown:7}[event.key];if(offset&&days[index+offset]){event.preventDefault();days[index+offset].focus();}}));
})();
