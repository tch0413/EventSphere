(() => {
 document.querySelectorAll('.t4y-payment').forEach(root => {
  const form = root.querySelector('form');
  const selection = root.querySelector('[data-t4y-selection]');
  const stage = root.querySelector('[data-t4y-stage]');
  const submit = root.querySelector('[data-t4y-submit]');
  const proceed = root.querySelector('[data-t4y-proceed]');
  const dialog = root.querySelector('[data-t4y-confirm]');
  const unsaved = root.querySelector('[data-t4y-unsaved]');
  const dirty = () => Array.from(document.querySelectorAll('[data-editor-qty]')).some(input => input.value !== input.defaultValue);
  const closeConfirm = () => { if (dialog?.open) dialog.close(); };
  let expired = false;
  let authorising = false;
  let submitting = false;
  let checking = false, resultState = '';
  const results = root.querySelector('[data-t4y-results]');
  const attempt = form.elements.namedItem('attempt_key');
  const version = form.elements.namedItem('checkout_version');
  const orderId = form.elements.namedItem('order_id').value;
  const storageKey = 'es-payment-recovery:' + orderId;
  const checkoutUrl = new URL(location.href); checkoutUrl.hash = '';
  checkoutUrl.search = new URLSearchParams({page:'booking',order_id:orderId}).toString();
  const storage = {
   read() { try { const value=JSON.parse(sessionStorage.getItem(storageKey)); return /^[a-f0-9]{32}$/.test(value?.key||'') && /^[a-f0-9]{64}$/.test(value?.version||'') ? value : null; } catch (_) { return null; } },
   write() { try { sessionStorage.setItem(storageKey, JSON.stringify({key:attempt.value,version:version.value})); } catch (_) {} },
   clear() { try { sessionStorage.removeItem(storageKey); } catch (_) {} }
  };
  let recoveryMarker = null;
  let recordedFailure = results?.dataset.initialState === 'failed';
  // Only a non-secret attempt key and checkout fingerprint survive a reload; no demo identity is stored.
  const qrCanvas = root.querySelector('[data-t4y-qr-canvas]');
  const qrToken = root.querySelector('[data-t4y-qr-token]');
  const qrRefresh = root.querySelector('[data-t4y-qr-refresh]');
  const qrCountdown = root.querySelector('[data-t4y-qr-countdown]');
  const qrStatus = root.querySelector('[data-t4y-qr-status]');
  let qrDeadline = 0, qrGeneration = 0, qrLoading = false;
  function qrActive() {
   return !!qrToken && !resultState && authorising && form.querySelector('input[name=method]:checked')?.value === 'duitnow_qr';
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
    // The hidden input named action shadows HTMLFormElement.action. Use the current booking URL.
    const target = new URL(location.href); target.hash = '';
    const response = await fetch(target.href, {method:'POST', body:data, credentials:'same-origin', cache:'no-store'});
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
   const hasChanges = dirty();
   if (unsaved) unsaved.hidden = !hasChanges;
   if (hasChanges) closeConfirm();
   if (proceed) proceed.disabled = expired || submitting || checking || !!resultState || hasChanges;
   const back = root.querySelector('[data-t4y-back]');
   if (back) back.disabled = submitting;
   root.querySelectorAll('[data-t4y-step]').forEach(step => {
    if (step.dataset.t4yStep === (authorising ? 'details' : 'method')) step.setAttribute('aria-current', 'step');
    else step.removeAttribute('aria-current');
   });
   if (!stage) submit.disabled = expired || submitting || checking || !!resultState || hasChanges;
   if (stage) {
    submit.disabled = expired || submitting || checking || !!resultState || hasChanges || !authorising || (qrActive() && (qrLoading || !qrToken.value || qrDeadline <= performance.now()));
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

  // Stepper clicks bubble after its own handlers update the original form fields.
  document.addEventListener('click', event => { if (event.target.closest?.('[data-booking-editor-quantities]')) sync(); });
  document.addEventListener('input', event => { if (event.target.matches?.('[data-editor-qty]')) sync(); });
  if (dialog) {
   dialog.querySelector('[data-t4y-confirm-cancel]').addEventListener('click', closeConfirm);
   dialog.addEventListener('click', event => { if (event.target === dialog) { const r=dialog.getBoundingClientRect(); if(event.clientX<r.left||event.clientX>r.right||event.clientY<r.top||event.clientY>r.bottom)closeConfirm(); } });
   dialog.querySelector('[data-t4y-confirm-yes]').addEventListener('click', () => {
    if (!dialog.open || submitting) return;
    closeConfirm();
    if (!blocked() && form.reportValidity()) void processPayment();
   });
  }
  if (stage) {
   proceed.addEventListener('click', () => {
    if (!expired && !dirty() && form.reportValidity()) showStage(true);
   });
   root.querySelector('[data-t4y-back]').addEventListener('click', () => showStage(false));
   form.addEventListener('change', sync);
   if (qrRefresh) qrRefresh.addEventListener('click', refreshQr);
   sync();
  } else sync();

  const timer = root.querySelector('[data-t4y-hold]');
  const countdown = timer.querySelector('[data-t4y-countdown]');
  let deadline = performance.now() + Number(timer.dataset.t4yHold) * 1000;
  let interval;
  function tick() {
   const seconds = Math.max(0, Math.ceil((deadline - performance.now()) / 1000));
   countdown.textContent = seconds ? `(${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')} remaining)` : '— expired. Reserve again.';
   if (!seconds) {
    expired = true; closeConfirm(); clearQr(); sync();
    submit.disabled = true;
    if (proceed) proceed.disabled = true;
    if (results && !submitting && !checking && resultState !== 'unknown' && resultState !== 'changed') {
     if (recoveryMarker) setResult('unknown');
     else { storage.clear(); setResult('expired'); }
    }
    clearInterval(interval);
   } else if (qrActive() && qrDeadline && !submitting) {
    const qrSeconds = Math.max(0, Math.ceil((qrDeadline - performance.now()) / 1000));
    qrCountdown.textContent = `${String(Math.floor(qrSeconds / 60)).padStart(2, '0')}:${String(qrSeconds % 60).padStart(2, '0')}`;
    if (!qrSeconds) { closeConfirm(); refreshQr(); }
   }
  }
  interval = setInterval(tick, 250);
  function setResult(state, focus = true) {
   if (!results) return;
   resultState = state;
   closeConfirm(); clearQr();
   form.hidden = !!state;
   results.querySelectorAll('[data-t4y-result]').forEach(panel => { panel.hidden = panel.dataset.t4yResult !== state; });
   if (recordedFailure) { const label=document.querySelector('[data-t4y-order-status]'); if(label) label.textContent=label.dataset.failedLabel; }
   // Hide obsolete quantity/discount actions after a recorded attempt or during uncertain processing.
   const locked = recordedFailure || submitting || checking || ['unknown','expired','changed'].includes(state);
   document.querySelectorAll('#booking-edit,[data-checkout-discounts]').forEach(el => { el.hidden = locked; });
   sync();
   if (state && focus) results.querySelector('[data-t4y-result="'+state+'"]')?.focus();
  }
  function resumeCheckout(sameMethod) {
   if (expired || performance.now() >= deadline || checking || submitting || !['failed','unrecorded'].includes(resultState)) return;
   setResult('',false);
   showStage(sameMethod && !!form.querySelector('input[name=method]:checked'));
  }
  if (results) {
   results.querySelectorAll('[data-t4y-retry]').forEach(button=>button.addEventListener('click',()=>resumeCheckout(true)));
   results.querySelectorAll('[data-t4y-change]').forEach(button=>button.addEventListener('click',()=>resumeCheckout(false)));
   results.querySelector('[data-t4y-check-status]').addEventListener('click',()=>void checkStatus());
   recoveryMarker=storage.read();
   if (recoveryMarker) setResult('unknown',false);
   else if (recordedFailure) setResult('failed',false);
  }
  tick();

  function blocked() {
   return expired || performance.now() >= deadline || submitting || checking || !!resultState || dirty() || (stage && !authorising) || (qrActive() && (qrLoading || !qrToken.value || qrDeadline <= performance.now()));
  }
  function markSubmitting() {
   submitting = true; sync(); submit.disabled = true;
   if (results) document.querySelectorAll('#booking-edit,[data-checkout-discounts]').forEach(el=>{el.hidden=true;});
   if (qrRefresh) qrRefresh.disabled = true;
   submit.setAttribute('aria-busy', 'true');
  }
  async function requestJson(data, payment = false) {
   const controller = new AbortController();
   const timeout = setTimeout(()=>controller.abort(),30000);
   try {
    const response=await fetch(checkoutUrl.href,{method:'POST',body:data,credentials:'same-origin',cache:'no-store',headers:payment?{'X-ES-Payment':'1'}:{},redirect:'error',signal:controller.signal});
    if (!response.ok) throw new Error('Payment response unavailable');
    return await response.json();
   } finally { clearTimeout(timeout); }
  }
  async function checkStatus() {
   if (checking || submitting || !results || !recoveryMarker) return;
   checking=true;
   const button=results.querySelector('[data-t4y-check-status]'); button.disabled=true; sync();
   const finish=window.esLoading?.begin()||(()=>{});
   try {
    const data=new FormData();
    data.set('csrf',form.elements.namedItem('csrf').value);data.set('action','pay');data.set('order_id',orderId);
    data.set('payment_status_check','1');data.set('attempt_key',recoveryMarker.key);data.set('checkout_version',recoveryMarker.version);
    const started=performance.now();
    const snapshot=await requestJson(data);
    if (snapshot.state==='paid') { storage.clear(); submitting=true; location.assign(checkoutUrl.href); return; }
    if (snapshot.state==='expired') { expired=true; storage.clear(); recoveryMarker=null; setResult('expired'); return; }
    if (snapshot.state==='changed'||snapshot.state==='closed') { storage.clear(); recoveryMarker=null; setResult('changed'); return; }
    if (!['failed','unrecorded'].includes(snapshot.state)||!Number.isInteger(snapshot.seconds)||snapshot.seconds<0||!(/^[a-f0-9]{32}$/.test(snapshot.attempt_key))) throw new Error('Status uncertain');
    // The server verified the old snapshot. A newer checkout must be reviewed afresh.
    if (recoveryMarker.version!==version.value) { storage.clear(); recoveryMarker=null; setResult('changed'); return; }
    deadline=Math.min(deadline,started+snapshot.seconds*1000);
    if (deadline<=performance.now()) { expired=true; storage.clear(); recoveryMarker=null; setResult('expired'); return; }
    attempt.value=snapshot.attempt_key;
    if (snapshot.order_status==='failed') recordedFailure=true;
    if(snapshot.state==='failed') { recordedFailure=true; storage.clear(); recoveryMarker=null; }
    // If there is no recorded attempt, preserve the original key and marker across reloads.
    setResult(snapshot.state);
   } catch (_) { setResult('unknown'); }
   finally { checking=false; button.disabled=false; setResult(resultState,false); finish(); }
  }
  async function processPayment() {
   // Capture only active demo fields. A retry is always explicitly confirmed by the customer.
   const data = new FormData(form);
   recoveryMarker={key:attempt.value,version:version.value};storage.write();
   markSubmitting();
   const finish = window.esLoading?.begin() || (()=>{});
   const started=performance.now();
   try {
    const result=await requestJson(data,true);
    if(typeof result.paid!=='boolean') throw new Error('Invalid payment response');
    if(result.paid) {
     storage.clear();
     await new Promise(resolve=>setTimeout(resolve,Math.max(0,5500-(performance.now()-started))));
     location.assign(checkoutUrl.href);return;
    }
    // A definite non-success response still requires an authoritative snapshot before retry.
    submitting=false;submit.removeAttribute('aria-busy');setResult('unknown',false);
    await checkStatus();
   } catch (_) {
    // Never replay a POST automatically. Keep details in the form and require a status check.
    submitting=false;submit.removeAttribute('aria-busy');setResult('unknown');
   } finally { finish(); }
  }
  form.addEventListener('submit', event => {
   if (blocked()) { event.preventDefault(); sync(); return; }
   if (!dialog) { markSubmitting(); return; } // Free bookings retain their existing native submit.
   event.preventDefault();
   if (!dialog.open) dialog.showModal();
  });
  window.addEventListener('pageshow', event => { if(event.persisted && (submitting || storage.read())) location.reload(); });
 });
})();
