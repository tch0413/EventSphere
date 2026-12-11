'use strict';
// Each session has its own form. Zero in an unselected category is valid.
document.querySelectorAll('[data-booking-selection]').forEach(status => {
  const form = status.closest('form');
  if (!form) return;
  const button = form.querySelector('button:not([type="button"])');
  const bundle = form.querySelector('select[name="bundle_id"]');
  if (!button || !bundle) return;
  const inputs = Array.from(form.querySelectorAll('input[name^="qty["]'));

  const steppers = inputs.map(input => {
    const wrapper = input.closest('[data-selection-stepper]');
    return {input, minus:wrapper?.querySelector('[data-selection-minus]'), plus:wrapper?.querySelector('[data-selection-plus]')};
  }).filter(row => row.minus && row.plus);
  const selectedTotal = () => inputs.reduce((sum,input) => sum + input.valueAsNumber,0);

  function update() {
    const limit=Number(status.dataset.limit);
    const open=status.dataset.opsOpen!=='0';
    const bundled = bundle.value !== '0';
    // Fixed bundles replace rather than add to category quantities.
    inputs.forEach(input => { input.disabled = bundled || !open || (Number(input.max)===0 && input.valueAsNumber===0); });
    let total = 0;
    let invalid = false;
    if (bundled) {
      total = Number(bundle.selectedOptions[0]?.dataset.ticketCount);
      invalid = !Number.isSafeInteger(total) || total < 0;
    } else {
      inputs.forEach(input => {
        const quantity = input.valueAsNumber;
        if (!input.validity.valid || !Number.isSafeInteger(quantity) || quantity < 0 || quantity > Number(input.max)) invalid = true;
        else total += quantity;
      });
    }
    steppers.forEach(({input,minus,plus}) => {
      const quantity = input.valueAsNumber;
      const blocked = bundled || !open || input.disabled;
      minus.disabled = blocked || !Number.isSafeInteger(quantity) || quantity <= 0;
      plus.disabled = blocked || invalid || !Number.isSafeInteger(total) || quantity >= Number(input.max) || total >= limit;
    });
    const state = !open ? 'closed' : invalid ? 'invalid' : total < 1 ? 'empty' : total > limit ? 'over' : 'ready';
    button.disabled = state !== 'ready';
    status.textContent = state==='closed'?'Booking is currently unavailable. Availability updates automatically.':status.dataset[state];
    return state === 'ready';
  }
  steppers.forEach(({input,minus,plus}) => {
    input.readOnly = true;
    minus.hidden = plus.hidden = false;
    minus.addEventListener('click', () => {
      if (!minus.disabled && !input.disabled && input.valueAsNumber > 0) input.value = String(input.valueAsNumber-1);
      update();
    });
    plus.addEventListener('click', () => {
      if (!plus.disabled && !input.disabled && input.valueAsNumber < Number(input.max) && selectedTotal() < Number(status.dataset.limit)) input.value = String(input.valueAsNumber+1);
      update();
    });
  });
  form.addEventListener('input', update);
  form.addEventListener('change', update);
  form.addEventListener('es:availability', update);
  form.addEventListener('submit', event => { if (!update()) event.preventDefault(); });
  update();
});
