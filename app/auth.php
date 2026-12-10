<?php
declare(strict_types=1);
require_once __DIR__.'/demo_email_policy.php';
require_once __DIR__ . '/login_security.php';
require_once __DIR__ . '/security_hardening.php';
require_once __DIR__ . '/account_security.php';
require_once __DIR__ . '/workspace_selection.php';
require_once __DIR__ . '/external_auth.php';
function sessionInit(): void {
 if(session_status()!==PHP_SESSION_NONE)return;
 ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');
 session_name('T4YSESS');
 session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','httponly'=>true,'samesite'=>'Lax']);
 session_start();
 if(isset($_SESSION['uid'])) {
  $timeout=3600; // EventSphere Q22: all roles, 60 minutes of inactivity.
  if(time()-(int)($_SESSION['last_activity']??0)>$timeout){sessionLogout();$_SESSION['uam_session_expired']=true;message('Session expired. Please log in.','warning');}
  elseif(($_SERVER['REQUEST_METHOD']??'GET')!=='HEAD' && ($_GET['poll']??'')!=='1')$_SESSION['last_activity']=time();
 }
}
function sessionLogout(): void {
 try {
  if(!empty($_SESSION['uid']) && !empty($_SESSION['login_key']))q('UPDATE users SET current_session_hash=NULL WHERE id=? AND current_session_hash=?',[(int)$_SESSION['uid'],hash('sha256',(string)$_SESSION['login_key'])]);
  if(!empty($_SESSION['mfa_challenge']) && !empty($_SESSION['challenge_nonce']))q('UPDATE mfa_challenges SET expires_at=NOW() WHERE id=? AND challenge_hash=?',[(int)$_SESSION['mfa_challenge'],hash('sha256',(string)$_SESSION['challenge_nonce'])]);
 } finally {
  $_SESSION=[];
  if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);
 }
}
function user(): ?array {
 if(empty($_SESSION['uid']))return null;
 $u=one('SELECT * FROM users WHERE id=?',[(int)$_SESSION['uid']]);
 if(!$u||$u['status']!=='active'||!hash_equals((string)($u['current_session_hash']??''),hash('sha256',(string)($_SESSION['login_key']??'')))){sessionLogout();return null;}
 $u['assigned_roles']=array_column(all('SELECT role FROM user_roles WHERE user_id=?',[$u['id']]),'role');
 if(!empty($_SESSION['external_login_session'])&&!externalAuthPublicRoles($u['assigned_roles'])){sessionLogout();return null;}
 $u['roles']=workspaceEffectiveRoles($u['assigned_roles'],$_SESSION['es_workspace_role']??null);
 return $u;
}
function requireLogin(): array { $u=user();if(!$u)throw new DomainException('Please log in first.');
 authAssertRequestAllowed($u,(string)($_SERVER['REQUEST_METHOD']??'GET'),(string)($_GET['page']??'home'),(string)($_POST['action']??''));return $u; }
function hasRole(string $role): bool {$u=user();return $u && in_array($role,$u['roles'],true);}
function requireRole(string ...$roles): array {$u=requireLogin();foreach($roles as $role)if(in_array($role,$u['roles'],true))return $u;throw new DomainException('You do not have permission for this page.');}
function isAdmin(): bool {return hasRole('admin');}
function eventAllowed(int $eventId,string $permission='view'): bool {
 if(isAdmin())return true;
 $u=user();if(!$u)return false;
 if(in_array('organiser',$u['roles'],true)){
  if((bool)scalar('SELECT COUNT(*) FROM event_organisers WHERE event_id=? AND user_id=?',[$eventId,$u['id']]))return in_array($permission,['view','operate'],true);
 }
 if(in_array('staff',$u['roles'],true)){
  $p=staffPermissions($u);
  return in_array($permission,$p,true) && (bool)scalar("SELECT COUNT(*) FROM staff_shifts WHERE event_id=? AND staff_user_id=? AND status='scheduled'",[$eventId,$u['id']]);
 }
 return false;
}
function staffPermissions(?array $u=null): array {
 $u??=user();if(!$u||!$u['staff_category_id'])return [];
 $cat=one('SELECT permissions_json FROM staff_categories WHERE id=? AND active=1',[$u['staff_category_id']]);
 $permissions=json_decode($cat['permissions_json']??'[]',true);
 return is_array($permissions)?$permissions:[];
}
function staffOnDuty(int $eventId,?int $sessionId=null): bool {
 $u=user();if(!$u||!in_array('staff',$u['roles'],true))return false;
 $sql="SELECT COUNT(*) FROM staff_shifts WHERE staff_user_id=? AND event_id=? AND status='scheduled' AND NOW() >= DATE_SUB(start_at,INTERVAL 30 MINUTE) AND NOW() <= DATE_ADD(end_at,INTERVAL 30 MINUTE)";
 $p=[$u['id'],$eventId];if($sessionId){$sql.=' AND (session_id IS NULL OR session_id=?)';$p[]=$sessionId;}
 return (int)scalar($sql,$p)>0;
}
function completeLogin(array $u,bool $mfaVerified=false): void {
 $key=token();
 tx(function()use($u,$key,$mfaVerified){
  authLockAccount((int)$u['id'],$u);
  if(!empty($_SESSION['pending_external_auth']))externalAuthAssertPending((int)$u['id'],$_SESSION['pending_external_auth']);
  authAccountThrottleCheck((int)$u['id']);
  if(!$mfaVerified)must(!one("SELECT id FROM mfa_factors WHERE user_id=? AND status='active'",[$u['id']]),'MFA settings changed. Sign in again.');
  q('UPDATE users SET current_session_hash=?,last_login_at=NOW() WHERE id=?',[hash('sha256',$key),$u['id']]);
 });
 if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);
 unset($_SESSION['csrf'],$_SESSION['mfa_setup_visible_until'],$_SESSION['recovery_codes'],$_SESSION['new_staff']);
 $_SESSION['uid']=(int)$u['id'];$_SESSION['login_key']=$key;
 $_SESSION['privileged']=((bool)scalar("SELECT COUNT(*) FROM user_roles WHERE user_id=? AND role IN ('staff','admin')",[$u['id']]));
 $_SESSION['external_login_session']=!empty($_SESSION['pending_external_auth']);
 $_SESSION['last_activity']=time();authClearPendingLogin();authAccountThrottleSuccess((int)$u['id']);
 audit('login','users',(int)$u['id']);
}
/** Each portal authenticates only its assigned role and login identifier. */
function loginWithPassword(string $login,string $password,string $portal): void {
 must(!user(),'Sign out before changing sign-in role.');
 authClearPendingLogin();
 must(in_array($portal,['customer','organiser','staff','admin'],true),'Choose a valid sign-in portal.');
 // Email addresses are case-insensitive; issued Staff IDs retain their exact form.
 if($portal!=='staff')$login=strtolower(trim($login));
 else $login=trim($login);
 loginSourceBudget();loginThrottleCheck($login,$portal);
 $u=one('SELECT * FROM users WHERE email=? OR staff_id=?',[$login,$login]);
 if($u)authAccountThrottleCheck((int)$u['id']);
 if(!$u||$u['status']!=='active'||!password_verify($password,$u['password_hash'])){
  loginReject($login,$portal,$u);
 }
 $roles=array_column(all('SELECT role FROM user_roles WHERE user_id=?',[$u['id']]),'role');
 // Staff sign in with Staff ID. Customer, Organiser and Admin use personal email.
 $expected=$portal==='staff'?(string)($u['staff_id']??''):(string)$u['email'];
 if(!in_array($portal,$roles,true)||$expected===''||!hash_equals($expected,$login)){
  loginReject($login,$portal,$u);
 }
 loginThrottleCheck($login,$portal);authAccountThrottleCheck((int)$u['id']);
 loginThrottleSuccess($login,$portal);
 $factor=one("SELECT id FROM mfa_factors WHERE user_id=? AND status='active'",[$u['id']]);
 if($factor){
  if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);
  $_SESSION['pending_uid']=(int)$u['id'];$_SESSION['pending_mfa']=time()+300;
  $_SESSION['pending_login_portal']=$portal;$_SESSION['mfa_attempts']=0;
  $_SESSION['pending_auth_fingerprint']=authCredentialFingerprint($u);
  mfaBeginChallenge((int)$u['id']);return;
 }
 completeLogin($u);
 $_SESSION['login_portal']=$portal;
}

/** Only a server-side, expiring event ID may survive the sign-in flow. */
function pendingBookingEvent(): ?int {
 $pending=$_SESSION['booking_return']??null;
 if(!is_array($pending)||($pending['expires']??0)<=time()||!is_int($pending['event_id']??null)||$pending['event_id']<1){unset($_SESSION['booking_return']);return null;}
 return $pending['event_id'];
}
/** Pick an authorised workspace without trusting a client-supplied role. */
function unifiedLoginRole(array $roles,bool $staffIdentifier,bool $booking): ?string {
 if($staffIdentifier)return in_array('staff',$roles,true)?'staff':null;
 if($booking && in_array('customer',$roles,true))return 'customer';
 foreach(['admin','organiser','customer'] as $role)if(in_array($role,$roles,true))return $role;
 return null;
}
function loginUnified(string $login,string $password): void {
 must(!user(),'Sign out before changing sign-in role.');
 $login=trim($login);$isEmail=filter_var($login,FILTER_VALIDATE_EMAIL)!==false;
 if($isEmail)$login=strtolower($login);
 // A single throttle namespace across all roles and identifier casing.
 $throttle=strtolower($login);loginSourceBudget();loginThrottleCheck($throttle,'unified');
 $u=$isEmail?one('SELECT * FROM users WHERE email=?',[$login]):one('SELECT * FROM users WHERE staff_id=?',[$login]);
 if($u)authAccountThrottleCheck((int)$u['id']);
 $role=null;
 if($u && $u['status']==='active' && password_verify($password,$u['password_hash'])){
  $expected=$isEmail?strtolower((string)$u['email']):(string)($u['staff_id']??'');
  if(hash_equals($expected,$login))$role=unifiedLoginRole(array_column(all('SELECT role FROM user_roles WHERE user_id=?',[$u['id']]),'role'),!$isEmail,pendingBookingEvent()!==null);
 }
 if(!$role)loginReject($throttle,'unified',$u);
 loginThrottleCheck($throttle,'unified');authAccountThrottleCheck((int)$u['id']);
 loginThrottleSuccess($throttle,'unified');
 authClearPendingLogin();
 if(one("SELECT id FROM mfa_factors WHERE user_id=? AND status='active'",[$u['id']])){
  if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);$_SESSION['pending_uid']=(int)$u['id'];$_SESSION['pending_mfa']=time()+300;
  $_SESSION['pending_auth_fingerprint']=authCredentialFingerprint($u);
  $_SESSION['pending_login_portal']=$role;$_SESSION['mfa_attempts']=0;mfaBeginChallenge((int)$u['id']);return;
 }
 completeLogin($u);$_SESSION['login_portal']=$role;
}
function afterUnifiedLogin(): never {
 $u=user();$eventId=pendingBookingEvent();
 if($u && (int)$u['force_password_change']===1){go('account',['tab'=>'security']);}
 if($u && workspaceChoiceNeeded($u))go('workspace');
 if($u && $eventId && in_array('customer',$u['roles'],true) && ($_SESSION['login_portal']??'')==='customer'){
  unset($_SESSION['booking_return']);go('booking',['event_id'=>$eventId]);
 }
 unset($_SESSION['booking_return']);
 if($eventId)message('Only customer accounts can book tickets.','warning');
 go('dashboard');
}
