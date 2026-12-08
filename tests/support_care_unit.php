<?php
declare(strict_types=1);
// Offline decision, role and linked-record checks; never connects to a database.
require_once dirname(__DIR__).'/features/SupportCare.php';
require_once dirname(__DIR__).'/features/SupportCareView.php';
function must(bool $yes,string $msg='Denied'):void{if(!$yes)throw new DomainException($msg);}
function staffPermissions(?array $u=null):array{return $u['permissions']??[];}
function scalar(string $sql,array $p=[]):mixed {
 if(str_contains($sql,'event_organisers'))return ($p[0]??0)===77&&($p[1]??0)===9?1:0;
 if(str_contains($sql,'information_schema.TABLES'))return count(careTables());
 if(str_contains($sql,'care_settings'))return false;
 if(str_contains($sql,'COUNT'))return 0;
 throw new RuntimeException('Unknown scalar: '.$sql);
}
function one(string $sql,array $p=[]):?array {
 if(str_contains($sql,'FROM tickets t JOIN'))return ($p[0]??0)===51?['order_id'=>40,'user_id'=>7]:null;
 if(str_contains($sql,'FROM booking_orders o JOIN'))return ($p[0]??0)===40?['user_id'=>7,'event_id'=>77]:null;
 if(str_contains($sql,'FROM payment_transactions'))return $p===[31,40]?['id'=>31]:null;
 if(str_contains($sql,'FROM events'))return $p===[77]?['id'=>77]:null;
 if(str_contains($sql,'FROM support_cases r'))return $p===[44]?['id'=>44,'user_id'=>7,'event_id'=>77,'ticket_id'=>51,'order_id'=>40,'approval_status'=>'pending']:null;
 throw new RuntimeException('Unknown query: '.$sql);
}
function localeCode():string{return $GLOBALS['locale']??'en';}
function tr(string $s):string{return $s;}
function ok(bool $v,string $msg):void{if(!$v)throw new RuntimeException('FAIL '.$msg);echo 'PASS '.$msg."\n";}
function denies(callable $f,string $msg):void{try{$f();}catch(DomainException){ok(true,$msg);return;}throw new RuntimeException('FAIL '.$msg);}
$owner=['id'=>7,'roles'=>['customer'],'status'=>'active'];$staff=['id'=>8,'roles'=>['staff'],'status'=>'active','permissions'=>['booking']];$org=['id'=>9,'roles'=>['organiser'],'status'=>'active'];$admin=['id'=>10,'roles'=>['admin'],'status'=>'active'];
$c=['id'=>123,'user_id'=>7,'type'=>'booking','category'=>'booking','priority'=>'normal','status'=>'open','workflow'=>'assigned','assigned_to'=>8,'event_id'=>77,'ticket_id'=>51,'booking_id'=>40,'organiser_id'=>null];
ok(careReady(),'All nine tables required');ok(careOwner($owner,$c)&&!careManager($owner,$c),'Requester can access own case, not manage it');ok(careManager($staff,$c),'Assigned booking staff may manage case');ok(!careManager(array_replace($staff,['id'=>11]),$c),'Unassigned staff denied');ok(!careManager(array_replace($staff,['permissions'=>['checkin']]),$c),'Revoked permission denied');ok(!careManager($staff,array_replace($c,['priority'=>'urgent'])),'Urgent case denied to staff');ok(!careManager($staff,array_replace($c,['workflow'=>'escalated'])),'Escalated case denied to staff');ok(careManager($admin,$c),'Independent admin may manage');ok(!careManager(array_replace($admin,['id'=>7]),$c),'Admin cannot manage own case');ok(!careManager(array_replace($admin,['id'=>9,'roles'=>['admin','organiser']]),$c),'Event party cannot manage dispute');ok(!careReadAccess($org,$c),'Unrequested organiser cannot see case');
$d=array_replace($c,['type'=>'dispute','category'=>'organiser_dispute','organiser_id'=>9,'organiser_requested_at'=>'2026-12-08 10:00:00']);ok(careOrganiser($org,$d)&&!careFullAccess($org,$d),'Requested organiser only has limited access');ok(!careManager($staff,$d),'Staff cannot decide formal disputes');ok(!careOrganiser(array_replace($org,['id'=>12]),$d),'Other organiser denied');
ok(careTransition('assigned','resolved',false,false),'Assigned staff can request resolution');ok(!careTransition('closed','reopened',false,true),'Closed ordinary case cannot be reopened directly');ok(careTransition('resolved','reopened',false,true),'Requester may reopen resolved case');ok(!careTransition('escalated','resolved',false,false),'Staff cannot resolve escalated case');ok(careTransition('escalated','resolved',true,false),'Admin may resolve escalated enquiry');ok(!careTransition('assigned','closed',true,false),'Managers cannot bypass resolution');
ok(carePriority('general','normal')==='low'&&carePriority('payment','normal')==='high'&&carePriority('booking','urgent')==='urgent','Priority suggested by category and urgency');ok(careSetting('sla_low')===48&&careSetting('sla_urgent')===4&&careSetting('appeal_days')===14,'Provisional SLA and appeal defaults');
ok(careLinkedRecords($owner,40,77,31,51)===[40,77,31,51],'Owned booking, ticket and payment links accepted');denies(fn()=>careLinkedRecords(array_replace($owner,['id'=>17]),40,77,31,51),'Cross-user ticket denied');denies(fn()=>careLinkedRecords($owner,40,88,31,51),'Mismatched event denied');denies(fn()=>careLinkedRecords($owner,40,77,32,51),'Cross-booking payment denied');denies(fn()=>careLinkedRecords($owner,0,77,31,0),'Payment without booking denied');
ok(careDecisionLink($d,44)===44,'Existing refund request can be linked');denies(fn()=>careDecisionLink(array_replace($d,['user_id'=>19]),44),'Refund linked to other owner denied');denies(fn()=>careDecisionLink(array_replace($d,['booking_id'=>999]),44),'Refund from other booking denied');ok(careIndependent($admin,['proposed_by'=>8,'reviewed_by'=>11]),'Independent admin allowed');ok(!careIndependent($admin,['proposed_by'=>10,'reviewed_by'=>11]),'Proposer cannot review own decision');ok(!careIndependent($admin,['proposed_by'=>8,'reviewed_by'=>10]),'Original reviewer cannot review appeal');
foreach(['en','ms','zh-CN','zh-TW'] as $locale)ok(careTranslate('Customer Care')!==''&&careTranslate('Disputes')!==''&&careTranslate('Submit appeal')!=='','UI translations '.$locale);
[$scope,$params]=careScope($staff);ok(str_contains($scope,'m.assigned_to=?')&&str_contains($scope,"c.type NOT IN ('staff','dispute')")&&in_array('booking',$params,true),'Staff queue scope matches assignment rules');
[$scope,$params]=careScope($org);ok(str_contains($scope,'m.organiser_id=?')&&str_contains($scope,'event_organisers'),'Organiser queue restricted to requested event cases');
echo "Customer Care offline unit checks completed.\n";
