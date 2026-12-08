/* Progressive enhancement for the operational venue directory only. */
(() => {
  const directory = document.querySelector('.ven-directory');
  const form = directory?.querySelector('form.ven-filters');
  const level = form?.querySelector('select[name="level"]');
  if (!form || !level) return;
  let levelChanged = false;
  form.addEventListener('submit', () => {
    if (!levelChanged && level.value === '') return;
    const marker = document.createElement('input');
    marker.type = 'hidden';
    marker.name = 'venue_jump';
    marker.value = '1';
    form.append(marker);
  });
  level.addEventListener('change', () => {
    levelChanged = true;
    form.requestSubmit();
  });
  const url = new URL(window.location.href);
  if (url.searchParams.get('venue_jump') !== '1') return;
  // Consume the one-shot marker so refresh/back does not restart the animation.
  url.searchParams.delete('venue_jump');
  history.replaceState(history.state, '', url);
  const results = directory.querySelector('#venue-results');
  if (!results) return;
  const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  requestAnimationFrame(() => {
    results.focus({preventScroll: true});
    results.scrollIntoView({behavior: reduced ? 'instant' : 'smooth', block: 'start'});
  });
})();
