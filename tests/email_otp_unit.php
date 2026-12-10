<?php
declare(strict_types=1);
// Offline fixture. SQL locking and SMTP delivery are separately verified on local XAMPP.
require_once __DIR__.'/../app/account_security.php';
require_once __DIR__.'/../app/email_otp.php';
require_once __DIR__.'/../app/uam_phase2.php';
require_once __DIR__.'/../app/security_hardening.php';
require_once __DIR__.'/../app/email_recovery.php';
require_once __DIR__.'/../features/MFA.php';
$_SESSION=[];$_POST=[];$_GET=[];
$u=['id'=>9,'email'=>'fixture@example.test','status'=>'active','password_hash'=>password_hash('ExistingPassword1!',PASSWORD_DEFAULT),'force_password_change'=>0,'current_session_hash'=>hash('sha256','fixture-login')];
$roles=['customer'];$u['staff_id']='SA00009';$rows=[];$deliveries=[];$factor=null;$signedIn=false;$loggedIn=false;$failures=[];$audits=[];
function ck(bool $x,string $label):void{if(!$x)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function reject(callable $f,string $label):void{try{$f();}catch(DomainException){ck(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
function must(bool $x,string $m='Not permitted'):void{if(!$x)throw new DomainException($m);}
function secret():string{return str_repeat('K',32);}function token(int $bytes=24):string{return bin2hex(random_bytes($bytes));}
function tx(callable $f):mixed{return $f();}
function all(string $sql,array $args=[]):array{global $roles;if(str_contains($sql,'user_roles'))return array_map(fn($r)=>['role'=>$r],$roles);if(str_contains($sql,'mfa_recovery_codes'))return [];throw new RuntimeException('Unexpected all query: '.$sql);}
function scalar(string $sql,array $args=[]):int{global $roles;return in_array($args[1]??'',$roles,true)?1:0;}
function one(string $sql,array $args=[]):?array{global $rows,$u,$factor;if(str_contains($sql,'FROM users'))return $u;if(str_contains($sql,'auth_email_otps'))return $rows[$args[1]]??null;if(str_contains($sql,'mfa_factors'))return $factor;throw new RuntimeException('Unexpected query: '.$sql);}
function q(string $sql,array $args=[]):bool{global $rows,$u,$factor;
 if(str_starts_with($sql,'INSERT INTO auth_email_otps')){$rows[$args[1]]=['user_id'=>$args[0],'purpose'=>$args[1],'flow_hash'=>$args[2],'credential_hash'=>$args[3],'otp_hash'=>$args[4],'sent_at'=>date('Y-m-d H:i:s'),'expires_at'=>date('Y-m-d H:i:s',time()+300),'attempts'=>0,'verified_at'=>null,'used_at'=>null];}
 elseif(str_starts_with($sql,'UPDATE auth_email_otps SET attempts'))$rows[$args[1]]['attempts']++;
 elseif(str_starts_with($sql,'UPDATE auth_email_otps SET verified_at')){$rows[$args[1]]['verified_at']=date('Y-m-d H:i:s');$rows[$args[1]]['expires_at']=date('Y-m-d H:i:s',time()+300);}
 elseif(str_starts_with($sql,'UPDATE auth_email_otps SET used_at')){if(isset($args[1])){if(!isset($args[2])||$rows[$args[1]]['flow_hash']===$args[2])$rows[$args[1]]['used_at']='now';}else foreach($rows as &$r)$r['used_at']='now';}
 elseif(str_starts_with($sql,'UPDATE users SET password_hash')){$u['password_hash']=$args[0];$u['current_session_hash']=null;$u['force_password_change']=0;}
 elseif(str_starts_with($sql,'INSERT INTO mfa_factors'))$factor=['id'=>1,'status'=>'active','encrypted_secret'=>$args[1]];
 elseif(str_starts_with($sql,"UPDATE mfa_factors SET status='disabled'"))$factor['status']='disabled';
 elseif(str_contains($sql,'auth_tokens')||str_contains($sql,'account_password_otps')||str_contains($sql,'mfa_challenges')||str_contains($sql,'mfa_recovery_codes')){}else throw new RuntimeException('Unexpected update: '.$sql);
 return true;
}
function loginThrottleCheck(string $k,string $p):void{}function loginThrottleFailure(string $k,string $p):int{global $failures;$failures[]=$k;return 0;}function loginSourceBudget():void{}
function user():?array{global $signedIn,$u;return $signedIn?$u:null;}function requireLogin():array{return user()??throw new DomainException('Sign in first');}
function req(string $k,int $max=255):string{return securityPostScalar($k,$max,true);}function optional(string $k,int $max=255):string{return securityPostScalar($k,$max,false);}
function verifyCsrf():void{must(($_POST['csrf']??'')==='fixture','CSRF rejected');}
function audit(string $a,string $b,int $id,string $d=''):void{global $audits;$audits[]=$a;}
function message(string $a):void{}class Redirect extends RuntimeException{}function go(string $page,array $extra=[]):never{throw new Redirect($page);}
function completeLogin(array $u,bool $verified=false):void{global $loggedIn;must($verified);$loggedIn=true;authClearPendingLogin();}function afterUnifiedLogin():never{go('dashboard');}
function expectGo(callable $f,string $page):void{try{$f();}catch(Redirect $r){ck($r->getMessage()===$page,'Redirects to '.$page);return;}throw new RuntimeException('Expected redirect');}
$send=function(string $to,string $purpose,string $code)use(&$deliveries){$deliveries[$purpose]=[$to,$code];};
foreach(['customer','organiser','staff'] as $role){$roles=[$role];ck(esOtpEligible(9),'Eligible recovery: '.$role);}foreach(['admin'] as $role){$roles=[$role];ck(!esOtpEligible(9),'No public recovery: '.$role);} $roles=['customer','staff'];ck(!esOtpEligible(9),'Mixed staff account excluded');$roles=['staff'];ck(esRecoveryMatches($u,'staff','SA00009'),'Staff ID and assigned role match');ck(!esRecoveryMatches($u,'staff','SA00010'),'Wrong Staff ID rejected');ck(!esRecoveryMatches($u,'customer',''),'Wrong recovery role rejected');$roles=['customer'];
esOtpIssue($u,'recovery',$send);$code=$deliveries['recovery'][1];$first=esOtpState('recovery');ck(preg_match('/^[0-9]{6}$/D',$code)===1&&$rows['recovery']['otp_hash']!==$code&&!array_key_exists('code',$first)&&!array_key_exists('otp',$first),'Six digits, keyed hash, no plaintext in session');
reject(fn()=>esOtpIssue($u,'recovery',$send),'60-second cooldown');
$wrong=$code==='000000'?'999999':'000000';reject(fn()=>esOtpVerify('recovery',$wrong),'Wrong OTP rejected');ck($rows['recovery']['attempts']===1&&count($failures)===1,'Wrong attempt persisted and rate limited');
$_SESSION['es_email_otp']['recovery']['flow']=token(32);reject(fn()=>esOtpVerify('recovery',$code),'Different session flow rejected');$_SESSION['es_email_otp']['recovery']=$first;
reject(fn()=>esOtpConsume($u,'recovery'),'Unverified password reset blocked');
esOtpIssue($u,'mfa_enable',$send);ck($rows['mfa_enable']['otp_hash']!==$rows['recovery']['otp_hash'],'Purpose separation');
esOtpVerify('recovery',$code);reject(fn()=>esOtpVerify('recovery',$code),'Verified OTP cannot be verified twice');
$_SESSION['es_recovery_role']='customer';$_GET=['page'=>'forgot'];$_POST=['action'=>'es_recovery_update','csrf'=>'fixture','password'=>'NewPassword123!','confirm'=>'NewPassword123!'];expectGo('esRecoveryHandle','forgot');ck(password_verify('NewPassword123!',$u['password_hash'])&&$u['current_session_hash']===null&&$rows['recovery']['used_at']!==null,'Recovery changes password, consumes grant and revokes prior session');
reject('esRecoveryHandle','Reset grant cannot be replayed');
$rows['recovery']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'recovery',$send);$code=$deliveries['recovery'][1];$rows['recovery']['expires_at']=date('Y-m-d H:i:s',time()-1);reject(fn()=>esOtpVerify('recovery',$code),'Expired OTP rejected');
$rows['recovery']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'recovery',$send);$code=$deliveries['recovery'][1];$rows['recovery']['attempts']=5;reject(fn()=>esOtpVerify('recovery',$code),'Five failed attempts lock challenge');
$rows['recovery']['sent_at']=date('Y-m-d H:i:s',time()-61);reject(fn()=>esOtpIssue($u,'recovery',fn()=>throw new DomainException('SMTP failed')),'Failed delivery rejected');ck($rows['recovery']['used_at']!==null,'Failed delivery invalidates issued challenge');
$roles=['staff'];$rows['recovery']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'recovery',$send);$_SESSION['es_recovery_role']='staff';$_SESSION['es_recovery_staff_id']='SA00009';esOtpVerify('recovery',$deliveries['recovery'][1]);$_POST=['action'=>'es_recovery_update','csrf'=>'fixture','password'=>'StaffPassword12!','confirm'=>'StaffPassword12!'];expectGo('esRecoveryHandle','forgot');ck(password_verify('StaffPassword12!',$u['password_hash'])&&$u['force_password_change']===0,'Staff can reset own password after verified OTP');$roles=['customer'];
// New email MFA activation does not write a password; login requires OTP.
$signedIn=true;$u['current_session_hash']=hash('sha256','fixture-login');$_SESSION['login_key']='fixture-login';$hash=$u['password_hash'];$rows['mfa_enable']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'mfa_enable',$send);$_GET=['page'=>'mfa'];$_POST=['action'=>'mfa_activate','csrf'=>'fixture','code'=>$deliveries['mfa_enable'][1]];expectGo('mfaHandle','mfa');ck($factor['status']==='active'&&$factor['encrypted_secret']===ES_EMAIL_FACTOR&&$u['password_hash']===$hash,'Email MFA enabled without password change');
$signedIn=false;$_SESSION['pending_uid']=9;$_SESSION['pending_login_portal']='customer';$_SESSION['pending_auth_fingerprint']=authCredentialFingerprint($u);$_SESSION['es_mfa_login_deadline']=time()+900;esOtpIssue($u,'mfa_login',$send);$_POST=['action'=>'mfa_login','csrf'=>'fixture','code'=>$deliveries['mfa_login'][1]==='000000'?'999999':'000000'];reject('mfaHandle','Wrong MFA code denied login');ck(!$loggedIn,'No authenticated session before OTP');$_POST['code']=$deliveries['mfa_login'][1];expectGo('mfaHandle','dashboard');ck($loggedIn&&$u['password_hash']===$hash,'Email MFA login succeeds without password change');
// New codes revoke old browser state; credential changes invalidate all grants.
$roles=['customer'];$rows['recovery']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'recovery',$send);$old=esOtpState('recovery');$oldCode=$deliveries['recovery'][1];$rows['recovery']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'recovery',$send);$new=esOtpState('recovery');$_SESSION['es_email_otp']['recovery']=$old;reject(fn()=>esOtpVerify('recovery',$oldCode),'Resend invalidates previous challenge');$_SESSION['es_email_otp']['recovery']=$new;$u['email']='changed@example.test';reject(fn()=>esOtpVerify('recovery',$deliveries['recovery'][1]),'Changed credential fingerprint invalidates challenge');$u['email']='fixture@example.test';
$signedIn=true;$u['current_session_hash']=hash('sha256','fixture-login');$_SESSION['login_key']='fixture-login';esOtpIssue($u,'mfa_disable',$send);$_POST=['action'=>'mfa_disable','csrf'=>'bad','code'=>$deliveries['mfa_disable'][1]];reject('mfaHandle','MFA settings CSRF required');$_POST['csrf']='fixture';expectGo('mfaHandle','mfa');ck($factor['status']==='disabled'&&$u['password_hash']===$hash,'Disabling MFA verifies email and keeps password unchanged');
// Test role routing with the same challenge service for every workspace.
$factor=['id'=>1,'status'=>'active','encrypted_secret'=>ES_EMAIL_FACTOR];$signedIn=false;
foreach(['admin','organiser','staff'] as $role){$roles=[$role];$loggedIn=false;$_SESSION=['pending_uid'=>9,'pending_login_portal'=>$role,'pending_auth_fingerprint'=>authCredentialFingerprint($u),'es_mfa_login_deadline'=>time()+900];$rows['mfa_login']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'mfa_login',$send);$_POST=['action'=>'mfa_login','csrf'=>'fixture','code'=>$deliveries['mfa_login'][1]];expectGo('mfaHandle','dashboard');ck($loggedIn&&$_SESSION['login_portal']===$role,'Email MFA routes '.$role.' to authorised workspace');}
// Existing TOTP cannot be replaced by an email-only challenge without explicit verified disable.
$roles=['admin'];$seed=base32Encode(random_bytes(20));$factor=['id'=>1,'status'=>'active','encrypted_secret'=>encryptFactor($seed),'last_accepted_step'=>null];$loggedIn=false;$_SESSION=['pending_uid'=>9,'pending_login_portal'=>'admin','pending_auth_fingerprint'=>authCredentialFingerprint($u),'es_mfa_login_deadline'=>time()+900];$rows['mfa_login']['sent_at']=date('Y-m-d H:i:s',time()-61);esOtpIssue($u,'mfa_login',$send);$_POST=['action'=>'mfa_login','csrf'=>'fixture','code'=>$deliveries['mfa_login'][1]];reject('mfaHandle','Existing authenticator cannot be bypassed using email OTP alone');ck(!$loggedIn,'Legacy factor remains enforced');
