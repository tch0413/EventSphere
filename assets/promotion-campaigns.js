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
    const creatorName = form.querySelector('[name="creator_name"]');
    const fixedOption = type.querySelector('option[value="fixed"]');
    const previewName = form.querySelector('[data-promotion-preview-name]');
    const previewDiscount = form.querySelector('[data-promotion-preview-discount]');
    const previewDescription = form.querySelector('.promotion-preview small');
    const sync = () => {
      const creator = category.value === 'creator';
      if (creator && type.value !== 'percentage') type.value = 'percentage';
      if (creatorFields) creatorFields.hidden = !creator;
      if (creatorName) creatorName.required = creator;
      if (fixedOption) fixedOption.disabled = creator;
      const percent = type.value === 'percentage';
      value.min = percent && category.value === 'creator' ? '3' : percent ? '1' : '0.01';
      value.max = percent
        ? category.value === 'creator' ? '5' : '10'
        : '99999999.99';
      value.step = percent ? '0.01' : '0.01';
      if (previewName) previewName.textContent = name.value.trim() || 'Campaign name';
      if (previewDiscount) previewDiscount.textContent = percent
        ? `${value.value || '0'}% discount`
        : `RM ${Number(value.value || 0).toFixed(2)} discount`;
      if (previewDescription) previewDescription.textContent = description.value.trim() || 'Your campaign description will appear here.';
    };
    [type, category, value, name, description].forEach((input) => input.addEventListener('input', sync));
    [type, category].forEach((input) => input.addEventListener('change', sync));
    form.addEventListener('submit', (event) => {
      const start = form.querySelector('[name="starts_at"]').value;
      const end = form.querySelector('[name="ends_at"]').value;
      if (start && end && start >= end) {
        event.preventDefault();
        form.querySelector('[name="ends_at"]').setCustomValidity('End time must be later than start time.');
        form.querySelector('[name="ends_at"]').reportValidity();
      }
    });
    const startInput = form.querySelector('[name="starts_at"]');
    const endInput = form.querySelector('[name="ends_at"]');
    [startInput, endInput].forEach((input) => input.addEventListener('input', () => endInput.setCustomValidity('')));
    sync();
  });
})();
