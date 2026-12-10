<?php
declare(strict_types=1);
require_once __DIR__.'/demo_email_policy.php';

/** No database or session work occurs when this file is loaded. */
function authAssertRequestAllowed(?array $u, string $method, string $page, string $action): void {
 if (!$u) return;
 if ($method==='POST' && in_array($action,['login','register','forgot','reset','es_recovery_send','es_recovery_resend','es_recovery_verify','es_recovery_update','es_recovery_restart','mfa_login','es_mfa_resend'],true)) {
  throw new DomainException('Sign out before starting another sign-in or recovery flow.');
 }
 if ((int)($u['force_password_change']??0)!==1) return;
 $allowed=$method==='POST'
  ? in_array($action,['password_change','password_otp_send','password_otp_verify','verification_resend','logout'],true)
  : in_array($method,['GET','HEAD'],true) && in_array($page,['account','verify','logout'],true);
 if (!$allowed) throw new DomainException('Change your temporary password in Account before using other actions.');
}

function authCredentialFingerprint(array $u): string {
 return hash_hmac('sha256',json_encode([(int)$u['id'],(string)$u['password_hash'],(string)$u['email'],(string)$u['status'],(int)($u['force_password_change']??0)],JSON_THROW_ON_ERROR),secret());
}

/** Call inside the owning transaction, before locking challenge rows. */
function authLockAccount(int $id, ?array $expected=null): array {
 $u=one('SELECT * FROM users WHERE id=? FOR UPDATE',[$id]);
 must((bool)$u && $u['status']==='active','Account or authentication challenge is no longer available.');
 if ($expected) must(hash_equals(authCredentialFingerprint($expected),authCredentialFingerprint($u)),'Credentials changed. Sign in again.');
 return $u;
}

/** Keep records for audit; invalidate outstanding challenges without removing MFA factors/codes. */
function authInvalidateChallenges(int $id): void {
 q('UPDATE auth_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL',[$id]);
 q('UPDATE account_password_otps SET used_at=NOW() WHERE user_id=? AND used_at IS NULL',[$id]);
 q('UPDATE mfa_challenges SET expires_at=NOW() WHERE user_id=? AND verified_at IS NULL',[$id]);
 q('UPDATE auth_email_otps SET used_at=NOW() WHERE user_id=? AND used_at IS NULL',[$id]);
}

function authClearPendingLogin(): void {
 unset($_SESSION['pending_external_auth'],$_SESSION['pending_uid'],$_SESSION['pending_mfa'],$_SESSION['pending_login_portal'],$_SESSION['pending_auth_fingerprint'],$_SESSION['mfa_challenge'],$_SESSION['challenge_nonce'],$_SESSION['mfa_attempts'],$_SESSION['es_mfa_login_deadline'],$_SESSION['es_email_otp']['mfa_login']);
}

function authAccountThrottleCheck(int $id): void { loginThrottleCheck((string)$id,'account'); }
function authAccountThrottleFailure(int $id): void { loginThrottleFailure((string)$id,'account'); }
function authAccountThrottleSuccess(int $id): void { loginThrottleSuccess((string)$id,'account'); }

function authIssueToken(int $uid,string $purpose,?string $newEmail=null): string {
 must(in_array($purpose,['verify','reset','email_change'],true),'Invalid authentication token purpose.');
 return tx(function()use($uid,$purpose,$newEmail){
  authLockAccount($uid);
  q('UPDATE auth_tokens SET used_at=NOW() WHERE user_id=? AND purpose=? AND used_at IS NULL',[$uid,$purpose]);
  $raw=token();q('INSERT INTO auth_tokens(user_id,purpose,token_hash,requested_email,expires_at) VALUES(?,?,?,?,DATE_ADD(NOW(),INTERVAL 60 MINUTE))',[$uid,$purpose,hash('sha256',$raw),$newEmail]);return $raw;
 });
}

/** Redact previously stored authentication notifications as well as new status messages. */
function authNotificationBody(string $subject, string $body): string {
 if (preg_match('/verification|verify.*email|password|confirmation code|temporary credential|authenticator/i',$subject)
     || preg_match('/[?&]token=|\b(?:OTP|six-digit code|temporary password)\b/i',$body)) {
  return 'Account security update. Check the intended email delivery channel; authentication secrets are not shown here.';
 }
 return $body;
}
