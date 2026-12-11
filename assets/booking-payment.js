(() => {
 document.querySelectorAll('.t4y-payment').forEach(root => {
  const form = root.querySelector('form');
  const selection = root.querySelector('[data-t4y-selection]');
  const stage = root.querySelector('[data-t4y-stage]');
  const submit = root.querySelector('[data-t4y-submit]');
  const proceed = root.querySelector('[data-t4y-proceed]');
  let expired = false;
  let authorising = false;
  let submitting = false;
  const qrCanvas = root.querySelector('[data-t4y-qr-canvas]');
  const qrToken = root.querySelector('[data-t4y-qr-token]');
  const qrRefresh = root.querySelector('[data-t4y-qr-refresh]');
  const qrCountdown = root.querySelector('[data-t4y-qr-countdown]');
  const qrStatus = root.querySelector('[data-t4y-qr-status]');
  let qrDeadline = 0, qrGeneration = 0, qrLoading = false;
  function qrActive() {
   return !!qrToken && authorising && form.querySelector('input[name=method]:checked')?.value === 'duitnow_qr';
  }
  function clearQr() {
   qrGeneration++; qrLoading = false; qrDeadline = 0;
   if (!qrToken) return;
   qrToken.value = ''; qrCanvas.hidden = true; qrCountdown.textContent = '--:--'; qrStatus.textContent = '';
  }
  async function refreshQr() {
   if (!qrActive() || expired || submitting || qrLoading) return;
   clearQr(); const generation = qrGeneration; qrLoading = true;
   qrStatus.textContent = qrStatus.dataset.loading; sync();
   const data = new FormData();
   for (const name of ['csrf', 'order_id', 'checkout_version']) data.set(name, form.elements.namedItem(name).value);
   data.set('action', 'pay'); data.set('demo_qr_refresh', '1');
   const started = performance.now();
   const finishLoading=window.esLoading?.begin()||(()=>{});
   try {
    const response = await fetch(form.action || location.href, {method:'POST', body:data, credentials:'same-origin', cache:'no-store'});
    if (!response.ok) throw new Error('QR request failed');
    const challenge = await response.json();
    if (generation !== qrGeneration || !qrActive() || expired || submitting) return;
    if (!/^[a-f0-9]{32}$/.test(challenge.token) || !Number.isInteger(challenge.seconds) || challenge.seconds < 1 || challenge.seconds > 300) throw new Error('Invalid QR challenge');
    qrDeadline = Math.min(deadline, started + challenge.seconds * 1000);
    if (qrDeadline <= performance.now()) throw new Error('QR expired');
    window.eventSphereDrawDemoQr(qrCanvas, 'EVENTSPHERE-DEMO-NONPAYABLE:' + challenge.token);
    qrCanvas.hidden = false; qrToken.value = challenge.token; qrStatus.textContent = '';
   } catch (error) {
    if (generation !== qrGeneration || !qrActive() || expired || submitting) return;
    qrDeadline = 0; qrToken.value = ''; qrCanvas.hidden = true; qrStatus.textContent = qrStatus.dataset.error;
   } finally {
    finishLoading();
    if (generation === qrGeneration) { qrLoading = false; sync(); }
   }
  }

  function sync() {
   const method = form.querySelector('input[name=method]:checked')?.value;
   root.querySelectorAll('[data-t4y-provider-panel]').forEach(panel => {
    const active = authorising && panel.dataset.t4yProviderPanel === method;
    panel.hidden = !active;
    panel.querySelectorAll('select, input').forEach(control => {
     control.disabled = !active;
     control.required = active && control.type !== 'hidden';
    });
   });
   if (proceed) proceed.disabled = expired || submitting;
   const back = root.querySelector('[data-t4y-back]');
   if (back) back.disabled = submitting;
   root.querySelectorAll('[data-t4y-step]').forEach(step => {
    if (step.dataset.t4yStep === (authorising ? 'details' : 'method')) step.setAttribute('aria-current', 'step');
    else step.removeAttribute('aria-current');
   });
   if (stage) {
    submit.disabled = expired || submitting || !authorising || (qrActive() && (qrLoading || !qrToken.value || qrDeadline <= performance.now()));
    if (qrRefresh) qrRefresh.disabled = expired || submitting || qrLoading;
    const selectedMethod = form.querySelector('input[name=method]:checked')?.value;
    submit.textContent = selectedMethod === 'duitnow_qr' ? submit.dataset.t4yQrLabel : submit.dataset.t4yPayLabel;
   }
  }

  function showStage(active) {
   if (submitting) return;
   clearQr();
   authorising = active;
   selection.hidden = active;
   stage.hidden = !active;
   sync();
   if (active) {
    root.querySelector('#t4y-stage-title').focus();
    if (qrActive()) refreshQr();
   } else proceed.focus();
  }

  if (stage) {
   proceed.addEventListener('click', () => {
    if (!expired && form.reportValidity()) showStage(true);
   });
   root.querySelector('[data-t4y-back]').addEventListener('click', () => showStage(false));
   form.addEventListener('change', sync);
   if (qrRefresh) qrRefresh.addEventListener('click', refreshQr);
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
    expired = true; clearQr(); sync();
    submit.disabled = true;
    if (proceed) proceed.disabled = true;
    clearInterval(interval);
   } else if (qrActive() && qrDeadline && !submitting) {
    const qrSeconds = Math.max(0, Math.ceil((qrDeadline - performance.now()) / 1000));
    qrCountdown.textContent = `${String(Math.floor(qrSeconds / 60)).padStart(2, '0')}:${String(qrSeconds % 60).padStart(2, '0')}`;
    if (!qrSeconds) refreshQr();
   }
  }
  interval = setInterval(tick, 250);
  tick();

  form.addEventListener('submit', event => {
   if (expired || submitting || (stage && !authorising) || (qrActive() && (qrLoading || !qrToken.value || qrDeadline <= performance.now()))) {
    event.preventDefault();
    return;
   }
   submitting = true;
   sync();
   submit.disabled = true;
   if (qrRefresh) qrRefresh.disabled = true;
   submit.setAttribute('aria-busy', 'true');
  });
 });
})();
