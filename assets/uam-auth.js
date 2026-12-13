/* Scoped UAM enhancement. Registration locale GET requests contain no form values. No browser storage or credential persistence. */
(() => {
  'use strict';
  const bytes = value => new TextEncoder().encode(value).length;
  const passwordRules = value => ({length:[...value].length>=12,special:/[\x21-\x2f\x3a-\x40\x5b-\x60\x7b-\x7e]/.test(value),number:/[0-9]/.test(value),uppercase:/[A-Z]/.test(value)});
  const countdownSeconds = (deadline,now) => Math.max(0,Math.ceil((deadline-now)/1000));
  function validate(name, value, action, values = {}, max = 255, required = true) {
    if (typeof value !== 'string' || value.includes('\0') || /[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(value)) return 'Enter a valid text value.';
    const secret = ['password','confirm','current_password','new_password','confirm_new_password'].includes(name);
    const v = secret ? value : value.trim();
    if (!secret && /[\x00-\x1f\x7f]/u.test(v)) return 'Enter a valid text value.';
    if (required && !v.trim()) return 'Complete this required field.';
    if (bytes(v) > max) return secret ? 'This password is too long.' : 'This value is too long. Follow the limit shown below.';
    if (!v) return '';
    if (name === 'full_name' && /[\x00-\x1f\x7f]/u.test(v)) return 'Enter a valid text value.';
    if (['email','new_email'].includes(name) && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)) return 'Enter a complete email address, such as name@example.com.';
    if (['id','event_id','staff_category_id'].includes(name) && (!/^[1-9][0-9]{0,18}$/.test(v) || BigInt(v)>9223372036854775807n)) return 'Choose a valid record from the available results.';
    if (name === 'login' && (/\s/u.test(v) || (v.includes('@') && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v)))) return 'Enter your email address or the exact Staff ID issued to you.';
    if (name === 'phone' && (!/^[+0-9()\- ]{7,20}$/.test(v) || !/[0-9]/.test(v))) return 'Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.';
    if (name === 'otp' && !/^[0-9]{6}$/.test(v)) return 'Enter the six digits from your latest code.';
    if ((name === 'password' && ['register','reset'].includes(action)) || name === 'new_password') {
      if (/[\x00-\x1f\x7f]/.test(v) || !Object.values(passwordRules(v)).every(Boolean)) return 'Meet all four password requirements.';
    }
    if (name === 'confirm' && v !== values.password || name === 'confirm_new_password' && v !== values.new_password) return 'Enter the same new password in both fields.';
    if (name === 'region' && !/^[\p{L}\p{N} .,_\-]{2,64}$/u.test(v)) return 'Enter a valid region or leave it blank.';
    if (name === 'analytics_consent' && v === '1' && values.age_band === 'under18') return 'Analytics consent is not collected for under-18 accounts. Leave the optional analytics checkbox unchecked.';
    return '';
  }
  function groupError(name, values, action) {
    if (name==='permissions' && (!Array.isArray(values.permissions) || !values.permissions.length || values.permissions.some(p=>!['view','operate','booking','checkin','finance'].includes(p)))) return 'Choose at least one valid permission.';
    if (name==='confirmed' && action==='research_profile' && values.analytics_consent!=='1' && values.confirmed!=='1') return 'Review the information and confirm this operation.';
    return '';
  }
  const regionMatches = (label, query) => label.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase());
  if (typeof module !== 'undefined') module.exports = {validate,groupError,passwordRules,countdownSeconds,regionMatches};
  if (typeof document === 'undefined') return;
  let labels = JSON.parse(document.getElementById('uam-client-labels')?.textContent || '{}');
  const t = key => labels[key] || key;
  function initRegion(input, signal) {
    const list=document.getElementById(input.id+'-suggestions');
    if(!list)return;
    const options=[...list.querySelectorAll('[data-uam-region-option]')];
    let shown=[],active=-1;
    input.setAttribute('role','combobox');
    input.setAttribute('aria-autocomplete','list');
    input.setAttribute('aria-controls',list.id);
    input.setAttribute('aria-expanded','false');
    function highlight(index, scroll=false){
      active=index;
      options.forEach(option=>option.setAttribute('aria-selected',String(option===shown[active])));
      if(active>=0){input.setAttribute('aria-activedescendant',shown[active].id);if(scroll)shown[active].scrollIntoView({block:'nearest'});}
      else input.removeAttribute('aria-activedescendant');
    }
    function close(){list.hidden=true;input.setAttribute('aria-expanded','false');highlight(-1);}
    function refresh(){
      shown=options.filter(option=>regionMatches(option.textContent,input.value));
      options.forEach(option=>{option.hidden=!shown.includes(option);});
      list.hidden=shown.length===0;
      input.setAttribute('aria-expanded',String(!list.hidden));
      highlight(-1);
      list.scrollTop=0;
    }
    function choose(option){
      input.value=option.textContent;
      input.dispatchEvent(new Event('input',{bubbles:true}));
      input.dispatchEvent(new Event('change',{bubbles:true}));
      close();
    }
    input.addEventListener('focus',refresh);
    input.addEventListener('click',refresh);
    input.addEventListener('input',refresh);
    input.addEventListener('blur',close);
    list.addEventListener('mousedown',event=>{if(event.target.closest('[data-uam-region-option]'))event.preventDefault();});
    list.addEventListener('click',event=>{const option=event.target.closest('[data-uam-region-option]');if(option&&shown.includes(option)&&!list.hidden)choose(option);});
    input.addEventListener('keydown',event=>{
      if(event.key==='ArrowDown'||event.key==='ArrowUp'){
        if(list.hidden)refresh();
        if(!shown.length)return;
        event.preventDefault();
        highlight(active<0?(event.key==='ArrowDown'?0:shown.length-1):Math.max(0,Math.min(shown.length-1,active+(event.key==='ArrowDown'?1:-1))),true);
      }else if(event.key==='Enter'&&!list.hidden){
        event.preventDefault();if(active>=0)choose(shown[active]);else close();
      }else if(event.key==='Escape'&&!list.hidden){event.preventDefault();close();}
    });
    window.addEventListener('pageshow',close,{signal});
  }
  let submitting = false, leaving = false;
  const states = new Map();
  function initForm(form, previous = null) {
    const lifecycle = new AbortController();
    const signal = lifecycle.signal;
    form.querySelectorAll('[data-uam-region]').forEach(input=>initRegion(input,signal));
    form.noValidate = true;
    const action = form.dataset.uamForm;
    const fields = [...form.querySelectorAll('input:not([type="hidden"]),select')];
    const stages = [...form.querySelectorAll('[data-uam-step]')];
    let step = 0;
    const state = {dirty: previous?.dirty ?? (action!=='login' && Boolean(form.querySelector('.uam-error-summary,[aria-invalid=true]'))), get step(){return step;}, dispose:()=>lifecycle.abort()};
    states.set(form,state);
    const countdown = form.querySelector('[data-uam-countdown]');
    const deadline = countdown ? Date.now() + Number(countdown.dataset.uamCountdown)*1000 : 0;
    const locked = () => countdownSeconds(deadline,Date.now())>0;
    const submitButton = form.querySelector('[data-uam-submit]');
    function tick() {
      if(!countdown)return;
      const seconds=countdownSeconds(deadline,Date.now());
      countdown.textContent=seconds?countdown.dataset.template.replace('{seconds}',String(seconds)):countdown.dataset.ready;
      if(submitButton&&!submitting)submitButton.disabled=seconds>0;
      countdown.closest('.uam-lock-notice')?.classList.toggle('uam-lock-ready',seconds===0);
    }
    if(countdown){
      // Do not announce every second; the final ready message is announced separately.
      countdown.setAttribute('aria-live','off');
      tick();
      const timer=window.setInterval(()=>{tick();if(!locked()){window.clearInterval(timer);countdown.setAttribute('aria-live','polite');}},250);
      window.addEventListener('pageshow',tick,{signal});
      document.addEventListener('visibilitychange',tick,{signal});
      signal.addEventListener('abort',()=>window.clearInterval(timer),{once:true});
    }
    function updatePasswordGuide(){
      form.querySelectorAll('[data-uam-new-password]').forEach(input=>{
        const guide=document.getElementById(input.id+'-help');if(!guide)return;
        const checks=passwordRules(input.value);
        guide.querySelectorAll('[data-password-rule]').forEach(row=>{
          const met=checks[row.dataset.passwordRule]===true;
          row.classList.toggle('is-met',met);
          row.querySelector('.uam-rule-icon').textContent=met?'✓':'○';
          row.querySelector('.uam-rule-state').textContent=t(met?'Met':'Not met');
        });
        const status=guide.querySelector('[data-uam-password-status]');
        const count=Object.values(checks).filter(Boolean).length;
        const message=t('{count} of 4 requirements met.').replace('{count}',String(count));
        if(status.textContent!==message)status.textContent=message;
      });
    }
    const ageField=form.querySelector('[name="age_band"]');
    const consentField=form.querySelector('[name="analytics_consent"]');
    function syncAnalyticsConsent(){
      if(!ageField||!consentField)return;
      const under18=ageField.value==='under18';
      const organiser=form.querySelector('[name="account_role"]:checked')?.value==='organiser';
      if(under18||organiser){
        consentField.checked=false;
        consentField.setCustomValidity('');
        consentField.removeAttribute('aria-invalid');
        consentField.classList.remove('is-invalid');
        const error=document.getElementById(consentField.id+'-error');
        if(error)error.textContent='';
      }
      consentField.disabled=under18||organiser;
      const prefs=form.querySelector('[data-es-customer-preferences]');
      if(prefs){prefs.hidden=organiser;form.querySelector('[data-es-organiser-preferences]').hidden=!organiser;prefs.querySelectorAll('input,select').forEach(f=>{if(f!==consentField)f.disabled=organiser;});}
    }
    syncAnalyticsConsent();
    ageField?.addEventListener('change',syncAnalyticsConsent);
    form.querySelectorAll('[name="account_role"]').forEach(field=>field.addEventListener('change',syncAnalyticsConsent));
    ageField?.addEventListener('input',syncAnalyticsConsent);
    window.addEventListener('pageshow',syncAnalyticsConsent,{signal});
    updatePasswordGuide();
    window.addEventListener('pageshow',()=>{tick();updatePasswordGuide();},{signal});
    form.addEventListener('uam-refresh-guide',updatePasswordGuide);
    const values = () => ({...Object.fromEntries(fields.filter(f=>f.type!=='radio'||f.checked).map(f => [f.name, f.type === 'checkbox' ? (f.checked ? f.value : '') : f.value])),permissions:fields.filter(f=>f.name==='permissions[]'&&f.checked).map(f=>f.value)});
    function check(list) {
      const all = values(); let first = null;
      list.forEach(field => {
        if (field.disabled || (field.type==='radio'&&!field.checked)) return;
        if (field.name === 'interests[]' || field.name === 'permissions[]') return;
        const error = groupError(field.name,all,action) || validate(field.name, all[field.name] ?? '', action, all, Number(field.dataset.byteMax || field.maxLength > 0 && field.maxLength || 255), field.required);
        field.setCustomValidity(t(error));
        field.toggleAttribute('aria-invalid', Boolean(error));
        if (error) field.setAttribute('aria-invalid','true');
        field.classList.toggle('is-invalid',Boolean(error));
        const output = document.getElementById(field.id + '-error');
        if (output) output.textContent = t(error);
        if (error && !first) first = field;
      });
      const permissionFields=list.filter(f=>f.name==='permissions[]');
      if(permissionFields.length){const error=groupError('permissions',all,action),group=document.getElementById('uam-'+action+'-permissions');group?.setAttribute('aria-invalid',String(Boolean(error)));const output=document.getElementById('uam-'+action+'-permissions-error');if(output)output.textContent=t(error);if(error&&!first)first=permissionFields[0];}
      return first;
    }
    // Registration/staff preflight: send only email and form security tokens.
    const staffEmail=action==='staff_create';
    const emailField=(action==='register'||staffEmail)?form.querySelector('[name="email"]'):null;
    const duplicateMessage=staffEmail?'This email address is already registered. Please use another email address.':'The email you entered is already registered. Please use another email to register';
    const unavailableMessage='We couldn’t check your email. Please try again.';
    const emailKey=()=>emailField?.value.trim().toLowerCase()||'';
    let emailRequest=null, emailResult=null, nextPending=false, emailTimer=null, emailRetry=false;
    function syncStaffNext(){
      if(!staffEmail||!emailField)return;
      const next=form.querySelector('[data-uam-next]');
      if(!next)return;
      next.disabled=step===0&&(nextPending||!(emailRetry||(emailResult?.key===emailKey()&&!emailResult.message)));
    }
    function emailFeedback(message){
      if(!emailField)return;
      emailField.setCustomValidity(t(message));
      emailField.classList.toggle('is-invalid',Boolean(message));
      if(message)emailField.setAttribute('aria-invalid','true');else emailField.removeAttribute('aria-invalid');
      const output=document.getElementById(emailField.id+'-error');if(output)output.textContent=t(message);
    }
    async function checkEmailAvailability(){
      if(!emailField)return true;
      const key=emailKey();
      const local=validate('email',emailField.value,action,{},255,true);
      if(local){emailFeedback(local);syncStaffNext();return false;}
      if(emailResult?.key===key&&Date.now()-emailResult.time<30000){emailFeedback(emailResult.message);syncStaffNext();return !emailResult.message;}
      if(emailRequest?.key!==key||emailRequest.done){
        emailRequest?.controller.abort();
        const controller=new AbortController();
        emailRetry=false;syncStaffNext();
        const payload=new URLSearchParams({action:staffEmail?'staff_email_check':'registration_email_check',email:key,csrf:form.elements.namedItem('csrf').value,uam_form:form.elements.namedItem('uam_form').value});
        const request={key,controller};
        emailRequest=request;
        const abort=()=>controller.abort();signal.addEventListener('abort',abort,{once:true});
        const timer=window.setTimeout(abort,10000);
        request.promise=(async()=>{
          const finishLoading=window.esLoading?.begin()||(()=>{});
          try{
            // Read the attribute: the hidden input named action shadows form.action.
            const endpoint=new URL(form.getAttribute('action'),document.baseURI);
            const response=await fetch(endpoint,{method:'POST',body:payload,credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,headers:{Accept:'application/json'}});
            if(!response.ok)throw new Error('Email check failed');
            const data=await response.json();if(typeof data.available!=='boolean')throw new Error('Invalid response');
            return data.available?'':duplicateMessage;
          }catch(error){return unavailableMessage;}
          finally{finishLoading();request.done=true;window.clearTimeout(timer);signal.removeEventListener('abort',abort);}
        })();
      }
      const request=emailRequest,message=await request.promise;
      if(signal.aborted||emailKey()!==key||emailRequest!==request)return false;
      // Keep the request reference so multiple callers awaiting the same result agree.
      if(message!==unavailableMessage)emailResult={key,message,time:Date.now()};
      else{emailRequest=null;emailRetry=true;}
      emailFeedback(message);syncStaffNext();return !message;
    }
    if(emailField){
      emailField.addEventListener('input',()=>{
        emailRequest?.controller.abort();emailRequest=null;emailResult=null;emailRetry=false;
        if(staffEmail){window.clearTimeout(emailTimer);syncStaffNext();if(!validate('email',emailField.value,action,{},255,true))emailTimer=window.setTimeout(()=>{void checkEmailAvailability();},450);}
      });
      emailField.addEventListener('blur',()=>{window.clearTimeout(emailTimer);if(emailKey())void checkEmailAvailability();});
      signal.addEventListener('abort',()=>window.clearTimeout(emailTimer),{once:true});
    }
    function review() {
      const target = form.querySelector('[data-uam-review]'); if (!target) return;
      target.replaceChildren();
      const consent = form.querySelector('[name="analytics_consent"]')?.checked;
      fields.filter(f => !f.disabled && (f.type!=='radio'||f.checked) && !['password','confirm','otp','interests[]','confirmed'].includes(f.name) && (consent || ['full_name','email','phone','account_role'].includes(f.name) || action==='staff_create'&&f.name==='staff_category_id')).forEach(field => {
        const dt = document.createElement('dt'), dd = document.createElement('dd');
        dt.textContent = field.name==='account_role' ? form.querySelector('.es-register-role legend')?.textContent : form.querySelector(`label[for="${field.id}"]`)?.textContent || field.closest('label')?.textContent || field.name;
        dd.textContent = field.name==='account_role' ? (field.closest('label')?.querySelector('.es-register-role-title')?.textContent.trim() || field.value) : field.type==='radio' ? field.closest('label')?.textContent.trim() : field.tagName === 'SELECT' ? field.selectedOptions[0]?.textContent : field.type === 'checkbox' ? (field.checked ? '✓' : '—') : field.value || t('Not provided');
        target.append(dt,dd);
      });
      if(action==='staff_create')return;
      const dd = document.createElement('dd');
      dd.textContent = consent ? [...form.querySelectorAll('[name="interests[]"]:checked')].map(f => f.closest('label').textContent.trim()).join(', ') || t('Not provided') : t('Preferences will not be saved without consent.');
      target.append(dd);
    }
    function show(index, focus = true) {
      step = index;
      stages.forEach((stage, i) => {stage.hidden = i !== step;});
      form.querySelector('[data-uam-back]').hidden = step === 0;
      form.querySelector('[data-uam-next]').hidden = step === stages.length - 1;
      form.querySelector('[data-uam-submit]').hidden = step !== stages.length - 1;
      form.querySelector('[data-uam-step-status]').textContent = `${t('Step')} ${step + 1} ${t('of')} ${stages.length}`;
      form.querySelectorAll('[data-uam-step-indicator]').forEach((item,i)=>{
        item.classList.toggle('is-complete',i<step);
        item.classList.toggle('is-current',i===step);
        if(i===step)item.setAttribute('aria-current','step');else item.removeAttribute('aria-current');
      });
      syncStaffNext();
      if (step === stages.length - 1) review();
      if (focus) {const legend = stages[step].querySelector('legend');legend.tabIndex=-1;legend.focus();}
    }
    if (stages.length) {
      // One footer, not two stacked button rows. Preserve the no-JS submit fallback.
      const controls=form.querySelector('[data-uam-wizard-controls]');
      const footer=submitButton.closest('.uam-form-actions');
      const cancel=form.querySelector('[data-uam-cancel]');
      const back=controls.querySelector('[data-uam-back]');
      const next=controls.querySelector('[data-uam-next]');
      const left=document.createElement('div'), right=document.createElement('div');
      left.className='uam-wizard-secondary';right.className='uam-wizard-primary';
      if(cancel)left.append(cancel);left.append(back);right.append(next,submitButton);
      footer.append(left,right);footer.classList.add('uam-wizard-footer');controls.remove();
      const errorStage = stages.findIndex(stage => stage.querySelector('[aria-invalid="true"]'));
      show(previous ? Math.max(0,Math.min(previous.step,stages.length-1)) : (errorStage < 0 ? 0 : errorStage), false);
      if(staffEmail&&emailKey())void checkEmailAvailability();
      if(previous){
        // Revalidate client-side errors in the new language; do not force a different step.
        check(fields.filter(f=>previous.invalid.has(f.id)));
        if(emailField&&previous.invalid.has(emailField.id)&&emailKey())void checkEmailAvailability();
      }
      form.querySelector('[data-uam-next]').addEventListener('click', async () => {
        if(nextPending)return;
        const start=step,key=emailKey();
        const error=check(fields.filter(f=>stages[step].contains(f)));
        if(start===0&&emailField&&error!==emailField&&key){
          nextPending=true;syncStaffNext();
          let available=false;
          try{available=await checkEmailAvailability();}finally{nextPending=false;syncStaffNext();}
          if(signal.aborted||leaving||step!==start||emailKey()!==key)return;
          if(!available){emailField.focus();return;}
          const currentError=check(fields.filter(f=>stages[step].contains(f)));
          if(currentError){currentError.focus();return;}
        }else if(error){error.focus();return;}
        state.dirty=true;show(step+1);
      });
      form.querySelector('[data-uam-back]').addEventListener('click', () => {fields.filter(f=>['password','confirm'].includes(f.name)).forEach(f=>{f.value='';});updatePasswordGuide();show(Math.max(0,step-1));});
      form.querySelectorAll('.uam-error-summary a').forEach(link=>link.addEventListener('click',event=>{const target=document.getElementById(link.hash.slice(1));const index=stages.findIndex(stage=>stage.contains(target));if(index>=0){event.preventDefault();show(index,false);target.focus();}}));
    }
    form.addEventListener('input', event => {
      state.dirty=true;
      if(event.target.hasAttribute('data-uam-new-password'))updatePasswordGuide();
      if(!['confirmed','identity_checked','current_password'].includes(event.target.name))form.querySelectorAll('[name="confirmed"],[name="identity_checked"]').forEach(f=>{f.checked=false;});
      if(event.target.setCustomValidity){event.target.setCustomValidity('');event.target.removeAttribute('aria-invalid');event.target.classList.remove('is-invalid');const output=document.getElementById(event.target.id+'-error');if(output)output.textContent='';}
    });
    form.addEventListener('change',()=>{state.dirty=true;});
    form.addEventListener('submit', event => {
      if (submitting || locked()) {event.preventDefault();tick();return;}
      if (stages.length && step < stages.length-1) {event.preventDefault();form.querySelector('[data-uam-next]').click();return;}
      const error=check(fields);
      if(error){event.preventDefault();const index=stages.findIndex(stage=>stage.contains(error));if(index>=0)show(index,false);error.focus();if(action!=='login')form.querySelector('.uam-progress').textContent=t('Check the highlighted fields and try again.');return;}
      if(['reset','password_otp_verify'].includes(action) && !window.confirm(form.querySelector('[data-uam-submit]').textContent+'?')){event.preventDefault();return;}
      submitting=true;
      form.querySelectorAll('button').forEach(button=>{button.disabled=true;});
      form.setAttribute('aria-busy','true');form.querySelector('.uam-progress').textContent='';
    });
    form.querySelector('[data-uam-cancel]')?.addEventListener('click',event=>{if(state.dirty&&!window.confirm(t('Discard your unsaved changes?'))){event.preventDefault();return;}leaving=true;});
  }
  document.querySelectorAll('[data-uam-form]').forEach(form=>initForm(form));
  // Preserve form values only in the live DOM; never send a draft with the language request.
  let languageRequest = null;
  const registration = () => document.querySelector('form[data-uam-form="register"][data-uam-wizard]');
  function languageNotice(text, error=false) {
    const form=registration();if(!form)return;
    let note=form.querySelector('[data-uam-language-notice]');
    if(!note){note=document.createElement('div');note.dataset.uamLanguageNotice='';note.setAttribute('role','status');form.prepend(note);}
    note.className='alert '+(error?'alert-warning':'alert-success')+' uam-language-notice';
    note.textContent=text;
  }
  function copyRegistrationFields(oldForm,newForm){
    const oldFields=[...oldForm.querySelectorAll('input:not([type=hidden]),select,textarea')];
    const newFields=[...newForm.querySelectorAll('input:not([type=hidden]),select,textarea')];
    const matches=(a,b)=>a.name===b.name&&(a.id&&b.id?a.id===b.id:(!a.id&&!b.id&&a.value===b.value));
    if(oldFields.length!==newFields.length||newFields.some(field=>!oldFields.some(old=>matches(old,field))))throw new Error('Registration fields changed');
    for(const field of newFields){
      const old=oldFields.find(item=>matches(item,field));
      if(field.type==='checkbox'||field.type==='radio')field.checked=old.checked;
      else if(field.tagName==='SELECT'&&field.multiple){const selected=new Set([...old.selectedOptions].map(o=>o.value));for(const option of field.options)option.selected=selected.has(option.value);}
      else field.value=old.value;
    }
  }
  document.addEventListener('click',async event=>{
    const link=event.target.closest?.('a.language-option');
    const form=registration();
    if(!link||!form||event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.altKey||event.shiftKey)return;
    const url=new URL(link.href,location.href),lang=url.searchParams.get('lang');
    if(url.origin!==location.origin||url.pathname!==location.pathname||url.searchParams.get('page')!=='register'||!lang||!/^[a-z]{2}(?:-[A-Z]{2})?$/.test(lang))return;
    event.preventDefault();
    if(submitting||languageRequest)return;
    if(document.documentElement.lang===lang)return;
    const controller=new AbortController();languageRequest=controller;
    const selector=document.getElementById('languageSelector');selector?.setAttribute('aria-busy','true');
    const timer=window.setTimeout(()=>controller.abort(),12000);
    const finishLoading=window.esLoading?.begin()||(()=>{});
    try{
      const response=await fetch(url.href,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal,headers:{Accept:'text/html'}});
      if(!response.ok)throw new Error('Language request failed');
      const translated=new DOMParser().parseFromString(await response.text(),'text/html');
      const nextForm=translated.querySelector('form[data-uam-form="register"][data-uam-wizard]');
      const oldMain=document.getElementById('main-content'),nextMain=translated.getElementById('main-content');
      const oldHeader=document.querySelector('header.site-header'),nextHeader=translated.querySelector('header.site-header');
      const oldFooter=document.querySelector('footer.site-footer'),nextFooter=translated.querySelector('footer.site-footer');
      const nextLabels=JSON.parse(translated.getElementById('uam-client-labels')?.textContent||'null');
      if(!nextForm||!oldMain||!nextMain||!nextMain.contains(nextForm)||!oldHeader||!nextHeader||!oldFooter||!nextFooter||!nextLabels||translated.documentElement.lang!==lang||nextForm.querySelectorAll('[data-uam-step]').length!==form.querySelectorAll('[data-uam-step]').length)throw new Error('Invalid registration response');
      if(submitting||!form.isConnected||controller.signal.aborted)return;
      // The fresh form has current server-issued CSRF and one-use submission tokens.
      // Copy only visible input state, never old hidden tokens or old HTML.
      const state=states.get(form);if(!state)throw new Error('Registration state unavailable');
      const invalid=new Set([...form.querySelectorAll('input[aria-invalid=true],select[aria-invalid=true]')].map(f=>f.id));
      copyRegistrationFields(form,nextForm);
      const previous={step:state.step,dirty:state.dirty,invalid};
      const scrollY=window.scrollY;
      // The response is the same-origin registration page, not user-provided markup.
      window.bootstrap?.Dropdown.getInstance(selector)?.dispose();
      oldHeader.replaceWith(nextHeader);oldMain.replaceWith(nextMain);oldFooter.replaceWith(nextFooter);
      state.dispose();states.delete(form);
      form.querySelectorAll('[name=password],[name=confirm]').forEach(field=>{field.value='';});
      labels=nextLabels;document.getElementById('uam-client-labels').textContent=JSON.stringify(labels);
      document.documentElement.lang=lang;document.documentElement.dir=translated.documentElement.dir||'ltr';document.title=translated.title;
      history.replaceState(history.state,'',url.href);
      initForm(nextForm,previous);
      languageNotice(t('Language changed. Your registration progress is preserved.'));
      document.getElementById('languageSelector')?.focus({preventScroll:true});
      window.scrollTo({top:scrollY,behavior:'instant'});
    }catch(error){
      if(!submitting&&form.isConnected)languageNotice(t('Language could not be changed. Your details are still here. Please try again.'),true);
    }finally{
      finishLoading();window.clearTimeout(timer);languageRequest=null;selector?.removeAttribute('aria-busy');
    }
  },true);
  // Credentials are one-time server-rendered content. Remove them from a cached page on departure.
  document.querySelectorAll('[data-staff-copy]').forEach(button=>button.addEventListener('click',async()=>{
    const value=document.getElementById(button.dataset.staffCopy);
    const status=button.closest('[data-staff-credential]').querySelector('[data-staff-copy-status]');
    if(!value)return;
    try{await navigator.clipboard.writeText(value.textContent);status.textContent=t('Copied');}
    catch{const selection=window.getSelection(),range=document.createRange();range.selectNodeContents(value);selection.removeAllRanges();selection.addRange(range);status.textContent=t('Copy the selected text manually.');}
  }));
  window.addEventListener('pagehide',()=>document.querySelectorAll('[data-staff-credential]').forEach(panel=>panel.remove()));
  document.addEventListener('click',event=>{
    const button=event.target.closest?.('[data-uam-visibility]');if(!button)return;
    const input=document.getElementById(button.dataset.uamVisibility), show=input.type==='password';
    input.type=show?'text':'password';button.setAttribute('aria-pressed',String(show));button.textContent=t(show?'Hide password':'Show password');
  });
  document.querySelectorAll('form').forEach(form=>{
    if(form.querySelector('input[name="action"]')?.value==='logout')form.addEventListener('submit',event=>{if(!window.confirm(t('Sign out of this session? Unsaved changes will be discarded.'))){event.preventDefault();submitting=false;form.querySelectorAll('button').forEach(b=>b.disabled=false);form.removeAttribute('aria-busy');const progress=form.querySelector('.uam-progress');if(progress)progress.textContent='';}else{submitting=true;}});
  });
  window.addEventListener('beforeunload',event=>{if(!submitting&&!leaving&&[...states.values()].some(s=>s.dirty)){event.preventDefault();event.returnValue='';}});
  window.addEventListener('pageshow',()=>{
    submitting=false;leaving=false;
    document.querySelectorAll('[data-uam-form] [name="confirmed"],[data-uam-form] [name="identity_checked"]').forEach(f=>{f.checked=false;});
    document.querySelectorAll('[data-uam-form]').forEach(form=>{form.removeAttribute('aria-busy');form.querySelectorAll('button').forEach(b=>{if(!b.matches('[data-uam-submit]')||!form.querySelector('[data-uam-countdown]'))b.disabled=false;});form.querySelector('.uam-progress').textContent='';form.querySelectorAll('input').forEach(f=>{if(['password','confirm','current_password','new_password','confirm_new_password','otp'].includes(f.name)){f.value='';if(f.hasAttribute('data-uam-new-password'))form.dispatchEvent(new Event('uam-refresh-guide'));}});form.querySelectorAll('[data-uam-visibility]').forEach(b=>{document.getElementById(b.dataset.uamVisibility).type='password';b.setAttribute('aria-pressed','false');b.textContent=t('Show password');});});
  });
  document.querySelector('.uam-error-summary')?.focus();
})();
