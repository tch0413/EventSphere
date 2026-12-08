document.addEventListener('click', function (event) {
  const button = event.target.closest('[data-care-policy-toggle]');
  if (!button) return;
  const row = document.getElementById(button.dataset.carePolicyToggle);
  if (!row) return;
  row.hidden = !row.hidden;
  button.setAttribute('aria-expanded', String(!row.hidden));
});

// Dismiss the compact tools menu without interfering with normal case actions.
document.addEventListener('click', function (event) {
  document.querySelectorAll('.care-tools[open]').forEach(function (menu) {
    if (!menu.contains(event.target)) menu.open = false;
  });
});
document.addEventListener('keydown', function (event) {
  if (event.key !== 'Escape') return;
  const menu = event.target.closest('.care-tools[open]');
  if (!menu) return;
  menu.open = false;
  menu.querySelector('summary').focus();
});
