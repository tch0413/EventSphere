'use strict';
// Each session has its own form. Zero in an unselected category is valid.
document.querySelectorAll('[data-booking-selection]').forEach(status => {
  const form = status.closest('form');
  if (!form) return;
  const button = form.querySelector('button:not([type="button"])');
  const bundle = form.querySelector('select[name="bundle_id"]');
  if (!button || !bundle) return;
  const inputs = Array.from(form.querySelectorAll('input[name^="qty["]')).filter(input => !input.disabled);
  const limit = Number(status.dataset.limit);
  function update() {
    const bundled = bundle.value !== '0';
    // Fixed bundles replace rather than add to category quantities.
    inputs.forEach(input => { input.disabled = bundled; });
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
    const state = invalid ? 'invalid' : total < 1 ? 'empty' : total > limit ? 'over' : 'ready';
    button.disabled = state !== 'ready';
    status.textContent = status.dataset[state];
    return state === 'ready';
  }
  form.addEventListener('input', update);
  form.addEventListener('change', update);
  form.addEventListener('submit', event => { if (!update()) event.preventDefault(); });
  update();
});
