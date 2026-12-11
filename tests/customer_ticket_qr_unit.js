'use strict';
const assert=require('node:assert/strict');
const jsQR=require('../assets/jsqr.min.js');
global.window={};require('../assets/booking-demo-qr-encoder.js');
function canvasFixture(){
 const c={width:0,height:0,pixels:null};
 const ctx={fillStyle:'#fff',fillRect(x,y,w,h){if(!c.pixels)c.pixels=new Uint8ClampedArray(c.width*c.height*4);const color=this.fillStyle==='#fff'?[255,255,255,255]:[20,46,67,255];for(let i=y;i<y+h;i++)for(let j=x;j<x+w;j++)c.pixels.set(color,(i*c.width+j)*4);}};
 c.getContext=()=>ctx;return c;
}
function verifyQR(draw,text,label){const canvas=canvasFixture();draw(canvas,text);const decoded=jsQR(canvas.pixels,canvas.width,canvas.height);assert.equal(decoded?.data,text);console.log('PASS '+label);}
const admission='T4Y:12345:'+ 'a'.repeat(32)+':'+ 'b'.repeat(28);
const booking='ESB:14:'+ 'd'.repeat(64);
verifyQR(window.eventSphereDrawAdmissionQr,booking,'Booking QR round-trips through staff jsQR decoder');
const demo='EVENTSPHERE-DEMO-NONPAYABLE:'+ 'c'.repeat(32);
verifyQR(window.eventSphereDrawAdmissionQr,admission,'Local admission encoder round-trips through staff jsQR decoder');
verifyQR(window.eventSphereDrawDemoQr,demo,'Branded nonpayable QR round-trips through staff jsQR decoder');
assert.throws(()=>window.eventSphereDrawAdmissionQr(canvasFixture(),demo));
assert.throws(()=>window.eventSphereDrawDemoQr(canvasFixture(),admission));
console.log('PASS Payment and admission encoders reject each other’s payloads');
// Check many deterministic demo tokens, including a deliberately high-contrast logo area.
const crypto=require('node:crypto');
for(let i=0;i<40;i++){
 const payload='EVENTSPHERE-DEMO-NONPAYABLE:'+crypto.createHash('sha256').update('phase3-demo-'+i).digest('hex').slice(0,32);
 const c=canvasFixture();window.eventSphereDrawDemoQr(c,payload);assert.equal(c.width,225);
 assert.equal(jsQR(c.pixels,c.width,c.height)?.data,payload);
 // The visible logo is contained within the seven cleared modules. Test an opaque
 // dark rectangle covering that entire area as an additional decoding stress case.
 const start=95;for(let y=start;y<start+35;y++)for(let x=start;x<start+35;x++)c.pixels.set([20,46,67,255],(y*c.width+x)*4);
 assert.equal(jsQR(c.pixels,c.width,c.height)?.data,payload);
 if(i<3){const scale=3,size=c.width*scale,pixels=new Uint8ClampedArray(size*size*4);for(let y=0;y<size;y++)for(let x=0;x<size;x++){const offset=(Math.floor(y/scale)*c.width+Math.floor(x/scale))*4;pixels.set(c.pixels.subarray(offset,offset+4),(y*size+x)*4);}assert.equal(jsQR(pixels,size,size)?.data,payload);}
}
console.log('PASS 40 branded demo tokens and centre-logo stress cases, including enlarged pixel copies');
