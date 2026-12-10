<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/modules/Booking.php';
$_SESSION=['uid'=>7,'login_key'=>'fixture'];
$_GET=['page'=>'booking'];
function requireLogin():array{return ['id'=>7,'roles'=>['customer']];}
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function positive(string $key):int{return (int)$_POST[$key];}
function nonnegative(string $key):int{return (int)$_POST[$key];}
function optional(string $key,int $max=255):string{return (string)($_POST[$key]??'');}
function one(string $sql,array $p=[]):?array{
 if(str_contains($sql,'FROM users'))return ['status'=>'active','force_password_change'=>0,'current_session_hash'=>hash('sha256','fixture')];
 if(str_contains($sql,'FROM user_roles'))return ['user_id'=>7];
 if(str_contains($sql,'assigned_venue_id'))return ['venue_id'=>2,'assigned_venue_id'=>2];
 if(str_contains($sql,'FROM venues'))return ['name'=>'Hall A','code'=>'A','status'=>'active','capacity'=>100,'parent_id'=>null];
 if(str_contains($sql,'FROM event_sessions WHERE'))return ['id'=>51];
 if(str_contains($sql,'FROM bundle_offers'))return ['id'=>5];
 throw new RuntimeException('Unexpected query: '.$sql);
}
function all(string $sql,array $p=[]):array{if(str_contains($sql,'FROM bundle_components'))return [['category_id'=>42,'qty'=>5]];throw new RuntimeException('Unexpected query');}
function sessionBookingInfo(int $id):array{return ['event_id'=>12,'max_per_order'=>4];}
function eventIsOnSale(array $s):bool{return true;}
function tx(callable $fn):mixed{try{return $fn();}catch(Throwable $e){$GLOBALS['rolledBack']=true;throw $e;}}
function q(string $sql,array $params=[]):never{throw new RuntimeException('Unexpected database write');}
function message(string $s,string $type='success'):void{$GLOBALS['flash']=[$s,$type];}
function go(string $page,array $params=[]):never{throw new RuntimeException($page.':'.json_encode($params));}
foreach([
 ['qty'=>[42=>0],'expected'=>'Select at least one ticket or a valid bundle.'],
 ['qty'=>[42=>-1],'expected'=>'Enter valid non-negative whole ticket quantities.'],
 ['qty'=>[42=>'1.5'],'expected'=>'Enter valid non-negative whole ticket quantities.'],
 ['qty'=>[42=>3,43=>2],'expected'=>'The selected quantity exceeds the booking limit.'],
 ['qty'=>[],'bundle_id'=>5,'expected'=>'The selected quantity exceeds the booking limit.'],
] as $case){
 $_POST=['action'=>'reserve','session_id'=>51,'qty'=>$case['qty'],'bundle_id'=>$case['bundle_id']??0];
 $rolledBack=false;$flash=[];
 try{bookingHandle();throw new LogicException('Reservation was not blocked');}
 catch(RuntimeException $e){if($e->getMessage()!=='booking:{"event_id":12}')throw $e;}
 if(!$rolledBack||$flash!==[$case['expected'],'warning'])throw new LogicException('Expected rollback and booking-page warning');
 echo 'PASS '.$case['expected']." No booking write; returns to original event.\n";
}
