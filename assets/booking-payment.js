(() => {
 document.querySelectorAll('.t4y-payment').forEach(root => {
  const form = root.querySelector('form');
  const selection = root.querySelector('[data-t4y-selection]');
  const stage = root.querySelector('[data-t4y-stage]');
  const submit = root.querySelector('[data-t4y-submit]');
  const proceed = root.querySelector('[data-t4y-proceed]');
  const outcome = root.querySelector('[data-t4y-outcome]');
  let expired = false;
  let authorising = false;

  function sync() {
   const method = form.querySelector('input[name=method]:checked')?.value;
   root.querySelectorAll('[data-t4y-provider-panel]').forEach(panel => {
    const active = authorising && panel.dataset.t4yProviderPanel === method;
    panel.hidden = !active;
    panel.querySelectorAll('select').forEach(control => {
     const networkPanel = control.closest('[data-t4y-profile-network]');
     const networkActive = !networkPanel || networkPanel.dataset.t4yProfileNetwork === panel.querySelector('select[name="provider[' + method + ']"]')?.value;
     if (networkPanel) networkPanel.hidden = !networkActive;
     control.disabled = !active || !networkActive;
     control.required = !control.disabled && control.dataset.t4yOptional !== 'true';
    });
   });
   if (proceed) proceed.disabled = expired;
   if (stage) {
    submit.disabled = expired || !authorising;
    const selectedMethod = form.querySelector('input[name=method]:checked')?.value;
    submit.textContent = selectedMethod === 'duitnow_qr' ? submit.dataset.t4yQrLabel : submit.dataset.t4yPayLabel;
   }
  }

  function showStage(active) {
   authorising = active;
   selection.hidden = active;
   stage.hidden = !active;
   sync();
   if (active) {
    const method = form.querySelector('input[name=method]:checked')?.value;
    const provider = root.querySelector('[data-t4y-provider-panel="' + method + '"] select[name="provider[' + method + ']"]');
    const profileLabel = root.querySelector('#t4y-profile-label-' + method);
    if (method === 'card' && provider && profileLabel) profileLabel.htmlFor = 't4y-profile-card-' + provider.value;
    root.querySelector('#t4y-stage-title').focus();
   } else proceed.focus();
  }

  if (stage) {
   proceed.addEventListener('click', () => {
    if (!expired && form.reportValidity()) showStage(true);
   });
   root.querySelector('[data-t4y-back]').addEventListener('click', () => showStage(false));
   form.addEventListener('change', event => {
    if (event.target.matches('select[name^="provider["]') && event.target.name === 'provider[card]') {
     const profileLabel = root.querySelector('#t4y-profile-label-card');
     if (profileLabel) profileLabel.htmlFor = 't4y-profile-card-' + event.target.value;
    }
    sync();
   });
   sync();
  }

  const timer = root.querySelector('[data-t4y-hold]');
  const countdown = timer.querySelector('[data-t4y-countdown]');
  const deadline = performance.now() + Number(timer.dataset.t4yHold) * 1000;
  let interval;
  function tick() {
   const seconds = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
   countdown.textContent = seconds ? `(${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')} remaining)` : '— expired. Reserve again.';
   if (!seconds) {
    expired = true;
    submit.disabled = true;
    if (proceed) proceed.disabled = true;
    clearInterval(interval);
   }
  }
  interval = setInterval(tick, 250);
  tick();

  form.addEventListener('submit', event => {
   if (expired || (stage && !authorising)) {
    event.preventDefault();
    return;
   }
   if (stage) {
    const method = form.querySelector('input[name=method]:checked')?.value;
    const verification = form.querySelector('[name="verification[' + method + ']"]')?.value;
    if (!method || !verification) {
     event.preventDefault();
     return;
    }
    outcome.value = ['bank_declined', 'card_declined', 'pin_rejected', 'qr_declined'].includes(verification) ? 'failed' : 'success';
   }
   submit.disabled = true;
   submit.setAttribute('aria-busy', 'true');
  });
 });
})();
