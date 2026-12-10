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
function uamSafeValues(array $v):array{return $v;}
function uamInput(mixed ...$args):void{}
function uamFieldError(string $action,string $field):?string{return null;}
function uamPasswordChangeForm(array $u):void{echo 'Password form';}
$_GET=['tab'=>'security'];
foreach(['organiser','customer'] as $role){
 $_SESSION=['login_portal'=>$role];ob_start();uamP02Account();$html=ob_get_clean();
 if(str_contains($html,'Verify your email')||str_contains($html,'verification_resend')||!str_contains($html,'Password form')||!str_contains($html,'?page=mfa')||str_contains($html,'Connected sign-in methods'))throw new RuntimeException('Unexpected account panel for '.$role);
 echo "PASS $role security view without verification panel; password and MFA retained.\n";
 if(str_contains($html,'tab=workspaces')||str_contains($html,'Add workspace')||str_contains($html,'workspace_add'))throw new RuntimeException('Retired workspace UI still visible for '.$role);
 $_GET=['tab'=>'workspaces'];ob_start();uamP02Account();$legacy=ob_get_clean();
 if(!str_contains($legacy,'<h2>Personal details</h2>')||str_contains($legacy,'tab=workspaces')||str_contains($legacy,'workspace_add')||str_contains($legacy,'Add workspace'))throw new RuntimeException('Old workspace URL did not fall back to profile for '.$role);
 echo "PASS $role workspace tab removed; old URL opens Personal details.\n";
 $_GET=['tab'=>'email'];ob_start();uamP02Account();$html=ob_get_clean();
 if(str_contains($html,'Verify your email')||!str_contains($html,'Resend verification email')||!str_contains($html,'verification_resend'))throw new RuntimeException('Missing compact resend action for '.$role);
 echo "PASS $role email view retains replacement-link access without global panel.\n";
 $_GET=['tab'=>'security'];
}
