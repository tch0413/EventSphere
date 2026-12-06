<?php
/** Offline checks for authentication portal-role matching. No real database needed. */
declare(strict_types=1);
$_SESSION=[];
session_start();
ob_start();
$mockThrottle=[];
$testUsers=[
 ['id'=>1,'email'=>'customer@example.test','staff_id'=>null,'status'=>'active','password_hash'=>password_hash('CustomerPassword25',PASSWORD_DEFAULT),'roles'=>['customer']],
 ['id'=>2,'email'=>'organiser@example.test','staff_id'=>null,'status'=>'active','password_hash'=>password_hash('OrganiserPassword25',PASSWORD_DEFAULT),'roles'=>['customer','organiser']],
 ['id'=>3,'email'=>'staff@example.test','staff_id'=>'S00000533','status'=>'active','password_hash'=>password_hash('StaffPassword25',PASSWORD_DEFAULT),'roles'=>['staff']],
 ['id'=>4,'email'=>'admin@example.test','staff_id'=>null,'status'=>'active','password_hash'=>password_hash('AdminPassword25',PASSWORD_DEFAULT),'roles'=>['admin']],
];
function must(bool $ok,string $error='Not permitted'): void {if(!$ok)throw new DomainException($error);}
function token(int $length=24): string {return bin2hex(random_bytes($length));}
function secret(): string {return str_repeat('x',32);}
function tx(callable $fn): mixed {return $fn();}
function audit(string $a,string $b,int $c=0,string $d=''): void {}
function q(string $sql,array $params=[]): bool {
 global $mockThrottle;
 if(str_starts_with($sql,'INSERT IGNORE INTO auth_login_attempts')){
  $mockThrottle[$params[0]]??=['failures'=>0,'window_started_at'=>date('Y-m-d H:i:s'),'blocked_until'=>null];
 }elseif(str_starts_with($sql,'UPDATE auth_login_attempts')){
  $mockThrottle[$params[3]]=['failures'=>$params[0],'window_started_at'=>$params[1],'blocked_until'=>$params[2]];
 }elseif(str_starts_with($sql,'DELETE FROM auth_login_attempts')){
  unset($mockThrottle[$params[0]]);
 }
 return true;
}
function one(string $sql,array $params=[]): ?array {
 global $testUsers;
 global $mockThrottle;
 if(str_contains($sql,'auth_login_attempts'))return $mockThrottle[$params[0]]??null;
 if(str_contains($sql,'mfa_factors'))return null;
 foreach($testUsers as $user){
  if(str_contains($sql,'FROM users WHERE id=?') && (int)$user['id']===(int)$params[0])return $user;
  if(str_contains($sql,'WHERE email=? OR staff_id=?') && ($user['email']===$params[0]||$user['staff_id']!==null&&$user['staff_id']===$params[1]))return $user;
  if(str_contains($sql,'WHERE email=?') && $user['email']===$params[0])return $user;
  if(str_contains($sql,'WHERE staff_id=?') && $user['staff_id']===$params[0])return $user;
 }
 return null;
}
function all(string $sql,array $params=[]): array {
 global $testUsers;
 foreach($testUsers as $user)if($user['id']===$params[0])return array_map(fn($role)=>['role'=>$role],$user['roles']);
 return [];
}
function scalar(string $sql,array $params=[]): int {
 global $testUsers;
 foreach($testUsers as $user)if($user['id']===$params[0])return count(array_intersect(['admin','staff'],$user['roles']));
 return 0;
}
require_once __DIR__.'/../app/auth.php';
$cases=[
 ['customer@example.test','CustomerPassword25','customer',true],
 ['organiser@example.test','OrganiserPassword25','organiser',true],
 ['organiser@example.test','OrganiserPassword25','customer',true],
 ['S00000533','StaffPassword25','staff',true],
 ['admin@example.test','AdminPassword25','admin',true],
 ['staff@example.test','StaffPassword25','staff',false],
 ['S00000533','StaffPassword25','customer',false],
 ['customer@example.test','CustomerPassword25','staff',false],
 ['admin@example.test','AdminPassword25','customer',false],
 ['customer@example.test','WrongPassword','customer',false],
 ['customer@example.test','CustomerPassword25','admin',false],
];
foreach($cases as [$login,$pw,$portal,$shouldPass]){
 $_SESSION=[];$mockThrottle=[];$success=false;
 try{loginWithPassword($login,$pw,$portal);$success=true;}catch(DomainException $e){}
 if($success!==$shouldPass)throw new RuntimeException('Role authentication mismatch: '.$portal.' / '.$login);
 if($success && ($_SESSION['login_portal']??null)!==$portal)throw new RuntimeException('Wrong session portal recorded.');
}
echo 'PASS '.count($cases).' portal-role and identifier checks (mock database, no MFA).'."\n";

$unifiedCases=[
 ['customer@example.test','CustomerPassword25','customer',false],
 ['organiser@example.test','OrganiserPassword25','organiser',false],
 ['organiser@example.test','OrganiserPassword25','customer',true],
 ['S00000533','StaffPassword25','staff',false],
 ['admin@example.test','AdminPassword25','admin',false],
 ['staff@example.test','StaffPassword25',null,false],
 ['customer@example.test','WrongPassword',null,false],
];
foreach($unifiedCases as [$id,$pw,$role,$booking]){
 $_SESSION=[];$mockThrottle=[];if($booking)$_SESSION['booking_return']=['event_id'=>42,'expires'=>time()+60];
 $success=false;try{loginUnified($id,$pw);$success=true;}catch(DomainException $e){}
 if($success!==($role!==null)||($success&&$_SESSION['login_portal']!==$role))throw new RuntimeException('Unified authentication mismatch: '.$id);
}
// Real handler integration against the same mock: preserve state between failures.
$_SESSION=[];$mockThrottle=[];
for($n=1;$n<=3;$n++){
 try{loginUnified('customer@example.test','WrongPassword');throw new RuntimeException('Wrong password accepted');}
 catch(LoginThrottled $e){if($n!==3||$e->seconds!==60)throw new RuntimeException('Incorrect escalation');}
 catch(DomainException $e){if($n===3)throw new RuntimeException('Third failure not locked');}
}
try{loginUnified('CUSTOMER@example.test','CustomerPassword25');throw new RuntimeException('Active lock bypassed');}catch(LoginThrottled $e){}
foreach($mockThrottle as &$row)if($row['blocked_until'])$row['blocked_until']=date('Y-m-d H:i:s',time()-1);unset($row);
try{loginUnified('customer@example.test','WrongPassword');throw new RuntimeException('Fourth failure accepted');}catch(LoginThrottled $e){if($e->seconds!==90)throw new RuntimeException('Wrong fourth failure lock');}
foreach($mockThrottle as &$row)if($row['blocked_until'])$row['blocked_until']=date('Y-m-d H:i:s',time()-1);unset($row);
loginUnified('customer@example.test','CustomerPassword25');if(!empty($mockThrottle))throw new RuntimeException('Successful login did not clear counter');
echo "PASS unified handler progressive lock and successful reset\n";
$_SESSION=['booking_return'=>['event_id'=>42,'expires'=>time()-1]];
if(pendingBookingEvent()!==null||isset($_SESSION['booking_return']))throw new RuntimeException('Expired booking return not removed');
echo 'PASS '.count($unifiedCases).' shared-login cases and expired booking return (mock database, no MFA).'."\n";
ob_end_flush();
