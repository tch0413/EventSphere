<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/uam_forms.php';
require_once dirname(__DIR__).'/app/uam_phase2.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function checkUi(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
$_GET=[];$_POST=[];$_SESSION=[];$GLOBALS['uam_current_form']='profile';
$GLOBALS['uam_values']=['full_name'=>'Test Administrator','phone'=>'0123456789'];
foreach(['en','ms','zh-CN','zh-TW'] as $lang){
 $_SESSION['locale']=$lang;ob_start();uamInput('full_name','text',160,'Enter your name, up to 160 characters.');uamInput('phone','tel',20,'Long old phone help');$html=ob_get_clean();
 checkUi(substr_count($html,'data-uam-input-guide')===2 && !str_contains($html,'UTF-8')&&!str_contains($html,'Long old phone help'),"Compact checklist rendering ($lang)");
 checkUi(str_contains($html,'data-byte-max="160"')&&str_contains($html,'data-byte-max="20"')&&str_contains($html,'aria-describedby="uam-profile-phone-help uam-profile-phone-error"'),"Original limits and field associations ($lang)");
 if($lang!=='en')foreach(array_merge(array_values(uamChecklistLabels('full_name')),array_values(uamChecklistLabels('phone')),['Manage your additional sign-in protection.','My Account','Notifications','Toggle navigation','Show event description','Actions for session']) as $text)checkUi(tr($text)!==$text,"Translated $text ($lang)");
}
$GLOBALS['uam_current_form']='login';ob_start();uamInput('login','text',255,'Staff: use your issued Staff ID.');uamInput('password','password',256);$html=ob_get_clean();checkUi(!str_contains($html,'data-uam-input-guide')&&str_contains($html,'data-uam-visibility'),'Existing login controls unchanged');
$GLOBALS['uam_current_form']='password_change';ob_start();uamInput('new_password','password',200);$html=ob_get_clean();checkUi(substr_count($html,'data-password-rule=')===4,'Original password requirements unchanged');
$_SESSION['locale']='en';$GLOBALS['uam_current_form']='profile';ob_start();uamInput('full_name','text',160);uamInput('phone','tel',20);$html=ob_get_clean();checkUi(str_contains($html,'Enter 1–160 characters')&&str_contains($html,'Enter 7–20 characters')&&str_contains($html,'Include at least 1 digit (0–9)')&&substr_count($html,'>Required</span>')===2&&!str_contains($html,'Within the allowed length'),'Specific actual limits and Required labels');
$GLOBALS['uam_current_form']='category_staff';ob_start();uamInput('name','text',100,'Use a unique category name.');$html=ob_get_clean();checkUi(str_contains($html,'Enter 1–100 characters')&&str_contains($html,'Use a unique category name.'),'Category names use their own limit');
$GLOBALS['uam_current_form']='password_change';ob_start();uamInput('confirm_new_password','password',200);$html=ob_get_clean();checkUi(str_contains($html,'data-input-rule="password-match"')&&str_contains($html,'Must match the new password'),'Confirmation checklist');
