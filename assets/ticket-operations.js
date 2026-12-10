document.querySelectorAll('form[data-ticket-operations-filter]').forEach(form=>{
 const showLoading=()=>{
  form.setAttribute('aria-busy','true');
  const submit=form.querySelector('button[type="submit"]');
  if(submit)submit.disabled=true;
 };
 form.addEventListener('submit',showLoading);
 form.querySelectorAll('[data-ticket-operations-autosubmit]').forEach(control=>control.addEventListener('change',showLoading));
});
