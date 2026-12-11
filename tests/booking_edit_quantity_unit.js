'use strict';
const assert = require('node:assert/strict');
function row(initial,max,cents) {
  const input={value:String(initial),max:String(max),get valueAsNumber(){return Number(this.value);}};
  const button=()=>({hidden:true,disabled:false,addEventListener(name,fn){this[name]=fn;}});
  const minus=button(),plus=button();
  return {input,minus,plus,dataset:{unitCents:String(cents)},querySelector(s){return {'[data-editor-qty]':input,'[data-editor-minus]':minus,'[data-editor-plus]':plus}[s];}};
}
const a=row(1,3,18000),b=row(1,4,2050),save={},preview={},note={};
const form={querySelector:()=>save,addEventListener(name,fn){this[name]=fn;}};
const root={dataset:{limit:'4',unsaved:'preview',invalid:'invalid'},closest:()=>form,querySelector:s=>s==='[data-editor-total]'?preview:note,querySelectorAll:()=>[a,b]};
global.document={querySelectorAll:()=>[root]};
require('../assets/booking-edit-quantity.js');
function check(label,fn){fn();console.log('PASS '+label);}
check('Initial total includes fees and controls enabled',()=>{assert.equal(preview.textContent,'RM 200.50');assert.equal(a.input.readOnly,true);assert.equal(a.plus.hidden,false);});
check('Plus updates value and total immediately',()=>{a.plus.click();assert.equal(a.input.value,'2');assert.equal(preview.textContent,'RM 380.50');});
check('Category and combined limits enforced',()=>{a.plus.click();assert.equal(a.input.value,'3');assert.ok(a.plus.disabled&&b.plus.disabled);a.plus.click();assert.equal(a.input.value,'3');});
check('Individual category can reach zero',()=>{b.minus.click();assert.equal(b.input.value,'0');assert.equal(preview.textContent,'RM 540.00');assert.ok(b.minus.disabled);});
check('Last ticket cannot be removed',()=>{a.minus.click();a.minus.click();a.minus.click();assert.equal(a.input.value,'1');assert.ok(a.minus.disabled);assert.equal(save.disabled,false);});
check('Invalid submission is stopped',()=>{a.input.value='0';let prevented=false;form.submit({preventDefault(){prevented=true;}});assert.ok(prevented&&save.disabled);});
