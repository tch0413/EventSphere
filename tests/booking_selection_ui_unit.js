'use strict';
// Offline DOM contract for the actual booking-selection script (Node.js).
const assert = require('node:assert/strict');
function quantity(max, disabled=false) {
  const button=()=>({hidden:true,disabled:false,addEventListener(name,fn){this[name]=fn;}});
  const minus=button(),plus=button();
  return {valueAsNumber:0, max:String(max), disabled, validity:{valid:true},minus,plus,
    set value(v){this.valueAsNumber=Number(v);},
    closest:()=>({querySelector:s=>s==='[data-selection-minus]'?minus:plus})};
}
const a=quantity(4), b=quantity(4), sold=quantity(0,true);
const button={disabled:false};
const bundle={value:'0',selectedOptions:[{dataset:{ticketCount:'0'}}]};
const listeners={};
const form={querySelector:s=>s.startsWith('button')?button:bundle,querySelectorAll:()=>[a,b,sold],addEventListener:(name,fn)=>{listeners[name]=fn;}};
const status={closest:()=>form,dataset:{limit:'4',empty:'empty',invalid:'invalid',over:'over',ready:'ready'},textContent:''};
global.document={querySelectorAll:()=>[status]};
require('../assets/booking-selection.js');
function check(label,state){assert.equal(status.textContent,state,label);assert.equal(button.disabled,state!=='ready',label);console.log('PASS '+label);}
function set(input,n){input.valueAsNumber=n;listeners.input();}
function select(id,count){bundle.value=id;bundle.selectedOptions=[{dataset:{ticketCount:String(count)}}];listeners.change();}
check('Initial zero disables reserve','empty');set(a,-1);check('Negative disabled','invalid');set(a,1.5);check('Fraction disabled','invalid');set(a,NaN);check('Blank disabled','invalid');set(a,1);check('One ticket enables reserve','ready');set(a,4);check('Maximum enabled','ready');set(b,1);check('Combined limit enforced','over');set(a,0);set(b,0);check('All zero disabled','empty');let prevented=false;listeners.submit({preventDefault:()=>{prevented=true;}});assert.ok(prevented);select('1',2);check('Valid bundle works with zero manual quantities','ready');assert.ok(a.disabled&&b.disabled&&sold.disabled);select('2',5);check('Oversized bundle disabled','over');select('0',0);check('Manual fields restored','empty');assert.ok(!a.disabled&&!b.disabled&&sold.disabled);
set(a,4);a.max='2';listeners['es:availability']();check('Live inventory decrease requires correction','invalid');set(a,2);check('Corrected quantity can reserve','ready');status.dataset.opsOpen='0';listeners['es:availability']();check('Closed live inventory disables reserve','Booking is currently unavailable. Availability updates automatically.');status.dataset.opsOpen='1';listeners['es:availability']();check('Reopened inventory restores booking','ready');

set(a,0);set(b,0);
assert.ok(a.readOnly && !a.plus.hidden && a.minus.disabled && sold.plus.disabled);
a.plus.click();check('Plus selects one ticket','ready');assert.equal(a.valueAsNumber,1);
a.minus.click();check('Minus permits empty selection before reserving','empty');assert.equal(a.valueAsNumber,0);
a.plus.click();a.plus.click();b.plus.click();b.plus.click();assert.equal(a.valueAsNumber+b.valueAsNumber,4);assert.ok(a.plus.disabled&&b.plus.disabled);b.plus.click();assert.equal(b.valueAsNumber,2);console.log('PASS Stepper respects category and combined limits');
select('1',2);assert.ok(a.minus.disabled&&a.plus.disabled&&b.minus.disabled&&b.plus.disabled);console.log('PASS Bundle disables both manual stepper buttons');
select('0',0);assert.ok(!a.minus.disabled);a.max='1';listeners['es:availability']();check('Live quota drop blocks reserve','invalid');a.minus.click();check('Minus can correct stale quantity','ready');
status.dataset.opsOpen='0';listeners['es:availability']();assert.ok(a.minus.disabled&&a.plus.disabled);console.log('PASS Closed sale disables stepper');
status.dataset.opsOpen='1';listeners['es:availability']();assert.ok(!a.minus.disabled);console.log('PASS Reopened sale restores stepper');
