<?php
declare(strict_types=1);
// Database-free fixture: exact time overlaps and admin calendar handoff.
date_default_timezone_set('Asia/Kuching');
require_once dirname(__DIR__).'/modules/Venue.php';
require_once dirname(__DIR__).'/modules/Event.php';
require_once dirname(__DIR__).'/app/ops_availability.php';
function must(bool $ok,string $msg='Not permitted'):void{if(!$ok)throw new DomainException($msg);}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$fixture=['id'=>12,'name'=>'Kapalai & Manukan','code'=>'L2-KAPALAI-MANUKAN-EEEC34','level_no'=>1,'capacity'=>60,'parent_id'=>null,'status'=>'active'];
function all(string $sql,array $params=[]):array{
 global $fixture;
 if(str_contains($sql,'FROM venues ORDER BY'))return [$fixture];
 if(str_contains($sql,'FROM event_sessions s JOIN'))return [['id'=>1,'venue_id'=>12,'venue_name'=>$fixture['name'],'status'=>'scheduled','start_at'=>'2090-12-14 09:00:00','end_at'=>'2090-12-14 11:00:00']];
 if(str_contains($sql,'FROM venue_blocks b JOIN')||str_contains($sql,'venue_reservation_holds'))return [];
 throw new RuntimeException('Unexpected query');
}
function one(string $sql,array $params=[]):?array{
 if(str_contains($sql,'FROM event_sessions WHERE'))return $params[1]>'2090-12-14 09:00:00'&&$params[2]<'2090-12-14 11:00:00'?['id'=>1]:null;
 if(str_contains($sql,'venue_blocks')||str_contains($sql,'venue_reservation_holds'))return null;
 throw new RuntimeException('Unexpected query');
}
function checkPeriod(string $a,string $b):array{return esOpsVenueCalendar(12,'2090-12',$a,$b);}
$a='2090-12-18T09:00';$b='2090-12-18T11:00';
$r=checkPeriod($a,$b);ck($r['status']==='available'&&$r['error']==='','Exactly two hours available');
$r=checkPeriod('2090-12-14T09:00','2090-12-14T11:00');ck($r['status']==='reserved'&&str_contains($r['error'],'existing reservation'),'Exact overlapping reservation rejected');
ck(checkPeriod('2090-12-14T11:00','2090-12-14T13:00')['status']==='available','Same red date, nonoverlapping time available');
$r=checkPeriod($a,'2090-12-18T10:00');ck($r['status']==='unknown'&&str_contains($r['error'],'2 hours'),'One-hour period rejected by server');
$r=checkPeriod($b,$a);ck($r['status']==='unknown'&&str_contains($r['error'],'later than the start'),'Reversed times rejected by server');
ck(str_contains(checkPeriod('2000-12-18T09:00','2000-12-18T11:00')['error'],'future'),'Past dates rejected');
$v=vaCalendarBlockValues(['venue_id'=>'12','period_start'=>$a,'period_end'=>$b]);ck($v===['venue_id'=>'12','start_at'=>$a,'end_at'=>$b,'reason'=>''],'Calendar handoff preserves exact venue and period');
foreach([[$a,'2090-12-18T10:00'],[$b,$a]] as [$start,$end]){
 try{vaCalendarBlockValues(['venue_id'=>'12','period_start'=>$start,'period_end'=>$end]);throw new RuntimeException('Invalid handoff accepted');}catch(VenueFormError){ck(true,'Invalid handoff rejected');}
}
$ctx=['action'=>'block','calendar_period'=>true,'values'=>$v+[]];$ctx['values']['end_at']='2090-12-18T10:00';
try{vaValidateCalendarBlock($ctx);throw new RuntimeException('Invalid edited period accepted');}catch(VenueFormError){ck(true,'Edited period is revalidated before review and commit');}
$v['reason']='Maintenance';ck(vaCheckPeriod($v)===['2090-12-18 09:00:00','2090-12-18 11:00:00'],'Valid block passes existing conflict check');
$v['start_at']='2090-12-14T09:00';$v['end_at']='2090-12-14T11:00';try{vaCheckPeriod($v);throw new RuntimeException('Conflicting block accepted');}catch(VenueFormError){ck(true,'Existing reservation protected against unavailable period');}
ob_start();esOpsCalendarMarkup(12,$a,$b,0,false,true);$html=ob_get_clean();ck(str_contains($html,'data-ops-block disabled')&&str_contains($html,'data-ops-start-date')&&str_contains($html,'data-ops-end-time'),'Admin has disabled-until-available action and split fields');
ob_start();esOpsCalendarMarkup(12,$a,$b,0,true);$html=ob_get_clean();ck(!str_contains($html,'data-ops-block disabled')&&str_contains($html,'data-ops-request'),'Organiser has application link, not admin action');
