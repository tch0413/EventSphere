<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/uam_phase2.php';
require_once dirname(__DIR__).'/modules/UserAccount.php';
require_once dirname(__DIR__).'/app/account_security.php';
function ck(bool $x,string $label):void{if(!$x)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function must(bool $x,string $m='Not permitted'):void{if(!$x)throw new DomainException($m);}
function e(mixed $x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $x):string{return $x;}
function url(string $p,array $q=[]):string{return '?page='.$p;}
function csrfInput():string{return '<input name="csrf" value="fixture">';}
function verifyCsrf():void{must(($_POST['csrf']??null)==='fixture','Invalid form token');}
function panel(string $x):void{echo '<section>'.e($x);}
function endPanel():void{echo '</section>';}
function secret():string{return str_repeat('x',32);}
function token():string{return bin2hex(random_bytes(24));}
function tx(callable $f):mixed{return $f();}
function requireLogin():array{global $account;return $account;}
function one(string $sql,array $p=[]):?array{global $account;must(str_contains($sql,'FROM users WHERE id=? FOR UPDATE'));return $account;}
function q(string $sql,array $p=[]):bool{global $account,$writes;$writes[]=$sql;if(str_starts_with($sql,'UPDATE users SET password_hash=')){[$account['password_hash'],$account['current_session_hash']]=[$p[0],$p[1]];$account['force_password_change']=0;}return true;}
function audit(string $a,string $b,int $id,string $d=''):void{global $audits;$audits[]=$a;}
function loginThrottleCheck(string $k,string $p):void{}
function loginThrottleFailure(string $k,string $p):int{global $failures;return ++$failures;}
function loginThrottleSuccess(string $k,string $p):void{global $failures;$failures=0;}
function message(string $m):void{}
function pendingBookingEvent():?int{return null;}
class TestRedirect extends RuntimeException{}
function go(string $p,array $q=[]):never{throw new TestRedirect($p);}
function afterUnifiedLogin():never{go('dashboard');}
$local=['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost'];
$enabled=fn(array $s,bool $marker=true,string $mode='local',string $host='127.0.0.1',string $db='eventsphere_tidb_retry',bool $web=true)=>demoEmailPolicyEnabled($s,$marker,$mode,$host,$db,$web);
ck($enabled($local),'Explicit local demo gate accepts intended database');
ck(!$enabled($local,false)&&!$enabled($local,true,'cloud')&&!$enabled($local,true,'local','192.0.2.1')&&!$enabled($local,true,'local','127.0.0.1','another_db')&&!$enabled($local,true,'local','127.0.0.1','eventsphere_tidb_retry',false),'Demo disabled without correct opt-in, target and HTTP runtime');
ck(!$enabled(['REMOTE_ADDR'=>'192.0.2.1','HTTP_HOST'=>'localhost'])&&!$enabled(['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'example.test'])&&!$enabled($local+['HTTP_X_FORWARDED_FOR'=>'192.0.2.1']),'Remote, nonlocal host and forwarded requests denied');
ck(!emailActionAllowed(['verified_at'=>null])&&emailActionAllowed(['verified_at'=>'2026-01-01']),'Default verification policy retained outside demo');
$account=['id'=>9,'email'=>'fixture@example.test','status'=>'active','password_hash'=>password_hash('ExistingPassword1!',PASSWORD_DEFAULT),'verified_at'=>null,'force_password_change'=>1,'current_session_hash'=>hash('sha256','oldkey')];
$_SESSION=['login_key'=>'oldkey'];$_POST=[];$_GET=['page'=>'account','tab'=>'security'];$writes=[];$audits=[];$failures=0;
ob_start();uamPasswordChangeForm($account);$html=ob_get_clean();
ck(str_contains($html,'name="current_password"')&&str_contains($html,'name="new_password"')&&str_contains($html,'name="confirm_new_password"')&&!str_contains($html,'name="otp"')&&substr_count($html,'data-password-rule=')===4,'Single direct password form and four live rules; no OTP field');
authAssertRequestAllowed($account,'POST','account','password_change');ck(true,'Temporary password route remains available');
function submit(string $current,string $new='NewPassword12!',string $confirm='NewPassword12!',bool $csrf=true):void{$_POST=['action'=>'password_change','uam_form'=>uamFormToken('password_change'),'csrf'=>$csrf?'fixture':'invalid','current_password'=>$current,'new_password'=>$new,'confirm_new_password'=>$confirm];uamHandle();}
try{submit('wrong');throw new RuntimeException('wrong password accepted');}catch(UamFormError $e){ck(isset($e->fields['current_password'])&&count($writes)===0&&$failures===1,'Incorrect current password rejected, failure counted, no writes');}
try{submit('ExistingPassword1!','weak','weak');throw new RuntimeException('weak password accepted');}catch(UamFormError $e){ck(isset($e->fields['new_password'])&&count($writes)===0,'Weak password rejected server-side');}
try{submit('ExistingPassword1!','NewPassword12!','WrongPassword1!');throw new RuntimeException('mismatched password accepted');}catch(UamFormError $e){ck(isset($e->fields['confirm_new_password'])&&count($writes)===0,'Mismatched password rejected');}
try{submit('ExistingPassword1!','NewPassword12!','NewPassword12!',false);throw new RuntimeException('CSRF missing');}catch(DomainException $e){ck(count($writes)===0,'Invalid CSRF rejected');}
try{submit('ExistingPassword1!','ExistingPassword1!','ExistingPassword1!');throw new RuntimeException('Temporary password reuse accepted');}catch(UamFormError $e){ck(isset($e->fields['new_password'])&&count($writes)===0,'Temporary password cannot be reused to clear first-login requirement');}
try{submit('ExistingPassword1!');throw new RuntimeException('No redirect');}catch(TestRedirect $e){ck($e->getMessage()==='dashboard'&&password_verify('NewPassword12!',$account['password_hash'])&&$account['force_password_change']===0&&$account['current_session_hash']===hash('sha256',$_SESSION['login_key'])&&$_SESSION['login_key']!=='oldkey'&&$audits===['change_password']&&$failures===0,'Password changed and hashed, old sessions revoked, staff onboarding cleared, audit and throttle reset');}
ck(count($writes)===5&&str_contains($writes[1],'auth_tokens')&&str_contains($writes[2],'account_password_otps')&&str_contains($writes[3],'mfa_challenges')&&str_contains($writes[4],'auth_email_otps'),'Outstanding challenges invalidated; no email or OTP generated');
