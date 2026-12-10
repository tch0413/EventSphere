/* Non-blocking loading status and local navigation search; no requests or form interception. */
(()=>{
 const search=document.querySelector('[data-nav-search]');
 if(search){
  const input=search.querySelector('input'); const sidebar=search.closest('aside');
  const groups=Array.from(sidebar.querySelectorAll('.admin-nav-group'));
  const directLinks=Array.from(sidebar.querySelectorAll('.admin-nav-direct'));
  const original=new Map(); let filtering=false;
  search.hidden=false;
  input.addEventListener('input',()=>{
   const query=input.value.trim().toLocaleLowerCase();let count=0;
   sidebar.querySelectorAll('.admin-sidebar-heading').forEach(heading=>{heading.hidden=!!query;});
   if(query&&!filtering){groups.forEach(group=>original.set(group,group.open));filtering=true;}
   groups.forEach(group=>{
    const groupMatches=group.querySelector('summary').textContent.toLocaleLowerCase().includes(query);
    let visible=0;
    group.querySelectorAll('.customer-side-link').forEach(link=>{const match=!query||groupMatches||link.textContent.toLocaleLowerCase().includes(query);link.hidden=!match;if(match)visible++;});
    group.hidden=visible===0;
    const overviewShell=group.closest('.admin-overview-shell');
    if(overviewShell)overviewShell.hidden=group.hidden;
    count+=visible;
    if(query&&visible)group.open=true;else if(!query&&filtering)group.open=original.get(group);
   });
   directLinks.forEach(link=>{const match=!query||link.textContent.toLocaleLowerCase().includes(query);link.hidden=!match;if(match)count++;});
   if(!query)filtering=false;
   search.querySelector('.es-nav-empty').hidden=count!==0;
  });
 }
 const loader=document.querySelector('[data-es-loader]');if(!loader)return;
 let delay,expiry;
 function clear(){window.clearTimeout(delay);window.clearTimeout(expiry);loader.hidden=true;}
 function pending(event){clear();delay=window.setTimeout(()=>{if(event.defaultPrevented)return;loader.hidden=false;expiry=window.setTimeout(clear,12000);},180);}
 document.addEventListener('click',event=>{
  if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
  const link=event.target.closest('a[href]');if(!link||link.hasAttribute('download')||link.hasAttribute('data-bs-toggle')||(link.target&&link.target!=='_self'))return;
  const target=new URL(link.href,location.href);if(target.origin!==location.origin||target.pathname!==location.pathname||target.searchParams.has('pdf')||target.searchParams.has('export'))return;
  if(target.pathname===location.pathname&&target.search===location.search)return;
  pending(event);
 });
 document.addEventListener('submit',event=>{
  const form=event.target;if(!(form instanceof HTMLFormElement)||event.defaultPrevented||form.target&&form.target!=='_self')return;
  const button=event.submitter; if(button&&['pdf','export'].includes(button.name))return;
  const target=new URL(button?.formAction&&button.hasAttribute('formaction')?button.formAction:form.action||location.href,location.href);
  if(target.origin===location.origin&&target.pathname===location.pathname)pending(event);
 });
 window.addEventListener('pageshow',clear);window.addEventListener('pagehide',clear);
})();
