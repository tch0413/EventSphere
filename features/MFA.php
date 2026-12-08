<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/email_recovery.php';
function base32Encode(string $bytes): string {
 $abc='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';foreach(str_split($bytes) as $ch)$bits.=str_pad(decbin(ord($ch)),8,'0',STR_PAD_LEFT);
 $out='';foreach(str_split($bits,5) as $part)$out.=$abc[bindec(str_pad($part,5,'0'))];return $out;
}
function base32Decode(string $text): string {
 $abc='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';$bits='';foreach(str_split(strtoupper(str_replace('=','',$text))) as $ch){$i=strpos($abc,$ch);if($i===false)throw new DomainException('Invalid authenticator secret.');$bits.=str_pad(decbin($i),5,'0',STR_PAD_LEFT);}
 $out='';foreach(str_split($bits,8) as $part)if(strlen($part)===8)$out.=chr(bindec($part));return $out;
}
function encryptFactor(string $secret): string {
 $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($secret,'aes-256-gcm',secret(),OPENSSL_RAW_DATA,$iv,$tag);
 if($cipher===false)throw new RuntimeException('Could not encrypt authenticator key.');return base64_encode($iv.$tag.$cipher);
}
function decryptFactor(string $encoded): string {
 $s=base64_decode($encoded,true);if($s===false||strlen($s)<29)throw new RuntimeException('Invalid encrypted MFA value.');
 $plain=openssl_decrypt(substr($s,28),'aes-256-gcm',secret(),OPENSSL_RAW_DATA,substr($s,0,12),substr($s,12,16));
 if($plain===false)throw new RuntimeException('Unable to unlock MFA secret.');return $plain;
}
function totpValue(string $base32,int $step): string {
 $key=base32Decode($base32);$msg=pack('N2',intdiv($step,4294967296),$step%4294967296);
 $hash=hash_hmac('sha1',$msg,$key,true);$offset=ord($hash[19])&0xf;
 $num=(unpack('N',substr($hash,$offset,4))[1]&0x7fffffff)%1000000;
 return str_pad((string)$num,6,'0',STR_PAD_LEFT);
}
function verifyFactorCode(array $factor,string $code): bool {
 if(!preg_match('/^[0-9]{6}$/D',$code))return false;
 $seed=decryptFactor($factor['encrypted_secret']);$step=(int)floor(time()/30);
 foreach([$step-1,$step,$step+1] as $offset){
  if(hash_equals(totpValue($seed,$offset),$code)){
   if($factor['last_accepted_step']!==null && $offset<=(int)$factor['last_accepted_step'])return false;
   q('UPDATE mfa_factors SET last_accepted_step=? WHERE id=?',[$offset,$factor['id']]);return true;
  }
 }
 return false;
}
function recoveryFactorCode(int $factorId,string $raw): bool {
 foreach(all('SELECT id,code_hash FROM mfa_recovery_codes WHERE factor_id=? AND used_at IS NULL',[$factorId]) as $r){
  if(password_verify($raw,$r['code_hash'])){
   return q('UPDATE mfa_recovery_codes SET used_at=NOW() WHERE id=? AND used_at IS NULL',[$r['id']])->rowCount()===1;
  }
 }return false;
}
const ES_EMAIL_FACTOR='email-otp-v1';
function mfaBeginChallenge(int $userId): void {
 $u=one('SELECT * FROM users WHERE id=?',[$userId]);
 must($u && hash_equals(authCredentialFingerprint($u),(string)($_SESSION['pending_auth_fingerprint']??'')),'Credentials changed. Sign in again.');
 $_SESSION['es_mfa_login_deadline']=time()+900;
 try{esOtpIssue($u,'mfa_login');$_SESSION['pending_mfa']=time()+ES_EMAIL_OTP_TTL;}
 catch(Throwable $error){authClearPendingLogin();throw $error;}
}
function esMfaPendingAccount(): array {
 must(!user()&&!empty($_SESSION['pending_uid'])&&($_SESSION['es_mfa_login_deadline']??0)>time(),'Verification expired. Sign in again.');
 $u=one('SELECT * FROM users WHERE id=?',[(int)$_SESSION['pending_uid']]);
 must($u&&$u['status']==='active'&&hash_equals(authCredentialFingerprint($u),(string)($_SESSION['pending_auth_fingerprint']??'')),'Credentials changed. Sign in again.');
 return $u;
}
function esMfaPassword(array $u): void {
 $id=(int)$u['id'];loginSourceBudget();authAccountThrottleCheck($id);
 $pw=$_POST['current_password']??null;
 if(!is_string($pw)||strlen($pw)>256||!password_verify($pw,$u['password_hash'])){authAccountThrottleFailure($id);throw new DomainException('Incorrect current password.');}
}
function esMfaCurrentSession(array $u): void {
 must(!empty($_SESSION['login_key'])&&hash_equals((string)$u['current_session_hash'],hash('sha256',(string)$_SESSION['login_key'])),'Your session changed. Sign in again.');
}
function mfaHandle(): void {
 $a=$_POST['action']??'';
 if(!in_array($a,['mfa_start','mfa_activate','mfa_login','mfa_disable','mfa_disable_start','mfa_regenerate','es_mfa_resend','es_mfa_settings_resend','es_mfa_cancel'],true))return;
 must(($_GET['page']??'')==='mfa','Use the MFA page.');verifyCsrf();
 if($a==='es_mfa_cancel'){
  if(user()){esOtpClear('mfa_enable');esOtpClear('mfa_disable');go('mfa');}
  authClearPendingLogin();go('login');
 }
 if($a==='mfa_login'||$a==='es_mfa_resend'){
  $u=esMfaPendingAccount();$id=(int)$u['id'];authAccountThrottleCheck($id);
  if($a==='es_mfa_resend'){loginSourceBudget();esOtpIssue($u,'mfa_login');$_SESSION['pending_mfa']=time()+ES_EMAIL_OTP_TTL;go('mfa');}
  $s=esOtpState('mfa_login');if(!$s||!$s['verified'])esOtpVerify('mfa_login',req('code',6));
  $portal=(string)($_SESSION['pending_login_portal']??'');
  $ok=tx(function()use($u,$id,$portal){
   $locked=authLockAccount($id,$u);
   must(in_array($portal,['customer','organiser','staff','admin'],true)&&(bool)scalar('SELECT COUNT(*) FROM user_roles WHERE user_id=? AND role=?',[$id,$portal]),'Sign-in role is no longer available.');
   $factor=one("SELECT * FROM mfa_factors WHERE user_id=? AND status='active' FOR UPDATE",[$id]);must((bool)$factor,'MFA settings changed. Sign in again.');
   // Legacy TOTP remains an additional requirement, never a substitute for email.
   if($factor['encrypted_secret']!==ES_EMAIL_FACTOR){$legacy=optional('legacy_code',80);if(!verifyFactorCode($factor,$legacy)&&!recoveryFactorCode((int)$factor['id'],$legacy))return false;}
   esOtpConsume($locked,'mfa_login');completeLogin($locked,true);$_SESSION['login_portal']=$portal;return true;
  });
  if(!$ok){authAccountThrottleFailure($id);throw new DomainException('Invalid authenticator or recovery code.');}
  esOtpClear('mfa_login');message('Login verified.');afterUnifiedLogin();
 }
 $u=requireLogin();$id=(int)$u['id'];$factor=one('SELECT * FROM mfa_factors WHERE user_id=?',[$id]);$active=$factor&&$factor['status']==='active';
 if(in_array($a,['mfa_start','mfa_disable_start'],true)){
  esMfaPassword($u);$purpose=$a==='mfa_start'?'mfa_enable':'mfa_disable';must($active===($purpose==='mfa_disable'),'MFA settings changed. Refresh and try again.');
  esOtpIssue($u,$purpose);esOtpClear($purpose==='mfa_enable'?'mfa_disable':'mfa_enable');go('mfa');
 }
 if($a==='es_mfa_settings_resend'){
  loginSourceBudget();$purpose=$active?'mfa_disable':'mfa_enable';$s=esOtpState($purpose);must($s&&(int)$s['uid']===$id&&$s['sent']+300>time(),'Repeat password confirmation to request a code.');
  // Re-confirm current password for a new enrollment/disable attempt; no indefinite resend grant.
  esMfaPassword($u);esOtpIssue($u,$purpose);go('mfa');
 }
 if($a==='mfa_activate'||$a==='mfa_disable'){
  $purpose=$a==='mfa_activate'?'mfa_enable':'mfa_disable';must($active===($purpose==='mfa_disable'),'MFA settings changed. Refresh and try again.');
  $s=esOtpState($purpose);if(!$s||!$s['verified'])esOtpVerify($purpose,req('code',6));
  $ok=tx(function()use($u,$id,$purpose){
   $locked=authLockAccount($id,$u);esMfaCurrentSession($locked);
   $f=one('SELECT * FROM mfa_factors WHERE user_id=? FOR UPDATE',[$id]);$enabled=$f&&$f['status']==='active';must($enabled===($purpose==='mfa_disable'),'MFA settings changed. Refresh and try again.');
   if($enabled&&$f['encrypted_secret']!==ES_EMAIL_FACTOR){$legacy=optional('legacy_code',80);if(!verifyFactorCode($f,$legacy)&&!recoveryFactorCode((int)$f['id'],$legacy))return false;}
   esOtpConsume($locked,$purpose);
   if($purpose==='mfa_enable'){
    q("INSERT INTO mfa_factors(user_id,encrypted_secret,status,enabled_at) VALUES(?,?,'active',NOW()) ON DUPLICATE KEY UPDATE encrypted_secret=VALUES(encrypted_secret),status='active',enabled_at=NOW(),last_accepted_step=NULL",[$id,ES_EMAIL_FACTOR]);
    if($f)q('DELETE FROM mfa_recovery_codes WHERE factor_id=?',[$f['id']]);audit('mfa_activated','users',$id,'Email verified');
   }else{q("UPDATE mfa_factors SET status='disabled' WHERE id=?",[$f['id']]);q('DELETE FROM mfa_recovery_codes WHERE factor_id=?',[$f['id']]);audit('mfa_removed','users',$id,'Email verified');}
   authInvalidateChallenges($id);return true;
  });
  if(!$ok){authAccountThrottleFailure($id);throw new DomainException('Invalid authenticator or recovery code.');}
  esOtpClear($purpose);message($purpose==='mfa_enable'?'MFA enabled.':'MFA disabled.');go('mfa');
 }
 if($a==='mfa_regenerate'){
  esMfaPassword($u);must($active&&$factor['encrypted_secret']!==ES_EMAIL_FACTOR,'Recovery codes are only available for existing authenticator accounts.');
  $ok=tx(function()use($u,$id){$locked=authLockAccount($id,$u);esMfaCurrentSession($locked);$f=one("SELECT * FROM mfa_factors WHERE user_id=? AND status='active' FOR UPDATE",[$id]);must($f&&$f['encrypted_secret']!==ES_EMAIL_FACTOR,'No active authenticator.');$code=req('legacy_code',80);if(!verifyFactorCode($f,$code)&&!recoveryFactorCode((int)$f['id'],$code))return false;q('DELETE FROM mfa_recovery_codes WHERE factor_id=?',[$f['id']]);$codes=[];for($i=0;$i<8;$i++){$raw=strtoupper(token(6));$codes[]=$raw;q('INSERT INTO mfa_recovery_codes(factor_id,code_hash) VALUES(?,?)',[$f['id'],password_hash($raw,PASSWORD_DEFAULT)]);}$_SESSION['recovery_codes']=$codes;audit('mfa_recovery_rotated','users',$id);return true;});
  if(!$ok){authAccountThrottleFailure($id);throw new DomainException('Invalid authenticator or recovery code.');}go('mfa');
 }
}
function esMfaLegacyField(): void {field('legacy_code','Existing authenticator or recovery code','text','','required autocomplete="off" maxlength="80"');}
function mfaChallengeView(bool $failed=false,int $retrySeconds=0): void {
 $s=esOtpState('mfa_login');$valid=!empty($_SESSION['pending_uid'])&&($_SESSION['es_mfa_login_deadline']??0)>time();
 esAuthShellOpen('Verify your login','Enter the verification code sent to your registered email.');
 if($failed&&!isset($GLOBALS['es_otp_error']))echo '<p class="alert alert-warning" role="alert">'.e(tr('Verification failed. Check your code or sign in again.')).'</p>';
 if($valid){
  $factor=one("SELECT encrypted_secret FROM mfa_factors WHERE user_id=? AND status='active'",[(int)$_SESSION['pending_uid']]);
  startForm('mfa_login');if(!$s||!$s['verified']){esOtpCodeField();esOtpTiming('mfa_login');}
  if($factor&&$factor['encrypted_secret']!==ES_EMAIL_FACTOR)esMfaLegacyField();esOtpButton('Verify and log in');esOtpResend('es_mfa_resend','mfa_login');
 }else echo '<p class="alert alert-warning">'.e(tr('Verification expired. Sign in again.')).'</p>';
 startForm('es_mfa_cancel');echo '<button class="btn btn-link">'.e(tr('Cancel verification')).'</button></form>';esAuthShellClose();echo '<script defer src="assets/email-otp.js"></script>';
}
function mfaView(): void {
 if(!empty($_SESSION['pending_uid'])&&!user()){mfaChallengeView();return;}
 $u=requireLogin();$id=(int)$u['id'];$f=one('SELECT * FROM mfa_factors WHERE user_id=?',[$id]);$active=$f&&$f['status']==='active';$legacy=$active&&$f['encrypted_secret']!==ES_EMAIL_FACTOR;$purpose=$active?'mfa_disable':'mfa_enable';$s=esOtpState($purpose);
 if(isset($_SESSION['recovery_codes'])){$codes=$_SESSION['recovery_codes'];unset($_SESSION['recovery_codes']);panel('Save these recovery codes now — shown once');echo '<div class="code-token">'.nl2br(e(implode("\n",$codes))).'</div>';endPanel();}
 panel('Multi-Factor Authentication');echo '<p>'.b($active?tr('MFA enabled.'):tr('MFA disabled.'),$active?'success':'secondary').'</p><p>'.e(tr('Email verification adds an extra step to sign-in. Your password remains unchanged.')).'</p>';
 if(!empty($GLOBALS['es_otp_error']))echo '<p class="alert alert-warning" role="alert">'.e(tr($GLOBALS['es_otp_error'])).'</p>';
 if($legacy)echo '<p class="alert alert-info">'.e(tr('Your existing authenticator is retained as an additional security check.')).'</p>';
 if($s&&(int)$s['uid']===$id&&$s['expires']>time()){
  startForm($active?'mfa_disable':'mfa_activate');if(!$s['verified']){esOtpCodeField();esOtpTiming($purpose);}if($legacy)esMfaLegacyField();esOtpButton($active?'Disable MFA':'Enable MFA');
  startForm('es_mfa_settings_resend');field('current_password','Current password','password','','required autocomplete="current-password"');esOtpButton('Resend code');
  startForm('es_mfa_cancel');echo '<button class="btn btn-link">'.e(tr('Cancel verification')).'</button></form>';
 }else{startForm($active?'mfa_disable_start':'mfa_start');field('current_password','Current password','password','','required autocomplete="current-password"');esOtpButton($active?'Request MFA disable code':'Send verification code');}
 endPanel();if($legacy){panel('Regenerate recovery codes');startForm('mfa_regenerate');field('current_password','Current password','password','','required autocomplete="current-password"');esMfaLegacyField();endForm('Regenerate recovery codes');endPanel();}
 echo '<script defer src="assets/email-otp.js"></script>';
}
