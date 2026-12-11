/* Keep sorting on ordinary filters and on FormData used by live search. */
(() => {
 'use strict';
 const prefix='es_sort_';
 function getState(){return [...new URLSearchParams(location.search)].filter(([k,v])=>k.startsWith(prefix)&&/^[0-9]+_(asc|desc)$/.test(v));}
 document.addEventListener('formdata',e=>{
  const f=e.target;if(!(f instanceof HTMLFormElement)||f.method.toLowerCase()!=='get'||f.matches('[data-es-list-sort]')||!f.closest('#main-content'))return;
  const d=e.formData,current=new URLSearchParams(location.search).get('page');
  if(d.has('page')&&current&&d.get('page')!==current)return;
  for(const [k,v] of getState())if(!d.has(k))d.append(k,v);
 },true);
 document.addEventListener('change',e=>{
  const select=e.target;if(!(select instanceof HTMLSelectElement)||!select.form?.matches('[data-es-list-sort]'))return;
  // Native GET reload keeps all server-rendered controls and event handlers intact.
  select.form.requestSubmit();
 });
})();
