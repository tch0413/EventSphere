<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Kuching');
require_once dirname(__DIR__).'/modules/Event.php';
require_once dirname(__DIR__).'/app/ops_availability.php';
function must(bool $ok,string $msg='Not permitted'):void{if(!$ok)throw new DomainException($msg);}
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException('FAIL '.$msg);echo 'PASS '.$msg.PHP_EOL;}
function one(string $sql,array $params=[]):?array {global $queries,$held,$legacy;$queries[]=[$sql,$params];if(str_contains($sql,'settings_json'))return null;if(str_contains($sql,'LEFT JOIN venue_reservation_holds'))return $legacy?['id'=>11]:null;if(str_contains($sql,'venue_reservation_holds'))return $held?['id'=>12]:null;throw new RuntimeException('Unexpected test query');}
$queries=[];$held=false;$legacy=false;$from='2027-02-15 09:00:00';$to='2027-02-15 17:00:00';
check(!esHoldConflict([1,2],$from,$to),'No hold allows available period');
check($queries[0][1]===[1,2,$to,$from,0]&&str_contains($queries[0][0],'FOR UPDATE')&&str_contains($queries[0][0],'expires_at>NOW()'),'Overlap uses related venues, exact boundaries, expiry and current locking read');
$legacy=true;check(esHoldConflict([1,2],$from,$to,7),'Legacy pending request is protected');check(end($queries)[1]===[1,2,$to,$from,7],'Editing excludes own application');
$legacy=false;$held=true;check(esHoldConflict([1],$from,$to),'Active exclusive hold blocks conflict');
$p=esOpsDefaults();$a=['preferred_start'=>$from,'preferred_end'=>$to,'expected_attendance'=>100,'staffing_plan'=>'No additional staff requested','remarks'=>''];$now=strtotime('2027-02-01 08:00:00');
check(count(esOpsApprovalReasons($a,$p,3,true,true,$now))===1,'Default empty category allowlist requires manual review');$p['category_ids']=[3];
check(!esOpsApprovalReasons($a,$p,3,true,true,$now),'Eligible standard request passes');
check((bool)esOpsApprovalReasons($a,$p,3,true,false,$now),'Missing declaration requires review');
check((bool)esOpsApprovalReasons($a,$p,3,false,true,$now),'Inactive category requires review');
foreach(['remarks'=>'Special rigging','staffing_plan'=>'Entrance Staff: 4','expected_attendance'=>201,'preferred_end'=>'2027-02-15 19:00:00'] as $field=>$value)check((bool)esOpsApprovalReasons(array_replace($a,[$field=>$value]),$p,3,true,true,$now),'Exception routed: '.$field);
$session=['status'=>'scheduled','start_at'=>$from,'end_at'=>$to];
check(esOpsLifecycleTarget('published',[$session],strtotime('2027-02-15 10:00:00'))==='ongoing','Eligible lifecycle begins');check(esOpsLifecycleTarget('ongoing',[$session],strtotime('2027-02-15 18:00:00'))==='completed','Eligible lifecycle completes');check(esOpsLifecycleTarget('published',[$session,array_replace($session,['start_at'=>'2027-02-16 09:00:00'])],strtotime('2027-02-15 10:00:00'))===null,'Future sessions keep event published');check(esOpsLifecycleTarget('postponed',[$session],strtotime('2027-02-16'))===null,'Manual-only status remains unchanged');
$cats=[['id'=>1,'quota'=>50],['id'=>2,'quota'=>50]];
check(esOpsPublicInventory(80,$cats,[1=>20,2=>30],[1=>10])===['categories'=>[1=>20,2=>20],'available'=>20,'releasable'=>10],'Shared capacity and category quotas enforced');
check(esOpsPublicInventory(80,$cats,[1=>40,2=>40],[])['available']===0,'Confirmed capacity sold out');
check(esOpsPublicInventory(100,[['id'=>1,'quota'=>5]],[1=>5],[2=>20])['releasable']===0,'Unrelated hold does not mislabel sold-out public category');
check(esOpsPublicInventory(100,[['id'=>1,'quota'=>5]],[1=>2],[1=>3])['releasable']===3,'Held public quota is releasable');
$s=['event_status'=>'published','status'=>'scheduled','start_at'=>date('Y-m-d H:i:s',time()+86400),'end_at'=>date('Y-m-d H:i:s',time()+93600)];
check(esOpsTicketStatus($s,true,0,3,100,true)==='temporarily fully held','Temporary hold status');check(esOpsTicketStatus($s,true,0,0,100,true)==='sold out','Sold out status');check(esOpsTicketStatus($s,true,5,0,100,true)==='selling fast','Configurable low-inventory status');
check(esOpsTicketStatus(array_replace($s,['event_status'=>'cancelled']),true,100,0,100,true)==='cancelled','Cancellation takes precedence');
try{eventApplicationPeriod('2027-02-15 09:00:00','2027-02-15 10:00:00',new DateTimeImmutable('2027-02-01'));throw new RuntimeException('FAIL accepted short date');}catch(DomainException){check(true,'Invalid short period rejected');}
try{eventApplicationPeriod('2027-02-15 09:00:00','2027-06-15 10:00:00',new DateTimeImmutable('2027-02-01'));throw new RuntimeException('FAIL accepted long date');}catch(DomainException){check(true,'Invalid long date range rejected');}
echo 'Operations upgrade tests complete.'.PHP_EOL;
