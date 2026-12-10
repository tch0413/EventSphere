<?php
/** Offline shared sign-in and booking gateway checks. */
declare(strict_types=1);
$_SESSION=[];
function user(): ?array {if(!empty($GLOBALS['failUserLookup']))throw new RuntimeException('database unavailable');return null;}
require_once __DIR__.'/../app/core.php';
require_once __DIR__.'/../app/i18n.php';
require_once __DIR__.'/../app/layout.php';
require_once __DIR__.'/../app/login_ui.php';
function pendingBookingEvent(): ?int {return null;}
function checkPortal(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
ob_start();loginScreensView('login');$html=ob_get_clean();
checkPortal(substr_count($html,'name="login"')===1 && substr_count($html,'name="password"')===1,'One shared login form');
checkPortal(str_contains($html,'Email or Staff ID') && str_contains($html,'name="csrf"'),'Existing identifiers and CSRF');
checkPortal(str_contains($html,'?page=forgot') && str_contains($html,'?page=register'),'Recovery and registration links');
checkPortal(!str_contains($html,'?page=login_customer'),'No separate role selection');
checkPortal(!str_contains($html,'Or sign in with') && !str_contains($html,'es-external-') && !str_contains($html,'?page=external_auth'),'Only local password sign-in is offered');
checkPortal(!file_exists(__DIR__.'/../oauth-callback.php') && !file_exists(__DIR__.'/../app/external_auth.php'),'External callback and implementation removed');
ob_start();loginScreensView('booking_signin');$html=ob_get_clean();
checkPortal(str_contains($html,'?page=home'),'Expired booking gateway returns to events');
ob_start();loginScreensView('forgot');$html=ob_get_clean();
checkPortal(str_contains($html,'name="email"') && str_contains($html,'name="csrf"'),'Recovery form and CSRF');

$_GET=['page'=>'login'];$_POST=['action'=>'login','login'=>'safe@example.test','password'=>'do-not-render'];
ob_start();uamRecover('login',new DomainException('Invalid credentials or account type.'));$html=ob_get_clean();
checkPortal(str_contains($html,'<strong>Sign in unsuccessful</strong>')&&str_contains($html,'We couldn&#039;t sign you in. Check your details and try again.'),'Credential failure uses a generic inline alert');
checkPortal(strpos($html,'Sign in unsuccessful')<strpos($html,'name="login"')&&str_contains($html,'value="safe@example.test"')&&str_contains($html,'name="password" type="password" value=""'),'Failure alert is above fields, identifier is retained, and password is cleared');

$_GET=['page'=>'login'];$_POST=['action'=>'login','login'=>'safe@example.test','password'=>'do-not-render'];
try{uamValidateInput('login',['login'=>'','password'=>'']);throw new RuntimeException('Empty credentials were accepted.');}
catch(UamFormError $error){$_GET=['page'=>'login'];$_POST=['action'=>'login','login'=>'','password'=>''];ob_start();uamRecover('login',$error);$html=ob_get_clean();}
checkPortal(str_contains($html,'<strong>Sign in unsuccessful</strong>')&&str_contains($html,'id="uam-login-login-error">Complete this required field.')&&str_contains($html,'id="uam-login-password-error">Complete this required field.'),'Missing credentials show inline summary and field-level feedback');

$_GET=['page'=>'login'];$_SESSION['csrf']='valid-token';$_POST=['action'=>'login','csrf'=>'invalid-token','login'=>'safe@example.test','password'=>'do-not-render'];
try{verifyCsrf();throw new RuntimeException('Invalid CSRF token was accepted.');}
catch(DomainException $error){ob_start();uamRecover('login',$error);$html=ob_get_clean();}
checkPortal(str_contains($html,'<strong>Session expired</strong>')&&str_contains($html,'Please submit the form again.'),'Invalid CSRF token is reported as an expired session');

$_GET=['page'=>'login'];$_SESSION['uam_forms']=[];$nonce=uamFormToken('login');$_POST=['action'=>'login','uam_form'=>$nonce,'login'=>'safe@example.test','password'=>'do-not-render'];uamConsumeForm('login');
try{uamConsumeForm('login');throw new RuntimeException('Duplicate login form submission was accepted.');}
catch(UamFormError $error){ob_start();uamRecover('login',$error);$html=ob_get_clean();}
checkPortal(str_contains($html,'<strong>Session expired</strong>')&&str_contains($html,'Please submit the form again.')&&str_contains($html,'name="csrf"')&&str_contains($html,'name="uam_form"'),'Expired or duplicate forms get fresh tokens and an inline message');

$_GET=['page'=>'login'];$_POST=['action'=>'login','login'=>'safe@example.test','password'=>'do-not-render'];$GLOBALS['failUserLookup']=true;
ob_start();uamUnexpected('login',new RuntimeException('private database diagnostic'));$html=ob_get_clean();
$GLOBALS['failUserLookup']=false;
checkPortal(str_contains($html,'<!doctype html>')&&str_contains($html,'login-split compact-login')&&str_contains($html,'SICC · SABAH'),'Unexpected server error uses the full styled login shell');
checkPortal(substr_count($html,'<header class="site-header">')===1&&substr_count($html,'<footer class="site-footer">')===1&&str_contains($html,'id="languageSelector"'),'Emergency login shell retains existing navigation and footer');
checkPortal(str_contains($html,'Sign-in is temporarily unavailable. Please try again shortly.')&&!str_contains($html,'private database diagnostic')&&str_contains($html,'value="safe@example.test"')&&str_contains($html,'name="password" type="password" value=""'),'Server failure is generic, retains safe identifier, and clears password');
