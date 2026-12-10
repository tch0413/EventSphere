'use strict';
// Offline lifecycle fixture: no application DB or real browser downloads.
const assert=require('node:assert/strict');
const vm=require('node:vm');
const fs=require('node:fs');
const path=require('node:path');
const sleep=ms=>new Promise(r=>setTimeout(r,ms));
const handlers={},windowHandlers={},notice={dataset:{},classList:{toggle(){}},setAttribute(){}};
const loader={hidden:true,dataset:{}};let status=null,downloaded=[],fetchImpl,stopCount=0;
const document={querySelector(s){return s==='[data-es-loader]'?loader:s==='[data-es-download-status]'?status:null;},addEventListener(k,f){handlers[k]=f;},createElement(tag){return tag==='a'?{click(){downloaded.push(this.download);},remove(){}}:notice;},body:{append(el){if(el===notice)status=el;}}};
class Form{constructor(fields){this.fields=fields;}getAttribute(){return null;}hasAttribute(){return false;}}
class FormData{constructor(form){this.fields=form.fields;}[Symbol.iterator](){return Object.entries(this.fields)[Symbol.iterator]();}}
const location={href:'http://localhost/T4Y/index.php',origin:'http://localhost',pathname:'/T4Y/index.php',search:'',assign(){}};
const window={setTimeout:(fn,ms)=>{const t=setTimeout(fn,ms);if(ms===60000)t.unref();return t;},clearTimeout,addEventListener(k,f){windowHandlers[k]=f;},stop(){stopCount++;}};
const context={window,document,location,URL,URLSearchParams,FormData,HTMLFormElement:Form,AbortController,DOMParser:class{parseFromString(text){return {querySelector(){return {textContent:text};}};}},fetch:(...a)=>fetchImpl(...a)};
vm.runInNewContext(fs.readFileSync(path.join(__dirname,'../assets/experience.js'),'utf8'),context);
function click(url){const link={href:new URL(url,location.href).href,hasAttribute(){return false;}};const event={button:0,defaultPrevented:false,target:{closest(){return link;}},preventDefault(){this.defaultPrevented=true;}};handlers.click(event);return event;}
function submit(fields){const event={target:new Form(fields),defaultPrevented:false,preventDefault(){this.defaultPrevented=true;}};handlers.submit(event);return event;}
function response(blob){return {ok:true,headers:{get(k){return {'Content-Disposition':'attachment; filename="fixture.csv"','Content-Type':'text/csv'}[k]||null;}},blob};}
(async()=>{
 let finishBody;fetchImpl=async()=>response(()=>new Promise(r=>{finishBody=r;}));
 assert.equal(submit({page:'report',report_format:'csv'}).defaultPrevented,true);
 await sleep(170);assert.equal(loader.hidden,false);
 finishBody(new Blob(['header\nvalue\n']));await sleep(15);assert.equal(loader.hidden,true);assert.deepEqual(downloaded,['fixture.csv']);console.log('PASS GET report form loader waits for complete body');
 const other=window.esLoading.begin();fetchImpl=async()=>response(async()=>new Blob(['a']));click('?page=report&report_format=csv');await sleep(160);assert.equal(loader.hidden,false);other();assert.equal(loader.hidden,true);console.log('PASS overlapping operations only clear after last completion');
 fetchImpl=async()=>{await sleep(160);return {ok:false,text:async()=> 'Narrow the filters.'};};click('?page=report&report_format=csv');await sleep(130);assert.equal(loader.hidden,false);await sleep(70);assert.equal(loader.hidden,true);assert.equal(status.textContent,'Narrow the filters.');console.log('PASS failed HTTP response clears loader');
 fetchImpl=async()=>{throw new TypeError('Failed to fetch');};click('?page=report&report_format=csv');await sleep(20);assert.equal(loader.hidden,true);console.log('PASS network failure clears loader');
 fetchImpl=async(_url,{signal})=>new Promise((_,reject)=>signal.addEventListener('abort',()=>reject(Object.assign(new Error('cancelled'),{name:'AbortError'}))));click('?page=report&report_format=csv');await sleep(160);assert.equal(loader.hidden,false);windowHandlers.keydown({key:'Escape'});await sleep(20);assert.equal(loader.hidden,true);console.log('PASS cancellation clears download operation');
 const nav=submit({page:'report',report_kind:'events',report_format:'csv',report_preview:'1'});assert.equal(nav.defaultPrevented,false);await sleep(160);assert.equal(loader.hidden,false);windowHandlers.pagehide({});assert.equal(loader.hidden,true);console.log('PASS report preview follows normal navigation');
 const event=click('?page=dashboard');event.preventDefault();await sleep(160);assert.equal(loader.hidden,true);console.log('PASS prevented navigation does not show loader');
 click('?page=dashboard');await sleep(160);assert.equal(loader.hidden,false);windowHandlers.keydown({key:'Escape'});assert.equal(loader.hidden,true);assert.equal(stopCount,1);console.log('PASS explicit navigation cancellation clears loader');
 const end=window.esLoading.begin();await sleep(160);windowHandlers.pageshow({persisted:false});assert.equal(loader.hidden,false);end();assert.equal(loader.hidden,true);console.log('PASS initial pageshow does not erase active operations');
})().catch(error=>{console.error(error);process.exitCode=1;});
