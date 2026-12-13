<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/config.php';
require_once dirname(__DIR__).'/app/uam_forms.php';
require_once dirname(__DIR__).'/app/uam_phase02.php';
require_once dirname(__DIR__).'/app/uam_phase02_views.php';
function uamPasswordChangeForm(array $u): void {
 $cancel=!empty($u['force_password_change'])?'logout':'account';
 panel($u['force_password_change']?'Required: change temporary password':'Password & security');
 uamFormOpen('password_change');uamInput('current_password','password',256,'Enter your existing password.');uamInput('new_password','password',200,'Meet all four password requirements.');uamInput('confirm_new_password','password',200,'Enter the same new password in both fields.');uamFormClose('Change password',$cancel);endPanel();
}
/** Same normalized, globally unique email identity used by registration and the early check. */
function uamRegistrationEmailExists(string $email): bool {
 return (bool)one('SELECT id FROM users WHERE email=?',[ensureEmail($email)]);
}
/** Availability check; do not consume the one-use final submission token. */
function uamRegistrationEmailCheck(array $input,bool $staff=false): array {
 if($staff){$actor=requireRole('admin');must(empty($actor['force_password_change']),'Change your temporary password first.');}
 else must(!user(),'Sign out before registering.');
 verifyCsrf();
 $nonce=$input['uam_form']??null;
 $item=is_string($nonce)?($_SESSION['uam_forms'][$nonce]??null):null;
 must($item&&$item['action']===($staff?'staff_create':'register')&&$item['expires']>=time(),'Invalid registration form.');
 loginSourceBudget('registration-email-check-v1');
 $errors=[];$email=uamScalar($input,'email',255,true,$errors);
 if(!$errors&&!filter_var($email,FILTER_VALIDATE_EMAIL))$errors['email']='Enter a complete email address, such as name@example.com.';
 if($errors)throw new UamFormError($errors);
 return ['available'=>!uamRegistrationEmailExists($email)];
}
function uamRegistrationEmailResponse(bool $staff=false): never {
 header('Content-Type: application/json; charset=UTF-8');
 try{$result=uamRegistrationEmailCheck($_POST,$staff);}
 catch(LoginThrottled $error){http_response_code(429);header('Retry-After: '.$error->seconds);$result=['error'=>true];}
 catch(DomainException $error){http_response_code(422);$result=['error'=>true];}
 catch(Throwable $error){http_response_code(503);error_log('[EventSphere] Registration email availability check failed.');$result=['error'=>true];}
 echo json_encode($result,JSON_THROW_ON_ERROR);exit;
}
function uamHandle(): void {
 $action=is_string($_POST['action']??null)?$_POST['action']:'';$page=is_string($_GET['page']??null)?$_GET['page']:'';
 uamCheckEnvelope($page);
 // Reject submissions from obsolete account-role forms, including cached pages.
 if($action==='workspace_add')throw new DomainException('Choose an available account section.');
 if($action==='staff_reset')throw new DomainException('Staff password reset is now self-service.');
 if(in_array($action,['password_otp_send','password_otp_verify'],true)||(demoEmailMode()&&($page==='verify'||$action==='verification_resend'))){message('Use My Account to manage your account.');go(user()?'account':'login');}
 if(in_array($action,uamPhaseActions(),true)){
  verifyCsrf();
  if($action!=='logout')$GLOBALS['uam_submission']=uamConsumeForm($action);
  $_POST=array_replace($_POST,uamValidateInput($action,$_POST));
 }
 if(in_array($action,uamPhase02Actions(),true)){uamPhase02Handle($action,$_POST);return;}
 if($page==='verify'&&($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&!isset($_GET['token']))throw new UamFormError(['token'=>'This link is invalid, expired or already used. Request a replacement.']);
 if($action==='logout'){
  must(($_SERVER['REQUEST_METHOD']??'GET')==='POST','Use the sign-out form.');verifyCsrf();
  sessionLogout();message('You have logged out.');go('home');
 }
 if($page==='verify' && ($_SERVER['REQUEST_METHOD']??'GET')==='GET' && isset($_GET['token'])){
  $raw=(string)$_GET['token'];
  must((bool)preg_match('/^[0-9a-f]{48}$/D',$raw),'Invalid verification link.');
  try{tx(function()use($raw){
   $lookup=one('SELECT user_id FROM auth_tokens WHERE token_hash=?',[hash('sha256',$raw)]);
   must((bool)$lookup,'Verification link expired or already used.');
   $account=authLockAccount((int)$lookup['user_id']);
   $row=one('SELECT * FROM auth_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW() FOR UPDATE',[hash('sha256',$raw)]);
   must((bool)$row,'Verification link expired or already used.');
   if($row['purpose']==='verify'){
    q('UPDATE users SET verified_at=NOW() WHERE id=?',[$row['user_id']]);
   }elseif($row['purpose']==='email_change'){
    $newEmail=ensureEmail((string)$row['requested_email']);
    must($newEmail!==$account['email'],'The new email is already in use by this account.');
    must(!one('SELECT id FROM users WHERE email=? AND id<>?',[$newEmail,$row['user_id']]),'That email address is already registered.');
    // Revoke the previous login session and all other outstanding email-change links.
    q('UPDATE users SET email=?,verified_at=NOW(),current_session_hash=NULL WHERE id=?',[$newEmail,$row['user_id']]);
    authInvalidateChallenges((int)$row['user_id']);
    externalMail((string)$account['email'],APP_NAME.' email changed','Your '.APP_NAME.' sign-in email was changed. If this was not you, contact the administrator.');
   }else{
    throw new DomainException('Invalid verification link.');
   }
   q('UPDATE auth_tokens SET used_at=NOW() WHERE id=?',[$row['id']]);
   audit('verify_'.$row['purpose'],'users',(int)$row['user_id']);
  });}catch(PDOException $error){
   // A competing confirmation can claim an address after the availability read.
   // The transaction has rolled back; keep the current address and provide recovery.
   if((string)$error->getCode()==='23000')throw new UamFormError(['token'=>'This email address cannot be used. Check it or use another address.']);
   if((string)$error->getCode()==='40001')throw new UamFormError(['token'=>'A duplicate or conflicting record prevented this change. Review the current records and try again.']);
   throw $error;
  }
  if(user()){
   message('Your email is already verified. Continue to your account.');
   if(pendingBookingEvent())afterUnifiedLogin();
   go('account',['tab'=>'security']);
  }
  message('Email verified. Please sign in again.');
  go('login');
 }
 if($action==='register'){
  $name=req('full_name',160);$email=ensureEmail(req('email'));$role=$_POST['account_role'];
  if(uamRegistrationEmailExists($email))throw new UamFormError(['email'=>UAM_REGISTRATION_DUPLICATE_EMAIL]);$phone=req('phone',20);
  must((bool)preg_match('/^[+0-9()\- ]{7,20}$/',$phone),'Invalid phone number');
  $pw=$_POST['password'];uamPasswordPolicy($pw);
  must(hash_equals($pw,(string)($_POST['confirm']??'')),'Passwords do not match.');
  $research=uamResearchInput($_POST); // Extra fields are optional and consent-based.
  try{tx(function()use($name,$email,$phone,$pw,$research,$role){
   q('INSERT INTO users(full_name,email,phone,password_hash) VALUES(?,?,?,?)',[$name,$email,$phone,securityPasswordHash($pw)]);
   $id=(int)db()->lastInsertId();q('INSERT INTO user_roles(user_id,role) VALUES(?,?)',[$id,$role]);roleCodeEnsure($id,$role);
   if($role==='customer')uamSaveResearch($id,$research);
   if(!demoEmailMode()){$raw=issueAuthToken($id,'verify');authQueueNotice($id,$email,'Verify your '.APP_NAME.' email','Open this verification link within one hour: '.mailLink('verify',$raw));}
   audit('register','users',$id);
  });}catch(PDOException $error){if((string)$error->getCode()==='23000'&&uamRegistrationEmailExists($email))throw new UamFormError(['email'=>UAM_REGISTRATION_DUPLICATE_EMAIL]);throw $error;}
  message(demoEmailMode()?'Account created. You can sign in now.':'Account created. A verification email has been queued. Sign in, then use Account to request a replacement if needed.');go('login');
 }
 if($action==='login'){
  must($page==='login','Use the shared sign-in page.');
  must(!user(),'You are already signed in.');
  loginUnified(req('login'),(string)($_POST['password']??''));
  if(!empty($_SESSION['pending_mfa'])){go('mfa');}
  message('Login successful.');afterUnifiedLogin();
 }
 if(in_array($action,['forgot','reset'],true))go('forgot'); // Retired reset-link forms.
 if($action==='password_change'){
  $u=requireLogin();$newPw=$_POST['new_password'];uamPasswordPolicy($newPw);
  must(hash_equals($newPw,$_POST['confirm_new_password']),'New passwords do not match.');
  $id=(int)$u['id'];authAccountThrottleCheck($id);
  if(!password_verify($_POST['current_password'],$u['password_hash'])){authAccountThrottleFailure($id);throw new UamFormError(['current_password'=>'The current password is incorrect. Re-enter it and try again.']);}
  if(!empty($u['force_password_change'])&&password_verify($newPw,$u['password_hash']))throw new UamFormError(['new_password'=>'Choose a password different from your temporary password.']);
  $newLoginKey=token();
  tx(function()use($u,$id,$newPw,$newLoginKey){
   $locked=authLockAccount($id,$u);
   must(!empty($locked['current_session_hash'])&&hash_equals((string)$locked['current_session_hash'],hash('sha256',(string)($_SESSION['login_key']??''))),'Your sign-in session changed. Sign in again.');
   q('UPDATE users SET password_hash=?,force_password_change=0,current_session_hash=? WHERE id=?',[securityPasswordHash($newPw),hash('sha256',$newLoginKey),$id]);
   authInvalidateChallenges($id);audit('change_password','users',$id,'Current password confirmed; other sessions revoked');
  });
  if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);$_SESSION['login_key']=$newLoginKey;
  authClearPendingLogin();unset($_SESSION['csrf'],$_SESSION['mfa_setup_visible_until'],$_SESSION['recovery_codes'],$_SESSION['uam_forms']);
  authAccountThrottleSuccess($id);message('Password changed. Other sessions were signed out.');
  if(pendingBookingEvent() || (int)($u['force_password_change']??0)===1)afterUnifiedLogin();
  go('account',['tab'=>'security']);
 }
 if($action==='verification_resend'){
  $u=requireLogin();
  tx(function()use($u){
   $account=authLockAccount((int)$u['id'],$u);must(!$account['verified_at'],'Your email is already verified.');
   must(!(bool)scalar("SELECT COUNT(*) FROM auth_tokens WHERE user_id=? AND purpose='verify' AND used_at IS NULL AND expires_at>DATE_ADD(NOW(),INTERVAL 50 MINUTE)",[$u['id']]),'Please wait ten minutes before requesting another verification email.');
   $raw=issueAuthToken((int)$u['id'],'verify');authQueueNotice((int)$u['id'],$account['email'],'Verify your '.APP_NAME.' email','Open this verification link within one hour: '.mailLink('verify',$raw));
   audit('verification_resent','users',(int)$u['id']);
  });message('Verification email queued. Earlier verification links are no longer valid.');go('account',['tab'=>'email']);
 }

}
function uamView(string $page): void {
 if($page==='logout'){panel('Sign out');echo '<p>'.e(tr('Sign out of this session? Unsaved changes will be discarded.')).'</p>';uamFormOpen('logout');uamFormClose('Sign out','account');endPanel();return;}
 if($page==='register'){
  uamRegistrationForm();return;
 }
 if($page==='login'||$page==='booking_signin'||$page==='forgot'||loginPortalForPage($page)!==null){loginScreensView($page);return;}
 if($page==='reset'){
  go('forgot');
 }
 if(in_array($page,['account','uam'],true)){uamPhase02View($page);return;}
}

/** Consent-based optional registration/account inputs; blank values are deliberately acceptable. */
function uamResearchFields(array $current): void {
 $json=(string)($current['interests_json']??'[]');$selected=json_decode($json,true);if(!is_array($selected))$selected=[];
 choices('age_band','Age range (optional)',uamAgeBands(),$current['age_band']??'');
 choices('gender','Gender (optional)',uamGenders(),$current['gender']??'');
 field('region','Region (optional)','text',$current['region']??'','maxlength="64" placeholder="e.g. Sabah"');
 choices('occupation','Occupation (optional)',uamOccupations(),$current['occupation']??'');
 echo '<fieldset class="uam-interests mb-3"><legend class="form-label">'.e(tr('Event interests (optional)')).'</legend><div class="d-flex flex-wrap gap-3">';
 foreach(uamInterests() as $interest)echo '<label class="form-check-label"><input class="form-check-input me-1" type="checkbox" name="interests[]" value="'.e($interest).'"'.(in_array($interest,$selected,true)?' checked':'').'> '.e($interest).'</label>';
 echo '</div></fieldset>';
 echo '<label class="form-check mb-3"><input type="checkbox" class="form-check-input" name="analytics_consent" value="1"'.(!empty($current['analytics_consent'])?' checked':'').'><span class="form-check-label"> I agree to the optional use of these preferences for aggregated event-interest analysis. I can withdraw this consent in My Account. If unchecked, no demographic preferences will be stored.</span></label>';
}

function uamAccountTabOpen(string $tab,string $active): void {
 echo '<div class="tab-pane fade'.($tab===$active?' show active':'').'" role="tabpanel" aria-labelledby="uam-tab-'.e($tab).'" id="uam-panel-'.e($tab).'">';
}
function uamAccountTabClose(): void {echo '</div>';}
