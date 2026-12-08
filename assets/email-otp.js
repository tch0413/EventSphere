'use strict';
(() => {
 const fmt = n => `${String(Math.floor(n / 60)).padStart(2, '0')}:${String(n % 60).padStart(2, '0')}`;
 const timers = [];
 document.querySelectorAll('[data-es-otp-toggle]').forEach(button => {
  const input = document.getElementById(button.dataset.esOtpToggle);
  if (!input) return;
  button.addEventListener('click', () => {
   const show = input.type === 'password'; input.type = show ? 'text' : 'password';
   button.setAttribute('aria-pressed', String(show)); button.textContent = show ? button.dataset.hide : button.dataset.show;
  });
 });
 document.querySelectorAll('[data-es-otp-expiry]').forEach(el => {
  const end = Date.now() + Math.max(0, Number(el.dataset.esOtpExpiry)) * 1000;
  const clock = el.querySelector('[data-es-otp-clock]');
  if (clock) timers.push(() => { clock.textContent = fmt(Math.max(0, Math.ceil((end - Date.now()) / 1000))); });
 });
 document.querySelectorAll('button[data-es-otp-wait]').forEach(el => {
  const end = Date.now() + Math.max(0, Number(el.dataset.esOtpWait)) * 1000;
  const clock = el.querySelector('[data-es-otp-wait-clock]');
  timers.push(() => { const n = Math.max(0, Math.ceil((end - Date.now()) / 1000)); el.disabled = n > 0; if (clock) clock.textContent = n ? `(${fmt(n)})` : ''; });
 });
 const tick = () => timers.forEach(fn => fn()); tick(); if (timers.length) setInterval(tick, 1000);
})();
