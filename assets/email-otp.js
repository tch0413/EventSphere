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

// Staff ID is only needed for the staff recovery option. Server still validates it.
document.addEventListener('DOMContentLoaded', () => {
  const field = document.querySelector('[data-es-staff-field]');
  if (!field) return;
  const input = field.querySelector('input');
  const update = () => { const role = document.querySelector('[name="account_role"]:checked')?.value; const staff = role === 'staff'; field.hidden = !staff; input.required = staff; input.disabled = !staff; const form=field.closest('form'); const submit=form?.querySelector('[type=submit]'); if(submit)submit.disabled=role==='admin'; const email=form?.querySelector('[name=email]'); if(email){email.disabled=role==='admin';email.required=role!=='admin';} };
  document.querySelectorAll('[name="account_role"]').forEach(el => el.addEventListener('change', update)); update();
});
