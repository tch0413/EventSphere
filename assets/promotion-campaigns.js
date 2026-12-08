(() => {
  'use strict';
  document.querySelectorAll('input[name="action"][value="promo_create"],input[name="action"][value="promo_update"]').forEach((action) => {
    const form = action.closest('form');
    if (!form) return;
    const type = form.querySelector('[name="type"]');
    const category = form.querySelector('[name="campaign_category"]');
    const value = form.querySelector('[name="value"]');
    const name = form.querySelector('[name="label"]');
    const description = form.querySelector('[name="description"]');
    const creatorFields = form.querySelector('[data-creator-fields]');
    const earlyBirdFields = form.querySelector('[data-early-bird-fields]');
    const earlyBirdDeadline = form.querySelector('[name="booking_deadline"]');
    const applicationMode = form.querySelector('[name="application_mode"]');
    const creatorName = form.querySelector('[name="creator_name"]');
    const fixedOption = type.querySelector('option[value="fixed"]');
    const manualOption = applicationMode.querySelector('option[value="manual"]');
    const code = form.querySelector('[name="code"]');
    const startInput = form.querySelector('[name="starts_at"]');
    const endInput = form.querySelector('[name="ends_at"]');
    const previewName = form.querySelector('[data-promotion-preview-name]');
    const previewDiscount = form.querySelector('[data-promotion-preview-discount]');
    const previewDescription = form.querySelector('[data-promotion-preview-description]');
    const sync = () => {
      const creator = category.value === 'creator';
      const earlyBird = category.value === 'early_bird';
      if ((creator || earlyBird) && type.value !== 'percentage') type.value = 'percentage';
      if (creatorFields) creatorFields.hidden = !creator;
      if (earlyBirdFields) earlyBirdFields.hidden = !earlyBird;
      if (creatorName) creatorName.required = creator;
      if (earlyBirdDeadline) earlyBirdDeadline.required = earlyBird;
      if (code && !form.querySelector('[name="action"][value="promo_update"]')) code.required = !earlyBird;
      if (fixedOption) fixedOption.disabled = creator || earlyBird;
      if (manualOption) manualOption.disabled = earlyBird;
      if (earlyBird && applicationMode.value !== 'automatic') applicationMode.value = 'automatic';
      const percent = type.value === 'percentage';
      value.min = percent && creator ? '3' : percent && earlyBird ? '5' : percent ? '1' : '0.01';
      value.max = percent
        ? creator ? '5' : '10'
        : '99999999.99';
      value.step = percent ? '0.01' : '0.01';
      if (previewName) previewName.textContent = name.value.trim() || previewName.dataset.placeholder || 'Campaign name';
      if (previewDiscount) previewDiscount.textContent = percent
        ? `${value.value || '0'}% ${previewDiscount.dataset.discountLabel || 'discount'}`
        : `RM ${Number(value.value || 0).toFixed(2)} ${previewDiscount.dataset.discountLabel || 'discount'}`;
      if (previewDescription) previewDescription.textContent = description.value.trim() || previewDescription.dataset.placeholder || 'Your campaign description will appear here.';
    };
    [type, category, value, name, description].forEach((input) => input.addEventListener('input', sync));
    [type, category].forEach((input) => input.addEventListener('change', sync));
    form.addEventListener('submit', (event) => {
      const start = startInput.value;
      const end = endInput.value;
      if (start && end && start >= end) {
        event.preventDefault();
        endInput.setCustomValidity('End time must be later than start time.');
        endInput.reportValidity();
      } else if (category.value === 'early_bird') {
        const deadline = earlyBirdDeadline.value;
        if (!(deadline > start && deadline <= end)) {
          event.preventDefault();
          earlyBirdDeadline.setCustomValidity('Booking deadline must fall after the start and no later than the end of validity.');
          earlyBirdDeadline.reportValidity();
        }
      }
    });
    [startInput, endInput].forEach((input) => input.addEventListener('input', () => endInput.setCustomValidity('')));
    [startInput, endInput, earlyBirdDeadline].forEach((input) => input.addEventListener('input', () => earlyBirdDeadline.setCustomValidity('')));
    sync();
  });
})();
