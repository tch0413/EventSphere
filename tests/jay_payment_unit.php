<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/core.php';
require_once dirname(__DIR__).'/modules/Booking.php';
function peq(mixed $actual,mixed $expected,string $label):void{if($actual!==$expected)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function pdeny(array $input,int $amount,string $label):void{try{bookingPaymentSelection($input,$amount);}catch(DomainException){echo "PASS $label\n";return;}throw new RuntimeException('FAIL '.$label);}
function demoInput(string $method,?string $provider,string $id,string $name=''):array{
 $input=['method'=>$method,'demo_identity'=>[$method=>['id'=>$id]]];
 if($provider!==null)$input['provider']=[$method=>$provider];
 if($method!=='duitnow_qr')$input['demo_identity'][$method]['name']=$name;
 return $input;
}
foreach(bookingPaymentOptions() as $method=>$opt){
 foreach($opt['providers']?:[null=>null] as $provider=>$name){
  $provider=$name===null?null:$provider;
  [$id,$demoName]=match($method){'fpx'=>['FPX-122-333','Ariff Ariffin Muhammad Ali'],'card'=>[$provider==='visa'?'VISA-4821':'MC-4821','Alexander Tan'],'ewallet'=>['0001234567','Muhammad Aiman'],'duitnow_qr'=>['QR-2026-001','']};
  peq(bookingPaymentSelection(demoInput($method,$provider,$id,$demoName),1000),[$method,$provider,'success'],$method.' '.($provider??'no provider').' approved');
 }
}
peq(bookingPaymentSelection(['method'=>'free','outcome'=>'success'],0),['free',null,'success'],'Free booking');
pdeny(['method'=>'free','outcome'=>'success'],100,'No free bypass');
pdeny(demoInput('card','visa','VISA-4821','Alexander Tan'),0,'No paid method for free orders');
pdeny(['method'=>'free','outcome'=>'failed'],0,'No failed free payment');
pdeny(['method'=>'fpx'],100,'Provider required');
pdeny(demoInput('fpx','visa','FPX-122-333','Ariff Ariffin Muhammad Ali'),100,'Cross-method provider rejected');
pdeny(['method'=>'card','provider'=>['card'=>['visa']]],100,'Array provider rejected');
pdeny(['method'=>['card']],100,'Array method rejected');
pdeny(['method'=>'card','provider'=>'visa'],100,'Invalid provider payload rejected');
pdeny(['method'=>'cash'],100,'Unsupported method rejected');
peq(bookingPaymentLabel('fpx','maybank'),'Online banking (FPX) · Maybank','Provider displayed');
peq(bookingPaymentLabel('card',null),'Credit / debit card','Legacy payment label');
foreach([
 ['fpx','public_bank','FPX-134-244','Shelly Wendler'],
 ['card','visa','VISA-7392','Emily Wong'],
 ['card','mastercard','MC-7392','Emily Wong'],
 ['ewallet','duitnow_id','00012345678','Jessica Lim'],
 ['ewallet','tng','00012345678','Jessica Lim'],
 ['duitnow_qr',null,'QR-2026-002',''],
] as [$method,$provider,$id,$name])peq(bookingPaymentSelection(demoInput($method,$provider,$id,$name),100),[$method,$provider,'failed'],$method.' '.($provider??'').' declined');
$valid=demoInput('fpx','maybank','FPX-122-333','Ariff Ariffin Muhammad Ali');
$decline=demoInput('fpx','public_bank','FPX-134-244','Shelly Wendler');
pdeny($decline+['outcome'=>'success'],100,'Client cannot override decline');
pdeny($valid+['outcome'=>'failed'],100,'Client cannot set outcome');
pdeny($valid+['verification'=>['fpx'=>'bank_approved']],100,'Legacy verification rejected');
pdeny($valid+['profile'=>['fpx'=>'fpx_amina']],100,'Legacy profile rejected');
pdeny(demoInput('fpx','maybank','FPX-122-333','Wrong Name'),100,'Name must match');
pdeny(demoInput('fpx','maybank','FPX-000-000','Ariff Ariffin Muhammad Ali'),100,'Unknown ID rejected');
pdeny(demoInput('card','mastercard','VISA-4821','Alexander Tan'),100,'Network must match');
pdeny(demoInput('fpx','maybank','VISA-4821','Alexander Tan'),100,'Wrong-method ID rejected');
pdeny(demoInput('ewallet','duitnow_id','000123456','Muhammad Aiman'),100,'Nine-digit demo mobile ID rejected');
pdeny(demoInput('ewallet','duitnow_id','000123456789','Muhammad Aiman'),100,'Twelve-digit demo mobile ID rejected');
pdeny(demoInput('ewallet','duitnow_id','000123456X','Muhammad Aiman'),100,'Non-digit demo mobile ID rejected');
pdeny(demoInput('ewallet','duitnow_id','1111234567','Muhammad Aiman'),100,'Non-demo mobile format rejected');
pdeny(demoInput('ewallet','duitnow_id','0009999999','Muhammad Aiman'),100,'Unknown demo mobile ID rejected');
pdeny(demoInput('duitnow_qr',null,'QR-2026-999'),100,'Unknown demo transfer reference rejected');
pdeny(['method'=>'fpx','provider'=>['fpx'=>'maybank']],100,'Missing identity rejected');
pdeny(['method'=>'fpx','provider'=>['fpx'=>'maybank'],'demo_identity'=>['fpx'=>['id'=>['FPX-122-333'],'name'=>'Ariff Ariffin Muhammad Ali']]],100,'Array ID rejected');
pdeny($valid+['username'=>'not-allowed'],100,'Real banking username field rejected');
pdeny($valid+['extra'=>['banking_password'=>'not-allowed']],100,'Nested banking password field rejected');
pdeny($valid+['pin'=>'not-allowed'],100,'PIN field rejected');
pdeny($valid+['phone'=>'not-allowed'],100,'Real phone field rejected');
pdeny($valid+['card_number'=>'not-allowed'],100,'Real card number field rejected');
pdeny(['method'=>'free','outcome'=>'success','password'=>'not-allowed'],0,'Credential rejection applies to free checkout');
peq(bookingPaymentSelection(demoInput('fpx','maybank','FPX-122-333','  ARIFF  ARIFFIN MUHAMMAD ALI '),100),['fpx','maybank','success'],'Demo name normalization');
// Session-bound, non-payable QR challenge lifecycle (no database connection).
$_SESSION=[];
$now=1700000000;$order=['id'=>42,'user_id'=>9,'status'=>'pending','grand_total'=>'15.00','hold_expires_at'=>date('Y-m-d H:i:s',$now+900)];$version=str_repeat('a',64);
function qrDeny(callable $fn,string $label):void{try{$fn();}catch(DomainException){echo "PASS $label\n";return;}throw new RuntimeException('FAIL '.$label);}
$first=bookingIssueDemoQr($order,$version,$now);
peq($first['seconds'],300,'QR expires after five minutes');
$next=bookingIssueDemoQr($order,$version,$now+1);
peq($first['token']!==$next['token'],true,'QR refresh generates a new token');
qrDeny(fn()=>bookingConsumeDemoQr(['demo_qr_token'=>$first['token']],$order,$version,$now+1),'Old QR invalid after refresh');
qrDeny(fn()=>bookingConsumeDemoQr(['demo_qr_token'=>$next['token']],array_replace($order,['id'=>43]),$version,$now+1),'QR bound to booking');
qrDeny(fn()=>bookingConsumeDemoQr(['demo_qr_token'=>$next['token']],array_replace($order,['user_id'=>10]),$version,$now+1),'QR bound to customer');
qrDeny(fn()=>bookingConsumeDemoQr(['demo_qr_token'=>$next['token']],$order,str_repeat('b',64),$now+1),'QR bound to checkout version');
qrDeny(fn()=>bookingConsumeDemoQr(['demo_qr_token'=>$next['token']],$order,$version,$now+301),'QR rejects exact expiry');
$short=array_replace($order,['hold_expires_at'=>date('Y-m-d H:i:s',$now+120)]);
$last=bookingIssueDemoQr($short,$version,$now);
peq($last['seconds'],120,'QR cannot extend booking reservation');
bookingConsumeDemoQr(['demo_qr_token'=>$last['token']],$short,$version,$now+119);
qrDeny(fn()=>bookingConsumeDemoQr(['demo_qr_token'=>$last['token']],$short,$version,$now+119),'Consumed QR cannot be reused');
qrDeny(fn()=>bookingIssueDemoQr($short,$version,$now+120),'No refresh after booking expiry');
qrDeny(fn()=>bookingIssueDemoQr(array_replace($order,['status'=>'paid']),$version,$now),'No refresh after successful payment');
