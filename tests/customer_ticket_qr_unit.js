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
verifyQR(window.eventSphereDrawDemoQr,demo,'Local payment demonstration QR remains unchanged');
assert.throws(()=>window.eventSphereDrawAdmissionQr(canvasFixture(),demo));
assert.throws(()=>window.eventSphereDrawDemoQr(canvasFixture(),admission));
console.log('PASS Payment and admission encoders reject each other’s payloads');
