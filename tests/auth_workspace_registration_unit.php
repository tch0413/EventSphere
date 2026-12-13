<?php
declare(strict_types=1);
/** Offline registration and retired self-service role-add fixture using actual mutation handlers and in-memory data. */
require_once __DIR__.'/../modules/UserAccount.php';
require_once __DIR__.'/../app/uam_phase2.php';
require_once __DIR__.'/../app/account_security.php';
require_once __DIR__.'/../app/workspace_selection.php';
$accounts=[];$actorId=null;$lastId=0;$_SESSION=[];$_GET=[];$_POST=[];
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function must(bool $ok,string $msg='Denied'):void{if(!$ok)throw new DomainException($msg);}
function secret():string{return str_repeat('k',32);}
function user():?array{return $GLOBALS['accounts'][$GLOBALS['actorId']]??null;}
function requireLogin():array{return user()??throw new DomainException('Sign in first.');}
function requireRole(string ...$roles):array{$u=requireLogin();must((bool)array_intersect($roles,$u['roles']));return $u;}
function verifyCsrf():void{must(($_POST['csrf']??'')==='fixture','CSRF denied');}
function ensureEmail(string $email):string{must((bool)filter_var($email,FILTER_VALIDATE_EMAIL));return strtolower($email);}
function req(string $key,int $max=255):string{return securityPostScalar($key,$max,true);}
function tx(callable $f):mixed{$before=$GLOBALS['accounts'];try{return $f();}catch(Throwable $e){$GLOBALS['accounts']=$before;throw $e;}}
function db():object{return new class{function lastInsertId():string{return (string)$GLOBALS['lastId'];}};}
function one(string $sql,array $args=[]):?array{global $accounts;if(str_contains($sql,'FROM users WHERE email=')){foreach($accounts as $u)if($u['email']===$args[0])return $u;return null;}if(str_contains($sql,'FROM users WHERE id='))return $accounts[$args[0]]??null;throw new RuntimeException('Unexpected query: '.$sql);}
function all(string $sql,array $args=[]):array{return array_map(fn($r)=>['role'=>$r],$GLOBALS['accounts'][$args[0]]['roles']);}
function q(string $sql,array $args=[]):bool{global $accounts,$lastId;if(str_starts_with($sql,'INSERT INTO users(')){[$name,$email,$phone,$hash]=$args;$id=++$lastId;$accounts[$id]=['id'=>$id,'full_name'=>$name,'email'=>$email,'phone'=>$phone,'password_hash'=>$hash,'status'=>'active','force_password_change'=>0,'current_session_hash'=>null,'roles'=>[]];}elseif(str_starts_with($sql,'INSERT INTO user_roles'))$accounts[$args[0]]['roles'][]=$args[1];elseif(str_starts_with($sql,'UPDATE users SET current_session_hash=NULL'))$accounts[$args[0]]['current_session_hash']=null;elseif(!str_contains($sql,'customer_research_profiles')&&!str_contains($sql,'auth_tokens')&&!str_contains($sql,'account_password_otps')&&!str_contains($sql,'mfa_challenges')&&!str_contains($sql,'auth_email_otps'))throw new RuntimeException('Unexpected SQL: '.$sql);return true;}
function issueAuthToken(int $uid,string $purpose):string{return str_repeat('a',48);}
function mailLink(string $page,string $raw):string{return 'https://example.invalid/verify';}
function authQueueNotice(...$args):void{}
function audit(...$args):void{}
function loginSourceBudget(string $namespace='source-budget-v1'):void{ck($namespace==='registration-email-check-v1','Availability check uses separate source budget');}
function loginThrottleCheck(...$args):void{}
function loginThrottleFailure(...$args):int{return 0;}
function loginThrottleSuccess(...$args):void{}
function sessionLogout():void{$GLOBALS['actorId']=null;$_SESSION=[];}
function message(...$args):void{}
class FixtureRedirect extends RuntimeException{}
function go(string $page,array $params=[]):never{throw new FixtureRedirect($page);}
function submit(string $action,string $page,array $data):void{$_GET=['page'=>$page];$_POST=['action'=>$action,'csrf'=>'fixture','uam_form'=>uamFormToken($action)]+$data;uamHandle();}
function redirected(callable $f,string $page):void{try{$f();}catch(FixtureRedirect $e){ck($e->getMessage()===$page,'Redirect to '.$page);return;}throw new RuntimeException('Expected redirect');}
function rejected(callable $f,string $label,?string $field=null):void{try{$f();}catch(DomainException $e){ck($field===null||($e instanceof UamFormError&&isset($e->fields[$field])),$label);return;}throw new RuntimeException('Expected rejection: '.$label);}
function signInFixture(int $id):void{$GLOBALS['actorId']=$id;$_SESSION=['login_key'=>'fixture-key'];$GLOBALS['accounts'][$id]['current_session_hash']=hash('sha256','fixture-key');}
$base=['full_name'=>'Fixture User','email'=>'Example@Example.test','phone'=>'0123456789','password'=>'FixturePassword42!','confirm'=>'FixturePassword42!'];
redirected(fn()=>submit('register','register',$base+['account_role'=>'customer']),'login');
ck(count($accounts)===1&&$accounts[1]['email']==='example@example.test'&&$accounts[1]['roles']===['customer'],'Customer registration normalizes email and creates one role');
$nonce=uamFormToken('register');$_POST=['action'=>'registration_email_check','csrf'=>'fixture','uam_form'=>$nonce,'email'=>' EXAMPLE@EXAMPLE.TEST '];
ck(uamRegistrationEmailCheck($_POST)===['available'=>false],'Early lookup rejects existing email case-insensitively');
ck(isset($_SESSION['uam_forms'][$nonce])&&count($accounts)===1,'Preflight leaves registration token and account records unchanged');
$_POST['email']='new@example.test';ck(uamRegistrationEmailCheck($_POST)===['available'=>true],'Early lookup accepts an unused email');
$_POST['email']='bad-email';rejected(fn()=>uamRegistrationEmailCheck($_POST),'Malformed email rejected by early endpoint','email');
$_POST['email']='new@example.test';$_POST['csrf']='bad';rejected(fn()=>uamRegistrationEmailCheck($_POST),'Invalid CSRF rejected');
$_POST['csrf']='fixture';$_POST['uam_form']='bad';rejected(fn()=>uamRegistrationEmailCheck($_POST),'Invalid form nonce rejected');
try{submit('register','register',$base+['account_role'=>'customer']);throw new RuntimeException('Expected duplicate');}catch(UamFormError $error){ck(($error->fields['email']??null)===UAM_REGISTRATION_DUPLICATE_EMAIL,'Final duplicate guard returns exact requested message');}

rejected(fn()=>submit('register','register',$base+['account_role'=>'customer']),'Duplicate Customer rejected','email');
rejected(fn()=>submit('register','register',$base+['account_role'=>'organiser']),'Duplicate email rejected across public account types','email');
rejected(fn()=>submit('register','register',array_replace($base,['email'=>'admin@example.test','account_role'=>'admin'])),'Privileged public registration rejected','account_role');
redirected(fn()=>submit('register','register',array_replace($base,['email'=>'organiser@example.test','account_role'=>'organiser'])),'login');
ck(count($accounts)===2&&$accounts[2]['roles']===['organiser'],'New organiser registration works');
signInFixture(1);
rejected(fn()=>submit('email','account',['new_email'=>'ORGANISER@example.test','current_password'=>'FixturePassword42!','confirmed'=>'1']),'Change email rejects another registered identity, ignoring case','new_email');
ck($accounts[1]['email']==='example@example.test','Rejected change preserves existing email');
$add=['role'=>'organiser','current_password'=>'FixturePassword42!','confirmed'=>'1'];
ck(!in_array('workspace_add',uamPhaseActions(),true)&&!in_array('workspace_add',uamPhase02Actions(),true),'Self-service workspace action removed from allowed actions');
$before=$accounts;
rejected(fn()=>submit('workspace_add','account',$add),'Customer cannot add Organiser through stale form');
rejected(fn()=>uamPhase02Handle('workspace_add',$add),'Direct handler rejects retired action');
signInFixture(2);$before[2]['current_session_hash']=$accounts[2]['current_session_hash'];
rejected(fn()=>submit('workspace_add','account',array_replace($add,['role'=>'customer'])),'Organiser cannot add Customer through stale form');
rejected(fn()=>submit('workspace_add','account',array_replace($add,['role'=>'admin'])),'Privileged self-grant remains denied');
ck($accounts===$before,'Retired actions leave identities, roles and sessions unchanged');
ck(in_array('role_add',uamPhase02Actions(),true)&&uamPhase02Admin('role_add'),'Authorised administrator role grants retained');
ck(count($accounts)===2,'No duplicated user records');
$staffNonce=uamFormToken('staff_create');$_POST=['action'=>'staff_email_check','csrf'=>'fixture','uam_form'=>$staffNonce,'email'=>'EXAMPLE@EXAMPLE.TEST'];
rejected(fn()=>uamRegistrationEmailCheck($_POST,true),'Non-admin denied staff availability check');
$accounts[2]['roles']=['admin'];
ck(uamRegistrationEmailCheck($_POST,true)===['available'=>false],'Admin staff preflight rejects email used by another role, ignoring case');
ck(isset($_SESSION['uam_forms'][$staffNonce])&&count($accounts)===2,'Staff preflight does not consume token or create account');
$_POST['email']='unused@example.test';ck(uamRegistrationEmailCheck($_POST,true)===['available'=>true],'Admin staff preflight accepts unused email');
$_POST['email']='invalid';rejected(fn()=>uamRegistrationEmailCheck($_POST,true),'Invalid staff email rejected','email');
$_POST['email']='unused@example.test';$_POST['csrf']='bad';rejected(fn()=>uamRegistrationEmailCheck($_POST,true),'Staff preflight requires CSRF');
$_POST['csrf']='fixture';$_POST['uam_form']=uamFormToken('register');rejected(fn()=>uamRegistrationEmailCheck($_POST,true),'Staff preflight rejects registration nonce');
$_POST['uam_form']=$staffNonce;$accounts[2]['force_password_change']=1;rejected(fn()=>uamRegistrationEmailCheck($_POST,true),'Temporary password must be changed before staff preflight');
$accounts[2]['force_password_change']=0;$GLOBALS['actorId']=null;rejected(fn()=>uamRegistrationEmailCheck($_POST,true),'Unauthenticated staff preflight denied');
