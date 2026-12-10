<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/core.php';
require_once dirname(__DIR__).'/modules/Booking.php';
function peq(mixed $actual,mixed $expected,string $label):void{if($actual!==$expected)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function pdeny(array $input,int $amount,string $label):void{try{bookingPaymentSelection($input,$amount);}catch(DomainException){echo "PASS $label\n";return;}throw new RuntimeException('FAIL '.$label);}
function pauthdeny(array $input,string $method,?string $provider,string $outcome,string $label):void{try{bookingRequireSimulationAuthorisation($input,$method,$provider,$outcome);}catch(DomainException){echo "PASS $label\n";return;}throw new RuntimeException('FAIL '.$label);}
foreach(bookingPaymentOptions() as $method=>$opt){
 foreach($opt['providers']?:[null=>null] as $provider=>$name){$provider=$name===null?null:$provider;$input=['method'=>$method,'provider'=>[$method=>$provider],'outcome'=>'success'];peq(bookingPaymentSelection($input,1000),[$method,$provider,'success'],$method.' '.($provider??'no provider'));}
}
peq(bookingPaymentSelection(['method'=>'free','outcome'=>'success'],0),['free',null,'success'],'Free booking');
peq(bookingPaymentSelection(['method'=>'fpx','provider'=>['fpx'=>'maybank'],'outcome'=>'failed'],100),['fpx','maybank','failed'],'Failure retry pathway');
pdeny(['method'=>'free','outcome'=>'success'],100,'No free bypass');
pdeny(['method'=>'card','provider'=>['card'=>'visa'],'outcome'=>'success'],0,'No paid method for free orders');
pdeny(['method'=>'free','outcome'=>'failed'],0,'No failed free payment');
pdeny(['method'=>'fpx','outcome'=>'success'],100,'Provider required');
pdeny(['method'=>'fpx','provider'=>['fpx'=>'visa'],'outcome'=>'success'],100,'Cross-method provider rejected');
pdeny(['method'=>'card','provider'=>['card'=>['visa']],'outcome'=>'success'],100,'Array provider rejected');
pdeny(['method'=>['card'],'outcome'=>'success'],100,'Array method rejected');
pdeny(['method'=>'card','provider'=>'visa','outcome'=>'success'],100,'Invalid provider payload rejected');
pdeny(['method'=>'cash','outcome'=>'success'],100,'Unsupported method rejected');
pdeny(['method'=>'duitnow_qr','outcome'=>'unknown'],100,'Invalid outcome rejected');
peq(bookingPaymentLabel('fpx','maybank'),'Online banking (FPX) · Maybank','Provider displayed');
peq(bookingPaymentLabel('card',null),'Credit / debit card','Legacy payment label');

foreach([
 ['fpx','maybank','fpx_amina','bank_approved','success'],
 ['fpx','public_bank','fpx_daniel','bank_declined','failed'],
 ['card','visa','visa_amina','card_verified','success'],
 ['card','mastercard','mastercard_daniel','card_declined','failed'],
 ['ewallet','duitnow_id','wallet_amina','pin_verified','success'],
 ['ewallet','tng','wallet_daniel','pin_rejected','failed'],
 ['duitnow_qr',null,null,'qr_confirmed','success'],
 ['duitnow_qr',null,null,'qr_declined','failed'],
] as [$method,$provider,$profile,$verification,$outcome]){
 $input=['verification'=>[$method=>$verification]];
 if($profile!==null)$input['profile']=[$method=>$profile];
 bookingRequireSimulationAuthorisation($input,$method,$provider,$outcome);
 echo "PASS Method-specific simulated authorisation $method ".($provider??'')." $outcome\n";
}
pauthdeny(['profile'=>['fpx'=>'card_visa'],'verification'=>['fpx'=>'bank_approved']],'fpx','maybank','success','Wrong-method profile rejected');
pauthdeny(['profile'=>['card'=>'visa_amina'],'verification'=>['card'=>'card_verified']],'card','mastercard','success','Card profile must match selected network');
pauthdeny(['profile'=>['fpx'=>'fpx_amina'],'verification'=>['fpx'=>'bank_declined']],'fpx','maybank','success','Submitted result cannot override simulated bank decline');
pauthdeny(['profile'=>['card'=>'visa_amina'],'verification'=>['card'=>'unknown']],'card','visa','success','Invalid simulated card verification rejected');
pauthdeny(['verification'=>['fpx'=>'bank_approved']],'fpx','maybank','success','Missing fictional banking profile rejected');
pauthdeny(['username'=>'real-user','profile'=>['fpx'=>'fpx_amina'],'verification'=>['fpx'=>'bank_approved']],'fpx','maybank','success','Real banking username field rejected');
pauthdeny(['profile'=>['fpx'=>'fpx_amina','banking_password'=>'real-password'],'verification'=>['fpx'=>'bank_approved']],'fpx','maybank','success','Nested banking password field rejected');
bookingRequireSimulationAuthorisation([],'free',null,'success');echo "PASS Free booking needs no authorisation\n";
