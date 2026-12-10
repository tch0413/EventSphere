<?php
declare(strict_types=1);
require_once __DIR__.'/email_otp.php';
function esRecoveryMatches(array $u,string $role,string $staffId): bool {
 $roles=array_column(all('SELECT role FROM user_roles WHERE user_id=?',[$u['id']]),'role');
 return in_array($role,$roles,true)&&($role!=='staff'||($staffId!==''&&hash_equals((string)($u['staff_id']??''),$staffId)));
}
function esRecoveryHandle(): void {
 $action=$_POST['action']??'';
 if(!in_array($action,['forgot','reset','es_recovery_send','es_recovery_resend','es_recovery_verify','es_recovery_update','es_recovery_restart'],true))return;
 must(in_array($_GET['page']??'',['forgot','reset'],true)&&!user(),'Sign out before starting password recovery.');verifyCsrf();
 // Old forms/links never grant reset authority.
 if(in_array($action,['forgot','reset'],true)){esOtpClear('recovery');unset($_SESSION['es_recovery_email'],$_SESSION['es_recovery_done'],$_SESSION['es_recovery_role'],$_SESSION['es_recovery_staff_id']);go('forgot');}
 if($action==='es_recovery_restart'){esOtpClear('recovery');unset($_SESSION['es_recovery_email'],$_SESSION['es_recovery_done'],$_SESSION['es_recovery_role'],$_SESSION['es_recovery_staff_id']);go('forgot');}
 if($action==='es_recovery_send'||$action==='es_recovery_resend'){
  loginSourceBudget();$email=$action==='es_recovery_send'?ensureEmail(req('email',255)):(string)($_SESSION['es_recovery_email']??'');must(filter_var($email,FILTER_VALIDATE_EMAIL)!==false,'Enter your registered email address.');
  $role=$action==='es_recovery_send'?req('account_role',20):($_SESSION['es_recovery_role']??'');
  if($role==='admin')throw new DomainException('Administrator accounts require authorised recovery.');
  must(in_array($role,['customer','organiser','staff'],true),'Choose Customer, Organiser or Staff.');
  $staffId=$role==='staff'?($action==='es_recovery_send'?req('staff_id',255):(string)($_SESSION['es_recovery_staff_id']??'')):'';
  $prior=esOtpState('recovery');must(!$prior||time()-(int)$prior['sent']>=ES_EMAIL_OTP_COOLDOWN,'Please wait 60 seconds before requesting another code.');
  unset($_SESSION['es_recovery_done']);$_SESSION['es_recovery_email']=$email;$_SESSION['es_recovery_role']=$role;$_SESSION['es_recovery_staff_id']=$staffId;
  // Same outward response for nonexistent, ineligible, throttled and failed-delivery accounts.
  $_SESSION['es_email_otp']['recovery']=['uid'=>0,'flow'=>token(32),'sent'=>time(),'expires'=>time()+ES_EMAIL_OTP_TTL,'verified'=>false];
  $u=one("SELECT * FROM users WHERE email=? AND status='active'",[$email]);
  if($u&&esRecoveryMatches($u,$role,$staffId)&&esOtpEligible((int)$u['id']))try{esOtpIssue($u,'recovery');}catch(DomainException){/* Do not disclose account existence or delivery status. */}
  go('forgot');
 }
 if($action==='es_recovery_verify'){esOtpVerify('recovery',req('code',6));go('forgot');}
 if($action==='es_recovery_update'){
  $s=esOtpState('recovery');must($s && $s['verified'] && $s['expires']>time(),'Verification expired. Request a new code.');
  $pw=$_POST['password']??null;$confirm=$_POST['confirm']??null;must(is_string($pw)&&is_string($confirm)&&strlen($pw)<=200&&strlen($confirm)<=200,'Enter valid passwords.');
  uamPasswordPolicy($pw);must(hash_equals($pw,$confirm),'New passwords do not match.');
  $id=(int)$s['uid'];tx(function()use($id,$pw){$u=authLockAccount($id);must(esOtpEligible($id)&&esRecoveryMatches($u,(string)($_SESSION['es_recovery_role']??''),(string)($_SESSION['es_recovery_staff_id']??'')),'Verification expired. Request a new code.');esOtpConsume($u,'recovery');q('UPDATE users SET password_hash=?,current_session_hash=NULL,force_password_change=0 WHERE id=?',[securityPasswordHash($pw),$id]);authInvalidateChallenges($id);audit('reset_password','users',$id,'Email OTP verified');});
  esOtpClear('recovery');authClearPendingLogin();unset($_SESSION['es_recovery_email'],$_SESSION['es_recovery_role'],$_SESSION['es_recovery_staff_id']);$_SESSION['es_recovery_done']=true;go('forgot');
 }
}
function esAuthShellOpen(string $title,string $subtitle): void {
 echo '<div class="login-split compact-login es-sicc-login es-otp-shell"><section class="login-side"><span class="es-sicc-brand-mark" aria-hidden="true"><img src="assets/brand/eventsphere-mark.svg" alt="" width="65" height="48"></span><h2>'.e(APP_NAME).'</h2><p>'.e(tr('SICC Integrated Event Management System')).'</p></section><section class="login-form-card"><div class="compact-login-inner"><h1>'.e(tr($title)).'</h1><p class="es-sicc-login-subtitle">'.e(tr($subtitle)).'</p>';
 if(!empty($GLOBALS['es_otp_error']))echo '<p class="alert alert-warning" role="alert">'.e(tr($GLOBALS['es_otp_error'])).'</p>';
}
function esAuthShellClose(): void {echo '<a class="login-back es-otp-back" href="'.e(url('login')).'">← '.e(tr('Back to sign in')).'</a></div></section></div>';}
function esOtpButton(string $label): void {echo '<button class="btn btn-primary es-otp-primary" type="submit">'.e(tr($label)).'</button></form>';}
function esOtpCodeField(): void {
 echo '<label for="es-otp-code" class="form-label">'.e(tr('Verification code')).' <span class="uam-required">'.e(tr('Required')).'</span></label><input class="form-control es-otp-code" id="es-otp-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required data-byte-max="6" aria-describedby="es-otp-time es-otp-code-help">';
 uamLiveChecklist('es-otp-code',['otp-format'=>'Enter exactly 6 digits'],6);
}
function esOtpPasswordField(string $name,string $label): void {
 $id='es-otp-'.$name;
 echo '<div class="mb-3"><label class="form-label" for="'.e($id).'">'.e(tr($label)).' <span class="uam-required">'.e(tr('Required')).'</span></label><div class="es-otp-password-row"><input class="form-control" id="'.e($id).'" name="'.e($name).'" type="password" required autocomplete="new-password" maxlength="200" data-byte-max="'.uamPasswordMaxBytes().'" aria-describedby="'.e($id).'-help"><button type="button" class="btn btn-outline-secondary" data-es-otp-toggle="'.e($id).'" aria-controls="'.e($id).'" aria-pressed="false" data-show="'.e(tr('Show password')).'" data-hide="'.e(tr('Hide password')).'">'.e(tr('Show password')).'</button></div>';
 uamLiveChecklist($id,$name==='confirm'?['password-match'=>'Must match the new password']:['password-length'=>'At least 12 characters','password-uppercase'=>'At least 1 uppercase letter (A–Z)','password-number'=>'At least 1 number (0–9)','password-special'=>'At least 1 special character (e.g. ! @ # $)','password-max'=>'Maximum {max} characters (fewer for some languages)'],uamPasswordMaxBytes());
 echo '</div>';
}
function esOtpTiming(string $purpose): void {
 $s=esOtpState($purpose);if(!$s)return;
 echo '<p id="es-otp-time" class="es-otp-timing" data-es-otp-expiry="'.max(0,(int)$s['expires']-time()).'">'.e(tr('Code expires in')).' <strong data-es-otp-clock>--:--</strong></p>';
}
function esOtpResend(string $action,string $purpose): void {
 $s=esOtpState($purpose);$wait=$s?max(0,ES_EMAIL_OTP_COOLDOWN-(time()-(int)$s['sent'])):0;
 startForm($action);echo '<button class="btn btn-link es-otp-resend" type="submit" data-es-otp-wait="'.$wait.'"'.($wait?' disabled':'').'>'.e(tr('Resend code')).' <span data-es-otp-wait-clock></span></button></form>';
}
function esRecoveryView(): void {
 $s=esOtpState('recovery');$done=!empty($_SESSION['es_recovery_done']);$stage=$done?4:($s?($s['verified']&&$s['expires']>time()?3:2):1);
 $title=match($stage){1=>'Forgot password?',2=>'Verify your identity',3=>'Create new password',4=>'Password updated'};
 $subtitle=match($stage){1=>'Choose your account type and enter your registered email address.',2=>'If eligible, a verification code was sent to your email.',3=>'Set a new password for your account.',4=>'You can now sign in using your new password.'};
 esAuthShellOpen($title,$subtitle);
 if($stage<4){echo '<ol class="es-otp-steps">';foreach(['Email address','Verification','New password'] as $i=>$label)echo '<li'.($i+1===$stage?' aria-current="step"':'').'><span>'.($i+1<$stage?'✓':$i+1).'</span>'.e(tr($label)).'</li>';echo '</ol>';}
 if($stage===1){$selected=is_string($_POST['account_role']??null)&&in_array($_POST['account_role'],['customer','organiser','staff','admin'],true)?$_POST['account_role']:'customer';startForm('es_recovery_send');echo '<fieldset class="es-auth-role-options"><legend>'.e(tr('Account type')).'</legend>';foreach(['customer'=>'Customer','organiser'=>'Organiser','staff'=>'Staff','admin'=>'Administrator'] as $role=>$label)echo '<label><input type="radio" name="account_role" value="'.$role.'"'.($role===$selected?' checked':'').'> <span>'.e(tr($label)).'</span></label>';echo '</fieldset><div data-es-staff-field>';field('staff_id','Staff ID','text',is_string($_POST['staff_id']??null)?substr($_POST['staff_id'],0,255):'','autocomplete="username" maxlength="255"');echo '</div>';field('email','Registered email address','email',is_string($_POST['email']??null)?substr($_POST['email'],0,255):'','required autocomplete="email" maxlength="255"');esOtpButton('Send verification code');echo '<p class="es-otp-note" data-es-admin-recovery-note>'.e(tr('Administrator accounts require authorised recovery.')).'</p>';}
 elseif($stage===2){startForm('es_recovery_verify');esOtpCodeField();esOtpTiming('recovery');esOtpButton('Verify code');esOtpResend('es_recovery_resend','recovery');startForm('es_recovery_restart');echo '<button class="btn btn-link">'.e(tr('Change email address')).'</button></form>';}
 elseif($stage===3){startForm('es_recovery_update');esOtpPasswordField('password','New password');esOtpPasswordField('confirm','Confirm new password');esOtpButton('Update password');}
 else{echo '<div class="es-otp-success" aria-hidden="true">✓</div>';unset($_SESSION['es_recovery_done']);}
 esAuthShellClose();echo '<script defer src="assets/email-otp.js"></script>';
}
