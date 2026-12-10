/* Presentation only. Existing UAM submission checks and server validation remain authoritative. */
(() => {
  'use strict';
  const bytes = v => new TextEncoder().encode(v).length;
  function checklist(value, max, matchingPassword = "") {
    const v = value.trim(), plain = !/[\x00-\x1f\x7f]/u.test(v) && !/[<>]/u.test(v) && !/[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/u.test(v);
    return {'password-match':!!value&&value===matchingPassword,'otp-format':/^[0-9]{6}$/.test(value),
      'password-length':[...value].length>=12,
      'password-special':/[\x21-\x2f\x3a-\x40\x5b-\x60\x7b-\x7e]/.test(value),
      'password-number':/[0-9]/.test(value),'password-uppercase':/[A-Z]/.test(value),
      'password-max':bytes(value)<=max,required:!!v, 'required-length':!!v&&bytes(v)<=max, plain:!!v && plain, length:bytes(v)<=max,
      'phone-length':v.length>=7&&v.length<=20,
      'phone-format':/^[+0-9()\- ]+$/.test(v), 'phone-digit':/[0-9]/.test(v),
      'email-format':plain&&/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v),
      'region-format':!v||(plain&&/^[\p{L}\p{N} .,_\-]{2,64}$/u.test(v))};
  }
  if(typeof module!=='undefined') module.exports={checklist};
  if(typeof document==='undefined')return;
  const dirty=new WeakSet();
  function label(key){try{return JSON.parse(document.getElementById('uam-client-labels')?.textContent||'{}')[key]||key;}catch{return key;}}
  function refresh(input){
    if(!input?.id)return;
    const guide=document.getElementById(input.id+'-help');
    if(!guide?.matches('[data-uam-input-guide]'))return;
    const passwordName=input.name==='confirm_new_password'?'new_password':'password';
    const matchingPassword=input.form?.querySelector('input[name="'+passwordName+'"]')?.value||'';
    const checks=checklist(input.value,Number(input.dataset.byteMax),matchingPassword);
    for(const row of guide.querySelectorAll('[data-input-rule]')){
      const met=(!input.required||!!input.value.trim())&&checks[row.dataset.inputRule]===true;
      row.classList.toggle('is-met',met);row.classList.toggle('is-unmet',!met&&dirty.has(input));
      row.querySelector('.uam-rule-icon').textContent=met?'✓':dirty.has(input)?'×':'○';
      row.querySelector('.uam-rule-state').textContent=' '+label(met?'Met':'Not met');
    }
  }
  function refreshAll(root=document){root.querySelectorAll('[data-uam-input-guide]').forEach(guide=>refresh(document.getElementById(guide.dataset.inputId)));}
  refreshAll();
  document.addEventListener('input',e=>{if(e.target.matches('input')){
    dirty.add(e.target);refresh(e.target);
    if(['password','new_password'].includes(e.target.name))e.target.form?.querySelectorAll('input[name="confirm"],input[name="confirm_new_password"]').forEach(refresh);
  }});
  document.addEventListener('change',e=>{if(e.target.matches('input'))refresh(e.target);});
  window.addEventListener('pageshow',()=>refreshAll());
  // Registration language switching replaces the form; initialise only newly inserted guides.
  new MutationObserver(records=>{for(const record of records)for(const node of record.addedNodes)if(node.nodeType===1&&(node.matches('[data-uam-input-guide]')||node.querySelector('[data-uam-input-guide]'))){if(node.matches('[data-uam-input-guide]'))refresh(document.getElementById(node.dataset.inputId));else refreshAll(node);}}).observe(document.body,{childList:true,subtree:true});
  // Delegated tooltip: handles existing and dynamically rendered accessible icon controls.
  // No click interception or changes to navigation, submission or security logic.
  const selector='button,a[href],summary,[role="button"]';
  const tip=document.createElement('div');tip.className='es-action-tooltip';tip.hidden=true;tip.setAttribute('aria-hidden','true');document.body.append(tip);
  let active=null,hover=null,focus=null,savedTitle=null;
  function caption(control){
    if(!control||control.matches(':disabled,[aria-disabled="true"],[data-es-no-tooltip],.user-trigger'))return '';
    const explicit=control.getAttribute('data-es-tooltip');if(explicit)return explicit;
    if(control.closest('[data-bs-toggle="tooltip"]'))return '';
    const name=control.getAttribute('aria-label')||control.getAttribute('title')||(control===active?savedTitle:'')||[...control.querySelectorAll('.visually-hidden,.sr-only')].map(n=>n.textContent).join(' ').trim();
    if(!name)return '';
    const copy=control.cloneNode(true);copy.querySelectorAll('svg,img,i,[aria-hidden="true"],.visually-hidden,.sr-only,.navbar-toggler-icon').forEach(n=>n.remove());
    if(/[\p{L}\p{N}]/u.test(copy.textContent.trim())&&!control.matches('.sicc-event-info__toggle'))return '';
    return name;
  }
  function place(){if(!active||!active.isConnected){hide();return;}const r=active.getBoundingClientRect(),t=tip.getBoundingClientRect();if(!r.width||!r.height){hide();return;}tip.style.left=Math.max(8,Math.min(innerWidth-t.width-8,r.left+(r.width-t.width)/2))+'px';tip.style.top=(r.bottom+t.height+8<=innerHeight?r.bottom+7:Math.max(8,r.top-t.height-7))+'px';}
  function hide(){if(active&&savedTitle!==null)active.setAttribute('title',savedTitle);savedTitle=null;active=null;tip.hidden=true;}
  function show(control){const text=caption(control);if(!text){hide();return;}if(active!==control){hide();active=control;savedTitle=control.getAttribute('title');if(savedTitle!==null&&control.hasAttribute('aria-label'))control.removeAttribute('title');else savedTitle=null;}tip.textContent=text;tip.hidden=false;place();}
  function pick(){show(hover||focus);}
  document.addEventListener('pointerover',e=>{if(e.pointerType==='touch')return;const c=e.target.closest?.(selector);if(c&&caption(c)){hover=c;pick();}});
  document.addEventListener('pointerout',e=>{if(hover&&!hover.contains(e.relatedTarget)){hover=null;pick();}});
  document.addEventListener('focusin',e=>{focus=e.target.closest?.(selector)||null;pick();});
  document.addEventListener('focusout',e=>{if(focus&&!focus.contains(e.relatedTarget)){focus=null;pick();}});
  document.addEventListener('keydown',e=>{if(e.key==='Escape'){hover=null;focus=null;hide();}});
  document.addEventListener('click',()=>{hover=null;focus=null;hide();});
  window.addEventListener('resize',place);window.addEventListener('scroll',place,true);
})();
