'use strict';
// Progressive enhancement: the server remains authoritative for quantities and prices.
document.querySelectorAll('[data-booking-editor-quantities]').forEach(root => {
  const form = root.closest('form');
  const save = form?.querySelector('[data-editor-save]');
  const preview = root.querySelector('[data-editor-total]');
  const note = root.querySelector('[data-editor-note]');
  const limit = Number(root.dataset.limit);
  const rows = Array.from(root.querySelectorAll('[data-editor-ticket]')).map(row => ({
    input: row.querySelector('[data-editor-qty]'),
    minus: row.querySelector('[data-editor-minus]'),
    plus: row.querySelector('[data-editor-plus]'),
    cents: Number(row.dataset.unitCents)
  }));
  if (!form || !save || !preview || !note || !rows.length || !Number.isSafeInteger(limit) || limit < 0 || rows.some(r => !r.input || !r.minus || !r.plus || !Number.isSafeInteger(r.cents) || r.cents < 0)) return;
  const money = new Intl.NumberFormat('en-MY', {minimumFractionDigits:2,maximumFractionDigits:2});
  const quantity = r => r.input.valueAsNumber;
  const totalQuantity = () => rows.reduce((sum,r) => sum + quantity(r),0);
  function render() {
    const total = totalQuantity();
    const valid = Number.isSafeInteger(total) && total >= 1 && total <= limit && rows.every(r => Number.isSafeInteger(quantity(r)) && quantity(r) >= 0 && quantity(r) <= Number(r.input.max));
    rows.forEach(r => {
      r.minus.disabled = quantity(r) <= 0 || total <= 1;
      r.plus.disabled = quantity(r) >= Number(r.input.max) || total >= limit;
    });
    const amount = rows.reduce((sum,r) => sum + quantity(r)*r.cents,0);
    preview.textContent = Number.isSafeInteger(amount) && amount >= 0 ? 'RM ' + money.format(amount/100) : '—';
    note.textContent = valid ? root.dataset.unsaved : root.dataset.invalid;
    save.disabled = !valid;
    return valid;
  }
  rows.forEach(r => {
    r.input.readOnly = true;
    r.minus.hidden = r.plus.hidden = false;
    r.minus.addEventListener('click', () => {
      if (quantity(r) > 0 && totalQuantity() > 1) r.input.value = String(quantity(r)-1);
      render();
    });
    r.plus.addEventListener('click', () => {
      if (quantity(r) < Number(r.input.max) && totalQuantity() < limit) r.input.value = String(quantity(r)+1);
      render();
    });
  });
  form.addEventListener('submit', event => { if (!render()) event.preventDefault(); });
  render();
});
