<?php
declare(strict_types=1);
// In-memory transaction fixture: no real database, network, or credentials.
require_once __DIR__.'/../app/security_hardening.php';
require_once __DIR__.'/../app/external_auth.php';
$users=[];$roles=[];$links=[];$codes=[];$audits=[];$last=0;$failLink=false;
function must(bool $ok,string $message='Not permitted'): void {if(!$ok)throw new DomainException($message);}
function db(): object {return new class {function lastInsertId(): string {return (string)$GLOBALS['last'];}};}
function one(string $sql,array $p=[]): ?array {
 if(str_contains($sql,'JOIN external_login_identities')){foreach($GLOBALS['links'] as $uid=>$hash)if($p[0]==='google'&&$hash===$p[1])return $GLOBALS['users'][$uid];return null;}
 if(str_contains($sql,'WHERE email=')){foreach($GLOBALS['users'] as $u)if(strtolower($u['email'])===strtolower($p[0]))return ['id'=>$u['id']];return null;}
 if(str_contains($sql,'WHERE id='))return $GLOBALS['users'][$p[0]]??null;
 throw new LogicException('Unexpected query');
}
function q(string $sql,array $p=[]): void {
 if(str_starts_with($sql,'INSERT INTO users')){must(!one('WHERE email=',[$p[1]]));$id=++$GLOBALS['last'];$GLOBALS['users'][$id]=['id'=>$id,'full_name'=>$p[0],'email'=>$p[1],'phone'=>'','password_hash'=>$p[2],'status'=>'active','verified_at'=>'now'];return;}
 if(str_starts_with($sql,'INSERT INTO user_roles')){must(str_contains($sql,"'customer'"));$GLOBALS['roles'][$p[0]]=['customer'];return;}
 if(str_starts_with($sql,'INSERT INTO external_login_identities')){if($GLOBALS['failLink'])throw new RuntimeException('Simulated link failure');must(str_contains($sql,"'google'"));must(!in_array($p[1],$GLOBALS['links'],true));$GLOBALS['links'][$p[0]]=$p[1];return;}
 throw new LogicException('Unexpected write');
}
function tx(callable $fn): mixed {$keys=['users','roles','links','codes','audits','last'];$snapshot=[];foreach($keys as $k)$snapshot[$k]=$GLOBALS[$k];try{return $fn();}catch(Throwable $e){foreach($snapshot as $k=>$v)$GLOBALS[$k]=$v;throw $e;}}
function roleCodeEnsure(int $id,string $role): void {must($role==='customer');$GLOBALS['codes'][$id]='CA'.str_pad((string)$id,5,'0',STR_PAD_LEFT);}
function audit(string $action,string $entity,int $id,string $detail): void {$GLOBALS['audits'][]=[$action,$entity,$id,$detail];}
function ck(bool $ok,string $label): void {if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function denied(callable $f,string $label): void {try{$f();}catch(DomainException){ck(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
$profile=['name'=>'Test Customer','email'=>'test@gmail.com','email_verified'=>true,'role'=>'admin'];
$u=externalAuthGoogleRegister('subject-a',$profile);$id=$u['id'];
ck($roles[$id]===['customer']&&isset($codes[$id]),'New Google user receives Customer only, with account code');
ck($u['email']==='test@gmail.com'&&$u['phone']===''&&$u['verified_at']!==null&&$u['status']==='active','Verified profile saved; phone not fabricated');
ck(password_get_info($u['password_hash'])['algo']!==null&&!password_verify('password',$u['password_hash']),'Schema-compatible random password hash');
ck($links[$id]==='subject-a'&&$audits[0][0]==='external_register','Identity link and audit created');
ck(externalAuthFindIdentity('google','subject-a')['id']===$id,'Repeat sign-in finds same identity');
ck(externalAuthGoogleRegister('subject-a',$profile)['id']===$id&&count($users)===1,'Repeated provisioning is idempotent');
denied(fn()=>externalAuthGoogleRegister('subject-b',array_replace($profile,['email'=>'TEST@gmail.com'])),'Duplicate email cannot create or link another identity');
$users[$id]['status']='inactive';denied(fn()=>externalAuthGoogleRegister('subject-b',$profile),'Inactive account email cannot be claimed');
ck(count($users)===1&&count($links)===1&&$roles[$id]===['customer'],'Rejected claims do not change accounts or permissions');
$failLink=true;try{externalAuthGoogleRegister('subject-c',array_replace($profile,['email'=>'another@gmail.com']));throw new LogicException('Expected link failure');}catch(RuntimeException $e){ck($e->getMessage()==='Simulated link failure','Injected link failure');}
ck(count($users)===1&&count($roles)===1&&count($codes)===1&&count($links)===1&&count($audits)===1,'Transaction rolls back partial registration');
