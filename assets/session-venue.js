// Client guidance only; the server validates the event/venue relationship under locks.
(() => {
  'use strict';
  for (const group of document.querySelectorAll('[data-session-venue-map]')) {
    const venues = JSON.parse(group.dataset.sessionVenueMap);
    const layouts = JSON.parse(group.dataset.sessionLayoutMap);
    const event = group.querySelector('[name="event_id"]');
    const venue = group.querySelector('[name="venue_id"]');
    const layout = group.querySelector('[name="layout_id"]');
    if (!event || !venue || !layout) continue;
    const sync = () => {
      const assigned = String(venues[event.value] ?? '');
      for (const opt of venue.options) opt.disabled = opt.value !== assigned;
      venue.value = assigned;
      venue.required = true;
      for (const opt of layout.options) {
        opt.disabled = opt.value !== '0' && String(layouts[opt.value]) !== assigned;
        opt.hidden = opt.disabled;
      }
      if (!layout.value || layout.selectedOptions[0]?.disabled) layout.value = '0';
    };
    event.addEventListener('change', sync);
    sync();
  }
})();
