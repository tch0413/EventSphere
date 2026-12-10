(() => {
 document.querySelectorAll('[data-checkout-discounts]').forEach(root => {
  const form = root.querySelector('form[action]') || root.querySelector('form');
  if (!form) return;
  const radios = [...form.querySelectorAll('input[name="discount_choice"][type="radio"]')];
  const pointControls = form.querySelector('[data-points-controls]');
  const codeControls = form.querySelector('[data-code-controls]');
  const slider = form.querySelector('[data-points-slider]');
  const pointsInput = form.querySelector('[data-points-number]');
  const maximumButton = form.querySelector('[data-use-max]');
  const savingsOutput = root.querySelector('[data-preview-savings]');
  const pointsOutput = root.querySelector('[data-preview-points]');
  const totalOutput = root.querySelector('[data-preview-total]');
  const applyButton = form.querySelector('button[type="submit"]');
  const subtotal = Number(root.dataset.subtotalCents) || 0;
  const fees = Number(root.dataset.feeCents) || 0;
  const balance = Number(root.dataset.pointsBalance) || 0;
  const template = root.dataset.currencyFormat || 'RM 0.00';
  const amountPattern = /[\d,]+\.\d{2}/;

  function money(cents) {
   const amount = Math.max(0, cents) / 100;
   const value = new Intl.NumberFormat('en-MY', {minimumFractionDigits: 2, maximumFractionDigits: 2}).format(amount);
   return template.replace(amountPattern, value);
  }

  function selectedRadio() {
   return radios.find(radio => radio.checked) || form.querySelector('input[name="discount_choice"][type="hidden"]');
  }

  function updatePreview() {
   const selected = selectedRadio();
   let discount = selected ? Number(selected.dataset.discountCents) || 0 : 0;
   let usedPoints = 0;
   if (selected && selected.hasAttribute('data-points-option') && pointsInput) {
    const raw = pointsInput.value.trim();
    const points = Number(raw);
    const maximum = Number(pointsInput.max);
    if (raw !== '' && Number.isInteger(points) && points >= 1 && points <= maximum) {
     usedPoints = points;
     discount = Math.min(Math.round(points * Number(selected.dataset.rate) * 100), Math.floor(subtotal / 10));
    } else discount = 0;
   }
   if (savingsOutput) savingsOutput.textContent = money(discount);
   if (pointsOutput) pointsOutput.textContent = new Intl.NumberFormat().format(Math.max(0, balance - usedPoints));
   if (totalOutput) totalOutput.textContent = money(subtotal - discount + fees);
  }

  function sync() {
   const selected = selectedRadio();
   const usePoints = !!selected && selected.hasAttribute('data-points-option');
   const useCode = !!selected && selected.hasAttribute('data-code-option');
   if (pointControls) pointControls.hidden = !usePoints;
   if (slider) slider.disabled = !usePoints;
   if (pointsInput) {
    pointsInput.disabled = !usePoints;
    pointsInput.required = usePoints;
   }
   if (maximumButton) maximumButton.disabled = !usePoints;
   if (codeControls) codeControls.hidden = !useCode;
   const codeInput = codeControls ? codeControls.querySelector('input[name="promo_code"]') : null;
   if (codeInput) {
    codeInput.disabled = !useCode;
    codeInput.required = useCode;
   }
   radios.forEach(radio => {
    const card = radio.closest('.checkout-discount-option');
    if (card) card.classList.toggle('is-selected', radio.checked);
   });
   if (applyButton) applyButton.disabled = !selected;
   updatePreview();
  }

  if (slider && pointsInput) {
   slider.addEventListener('input', () => {
    pointsInput.value = slider.value;
    updatePreview();
   });
   pointsInput.addEventListener('input', () => {
    if (pointsInput.value === '') {
     updatePreview();
     return;
    }
    const number = Number(pointsInput.value);
    if (Number.isInteger(number)) {
     const bounded = Math.min(Number(slider.max), Math.max(Number(slider.min), number));
     slider.value = String(bounded);
     pointsInput.value = String(bounded);
    }
    updatePreview();
   });
   if (maximumButton) maximumButton.addEventListener('click', () => {
    slider.value = slider.max;
    pointsInput.value = slider.max;
    updatePreview();
   });
  }
  radios.forEach(radio => radio.addEventListener('change', sync));
  sync();
 });
})();
