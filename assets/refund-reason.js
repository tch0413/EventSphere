// Progressive enhancement: PHP remains authoritative for reasons, confirmation and policy tiers.
(() => {
  const reason = document.getElementById('refund-reason-type');
  const details = document.getElementById('refund-reason');
  const label = document.getElementById('refund-reason-label');
  if (reason && details && label) {
    const update = () => {
      const required = reason.value === 'other';
      details.required = required;
      label.textContent = required ? reason.dataset.requiredLabel : reason.dataset.optionalLabel;
      details.setCustomValidity(required && !details.value.trim() ? reason.dataset.otherError : '');
    };
    reason.addEventListener('change', update);
    details.addEventListener('input', update);
    window.addEventListener('pageshow', update);
    update();
  }
  // Serialize visual rows into the unchanged policy_publish tiers field.
  document.querySelectorAll('[data-refund-tiers]').forEach(root => {
    const source = root.querySelector('textarea[name="tiers"]');
    const enhanced = root.querySelector('[data-tier-enhanced]');
    const rows = root.querySelector('[data-tier-rows]');
    const preview = root.querySelector('[data-tier-preview]');
    const error = root.querySelector('[data-tier-error]');
    const form = root.closest('form');
    if (!source || !enhanced || !rows || !preview || !error || !form) return;
    const initial = source.value.split(/[,;\n]+/).filter(x => x.trim()).map(x => x.trim().split(/[:=]/).map(y => y.trim()));
    if (!initial.length || initial.some(x => x.length !== 2)) return;
    const sync = () => {
      const inputs = Array.from(rows.children).map(row => [...row.querySelectorAll('input')].map(input => input.value.trim()));
      const keys = inputs.map(([d]) => Number(d));
      const valid = inputs.length > 0 && inputs.every(([d,r]) => /^\d{1,5}$/.test(d) && /^\d{1,3}(?:\.\d{1,2})?$/.test(r) && Number(r) <= 100) && new Set(keys).size === keys.length && keys.includes(0);
      const serialized = inputs.map(([d,r]) => `${d}=${r}`).join('; ');
      const message = !valid ? root.dataset.invalid : serialized.length > 800 ? root.dataset.tooLong : '';
      source.value = serialized;
      error.textContent = message;
      preview.textContent = message ? '' : inputs.sort((a,b)=>Number(b[0])-Number(a[0])).map(([d,r])=>`${d} ${root.dataset.days} → ${r}%`).join(' · ');
      return !message;
    };
    const add = (day='',rate='') => {
      const row = document.createElement('div'); row.className = 'refund-tier-row';
      for (const [text,value,max,step] of [[root.dataset.days,day,99999,1],[root.dataset.rate,rate,100,0.01]]) {
        const field = document.createElement('label'); field.textContent = text;
        const input = document.createElement('input'); input.type='number'; input.className='form-control'; input.min='0'; input.max=String(max); input.step=String(step); input.required=true; input.value=value;
        field.append(input); row.append(field); input.addEventListener('input', sync);
      }
      const remove = document.createElement('button'); remove.type='button'; remove.className='btn btn-outline-secondary'; remove.textContent=root.dataset.remove;
      remove.addEventListener('click',()=>{row.remove();sync();}); row.append(remove); rows.append(row);
    };
    initial.forEach(([d,r])=>add(d,r));
    root.querySelector('[data-tier-add]').addEventListener('click',()=>{add();sync();rows.lastElementChild.querySelector('input').focus();});
    form.addEventListener('submit',event=>{if(!sync()){event.preventDefault();error.setAttribute('tabindex','-1');error.focus();}});
    source.parentElement.hidden=true; enhanced.hidden=false; sync();
  });
  document.querySelectorAll('[data-refund-print]').forEach(button => button.addEventListener('click', () => {
    document.body.classList.add('refund-printing');
    try { window.print(); } finally { document.body.classList.remove('refund-printing'); }
  }));
})();

// V6 same-booking multi-ticket selection. Server independently revalidates every quote.
(() => {
  document.querySelectorAll('[data-refund-batch]').forEach(root => {
    const boxes = [...root.querySelectorAll('input[name="refund_tickets[]"]:not(:disabled)')];
    const all = root.querySelector('[data-refund-select-all]');
    const total = root.querySelector('[data-refund-total]');
    const wrap = root.querySelector('[data-refund-total-wrap]');
    const form = root.closest('form');
    if (!boxes.length || !form || !total || !wrap) return;
    const update = () => {
      const selected = boxes.filter(x => x.checked);
      total.textContent = 'RM ' + (selected.reduce((sum, x) => sum + Number(x.dataset.quote), 0) / 100).toFixed(2);
      if (all) { all.checked = selected.length === boxes.length; all.indeterminate = selected.length > 0 && selected.length < boxes.length; }
      boxes[0].setCustomValidity(selected.length ? '' : root.dataset.empty);
    };
    wrap.hidden = false;
    if (all) { all.closest('[data-refund-select-all-wrap]').hidden = false; all.addEventListener('change', () => { boxes.forEach(x => { x.checked = all.checked; }); update(); }); }
    boxes.forEach(x => x.addEventListener('change', update));
    window.addEventListener('pageshow', update);
    update();
  });
})();
