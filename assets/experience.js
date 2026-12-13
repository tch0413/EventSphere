/* Shared foreground loading state and local navigation search; no request interception. */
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
   if(window.esHighlightSearch)window.esHighlightSearch(sidebar,query);
  });
 }
 const loader=document.querySelector('[data-es-loader]');if(!loader)return;
 const operations=new Set(), downloads=new Map();let delay=null,navigationEnd=null;
 function render(){
  if(operations.size){
   if(loader.hidden&&delay===null)delay=window.setTimeout(()=>{delay=null;if(operations.size)loader.hidden=false;},120);
  }else{window.clearTimeout(delay);delay=null;loader.hidden=true;}
 }
 function begin(){
  const token={};operations.add(token);render();
  return ()=>{operations.delete(token);render();};
 }
 window.esLoading={begin};
 function clearNavigation(){if(navigationEnd){navigationEnd();navigationEnd=null;}}
 function startNavigation(){clearNavigation();navigationEnd=begin();}
 function reset(){clearNavigation();for(const controller of downloads.values())controller.abort();downloads.clear();operations.clear();render();}
 function pending(event){
  // Check after validation/confirmation/AJAX handlers have had a chance to cancel.
  window.setTimeout(()=>{if(!event.defaultPrevented)startNavigation();},0);
 }
 const applicationPath=path=>path.replace(/\/index\.php$/i,'/');
 function internal(target){return target.origin===location.origin&&applicationPath(target.pathname)===applicationPath(location.pathname);}
 function reportDownload(target){
  const params=target.searchParams,page=params.get('page');
  if(page==='report'&&params.get('report_preview')==='1'&&params.has('report_kind'))return false;
  // Report Centre direct PDF returns an attachment, not a new page.
  if(page==='report'&&params.has('report_kind')&&params.get('direct_download')==='1'&&params.get('report_format')==='pdf')return true;
  if((params.get('report_format')==='pdf'||params.has('pdf')||page==='ticket_pdf')&&params.get('print_download')!=='1')return false;
  return (params.has('report_format')&&['report','dashboard','support','policy','ticket_pdf'].includes(page))||
   (page==='report'&&params.has('pdf'))||(page==='ticket_pdf'&&params.get('print_download')==='1');
 }
 function downloadMessage(message,error=false){
  let notice=document.querySelector('[data-es-download-status]');
  if(!notice){notice=document.createElement('div');notice.dataset.esDownloadStatus='';notice.setAttribute('role','status');notice.className='es-download-status';document.body.append(notice);}
  notice.textContent=message;notice.classList.toggle('is-error',error);notice.setAttribute('role',error?'alert':'status');
 }
 async function download(target){
  const key=target.href;if(downloads.has(key))return;
  const controller=new AbortController();downloads.set(key,controller);
  const finish=begin();
  try{
   const response=await fetch(key,{method:'GET',credentials:'same-origin',cache:'no-store',redirect:'error',signal:controller.signal});
   if(!response.ok){
    // Existing server validation messages are rendered as text, never injected as HTML.
    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
    const error=doc.querySelector('.alert-warning,.alert-danger');
    throw new Error(error?.textContent.trim()||loader.dataset.downloadError||'Could not generate the file. Please try again.');
   }
   const disposition=response.headers.get('Content-Disposition')||'';
   const type=(response.headers.get('Content-Type')||'').split(';')[0].trim().toLowerCase();
   if(response.headers.get('X-EventSphere-Printable')==='1'&&type==='text/html'){
    // The server explicitly marked a printable HTML fallback. Navigate normally
    // rather than injecting HTML or pretending it is a PDF attachment.
    await response.text();startNavigation();location.assign(key);return;
   }
   const allowed=['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/pdf','text/csv'];
   const filename=disposition.match(/^attachment;\s*filename="([A-Za-z0-9_.-]+)"$/i)?.[1];
   // Report Centre validation can return its configuration page with HTTP 200.
   // Preserve the specific error instead of treating HTML as a downloaded file.
   if(type==='text/html'&&!filename){
    const doc=new DOMParser().parseFromString(await response.text(),'text/html');
    const error=doc.querySelector('.alert-warning,.alert-danger');
    throw new Error(error?.textContent.trim()||loader.dataset.downloadError||'Could not generate the file. Please try again.');
   }
   if(!filename||!allowed.includes(type))throw new Error(loader.dataset.downloadError||'Could not generate the file. Please try again.');
   const bytes=await response.blob();
   if(!bytes.size)throw new Error(loader.dataset.downloadError||'Could not generate the file. Please try again.');
   const objectUrl=URL.createObjectURL(bytes),link=document.createElement('a');
   try{link.href=objectUrl;link.download=filename;link.hidden=true;document.body.append(link);link.click();}
   finally{link.remove();window.setTimeout(()=>URL.revokeObjectURL(objectUrl),60000);}
   downloadMessage(loader.dataset.downloadReady||'Your file is ready. Check your downloads.');
  }catch(error){
   if(error.name==='AbortError')downloadMessage(loader.dataset.downloadCancelled||'Download cancelled.');
   else downloadMessage(error instanceof Error&&error.message!== 'Failed to fetch'?error.message:(loader.dataset.downloadError||'Could not generate the file. Please try again.'),true);
  }finally{if(downloads.get(key)===controller)downloads.delete(key);finish();}
 }
 document.addEventListener('click',event=>{
  if(event.defaultPrevented||event.button!==0||event.metaKey||event.ctrlKey||event.shiftKey||event.altKey)return;
  const link=event.target.closest?.('a[href]');if(!link||link.hasAttribute('download')||link.hasAttribute('data-bs-toggle')||link.hasAttribute('data-es-no-loader')||(link.target&&link.target!=='_self'))return;
  const target=new URL(link.href,location.href);if(!internal(target))return;
  if(reportDownload(target)){event.preventDefault();void download(target);return;}
  if(target.searchParams.has('export'))return;
  if(target.pathname===location.pathname&&target.search===location.search&&target.hash)return;
  pending(event);
 });
 document.addEventListener('submit',event=>{
  const form=event.target;if(!(form instanceof HTMLFormElement)||event.defaultPrevented||form.hasAttribute('data-es-no-loader'))return;
  const button=event.submitter;
  const targetWindow=button?.getAttribute('formtarget')||form.getAttribute('target')||'_self';if(targetWindow!=='_self')return;
  const target=new URL(button?.getAttribute('formaction')||form.getAttribute('action')||location.href,location.href);
  if(!internal(target))return;
  const method=(button?.getAttribute('formmethod')||form.getAttribute('method')||'get').toLowerCase();
  if(method==='dialog')return;
  if(method==='get'){
   // GET forms replace the action query string with the successful form controls.
   const data=button?new FormData(form,button):new FormData(form);
   target.search=new URLSearchParams(data).toString();
   if(reportDownload(target)){event.preventDefault();void download(target);return;}
   if(target.searchParams.has('export'))return;
  }
  pending(event);
 });
 // Native navigation has no completion callback on the old document. On actual
 // departure it is released by pagehide; Escape provides an explicit cancel.
 window.addEventListener('keydown',event=>{
  if(event.key!=='Escape'||event.defaultPrevented)return;
  for(const controller of downloads.values())controller.abort();
  if(navigationEnd){window.stop();clearNavigation();}
 });
 window.addEventListener('pagehide',reset);
 window.addEventListener('pageshow',event=>{if(event.persisted)reset();});
})();
