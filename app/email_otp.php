<?php
declare(strict_types=1);
require_once __DIR__.'/mailer.php';
const ES_EMAIL_OTP_TTL=300;
const ES_EMAIL_OTP_COOLDOWN=60;
const ES_EMAIL_OTP_ATTEMPTS=5;
function esOtpHash(int $id,string $purpose,string $flow,string $code): string {
 return hash_hmac('sha256',json_encode(['email-otp-v1',$id,$purpose,$flow,$code],JSON_THROW_ON_ERROR),secret());
}
function esOtpFlowHash(string $flow): string {return hash('sha256',$flow);}
function esOtpState(string $purpose): ?array {
 $s=$_SESSION['es_email_otp'][$purpose]??null;
 return is_array($s)&&isset($s['flow'],$s['uid'],$s['expires'],$s['sent'])?$s:null;
}
function esOtpClear(string $purpose): void {unset($_SESSION['es_email_otp'][$purpose]);}
function esOtpEligible(int $id): bool {
 $roles=array_column(all('SELECT role FROM user_roles WHERE user_id=?',[$id]),'role');
 return !in_array('admin',$roles,true) && ((in_array('staff',$roles,true)&&!array_intersect($roles,['customer','organiser'])) || (!in_array('staff',$roles,true)&&array_intersect($roles,['customer','organiser'])));
}
function esOtpRateKey(int $id,string $purpose): string {return $purpose.':'.$id;}
/** Fresh code per purpose, serialized under the user row lock. Delivery occurs only after commit. */
function esOtpIssue(array $u,string $purpose,?callable $deliver=null): void {
 must(in_array($purpose,['recovery','mfa_login','mfa_enable','mfa_disable'],true),'Invalid verification request.');
 $id=(int)$u['id'];$flow=token(32);$code=str_pad((string)random_int(0,999999),6,'0',STR_PAD_LEFT);$now=time();
 loginThrottleCheck(esOtpRateKey($id,$purpose),'email-otp');
 tx(function()use($u,$id,$purpose,$flow,$code){
  $locked=authLockAccount($id,$u);
  if($purpose==='recovery')must(esOtpEligible($id),'Invalid verification request.');
  $prior=one('SELECT sent_at FROM auth_email_otps WHERE user_id=? AND purpose=? FOR UPDATE',[$id,$purpose]);
  must(!$prior||time()-strtotime($prior['sent_at'])>=ES_EMAIL_OTP_COOLDOWN,'Please wait 60 seconds before requesting another code.');
  q('INSERT INTO auth_email_otps(user_id,purpose,flow_hash,credential_hash,otp_hash,sent_at,expires_at) VALUES(?,?,?,?,?,NOW(),DATE_ADD(NOW(),INTERVAL 5 MINUTE)) ON DUPLICATE KEY UPDATE flow_hash=VALUES(flow_hash),credential_hash=VALUES(credential_hash),otp_hash=VALUES(otp_hash),sent_at=VALUES(sent_at),expires_at=VALUES(expires_at),attempts=0,verified_at=NULL,used_at=NULL',[$id,$purpose,esOtpFlowHash($flow),authCredentialFingerprint($locked),esOtpHash($id,$purpose,$flow,$code)]);
 });
 try{($deliver??'esSendOtp')((string)$u['email'],$purpose,$code);}catch(Throwable $e){q('UPDATE auth_email_otps SET used_at=NOW() WHERE user_id=? AND purpose=? AND flow_hash=?',[$id,$purpose,esOtpFlowHash($flow)]);throw $e;}
 $_SESSION['es_email_otp'][$purpose]=['uid'=>$id,'flow'=>$flow,'sent'=>$now,'expires'=>$now+ES_EMAIL_OTP_TTL,'verified'=>false];
}
function esOtpRowValid(?array $r,array $u,array $s,bool $verified=false): bool {
 return $r!==null && (int)$u['id']===(int)$s['uid'] && hash_equals((string)$r['flow_hash'],esOtpFlowHash($s['flow'])) && hash_equals((string)$r['credential_hash'],authCredentialFingerprint($u)) && !$r['used_at'] && strtotime($r['expires_at'])>time() && ($verified ? !empty($r['verified_at']) : (!$r['verified_at'] && (int)$r['attempts']<ES_EMAIL_OTP_ATTEMPTS));
}
/** Verify once; password recovery grants a separate 5-minute, same-session reset stage. */
function esOtpVerify(string $purpose,string $code): void {
 loginSourceBudget();$s=esOtpState($purpose);
 must($s!==null && $s['expires']>time() && !$s['verified'] && (int)$s['uid']>0,'Invalid or expired verification code.');
 $id=(int)$s['uid'];$rate=esOtpRateKey($id,$purpose);loginThrottleCheck($rate,'email-otp');
 $ok=tx(function()use($s,$id,$purpose,$code){
  $u=authLockAccount($id);$r=one('SELECT * FROM auth_email_otps WHERE user_id=? AND purpose=? FOR UPDATE',[$id,$purpose]);
  if(!esOtpRowValid($r,$u,$s))return false;
  if($purpose==='recovery'&&!esOtpEligible($id))return false;
  q('UPDATE auth_email_otps SET attempts=attempts+1 WHERE user_id=? AND purpose=?',[$id,$purpose]);
  if(!preg_match('/^[0-9]{6}$/D',$code)||!hash_equals($r['otp_hash'],esOtpHash($id,$purpose,$s['flow'],$code)))return false;
  q('UPDATE auth_email_otps SET verified_at=NOW(),expires_at=DATE_ADD(NOW(),INTERVAL 5 MINUTE) WHERE user_id=? AND purpose=?',[$id,$purpose]);return true;
 });
 if(!$ok){loginThrottleFailure($rate,'email-otp');throw new DomainException('Invalid or expired verification code.');}
 $_SESSION['es_email_otp'][$purpose]['verified']=true;$_SESSION['es_email_otp'][$purpose]['expires']=time()+ES_EMAIL_OTP_TTL;
}
/** Must be called in the final action transaction, after acquiring the account lock. */
function esOtpConsume(array $u,string $purpose): void {
 $s=esOtpState($purpose);$id=(int)$u['id'];
 must($s && $s['verified'] && $s['expires']>time(),'Verification expired. Request a new code.');
 $r=one('SELECT * FROM auth_email_otps WHERE user_id=? AND purpose=? FOR UPDATE',[$id,$purpose]);
 must(esOtpRowValid($r,$u,$s,true),'Verification expired. Request a new code.');
 q('UPDATE auth_email_otps SET used_at=NOW() WHERE user_id=? AND purpose=?',[$id,$purpose]);
}
