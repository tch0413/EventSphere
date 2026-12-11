<?php
declare(strict_types=1);
// Database-free tests of the application policy and venue check with stubbed queries.
require_once dirname(__DIR__).'/modules/Event.php';
function must(bool $yes,string $message='Not permitted'):void {if(!$yes)throw new DomainException($message);}
function mbSafe(string $s,int $n):string{return function_exists('mb_substr')?mb_substr($s,0,$n):substr($s,0,$n);}
function check(bool $ok,string $name):void {if(!$ok)throw new RuntimeException('FAIL '.$name);echo "PASS $name\n";}
function reject(callable $fn,string $part,string $name):void {try{$fn();}catch(DomainException $ex){check(str_contains($ex->getMessage(),$part),$name);return;}throw new RuntimeException('FAIL accepted '.$name);}
$now=new DateTimeImmutable('2026-11-28 15:00:00',new DateTimeZone('Asia/Kuching'));
$valid=['title'=>'演唱会','description'=>'Concert','category_tag'=>'Music','contact_phone'=>'+6088-123-4567','expected_attendance'=>'100','preferred_venue_id'=>'7','preferred_start'=>'2026-12-01T10:00','preferred_end'=>'2026-12-01T12:00'];
$data=eventApplicationData($valid,$now);check(count($data)===10&&$data[6]==='2026-12-01 10:00:00'&&$data[8]==='No additional staff requested','Exactly two hours; multilingual title; optional staffing');
foreach([
 ['preferred_end','2026-12-01T11:59','minimum','119 minutes'],
 ['preferred_end','2026-12-01T10:00','later','same time'],
 ['preferred_end','2026-11-30T12:00','later','end before start'],
 ['preferred_start','2026-11-28T14:59','future','past start'],
 ['preferred_start','2026-11-28T15:00','future','start now'],
 ['preferred_start','2026-02-30T10:00','valid start','nonexistent date'],
 ['preferred_start',"2026-12-01T10:00\0",'valid start','malformed timestamp'],
 ['preferred_start',[],'valid start','array timestamp'],
 ['preferred_end','','valid end','missing end'],
 ['preferred_venue_id','','Select a preferred','no venue'],
 ['preferred_venue_id','0','Select a preferred','zero venue'],
 ['expected_attendance','-1','whole number','negative attendance'],
 ['expected_attendance','1.5','whole number','fractional attendance'],
 ['expected_attendance','100001','whole number','attendance upper limit'],
 ['title','  ','event title','missing title'],
 ['description',str_repeat('a',5001),'event description','long description'],
 ['category_tag','','event category','missing category'],
 ['contact_phone','abc','valid contact','invalid phone'],
 ['remarks',str_repeat('x',1001),'remarks','long remarks']
] as [$key,$val,$error,$label])reject(fn()=>eventApplicationData(array_replace($valid,[$key=>$val]),$now),$error,$label);
check(eventApplicationData(array_replace($valid,['preferred_start'=>'2026-12-01T23:00','preferred_end'=>'2026-12-02T01:00']),$now)[7]==='2026-12-02 01:00:00','overnight two-hour request');
check(eventApplicationData(array_replace($valid,['preferred_end'=>'2026-12-03T12:00']),$now)[7]==='2026-12-03 12:00:00','multi-day request');
check(eventStaffingPlan(['staff_types'=>['entrance'],'staff_quantities'=>['entrance'=>'3']])==='Entrance Staff: 3','staff selection');
reject(fn()=>eventStaffingPlan(['staff_types'=>['entrance'],'staff_quantities'=>['entrance'=>'0']]),'1 to 100','zero staff quantity');
reject(fn()=>eventStaffingPlan(['staff_types'=>['unknown']]),'Invalid staff category','unknown category');
reject(fn()=>eventStaffingPlan(['staff_types'=>['entrance','booking','finance'],'staff_quantities'=>['entrance'=>100,'booking'=>100,'finance'=>1]]),'Maximum 200','total staff upper limit');
$draft=eventApplicationDraft(array_replace($valid,['preferred_venue_id'=>'','staff_types'=>['entrance'],'staff_quantities'=>['entrance'=>'0']]));check($draft['title']===$valid['title']&&$draft['preferred_venue_id']===''&&$draft['staff_quantities']['entrance']==='0','draft preservation');
$venue=['id'=>7,'name'=>'Mabul','code'=>'MABUL','capacity'=>100,'status'=>'active','parent_id'=>9];$blocked=false;$booked=false;$calls=[];
function one(string $sql,array $params=[]):?array {global $venue,$blocked,$booked,$calls;$calls[]=[$sql,$params];if(str_contains($sql,'FROM venues'))return $venue;if(str_contains($sql,'venue_blocks'))return $blocked?['id'=>1]:null;if(str_contains($sql,'event_sessions'))return $booked?['id'=>2]:null;if(str_contains($sql,'venue_reservation_holds'))return null;throw new RuntimeException('Unexpected SQL');}
function all(string $sql,array $params=[]):array{return [['id'=>11]];}
$verify=fn()=>eventApplicationCheckVenue(7,100,'2026-12-01 10:00:00','2026-12-01 12:00:00');
$verify();check($calls[1][1]===[7,9,11,'2026-12-01 12:00:00','2026-12-01 10:00:00']&&str_contains($calls[2][0],'setup_minutes'),'venue check includes parent/children, setup and teardown');
$venue['name']='Car Porch';reject($verify,'not available for event booking','non-event venue');$venue['name']='Mabul';
$venue['capacity']=99;reject($verify,'capacity','undersized venue');$venue['capacity']=100;
$venue['status']='inactive';reject($verify,'no longer available','inactive venue');$venue['status']='active';
$blocked=true;reject($verify,'already booked or blocked','venue block');$blocked=false;
$booked=true;reject($verify,'already booked or blocked','existing session');$booked=false;
$venue=null;reject($verify,'no longer available','missing venue');
echo "Application validation unit tests complete.\n";
