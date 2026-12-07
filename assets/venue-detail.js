/* A checked period is a snapshot. Changed inputs require a new check. */
(function () {
  const form = document.querySelector('[data-vd-filter]');
  if (!form) return;
  const request = document.querySelector('[data-vd-request]');
  const start = form.querySelector('[name="vd_start"]');
  const month = form.querySelector('[name="vd_month"]');
  form.addEventListener('input', function () {
    if (request && request.tagName === 'A') {
      const disabled = document.createElement('button');
      disabled.type = 'button'; disabled.disabled = true;
      disabled.className = request.className; disabled.textContent = request.textContent;
      request.replaceWith(disabled);
    }
  });
  form.addEventListener('submit', function () {
    if (start && month && start.value) month.value = start.value.slice(0, 7);
  });
}());
