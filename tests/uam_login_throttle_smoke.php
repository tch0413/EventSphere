<?php
declare(strict_types=1);
/** Pure in-memory checks of the Login Security module; no XAMPP or MySQL needed. */
$records=[];
function secret(): string {return str_repeat('T',32);}
function tx(callable $fn): mixed {return $fn();}
function one(string $sql,array $params=[]): ?array {
 global $records;
 return $records[$params[0]] ?? null;
}
function q(string $sql,array $params=[]): bool {
 global $records;
 $key=str_starts_with($sql,'UPDATE') ? $params[3] : $params[0];
 if(str_starts_with($sql,'INSERT IGNORE')){
  $records[$key]??=['failures'=>0,'window_started_at'=>date('Y-m-d H:i:s'),'blocked_until'=>null];
 }elseif(str_starts_with($sql,'UPDATE')){
  $records[$key]=['failures'=>$params[0],'window_started_at'=>$params[1],'blocked_until'=>$params[2]];
 }elseif(str_starts_with($sql,'DELETE')){
  unset($records[$key]);
 }else throw new RuntimeException('Unexpected query '.$sql);
 return true;
}
require_once dirname(__DIR__).'/app/login_security.php';
function assertThrottle(bool $yes,string $label): void {
 if(!$yes){fwrite(STDERR,"FAIL $label\n");exit(1);}
 echo "PASS $label\n";
}
$login='tester@example.test';$portal='customer';$hash=loginThrottleKey($login,$portal);
for($i=1;$i<=2;$i++){loginThrottleCheck($login,$portal);assertThrottle(loginThrottleFailure($login,$portal)===0,'Failure '.$i.' does not lock');}
assertThrottle(loginThrottleFailure($login,$portal)===60,'Third failure locks 60 seconds');
$locked=$records[$hash];
try{loginThrottleCheck($login,$portal);throw new RuntimeException('Lockout missing');}catch(LoginThrottled $e){assertThrottle($e->seconds>0&&$e->seconds<=60,'Active lock reports remaining duration');}
loginThrottleFailure($login,$portal);assertThrottle($records[$hash]===$locked,'Blocked requests do not extend lock');
foreach([90,120,150] as $seconds){$records[$hash]['blocked_until']=date('Y-m-d H:i:s',time()-1);loginThrottleCheck($login,$portal);assertThrottle(loginThrottleFailure($login,$portal)===$seconds,'Next failure locks '.$seconds.' seconds');}
$now=time();$row=['failures'=>31,'window_started_at'=>date('Y-m-d H:i:s',$now-3600),'blocked_until'=>date('Y-m-d H:i:s',$now-1)];
assertThrottle(loginThrottleRemaining(loginThrottleNext($row,$now),$now)===900,'Escalation capped at 900 seconds');
$row['blocked_until']=date('Y-m-d H:i:s',$now-86401);assertThrottle(loginThrottleNext($row,$now)['failures']===1,'Escalation decays after 24 hours');
assertThrottle(loginThrottleKey('TESTER@example.test',$portal)===$hash,'Identifier casing shares throttle');
loginThrottleSuccess($login,$portal);assertThrottle(!isset($records[$hash]),'Success clears identifier counter');
assertThrottle(strlen($hash)===64&&!str_contains($hash,'tester@'),'HMAC key hides identifier');
$_SERVER['REMOTE_ADDR']='127.0.0.1';for($i=0;$i<T4Y_LOGIN_IP_LIMIT;$i++)loginSourceBudget();
try{loginSourceBudget();throw new RuntimeException('Budget missing');}catch(LoginThrottled $e){assertThrottle($e->seconds>0,'Per-source submission budget enforced');}
$source=loginThrottleKey('127.0.0.1','source-budget-v1');$records[$source]['window_started_at']=date('Y-m-d H:i:s',time()-61);loginSourceBudget();assertThrottle($records[$source]['failures']===1,'Source budget renews after one minute');
