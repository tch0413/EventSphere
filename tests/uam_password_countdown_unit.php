<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/uam_phase2.php';
require_once dirname(__DIR__).'/app/uam_forms.php';
require_once dirname(__DIR__).'/app/uam_i18n.php';
require_once dirname(__DIR__).'/app/login_security.php';
function verify(bool $ok,string $label): void {if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}echo "PASS $label\n";}
function rejects(string $password): bool {try{uamPasswordPolicy($password);return false;}catch(DomainException){return true;}}
foreach(['Abcdefghi1!'=>'length','Abcdefghijk1'=>'special','Abcdefghijk!'=>'number','abcdefghij1!'=>'uppercase'] as $pw=>$rule){verify(!uamPasswordRequirements($pw)[$rule]&&rejects($pw),'Missing '.$rule.' rejected');}
uamPasswordPolicy('Abcdefghij1!'); verify(true,'All four requirements accepted at exactly 12 characters');
uamPasswordPolicy('A1!中文測試abcdef');verify(true,'Unicode character length and ASCII symbol supported');
verify(rejects('Abcdefghi1  '),'Space does not count as special character');
verify(rejects('A1!'.str_repeat('a',201)),'Oversized new password rejected');
verify(rejects("A1!abcdefghij\0"),'NUL rejected');
verify(uamValidateInput('login',['login'=>'customer@example.test','password'=>'oldpass'])['password']==='oldpass','Legacy login password not subject to new policy');
foreach(['register','reset','password_otp_verify'] as $action){
 $data=match($action){'register'=>['account_role'=>'customer','full_name'=>'Example User','email'=>'customer@example.test','phone'=>'0123456789','password'=>'Abcdefghij12','confirm'=>'Abcdefghij12'],'reset'=>['token'=>str_repeat('a',48),'password'=>'Abcdefghij12','confirm'=>'Abcdefghij12'],default=>['otp'=>'123456','new_password'=>'Abcdefghij12','confirm_new_password'=>'Abcdefghij12']};
 $failed=false;try{uamValidateInput($action,$data);}catch(UamFormError $e){$failed=isset($e->fields[$action==='password_otp_verify'?'new_password':'password']);}
 verify($failed,"$action enforces new policy on server");
}
function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $v): string {return $v;}
function url(string $page,array $params=[]):string{return 'index.php?page='.$page;}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
$_SESSION=[];$_POST=[];
$GLOBALS['uam_feedback']=['action'=>'login','errors'=>['_form'=>'fixture'],'retry_seconds'=>60];
ob_start();uamFormOpen('login');uamInput('login');uamInput('password','password',256);uamFormClose('Sign in');$html=ob_get_clean();
verify(str_contains($html,'data-uam-countdown="60"')&&!str_contains($html,'data-uam-new-password')&&!str_contains($html,'Maximum UTF-8'),'Login countdown markup and compact existing password field');
$GLOBALS['uam_feedback']=[];ob_start();uamFormOpen('reset');uamInput('password','password',200);uamInput('confirm','password',200,'Enter the same new password in both fields.');uamFormClose('Reset password');$html=ob_get_clean();
verify(substr_count($html,'data-password-rule=')===4&&str_contains($html,'data-uam-new-password'),'New password guide renders exactly four rules');
foreach(['ms','zh-CN','zh-TW'] as $lang){foreach(['Password requirements','At least 12 characters','Try again in {seconds} seconds.','You can try signing in again.','Meet all four password requirements.','Met','Not met'] as $label)verify(uamTranslation($label,$lang)!==null,"$lang: $label");}
