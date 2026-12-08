'use strict';
document.addEventListener('click', event => {
  if (event.target.closest('[data-report-print]')) window.print();
  if (event.target.closest('[data-report-back]')) { if (history.length > 1) history.back(); else location.href='?page=dashboard'; }
});
