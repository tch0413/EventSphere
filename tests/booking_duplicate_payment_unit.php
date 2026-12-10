<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');

$priorPayment=['order_id'=>12,'status'=>'success'];
$writes=0;
$lastMessage='';$lastRoute='';$orderStatus='pending';
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function requireLogin():array{return ['id'=>7,'roles'=>['customer'],'verified_at'=>null];}
function positive(string $field,int $max=1000000):int{return 12;}
function req(string $field,int $max=255):string{return 'attempt-12';}
function tx(callable $work):mixed{return $work();}
function one(string $sql,array $params=[]):?array{
 if(str_contains($sql,'SELECT session_id FROM booking_orders'))return ['session_id'=>4];
 if(str_contains($sql,'SELECT id FROM event_sessions'))return ['id'=>4];
 if(str_contains($sql,'SELECT * FROM booking_orders WHERE id=? FOR UPDATE'))return ['id'=>12,'user_id'=>7,'session_id'=>4,'status'=>$GLOBALS['orderStatus']];
 if(str_contains($sql,'FROM payment_transactions WHERE attempt_key=?'))return $GLOBALS['priorPayment'];
 return null;
}
function q(string $sql,array $params=[]):int{$GLOBALS['writes']++;return 1;}
function message(string $text):void{$GLOBALS['lastMessage']=$text;}
function go(string $page,array $params=[]):never{$GLOBALS['lastRoute']=$page;throw new RuntimeException('Redirected');}
function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}

require_once dirname(__DIR__).'/modules/Booking.php';
$_GET=[];$_POST=['action'=>'pay','order_id'=>'12','attempt_key'=>'attempt-12'];
try{bookingHandle();}catch(RuntimeException $error){if($error->getMessage()!=='Redirected')throw $error;}
verify($lastMessage==='Repeated payment submission safely ignored.','Same payment attempt key is idempotently ignored');
verify($writes===0,'Replayed payment attempt creates no transaction or reward writes');
verify($lastRoute==='booking','Unpaid booking remains in checkout');
$orderStatus='paid';try{bookingHandle();}catch(RuntimeException $error){if($error->getMessage()!=='Redirected')throw $error;}
verify($lastRoute==='customer_tickets'&&$writes===0,'Paid replay redirects to My tickets without duplicate writes');

$GLOBALS['priorPayment']=['order_id'=>99,'status'=>'success'];
try{bookingHandle();throw new RuntimeException('FAIL Attempt key replay across bookings was accepted');}
catch(DomainException){verify($writes===0,'Attempt key belonging to another booking is rejected without writes');}
