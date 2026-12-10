<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/app/auth.php';
$roles=['customer','organiser'];$fixture=['id'=>7,'email'=>'example@example.test','status'=>'active','force_password_change'=>0,'current_session_hash'=>hash('sha256','fixture')];$audits=[];
function one(string $sql,array $params=[]):?array{return $GLOBALS['fixture'];}
function all(string $sql,array $params=[]):array{return array_map(fn($r)=>['role'=>$r],$GLOBALS['roles']);}
function q(string $sql,array $params=[]):void{}
function audit(string $action,string $entity,int $id=0,string $detail=''):void{$GLOBALS['audits'][]=[$action,$entity,$id,$detail];}
function message(string $text,string $level=''):void{}
function must(bool $ok,string $text='Invalid'):void{if(!$ok)throw new DomainException($text);}
function go(string $page,array $params=[]):never{throw new LogicException($page.':'.json_encode($params));}
function localeCode():string{return 'en';}
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label."\n";}
function redirectTo(callable $fn,string $page,array $params=[]):void{try{$fn();}catch(LogicException $e){if($e->getMessage()===$page.':'.json_encode($params))return;throw $e;}throw new RuntimeException('Missing redirect: '.$page);}
function reject(callable $fn):void{try{$fn();}catch(DomainException){return;}throw new RuntimeException('Expected rejection');}
function signIn(?int $event=null):void{$_SESSION=['uid'=>7,'login_key'=>'fixture','login_portal'=>'organiser'];if($event)$_SESSION['booking_return']=['event_id'=>$event,'expires'=>time()+60];}
signIn(42);$u=user();ck($u['roles']===[]&&$u['assigned_roles']===$roles,'Dual-role user has no effective workspace before selection');
redirectTo('afterUnifiedLogin','workspace');redirectTo(fn()=>workspaceRoute(user(),'dashboard','GET',''),'workspace');redirectTo(fn()=>workspaceRoute(user(),'report','GET',''),'workspace');redirectTo(fn()=>workspaceRoute(user(),'events','POST','event_update'),'workspace');ck(isset($_SESSION['booking_return']),'All routes gated; booking intent retained');
foreach(['admin','staff','not-a-role',['customer'],null] as $forged)reject(fn()=>workspaceApplyChoice(user(),$forged));ck(!isset($_SESSION['es_workspace_role'])&&!$audits,'Forged selections cannot grant roles');
workspaceApplyChoice(user(),'customer');ck(hasRole('customer')&&!hasRole('organiser'),'Customer context exposes customer role only');reject(fn()=>requireRole('organiser'));redirectTo('afterUnifiedLogin','booking',['event_id'=>42]);ck(!isset($_SESSION['booking_return']),'Customer choice resumes selected booking');
reject(fn()=>workspaceApplyChoice(user(),'organiser'));redirectTo(fn()=>workspaceRoute(user(),'workspace','GET',''),'dashboard');ck($_SESSION['login_portal']==='customer','Cannot change workspace without signing out');
signIn(42);workspaceApplyChoice(user(),'organiser');ck(hasRole('organiser')&&!hasRole('customer'),'Organiser context exposes organiser role only');reject(fn()=>requireRole('customer'));redirectTo('afterUnifiedLogin','dashboard');ck(!isset($_SESSION['booking_return']),'Organiser choice consumes customer booking intent without booking');
foreach(['reserve','select_booking_discount','update_booking','pay','cancel_order','transfer_request'] as $action)reject(fn()=>workspaceRoute(user(),'booking','POST',$action));reject(fn()=>workspaceRoute(user(),'ticket_pdf','GET',''));reject(fn()=>workspaceRoute(user(),'customer_bookings','GET',''));workspaceRoute(user(),'events','POST','event_update');ck(true,'Customer-only booking and ticket routes denied in organiser context');
$roles=['customer'];redirectTo(fn()=>workspaceRoute(user(),'dashboard','GET',''),'login');ck(!isset($_SESSION['es_workspace_role']),'Revoked selected role signs out');
foreach(['customer','organiser','staff','admin'] as $role){$roles=[$role];signIn();$_SESSION['login_portal']=$role;ck(user()['roles']===[$role],"Single role unchanged: $role");redirectTo('afterUnifiedLogin','dashboard');}
$roles=['customer','organiser','admin'];signIn();ck(user()['roles']===$roles&&!workspaceChoiceNeeded(user()),'Existing privileged account role handling unchanged');
$roles=['customer','organiser'];$fixture['force_password_change']=1;signIn();redirectTo('afterUnifiedLogin','account',['tab'=>'security']);reject(fn()=>workspaceApplyChoice(user(),'customer'));ck(true,'Forced password change precedes selection');
$fixture['force_password_change']=0;$_SESSION=[];redirectTo(fn()=>workspaceRoute(user(),'workspace','GET',''),'login');ck(true,'Unauthenticated access redirected to sign in');
