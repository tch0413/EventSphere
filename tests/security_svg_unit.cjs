'use strict';
const fs=require('node:fs'), vm=require('node:vm'), assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/../assets/app.js','utf8');
const helper=source.slice(source.indexOf('function buildSafeAnalyticsSvg'),source.indexOf('// Confirm actions'));
const ns='http://www.w3.org/2000/svg';
const element=(name,attrs={},children=[],namespaceURI=ns)=>({nodeType:1,localName:name,namespaceURI,attributes:Object.entries(attrs).map(([name,value])=>({name,value,namespaceURI:name==='xmlns'?'http://www.w3.org/2000/xmlns/':null})),childNodes:children});
let input;
const context=vm.createContext({DOMParser:class{parseFromString(){return {documentElement:input,getElementsByTagName:()=>[]};}},document:{createElementNS:(n,name)=>({n,name,attributes:{},children:[],setAttribute(k,v){this.attributes[k]=v;},appendChild(x){this.children.push(x);}}),createTextNode:value=>({value})}});
vm.runInContext(helper,context);const build=()=>vm.runInContext('buildSafeAnalyticsSvg("<svg/>")',context);
input=element('svg',{xmlns:ns,viewBox:'0 0 760 225'},[element('circle',{cx:'5',cy:'5',fill:'#abc'},[element('title',{},[{nodeType:3,nodeValue:'A & B'}])])]);assert.equal(build().children[0].children[0].children[0].value,'A & B');
console.log('PASS expected SVG chart geometry and text');
for(const child of [element('script'),element('foreignObject'),element('circle',{onload:'x'}),element('circle',{fill:'url(https://example.invalid/x)'}),element('a',{href:'https://example.invalid'}),element('circle',{},[],'http://www.w3.org/1999/xhtml')]){input=element('svg',{xmlns:ns},[child]);assert.throws(build);}
console.log('PASS unexpected executable elements, event attributes, URLs and namespaces rejected');
input=element('svg',{xmlns:ns},[element('title',{},[{nodeType:3,nodeValue:'<script>text only</script>'}])]);assert.equal(build().children[0].children[0].value,'<script>text only</script>');console.log('PASS text never interpreted as markup');
assert.throws(()=>vm.runInContext('buildSafeAnalyticsSvg("<!DOCTYPE svg><svg/>")',context));console.log('PASS document type declarations rejected');
