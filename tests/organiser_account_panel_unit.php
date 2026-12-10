<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/app/uam_phase02_views.php';
function requireLogin():array{return ['id'=>7,'roles'=>[$_SESSION['login_portal']],'verified_at'=>null,'force_password_change'=>0,'email'=>'test@example.com'];}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function tr(string $v):string{return $v;}
function panel(string $v):void{echo '<h2>'.e($v).'</h2>';}
function endPanel():void{}
function uamFormOpen(string $v):void{$GLOBALS['uam_current_form']=$v;echo '<form data-action="'.e($v).'">';}
function uamFormClose(string $v,string $cancel):void{echo '</form>';}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function workspaceAssignedRoles(array $u):array{return $u['roles'];}
function externalAuthAccountView(array $u):void{echo 'Connected sign-in methods';}
function uamSafeValues(array $v):array{return $v;}
function uamInput(mixed ...$args):void{}
function uamFieldError(string $action,string $field):?string{return null;}
function uamPasswordChangeForm(array $u):void{echo 'Password form';}
$_GET=['tab'=>'security'];
foreach(['organiser','customer'] as $role){
 $_SESSION=['login_portal'=>$role];ob_start();uamP02Account();$html=ob_get_clean();
 if(str_contains($html,'Verify your email')||str_contains($html,'verification_resend')||!str_contains($html,'Password form')||!str_contains($html,'?page=mfa')||!str_contains($html,'Connected sign-in methods'))throw new RuntimeException('Unexpected account panel for '.$role);
 echo "PASS $role security view without verification panel; password, MFA and connected sign-in retained.\n";
 $_GET=['tab'=>'email'];ob_start();uamP02Account();$html=ob_get_clean();
 if(str_contains($html,'Verify your email')||!str_contains($html,'Resend verification email')||!str_contains($html,'verification_resend'))throw new RuntimeException('Missing compact resend action for '.$role);
 echo "PASS $role email view retains replacement-link access without global panel.\n";
 $_GET=['tab'=>'security'];
}
