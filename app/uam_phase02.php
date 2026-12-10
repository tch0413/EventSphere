<?php
declare(strict_types=1);
require_once __DIR__.'/demo_email_policy.php';
require_once __DIR__.'/uam_phase02_rules.php';
require_once __DIR__.'/staff_credentials.php';
function uamP02Target(int $id,bool $lock=false): array {
 $u=one('SELECT * FROM users WHERE id=?'.($lock?' FOR UPDATE':''),[$id]);if(!$u)uamP02Fail('id','Select an existing account.');
 $u['roles']=array_column(all('SELECT role FROM user_roles WHERE user_id=? ORDER BY role',[$id]),'role');sort($u['roles']);return $u;
}
function uamP02TargetState(string $action,array $input,array $u,?array $event=null): array {
 return [$action,(int)$u['id'],$u['full_name']??'',$u['email'],$u['status'],$u['password_hash'],$u['staff_id']??null,$u['force_password_change']??0,$u['roles'],$input['role']??null,$input['status']??null,$input['event_id']??null,$event];
}
function uamP02CategoryState(array $cat,array $staff): array {return [(int)$cat['id'],$cat['name'],$cat['permissions_json'],(int)$cat['active'],array_map(fn($u)=>(int)$u['id'],$staff)];}
function uamP02RevokeSessions(int $id): void {q('UPDATE users SET current_session_hash=NULL WHERE id=?',[$id]);authInvalidateChallenges($id);}
function uamP02Password(array $u,string $password): void {if(!password_verify($password,$u['password_hash']))uamP02Fail('current_password','The current password is incorrect. Re-enter it and try again.');}
function uamPhase02Handle(string $action,array $in): void {
 if($action==='staff_reset')throw new DomainException('Staff password reset is now self-service.');
 $actor=uamPhase02Admin($action)?requireRole('admin'):requireLogin();$actorId=(int)$actor['id'];$selfRevoked=false;
 try{
 if($action==='workspace_add'){
  must(in_array($in['role']??null,['customer','organiser'],true),'Choose Customer or Organiser.');
  authAccountThrottleCheck($actorId);
  if(!password_verify($in['current_password'],$actor['password_hash'])){authAccountThrottleFailure($actorId);uamP02Fail('current_password','The current password is incorrect. Re-enter it and try again.');}
  tx(function()use($actor,$actorId,$in){
   $u=authLockAccount($actorId,$actor);
   must(hash_equals((string)$u['current_session_hash'],hash('sha256',(string)($_SESSION['login_key']??''))),'Your sign-in session changed. Sign in again.');
   $roles=array_column(all('SELECT role FROM user_roles WHERE user_id=?',[$actorId]),'role');
   must((bool)array_intersect($roles,['customer','organiser'])&&!array_intersect($roles,['staff','admin']),'Choose an available account section.');
   if(in_array($in['role'],$roles,true))uamP02Fail('role','This workspace is already available.');
   q('INSERT INTO user_roles(user_id,role) VALUES(?,?)',[$actorId,$in['role']]);roleCodeEnsure($actorId,$in['role']);uamP02RevokeSessions($actorId);audit('self_add_role','users',$actorId,$in['role']);
  });authAccountThrottleSuccess($actorId);sessionLogout();message('Workspace added. Sign in again to choose your workspace.');go('login');
 }
 if(in_array($action,['profile','email','research_profile','delete_self'],true)){
  $result=tx(function()use($action,$in,$actor,$actorId){
   $u=authLockAccount($actorId,$actor);if(!demoSkipRoutinePassword($action))uamP02Password($u,$in['current_password']);
   if($action==='profile'){
    if($u['full_name']===$in['full_name']&&$u['phone']===$in['phone'])return 'No changes were needed.';
    q('UPDATE users SET full_name=?,phone=? WHERE id=?',[$in['full_name'],$in['phone'],$actorId]);audit('profile_update','users',$actorId,'name/phone');return 'Profile updated.';
   }
   if($action==='email'){
    if($in['new_email']===$u['email'])uamP02Fail('new_email','Choose a different email address.');
    if(one('SELECT id FROM users WHERE email=?',[$in['new_email']]))uamP02Fail('new_email','This email address cannot be used. Check it or use another address.');
    if(demoEmailMode()){
     q('UPDATE users SET email=?,verified_at=NULL,current_session_hash=NULL WHERE id=?',[$in['new_email'],$actorId]);
     authInvalidateChallenges($actorId);audit('demo_email_changed','users',$actorId,'Unverified address; sessions revoked');
     return 'Email changed. Sign in again.';
    }
    q("UPDATE auth_tokens SET used_at=NOW() WHERE user_id=? AND purpose='email_change' AND used_at IS NULL",[$actorId]);
    $raw=issueAuthToken($actorId,'email_change',$in['new_email']);
    authPrivateMail($in['new_email'],'Verify your new '.APP_NAME.' email','Verify your new address within one hour: '.mailLink('verify',$raw));
    externalMail($u['email'],APP_NAME.' email change requested','A change to your sign-in email was requested. Your current address stays active until the new address is verified. If this was not you, contact the administrator.');
    audit('email_change_requested','users',$actorId,'verification queued for new email');return 'Verification queued for your new email. Your current email remains active until verified.';
   }
   if($action==='research_profile'){
    if(!in_array('customer',$actor['roles'],true))uamP02Fail('_form','Customer preferences are available only to Customer accounts.');
    $research=uamResearchInput($in);uamSaveResearch($actorId,$research);audit('research_preferences_update','users',$actorId,'Consent updated; no preference values logged');return $research['consent']?'Optional preferences updated.':'Consent withdrawn. Optional research preferences were removed.';
   }
   if(in_array('admin',$actor['roles'],true))uamP02Fail('_form','Administrator account closure requires another authorised administrator.');
   if((bool)one("SELECT id FROM booking_orders WHERE user_id=? AND status IN ('pending','failed') AND hold_expires_at>NOW() LIMIT 1 FOR UPDATE",[$actorId]))uamP02Fail('_form','Resolve pending booking holds before closing your account.');
   q("UPDATE users SET full_name='Anonymized User',email=?,phone='-',status='anonymized',current_session_hash=NULL WHERE id=?",['anonymized-'.$actorId.'@invalid.local',$actorId]);authInvalidateChallenges($actorId);audit('account_anonymized','users',$actorId);return 'Account access closed. Eligible profile fields were anonymised; related records remain.';
  });
  if($action==='delete_self'){sessionLogout();message($result);go('home');}
  if($action==='email'&&demoEmailMode()){sessionLogout();message($result);go('login');}
  message($result);go('account',uamPhase02Params($action));
 }
 if($action==='staff_create'){
  unset($_SESSION['new_staff']);
  $handoff=tx(function()use($in,$actorId){
   $cat=one('SELECT * FROM staff_categories WHERE id=? FOR UPDATE',[$in['staff_category_id']]);
   if(!$cat||!(int)$cat['active'])uamP02Fail('staff_category_id','Select an active staff category.');
   try{uamP02Permissions(json_decode($cat['permissions_json'],true));}catch(UamFormError){uamP02Fail('staff_category_id','Select an active staff category.');}
   $shown=$GLOBALS['uam_submission']['categories'][(string)$cat['id']]??'';
   if(!hash_equals((string)$shown,uamP02Fingerprint([$cat['name'],$cat['permissions_json'],(int)$cat['active']])))uamP02Fail('staff_category_id','Category permissions changed. Review them again before creating staff.');
   if(one('SELECT id FROM users WHERE email=?',[$in['email']]))uamP02Fail('email','This email address cannot be used. Check it or use another address.');
   $temp=staffTemporaryPassword();$staff=staffNewId();
   q('INSERT INTO users(full_name,email,phone,password_hash,staff_id,staff_category_id,verified_at,force_password_change) VALUES(?,?,?,?,?,?,NOW(),1)',[$in['full_name'],$in['email'],$in['phone'],securityPasswordHash($temp),$staff,$cat['id']]);
   $id=(int)db()->lastInsertId();q("INSERT INTO user_roles(user_id,role) VALUES(?,'staff')",[$id]);roleCodeEnsure($id,'staff',$staff);
   notify($id,'Staff onboarding','Your staff account is ready. Change your temporary password at first sign-in.');
   audit('staff_create','users',$id);
   return staffCredentialEnvelope($actorId,$id,$staff,$temp,false);
  });$_SESSION['new_staff']=$handoff;go('uam',['task'=>'list','account_type'=>'staff']);
 }
 if(in_array($action,['category_staff','category_staff_update'],true)){
  if($action==='category_staff_update'&&isset($in['review_only']))throw new UamPermissionReview($in);
  $result=tx(function()use($action,$in){
   if($action==='category_staff'){
    if(one('SELECT id FROM staff_categories WHERE name=?',[$in['name']]))uamP02Fail('name','That category name already exists. Select Edit instead.');
    q('INSERT INTO staff_categories(name,permissions_json) VALUES(?,?)',[$in['name'],json_encode($in['permissions'],JSON_THROW_ON_ERROR)]);audit('staff_category_created','staff_categories',(int)db()->lastInsertId());return 'Staff category created.';
   }
   $cat=one('SELECT * FROM staff_categories WHERE id=? FOR UPDATE',[$in['id']]);if(!$cat)uamP02Fail('id','Select an existing staff category.');
   $staff=all('SELECT id FROM users WHERE staff_category_id=? ORDER BY id FOR UPDATE',[$cat['id']]);
   uamP02AssertReview([uamP02CategoryState($cat,$staff),$in['name'],$in['permissions']]);
   $old=uamP02Permissions(json_decode($cat['permissions_json'],true));
   if($old===$in['permissions']&&$cat['name']===$in['name'])return 'No changes were needed.';
   if(one('SELECT id FROM staff_categories WHERE name=? AND id<>?',[$in['name'],$in['id']]))uamP02Fail('name','That category name already exists. Select Edit instead.');
   q('UPDATE staff_categories SET name=?,permissions_json=? WHERE id=?',[$in['name'],json_encode($in['permissions'],JSON_THROW_ON_ERROR),$in['id']]);
   audit('staff_permissions_updated','staff_categories',$in['id'],'affected staff count='.count($staff));return 'Staff category updated. Permissions take effect immediately.';
  });message($result);go('uam',['task'=>'permissions']);
 }
 $result=tx(function()use($action,$in,$actorId,&$selfRevoked){
  $event=null;
  if(in_array($action,['assign_organiser','revoke_organiser'],true)){$event=one('SELECT * FROM events WHERE id=? FOR UPDATE',[$in['event_id']]);if(!$event)uamP02Fail('event_id','Select an existing event.');}
  $u=uamP02Target($in['id'],true);uamP02AssertReview(uamP02TargetState($action,$in,$u,$event));
  if($action==='user_status'){
   if(!uamP02Transition($u['status'],$in['status'],$in['id'],$actorId))return 'No changes were needed.';
   q('UPDATE users SET status=?,current_session_hash=NULL WHERE id=?',[$in['status'],$in['id']]);authInvalidateChallenges($in['id']);audit('user_status','users',$in['id'],$in['status']);return 'Account status updated. Existing sessions and challenges were revoked.';
  }
  if($action==='revoke_organiser'){
   if(!one('SELECT user_id FROM event_organisers WHERE event_id=? AND user_id=?',[$in['event_id'],$in['id']]))uamP02Fail('id','This organiser assignment no longer exists. Select an existing assignment.');
   if($event['status']==='published'&&(int)scalar('SELECT COUNT(*) FROM event_organisers WHERE event_id=?',[$in['event_id']])<=1)uamP02Fail('_form','Assign a replacement organiser before revoking the last organiser of a published event.');
   q('DELETE FROM event_organisers WHERE user_id=? AND event_id=?',[$in['id'],$in['event_id']]);audit('organiser_access_revoked','events',$in['event_id'],'user='.$in['id']);return 'Organiser access to this event was revoked.';
  }
  if($u['status']!=='active')uamP02Fail('id','Select an active account.');
  $role=$action==='role_add'?$in['role']:'organiser';$hasRole=in_array($role,$u['roles'],true);
  if($action==='assign_organiser'&&one('SELECT user_id FROM event_organisers WHERE event_id=? AND user_id=?',[$in['event_id'],$in['id']]))return 'No changes were needed.';
  if($action==='role_add'&&$hasRole)return 'No changes were needed.';
  if(!$hasRole){q('INSERT INTO user_roles(user_id,role) VALUES(?,?)',[$in['id'],$role]);roleCodeEnsure((int)$in['id'],$role);uamP02RevokeSessions($in['id']);$selfRevoked=$in['id']===$actorId;}
  if($action==='assign_organiser'){q('INSERT INTO event_organisers(event_id,user_id) VALUES(?,?)',[$in['event_id'],$in['id']]);audit('assign_organiser','events',$in['event_id'],'user '.$in['id']);return 'Organiser assigned. Newly granted roles require signing in again.';}
  audit('add_role','users',$in['id'],$role);return 'Role granted. The user must sign in again before using changed roles.';
 });
 if($selfRevoked){sessionLogout();message($result);go('login');}
 message($result);go('uam',uamPhase02Params($action));
 }catch(PDOException $error){if((string)$error->getCode()==='23000'&&$action==='email')uamP02Fail('new_email','This email address cannot be used. Check it or use another address.');if((string)$error->getCode()==='23000')uamP02Fail('_form','A duplicate or conflicting record prevented this change. Review the current records and try again.');throw $error;}
}
