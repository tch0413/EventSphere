<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/modules/Booking.php';
$order=['id'=>12,'user_id'=>7,'session_id'=>4,'status'=>'pending','grand_total'=>'20.00','discount_total'=>'0.00','discount_source'=>null,'discount_ref'=>null,'hold_expires_at'=>date('Y-m-d H:i:s',time()+240)];
$items=[['id'=>31,'category_id'=>4,'qty'=>1,'unit_price'=>'18.00','unit_fee'=>'2.00']];
$attempt=null;$success=false;$queries=[];$owner=true;
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function cents(mixed $value):int{return (int)round((float)$value*100);}
function token(int $bytes=24):string{return str_repeat('b',$bytes*2);}
function tx(callable $work):mixed{return $work();}
function one(string $sql,array $params=[]):?array{
 $GLOBALS['queries'][]=$sql;
 if(str_contains($sql,'SELECT session_id FROM booking_orders'))return $GLOBALS['owner']&&$params===[12,7]?['session_id'=>4]:null;
 if(str_contains($sql,'SELECT id FROM event_sessions'))return ['id'=>4];
 if(str_contains($sql,'SELECT * FROM booking_orders'))return $GLOBALS['order'];
 if(str_contains($sql,'WHERE attempt_key=?'))return $GLOBALS['attempt'];
 if(str_contains($sql,"status='success'"))return $GLOBALS['success']?['id'=>42]:null;
 throw new RuntimeException('Unexpected query');
}
function all(string $sql,array $params=[]):array{$GLOBALS['queries'][]=$sql;return $GLOBALS['items'];}
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
$key=str_repeat('a',32);$version=bookingCheckoutVersion($order,$items);
$read=fn()=>bookingPaymentRecoverySnapshot(12,7,$key,$version);
$r=$read();verify($r['state']==='unrecorded'&&$r['attempt_key']===$key,'No recorded attempt reuses its original key');
verify($r['seconds']>0&&$r['seconds']<=240,'Original hold duration is not extended');
verify(str_contains($queries[1],'event_sessions')&&str_contains($queries[1],'FOR UPDATE')&&str_contains($queries[2],'booking_orders')&&str_contains($queries[2],'FOR UPDATE'),'Status verification locks session before order');
$order['status']='failed';$attempt=['order_id'=>12,'status'=>'failed'];$r=$read();verify($r['state']==='failed'&&$r['attempt_key']===str_repeat('b',32),'Confirmed decline rotates attempt key');
$order['status']='paid';$attempt=['order_id'=>12,'status'=>'success'];verify($read()===['state'=>'paid'],'Committed payment recovers receipt');
$order['status']='pending';$success=true;verify($read()===['state'=>'unknown'],'Inconsistent success blocks another payment');
$success=false;verify($read()===['state'=>'unknown'],'Unrecognized successful attempt without paid order stays blocked');
$attempt=null;$order['status']='cancelled';verify($read()===['state'=>'closed'],'Cancelled order cannot retry');
$order['status']='pending';$hold=$order['hold_expires_at'];$order['hold_expires_at']=date('Y-m-d H:i:s',time()-1);verify($read()===['state'=>'expired'],'Expired order cannot retry');
$order['hold_expires_at']=$hold;$items[0]['qty']=2;verify($read()===['state'=>'changed'],'Changed booking fingerprint blocks retry');$items[0]['qty']=1;
$attempt=['order_id'=>99,'status'=>'failed'];try{$read();throw new RuntimeException('Cross-order attempt accepted');}catch(DomainException){verify(true,'Cross-order attempt rejected');}
$owner=false;try{$read();throw new RuntimeException('Foreign booking accepted');}catch(DomainException){verify(true,'Other customer cannot read booking status');}
verify(count(array_filter($queries,fn($sql)=>!str_starts_with($sql,'SELECT')))===0,'Recovery performs no inserts, updates or deletes');
