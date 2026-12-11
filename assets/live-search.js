/* Live, same-origin, authorised GET searches. No local-only filtering of paged data. */
(() => {
 'use strict';
 const main = () => document.getElementById('main-content');
 const selector = 'input[type="search"],input[name="q"],input[name="search"],input[name$="_search"],input[name$="_q"],input[name="session_name"]';
 const isSearch = input => input instanceof HTMLInputElement && input.matches(selector) && input.form?.method.toLowerCase() === 'get' && main()?.contains(input);
 const searchInputs = root => [...root.querySelectorAll(selector)].filter(input => input.form?.method.toLowerCase() === 'get' && !['hidden','checkbox','radio'].includes(input.type));
 let timer, controller, version=0, lastInput=null, status;
 const pagination = /^(p|offset|list_page|user_page|event_page|shift_page|venue_page|history_page|event_p|ticket_page|ticket_type_page|issuance_page|comp_page|booking_page|payment_page|session_page|faq_page|promotion_page|record_page)$/;
 function targetFor(input) {
  const form=input.form, target=new URL(form.getAttribute('action')||location.href,location.href);
  if(target.origin!==location.origin || target.pathname.replace(/\/index\.php$/i,'/')!==location.pathname.replace(/\/index\.php$/i,'/'))return null;
  target.search=new URLSearchParams(new FormData(form)).toString();
  [...target.searchParams.keys()].forEach(k=>{if(pagination.test(k))target.searchParams.delete(k);});
  target.hash='';return target;
 }
 function announce(input,message,busy=false) {
  if(!status?.isConnected || status.previousElementSibling!==input.form){status?.remove();status=document.createElement('p');status.className='es-live-search-status';status.setAttribute('role','status');input.form.after(status);}
  status.textContent=message;status.hidden=!message;
  input.form.setAttribute('aria-busy',String(busy));
 }
 function clearHighlights(){
  if(window.CSS?.highlights)CSS.highlights.delete('eventsphere-search');
  document.querySelectorAll('mark[data-es-match]').forEach(mark=>{const parent=mark.parentNode;mark.replaceWith(document.createTextNode(mark.textContent));parent?.normalize();});
 }
 function highlight(root,term){
  clearHighlights();if(!root||!term.trim())return;
  const literal=term.trim().replace(/[.*+?^${}()|[\]\\]/g,'\\$&');
  const re=new RegExp(literal,'giu');
  const walker=document.createTreeWalker(root,NodeFilter.SHOW_TEXT,{acceptNode(node){
   const el=node.parentElement;
   if(!el||!node.nodeValue.trim()||el.closest('script,style,textarea,input,select,option,button,svg,[hidden],.es-live-search-status,[data-es-loader],.visually-hidden'))return NodeFilter.FILTER_REJECT;
   if(el.closest('form[method="get"]'))return NodeFilter.FILTER_REJECT;
   return NodeFilter.FILTER_ACCEPT;
  }});
  const nodes=[];while(walker.nextNode())nodes.push(walker.currentNode);
  const ranges=[];for(const node of nodes){
   const matches=[...node.nodeValue.matchAll(re)];if(!matches.length)continue;
   if(window.CSS?.highlights&&window.Highlight){for(const m of matches){const r=new Range();r.setStart(node,m.index);r.setEnd(node,m.index+m[0].length);ranges.push(r);}}
   else{const frag=document.createDocumentFragment();let pos=0;for(const m of matches){frag.append(node.nodeValue.slice(pos,m.index));const mark=document.createElement('mark');mark.dataset.esMatch='';mark.textContent=m[0];frag.append(mark);pos=m.index+m[0].length;}frag.append(node.nodeValue.slice(pos));node.replaceWith(frag);}
  }
  if(window.CSS?.highlights&&window.Highlight)CSS.highlights.set('eventsphere-search',new Highlight(...ranges));
 }
 window.esHighlightSearch=highlight;
 // Preserve the active form and unchanged DOM (including existing event handlers).
 // All changed action forms/links use the server response's current record identifiers.
 function update(oldNode,newNode,oldForm,newForm){
  if(oldNode===oldForm&&newNode===newForm)return;
  if(oldNode.isEqualNode(newNode))return;
  if(oldNode.nodeType!==newNode.nodeType||oldNode.nodeName!==newNode.nodeName){oldNode.replaceWith(document.importNode(newNode,true));return;}
  if(oldNode.nodeType!==Node.ELEMENT_NODE){oldNode.nodeValue=newNode.nodeValue;return;}
  if(oldNode.matches('script,style,link'))return;
  for(const a of [...oldNode.attributes])if(!newNode.hasAttribute(a.name))oldNode.removeAttribute(a.name);
  for(const a of newNode.attributes)if(oldNode.getAttribute(a.name)!==a.value)oldNode.setAttribute(a.name,a.value);
  if(oldNode.matches('input,textarea,select')){if('value' in oldNode)oldNode.value=newNode.value;if('checked' in oldNode)oldNode.checked=newNode.checked;}
  // Align the branch containing the search form even if a notice or results count changes.
  const oldChildren=[...oldNode.childNodes], newChildren=[...newNode.childNodes];
  const oi=oldChildren.findIndex(n=>n===oldForm||n.contains(oldForm));
  const ni=newChildren.findIndex(n=>n===newForm||n.contains(newForm));
  if(oi>=0&&ni>=0){
   const branch=oldChildren[oi];
   const beforeOld=oldChildren.slice(0,oi),beforeNew=newChildren.slice(0,ni);
   for(let i=0;i<Math.max(beforeOld.length,beforeNew.length);i++){const a=beforeOld[i],b=beforeNew[i];if(a&&b)update(a,b,oldForm,newForm);else if(a)a.remove();else if(b)oldNode.insertBefore(document.importNode(b,true),branch);}
   update(branch,newChildren[ni],oldForm,newForm);
   // Reconcile trailing nodes; unchanged nodes retain listeners.
   reconcile(oldNode,oldChildren.slice(oi+1),newChildren.slice(ni+1),oldForm,newForm);
  }else reconcile(oldNode,oldChildren,newChildren,oldForm,newForm);
 }
 function reconcile(parent,oldChildren,newChildren,oldForm,newForm){
  for(let i=0;i<Math.max(oldChildren.length,newChildren.length);i++){
   const a=oldChildren[i],b=newChildren[i];
   if(a&&b)update(a,b,oldForm,newForm);else if(a)a.remove();else if(b)parent.append(document.importNode(b,true));
  }
 }
 async function run(input,token){
  if(token!==version||!input.isConnected)return;
  const target=targetFor(input);if(!target)return;
  controller=new AbortController();const current=controller;
  announce(input,'Searching…',true);
  try{
   const response=await fetch(target.href,{credentials:'same-origin',cache:'no-store',signal:current.signal,headers:{'Accept':'text/html'}});
   if(!response.ok||response.redirected||!response.headers.get('content-type')?.includes('text/html'))throw Error('Search unavailable');
   const doc=new DOMParser().parseFromString(await response.text(),'text/html');
   if(token!==version||current.signal.aborted)return;
   const next=doc.getElementById('main-content'), root=main();
   const position=searchInputs(root).indexOf(input), replacement=next&&searchInputs(next)[position];
   if(!next||!replacement||replacement.name!==input.name||replacement.form.querySelector('[name="page"]')?.value!==input.form.querySelector('[name="page"]')?.value)throw Error('Search unavailable');
   const value=input.value, active=document.activeElement===input, start=input.selectionStart,end=input.selectionEnd;
   clearHighlights();status?.remove();status=null;
   update(root,next,input.form,replacement.form);
   const retained=input.isConnected?input:searchInputs(root)[position];
   if(!retained)throw Error('Search unavailable');
   retained.value=value;lastInput=retained;
   if(active){retained.focus({preventScroll:true});try{retained.setSelectionRange(start,end);}catch(_){}}
   history.replaceState(history.state,'',target.href);
   highlight(root,value);
   announce(retained,'');
   document.dispatchEvent(new CustomEvent('es:search-updated',{detail:{root}}));
  }catch(error){if(error.name!=='AbortError'&&token===version){announce(input,'Live search unavailable. Press Enter or use Search to retry.');}}
 }
 function queue(input){
  if(!isSearch(input))return;
  lastInput=input;const token=++version;clearTimeout(timer);controller?.abort();
  highlight(main(),input.value);announce(input,'Searching…',true);
  timer=setTimeout(()=>run(input,token),250);
 }
 document.addEventListener('input',e=>{if(!e.isComposing&&isSearch(e.target))queue(e.target);});
 document.addEventListener('compositionend',e=>{if(isSearch(e.target))queue(e.target);});
 document.addEventListener('submit',e=>{if(searchInputs(e.target).length){++version;clearTimeout(timer);controller?.abort();}});
 document.addEventListener('pagehide',()=>{++version;clearTimeout(timer);controller?.abort();});
 const initial=main()&&searchInputs(main()).find(input=>input.value.trim());if(initial)highlight(main(),initial.value);
})();
