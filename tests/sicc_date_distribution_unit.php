<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/scripts/repair_sicc_dates.php';
require_once dirname(__DIR__).'/scripts/seed_sicc_volume.php';
date_default_timezone_set('Asia/Kuching');
function dateOk(bool $b,string $s):void{if(!$b)throw new RuntimeException('FAIL '.$s);echo "PASS $s\n";}
$base=['start_at'=>'2027-02-01 09:00:00','customer_created'=>'2025-03-04 00:00:00','organiser_created'=>'2024-01-01 00:30:00','sales_end'=>'2027-02-01 08:00:00','created_at'=>'2026-12-05 17:59:18'];
$dates=[];for($i=1;$i<=319;$i++){$o=$base+['booking_ref'=>sprintf('T4Y-SYN-%07d',$i)];$d=fixOrderDate($o,null);dateOkSilent($d>='2026-10-04 09:00:00'&&$d<'2026-12-05'&&$d===fixOrderDate($o,null));$dates[]=substr($d,0,10);}
dateOk(count(array_unique($dates))>=45,'319 simulated orders distributed across at least 45 days; deterministic and within bounds');
$o=$base+['booking_ref'=>'T4Y-SYN-0000001'];$o['customer_created']='2026-11-30 00:00:00';dateOk(fixOrderDate($o,'2026-12-02 10:00:00')>='2026-12-02 10:00:00','Registration and policy lower bounds respected');
$o['customer_created']='2026-12-05 00:00:00';$refused=false;try{fixOrderDate($o,null);}catch(RuntimeException){$refused=true;}dateOk($refused,'Impossible earlier booking rejected');
function dateOkSilent(bool $b):void{if(!$b)throw new RuntimeException('Invalid simulation date');}
$venues=[['id'=>1,'name'=>'Kinabatangan I','code'=>'L2-K1','capacity'=>700,'parent_id'=>null,'status'=>'active','level_no'=>2],['id'=>2,'name'=>'Mabul','code'=>'L2-M','capacity'=>20,'parent_id'=>null,'status'=>'active','level_no'=>2]];
$input=['venues'=>$venues,'categories'=>['Conference','Workshop','Technology'],'staff_categories'=>[['id'=>1,'permissions_json'=>'["checkin"]']],'periods'=>[],'program'=>['points_per_myr'=>1.0]];
$rows=[];$now=strtotime('2026-12-05 17:59:18');$summary=esSeedPlan(new EsSeedSink(null,function($t,$r,$id)use(&$rows){$rows[$t][$id]=$r;}),$input,$now);
dateOk($summary['new_rows']===100000&&count($rows['users'])===1700,'Corrected generator still produces 100000 rows and 1700 users');
$days=[];$months=[];$future=0;$last='';foreach($rows['event_sessions'] as $s){$last=max($last,$s['end_at']);}
foreach($rows['booking_orders'] as $o){$s=$rows['event_sessions'][$o['session_id']];$e=$rows['events'][$s['event_id']];dateOkSilent($o['created_at']>=$e['sales_start']&&$o['created_at']>=$e['published_at']&&$o['created_at']>=$rows['users'][$o['user_id']]['created_at']&&strtotime($o['created_at'])<=$now&&$o['created_at']<=$e['sales_end']);if(strtotime($s['start_at'])>$now){$future++;dateOkSilent($o['created_at']<'2026-12-05');$days[substr($o['created_at'],0,10)]=true;}if($o['status']==='paid')$months[substr($o['paid_at'],0,7)]=true;}
dateOk($future>0&&count($days)>=40,'Future-event orders use diverse past dates, no import-day clamp');
dateOk(count($months)>=35&&str_starts_with($last,'2027-02-01'),'Historical payments span at least 35 months; sessions extend to 1 February 2027');
echo 'Future-event order count: '.$future.'; distinct purchase days: '.count($days).'; paid months: '.count($months)."\n";

$days=[];$snap=0;$existing=0;
for($i=1;$i<=319;$i++){
 $o=$base+['booking_ref'=>sprintf('T4Y-SYN-%07d',$i)];
 $o['start_at']=date('Y-m-d H:i:s',strtotime('2026-12-06 09:00:00')+($i%57)*86400);
 [$d,$p]=fixPolicyChoice($o,'2026-11-28 13:24:31',42);
 dateOkSilent($d>=$o['customer_created']&&$d>=$o['organiser_created']&&$d<'2026-12-05');
 dateOkSilent($d<'2026-11-28 13:24:31'?$p==='snapshot:42':$p===42);
 $days[substr($d,0,10)]=true;if(is_string($p))$snap++;else $existing++;
}
dateOk(count($days)>=45&&$snap>0&&$existing>0,'Late November policy fixture: varied dates with historical snapshot references only where required');
$o=$base+['booking_ref'=>'T4Y-SYN-0000001'];$o['customer_created']='2026-11-30 00:00:00';
[$d,$p]=fixPolicyChoice($o,'2026-11-28 13:24:31',42);
dateOk($d>='2026-11-30 00:00:00'&&$p===42,'Later customer registration respected; original policy retained');
[$d,$p]=fixPolicyChoice($o,null,null);dateOk($p===null,'No policy is not replaced by a fabricated policy');
echo 'Late-policy fixture distinct days: '.count($days).'; snapshot references: '.$snap.'; existing policy references: '.$existing."\n";
