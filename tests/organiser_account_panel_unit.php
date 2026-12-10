<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/app/uam_phase02_views.php';
function requireLogin():array{return ['id'=>7,'roles'=>[$_SESSION['login_portal']],'verified_at'=>null,'force_password_change'=>0];}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function tr(string $v):string{return $v;}
function panel(string $v):void{echo '<h2>'.e($v).'</h2>';}
function endPanel():void{}
function uamFormOpen(string $v):void{echo '<form data-action="'.e($v).'">';}
function uamFormClose(string $v,string $cancel):void{echo '</form>';}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function uamPasswordChangeForm(array $u):void{echo 'Password form';}
$_GET=['tab'=>'security'];
foreach(['organiser','customer'] as $role){
 $_SESSION=['login_portal'=>$role];ob_start();uamP02Account();$html=ob_get_clean();
 if(str_contains($html,'Verify your email')!==($role==='customer')||!str_contains($html,'Password form')||!str_contains($html,'?page=mfa'))throw new RuntimeException('Unexpected account panel for '.$role);
 echo "PASS $role account panel scope; password form retained.\n";
}
