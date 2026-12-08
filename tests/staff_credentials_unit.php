<?php
declare(strict_types=1);
/** Offline workflow fixture: calls real staff create/reset handlers, mocks storage. */
require_once __DIR__.'/../app/uam_forms.php';
require_once __DIR__.'/../app/uam_phase02.php';
require_once __DIR__.'/../app/uam_phase02_views.php';
require_once __DIR__.'/../app/auth_delivery.php';
require_once __DIR__.'/../app/account_security.php';
require_once __DIR__.'/../app/security_hardening.php';
function ck(bool $pass,string $name):void{if(!$pass)throw new RuntimeException('FAIL '.$name);echo "PASS $name\n";}
function secret():string{return str_repeat('k',32);}
function must(bool $pass,string $message='Denied'):void{if(!$pass)throw new DomainException($message);}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $v):string{return $v;}
function url(string $p,array $q=[]):string{return '?'.http_build_query(['page'=>$p]+$q);}
function user():array{return $GLOBALS['actor'];}
function requireRole(string ...$r):array{must((bool)array_intersect(user()['roles'],$r));return user();}
function requireLogin():array{return user();}
function audit(string $action,string $table,int $id,string $details=''):void{$GLOBALS['audits'][]=[$action,$details];}
function notify(int $id,string $subject,string $body):void{$GLOBALS['notices'][]=$body;}
function externalMail(...$args):void{throw new RuntimeException('Unexpected queued credentials');}
class Redirected extends RuntimeException{public function __construct(public string $page,public array $params){parent::__construct($page);}}
function go(string $page,array $params=[]):never{throw new Redirected($page,$params);}
function db():object{return new class{function lastInsertId(){return '11';}};}
function tx(callable $fn):mixed{$before=$GLOBALS['accounts'];try{return $fn();}catch(Throwable $e){$GLOBALS['accounts']=$before;throw $e;}}
function one(string $sql,array $p=[]):?array{
 global $accounts,$category;
 if(str_contains($sql,'FROM staff_categories'))return $category;
 if(str_contains($sql,'WHERE email=?')){foreach($accounts as $a)if($a['email']===$p[0])return $a;return null;}
 if(str_contains($sql,'WHERE staff_id=?')){foreach($accounts as $a)if($a['staff_id']===$p[0])return $a;return null;}
 if(str_contains($sql,'FROM users'))return $accounts[$p[0]]??null;
 throw new RuntimeException('Unexpected SELECT: '.$sql);
}
function all(string $sql,array $p=[]):array{return array_map(fn($r)=>['role'=>$r],$GLOBALS['accounts'][$p[0]]['roles']??[]);}
function q(string $sql,array $p=[]):bool{
 global $accounts,$writes;$writes[]=[$sql,$p];
 if(str_starts_with($sql,'INSERT INTO users')){$accounts[11]=['id'=>11,'full_name'=>$p[0],'email'=>$p[1],'phone'=>$p[2],'password_hash'=>$p[3],'staff_id'=>$p[4],'staff_category_id'=>$p[5],'status'=>'active','force_password_change'=>1,'roles'=>[],'current_session_hash'=>null];}
 elseif(str_starts_with($sql,'INSERT INTO user_roles'))$accounts[$p[0]]['roles']=['staff'];
 elseif(str_starts_with($sql,'UPDATE users SET password_hash=')){[$accounts[$p[2]]['password_hash'],$accounts[$p[2]]['staff_id']]=[$p[0],$p[1]];$accounts[$p[2]]['force_password_change']=1;$accounts[$p[2]]['current_session_hash']=null;}
 return true;
}
function submitStaff(string $action,array $input):void{try{uamPhase02Handle($action,$input);throw new RuntimeException('No redirect');}catch(Redirected $r){ck($r->page==='uam'&&$r->params===['task'=>'list','account_type'=>'staff'],'Successful operation returns to staff list');}}
$actor=['id'=>1,'roles'=>['admin']];$category=['id'=>2,'name'=>'Operations','permissions_json'=>'["view"]','active'=>1];$accounts=[];$writes=[];$audits=[];$notices=[];$_SESSION=[];
$input=['full_name'=>'Fixture Staff','email'=>'staff@example.invalid','phone'=>'0123456789','staff_category_id'=>2];
$GLOBALS['uam_submission']=['categories'=>['2'=>uamP02Fingerprint([$category['name'],$category['permissions_json'],1])]];
submitStaff('staff_create',$input);
ck($accounts[11]['roles']===['staff']&&$accounts[11]['force_password_change']===1&&preg_match('/^STF[A-F0-9]{16}$/D',$accounts[11]['staff_id'])===1,'Unique-format ID, staff role and mandatory change persisted');
$envelope=$_SESSION['new_staff'];$credential=staffTakeCredentials($actor);
ck($credential!==null&&password_verify($credential['password'],$accounts[11]['password_hash'])&&$credential['id']===$accounts[11]['staff_id'],'Issued credentials match persisted ID and hash');
ck(!str_contains(json_encode($envelope),$credential['password'])&&!str_contains(json_encode([$writes,$audits,$notices]),$credential['password']),'Plain password absent from session envelope, SQL writes, notices and audit');
ck(staffTakeCredentials($actor)===null,'Credential reveal consumed once');
ob_start();uamStaffCredentialView($credential);$html=ob_get_clean();ck(str_contains($html,'data-staff-copy')&&str_contains($html,e($credential['password']))&&str_contains($html,'account_type=staff'),'Handoff has copy controls and Done returns to staff list');
$_SESSION['new_staff']=$envelope;ck(staffTakeCredentials(['id'=>2,'roles'=>['admin']])===null,'Different administrator cannot reveal credentials');
$_SESSION['new_staff']=$envelope;ck(staffTakeCredentials(['id'=>1,'roles'=>['staff']])===null,'Non-admin cannot reveal credentials');
$_SESSION['new_staff']=$envelope;$_SESSION['new_staff']['expires']=time()-1;ck(staffTakeCredentials($actor)===null,'Expired handoff rejected');
try{authAssertRequestAllowed($accounts[11],'GET','dashboard','');throw new RuntimeException('Forced password gate bypassed');}catch(DomainException){ck(true,'Workspace blocked before password change');}
authAssertRequestAllowed($accounts[11],'POST','account','password_change');ck(true,'Password change route allowed');
$old=$credential;$accounts[11]['current_session_hash']='old-session';$reset=['id'=>11];$GLOBALS['uam_submission']=['review'=>uamP02Fingerprint(uamP02TargetState('staff_reset',$reset,$accounts[11]))];submitStaff('staff_reset',$reset);
$credential=staffTakeCredentials($actor);ck($credential['reset']&&$credential['id']===$old['id']&&$credential['password']!==$old['password']&&!password_verify($old['password'],$accounts[11]['password_hash'])&&$accounts[11]['current_session_hash']===null,'Reset preserves ID, invalidates old password and session');
$_SESSION['new_staff']=$envelope;ck(staffTakeCredentials($actor)===null,'Superseded credential cannot be shown');
// Simulate the persisted result of the real password-change handler tested in uam_direct_password_demo_unit.php.
$renewedEnvelope=staffCredentialEnvelope(1,11,$credential['id'],$credential['password'],true);
$accounts[11]['password_hash']=securityPasswordHash('FixtureRenewedPassword42!');$accounts[11]['force_password_change']=0;
$_SESSION['new_staff']=$renewedEnvelope;ck(staffTakeCredentials($actor)===null&&!isset($_SESSION['new_staff'])&&!password_verify($credential['password'],$accounts[11]['password_hash']),'After staff renewal, stale handoff is consumed without disclosure and temporary password is invalid');
$accounts[11]['staff_id']=null;$GLOBALS['uam_submission']=['review'=>uamP02Fingerprint(uamP02TargetState('staff_reset',$reset,$accounts[11]))];submitStaff('staff_reset',$reset);
ck(staffTakeCredentials($actor)['id']===$accounts[11]['staff_id']&&$accounts[11]['staff_id']!==null,'Legacy staff with missing ID repaired during reset');
$accounts[11]['roles']=['staff','admin'];$GLOBALS['uam_submission']=['review'=>uamP02Fingerprint(uamP02TargetState('staff_reset',$reset,$accounts[11]))];try{uamPhase02Handle('staff_reset',$reset);throw new RuntimeException('Privileged reset accepted');}catch(UamFormError){ck(true,'Administrator target rejected');}
$actor=['id'=>3,'roles'=>['customer']];try{uamPhase02Handle('staff_create',$input);throw new RuntimeException('Non-admin creation accepted');}catch(DomainException){ck(true,'Non-admin creation rejected');}
echo "Staff credential workflow fixture completed.\n";
