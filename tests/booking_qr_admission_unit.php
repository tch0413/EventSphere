<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
// Database-free simulation of the production group admission helpers. Not a live concurrency test.
$booking=['id'=>14,'booking_ref'=>'T4Y-TEST-001','status'=>'paid','session_id'=>9,'event_id'=>7,'session_label'=>'Morning','start_at'=>date('Y-m-d H:i:s',time()-60),'end_at'=>date('Y-m-d H:i:s',time()+3600),'event_title'=>'Test event','session_status'=>'scheduled','event_status'=>'published'];
$tickets=[];foreach(range(1,5) as $id)$tickets[$id]=['id'=>$id,'status'=>'valid','checked_in_at'=>null,'category_id'=>1,'category_name'=>'Standard','eligibility'=>''];
$tickets[6]=['id'=>6,'status'=>'refunded','checked_in_at'=>null,'category_id'=>1,'category_name'=>'Standard','eligibility'=>''];
$tickets[7]=['id'=>7,'status'=>'refund_pending','checked_in_at'=>null,'category_id'=>1,'category_name'=>'Standard','eligibility'=>''];
$tickets[8]=['id'=>8,'status'=>'void','checked_in_at'=>null,'category_id'=>1,'category_name'=>'Standard','eligibility'=>''];
$checkins=[];$locked=[];$audit=[];$allowed=true;
function secret():string{return 'offline-unit-test-key';}
function must(bool $ok,string $message='Denied'):void{if(!$ok)throw new DomainException($message);}
function isAdmin():bool{return false;}
function staffPermissions(array $u):array{return $u['permissions'];}
function staffOnDuty(int $event,int $session):bool{return $GLOBALS['allowed']&&$event===7&&$session===9;}
function one(string $sql,array $params=[]):?array{
 global $booking,$checkins,$locked;
 if(str_contains($sql,'FOR UPDATE'))$locked[]=$sql;
 if(str_contains($sql,'SELECT booking_ref FROM booking_orders'))return $params===[14]?['booking_ref'=>$booking['booking_ref']]:null;
 if(str_contains($sql,'FROM booking_orders o JOIN event_sessions'))return $params===[14]?$booking:null;
 if(str_contains($sql,'FROM checkins WHERE ticket_id='))return isset($checkins[$params[0]])?['ticket_id'=>$params[0]]:null;
 throw new RuntimeException('Unexpected query: '.$sql);
}
function all(string $sql,array $params=[]):array{
 global $tickets,$locked;
 if(str_contains($sql,'FOR UPDATE'))$locked[]=$sql;
 if(str_contains($sql,'FROM tickets t JOIN booking_items')){if(!str_contains($sql,'LOWER(t.holder_email)=LOWER(u.email)'))throw new RuntimeException('Missing holder scope');return array_values($tickets);}
 throw new RuntimeException('Unexpected query: '.$sql);
}
function q(string $sql,array $params=[]):void{
 global $tickets,$checkins;
 if(str_starts_with($sql,'INSERT INTO checkins')){if(isset($checkins[$params[0]]))throw new RuntimeException('Duplicate');$checkins[$params[0]]=$params[1];return;}
 if(str_starts_with($sql,'UPDATE tickets SET checked_in_at=')){$tickets[$params[0]]['checked_in_at']=date('Y-m-d H:i:s');return;}
 throw new RuntimeException('Unexpected write: '.$sql);
}
function audit(string $action,string $table,int $id,string $note):void{$GLOBALS['audit'][]=[$action,$table,$id,$note];}
function tx(callable $f):mixed{global $tickets,$checkins,$audit;$snapshot=[$tickets,$checkins,$audit];try{return $f();}catch(Throwable $e){[$tickets,$checkins,$audit]=$snapshot;throw $e;}}
require_once dirname(__DIR__).'/app/domain.php';
require_once dirname(__DIR__).'/shared/Checkin.php';
function verify(bool $ok,string $name):void{if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.$name.PHP_EOL;}
function reject(callable $f,string $name):void{try{$f();}catch(DomainException){verify(true,$name);return;}throw new RuntimeException('FAIL '.$name);}
$staff=['id'=>8,'permissions'=>['checkin']];$payload=bookingAdmissionPayload(14,$booking['booking_ref']);
verify(decodeBookingAdmissionPayload($payload)===14,'Signed booking QR decodes');
verify(decodeBookingAdmissionPayload(substr($payload,0,-1).(str_ends_with($payload,'a')?'b':'a'))===null,'Tampered signature rejected');
verify(decodeBookingAdmissionPayload(bookingAdmissionPayload(14,'ANOTHER-BOOKING'))===null,'Signature is bound to immutable booking reference');
verify(decodeBookingAdmissionPayload('T4Y:14:'.str_repeat('a',32).':'.str_repeat('b',28))===null,'Legacy payload does not decode as booking QR');
$preview=fn()=>['order_id'=>14,'event'=>7,'session'=>9,'payload'=>$payload,'data'=>checkinBookingRows(14,$staff,7,9)];
$auto=checkinBookingRows(14,$staff,null,null);verify($auto['order']['event_id']===7&&$auto['order']['session_id']===9&&count($checkins)===0,'Automatic booking context is read-only');
$allowed=false;reject(fn()=>checkinBookingRows(14,$staff,null,null),'Automatic context does not bypass shift authorisation');$allowed=true;
$p=$preview();verify($p['data']['total']===8&&$p['data']['remaining']===5&&$p['data']['admitted']===0,'Refunded, pending refund and void tickets excluded');
$tickets[5]['status']='refund_pending';
reject(fn()=>checkinBookingCommit($p,$staff,[1=>'1'],false),'Pending refund invalidates a stale admission preview');
verify($preview()['data']['remaining']===4&&count($checkins)===0,'Pending refund removes only that ticket from the shared QR');
$tickets[5]['status']='refunded';
verify($preview()['data']['remaining']===4,'Completed refund remains excluded from the shared QR');
$tickets[5]['status']='valid';
verify($preview()['data']['remaining']===5,'Restored valid ticket becomes eligible again');

reject(fn()=>checkinBookingRows(14,$staff,99,9),'Wrong event rejected');
reject(fn()=>checkinBookingRows(14,$staff,7,99),'Wrong session rejected');
$allowed=false;reject(fn()=>checkinBookingRows(14,$staff,7,9),'Unauthorised shift rejected');$allowed=true;
reject(fn()=>checkinBookingCommit($p,$staff,[1=>'6'],false),'Over-admission rejected');
reject(fn()=>checkinBookingCommit($p,$staff,[1=>'0'],false),'Zero admission rejected');
reject(fn()=>checkinBookingCommit($p,$staff,[999=>'1'],false),'Unknown category rejected');
$r=checkinBookingCommit($p,$staff,[1=>'2'],false);
verify($r['admitted_count']===2&&$r['remaining']===3&&count($checkins)===2&&count($audit)===2,'Partial admission writes two first-entry records and audit rows');
verify(count($locked)>0&&str_contains($locked[0],'FOR UPDATE'),'Commit performs locking queries');
reject(fn()=>checkinBookingCommit($p,$staff,[1=>'2'],false),'Stale preview rejected after earlier admission');
$p=$preview();verify($p['data']['admitted']===2&&$p['data']['remaining']===3,'Same booking QR shows updated remaining quantity');
$r=checkinBookingCommit($p,$staff,[1=>'3'],false);verify($r['remaining']===0&&count($checkins)===5,'Remaining three admitted; total cannot exceed five');
reject(fn()=>checkinBookingCommit($p,$staff,[1=>'1'],false),'Replayed preview rejected');
$p=$preview();verify($p['data']['remaining']===0,'Fully redeemed QR reports no remaining admission');
reject(fn()=>checkinBookingCommit($p,$staff,[1=>'1'],false),'Fully redeemed booking cannot admit again');
$restricted=[9=>['name'=>'Restricted','eligibility'=>'Student ID','ids'=>[91,92]]];
reject(fn()=>checkinBookingSelection($restricted,[9=>'1'],false),'Restricted category requires explicit staff confirmation');
verify(checkinBookingSelection($restricted,[9=>'1'],true)===[91],'Restricted category allowed only when confirmed');
echo 'Booking QR offline unit suite complete; live InnoDB concurrency still requires acceptance testing.'.PHP_EOL;
