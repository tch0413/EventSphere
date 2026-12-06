<?php
declare(strict_types=1);
require_once __DIR__.'/../app/security_hardening.php';
function secAssert(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function secReject(callable $fn):bool{try{$fn();return false;}catch(DomainException){return true;}}
secAssert(securityPlainText('A <b>meeting</b><script>alert(1)</script>')==='A meeting','Tags and script contents stripped');
secAssert(secReject(fn()=>securityPlainText('<script>unclosed')),'Unclosed executable block refused');
secAssert(secReject(fn()=>securityPlainText("A\0B")),'NUL rejected');
secAssert(secReject(fn()=>securityPlainText("\xff")),'Invalid UTF-8 rejected');
$_POST=['title'=>['bad']];secAssert(secReject(fn()=>securityPostScalar('title',20,true)),'Array rejected for scalar');
$_POST=['title'=>str_repeat('a',21)];secAssert(secReject(fn()=>securityPostScalar('title',20,true)),'Oversize value rejected');
$_POST=['title'=>'<b></b>'];secAssert(secReject(fn()=>securityPostScalar('title',20,true)),'Empty sanitized required value rejected');
$_POST=['token'=>'<literal>'];secAssert(securityPostScalar('token',20,true)==='<literal>','Tokens not rewritten by text sanitizer');
$p='An Example <password> 123';$h=securityPasswordHash($p);secAssert(password_verify($p,$h)&&!password_verify('wrong',$h),'Password hash preserves exact value');
secAssert($h!==securityPasswordHash($p),'Unique salt per password hash');
if(in_array('argon2id',password_algos(),true))secAssert(password_get_info($h)['algoName']==='argon2id','Argon2id when available');
else secAssert(secReject(fn()=>securityPasswordHash(str_repeat('x',73))),'Bcrypt fallback refuses truncation');
$js=file_get_contents(__DIR__.'/../assets/app.js');secAssert(!preg_match('/\.innerHTML\s*=/', $js)&&str_contains($js,'createElementNS')&&str_contains($js,'replaceChildren(buildSafeAnalyticsSvg'),'Analytics DOM construction replaces HTML assignment');
$head=file_get_contents(__DIR__.'/../app/security_hardening.php');secAssert(str_contains($head,"object-src 'none'")&&str_contains($head,"frame-ancestors 'none'")&&!str_contains(explode('style-src',$head)[0],"'unsafe-inline'"),'CSP prohibits inline scripts and framing');
