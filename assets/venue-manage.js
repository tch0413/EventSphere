/* Native validation remains available without JavaScript; review is server enforced. */
(() => {
  'use strict';
  document.querySelectorAll('[data-venue-form]').forEach(form => {
    function validateText(input) {
      if (!input.matches('input[type="text"],textarea')) return;
      const value = input.value.trim();
      const max = Number(input.getAttribute('maxlength'));
      const invalid = (input.required && !value) ||
        (max && new TextEncoder().encode(value).length > max) || /[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/.test(value);
      input.setCustomValidity(invalid ? (document.getElementById(input.id + '-help')?.textContent || '') : '');
    }
    const summary = document.getElementById('ven-errors');
    if (summary) summary.focus();
    form.addEventListener('input', event => {
      validateText(event.target);
      event.target.removeAttribute('aria-invalid');
    });
    form.addEventListener('submit', event => {
      if (form.dataset.submitting === '1') { event.preventDefault(); return; }
      if (event.submitter?.formNoValidate) return;
      form.querySelectorAll('input[type="text"],textarea').forEach(validateText);
      if (!form.reportValidity()) { event.preventDefault(); return; }
      form.dataset.submitting = '1';
      // Keep the submitter enabled so its step value is included in the request.
      form.setAttribute('aria-busy', 'true');
    });
  });
  window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-venue-form]').forEach(form => {
      delete form.dataset.submitting;
      form.removeAttribute('aria-busy');
    });
  });
})();
