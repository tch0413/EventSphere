<?php
declare(strict_types=1);

/** Fictional checkout choices only; no provider SDK, credentials or live money. */
function bookingPaymentOptions(): array {
 return [
  'fpx'=>['label'=>'Online banking (FPX)','hint'=>'Choose your bank','icon'=>'bank','providers'=>['maybank'=>'Maybank','cimb'=>'CIMB Bank','public_bank'=>'Public Bank','rhb'=>'RHB Bank','hong_leong'=>'Hong Leong Bank','ambank'=>'AmBank','bank_islam'=>'Bank Islam','bsn'=>'BSN','bank_rakyat'=>'Bank Rakyat','affin'=>'Affin Bank','alliance'=>'Alliance Bank']],
  'card'=>['label'=>'Credit / debit card','hint'=>'Choose a card network','icon'=>'card','providers'=>['visa'=>'Visa','mastercard'=>'Mastercard']],
  'ewallet'=>['label'=>'E-wallet / DuitNow ID','hint'=>'Choose your wallet or test transfer','icon'=>'wallet','providers'=>['tng'=>'Touch ’n Go eWallet','grabpay'=>'GrabPay','boost'=>'Boost','shopeepay'=>'ShopeePay','duitnow_id'=>'DuitNow ID']],
  'duitnow_qr'=>['label'=>'DuitNow QR','hint'=>'Simulate a QR payment','icon'=>'qr','providers'=>[]],
 ];
}
function bookingPaymentSelection(array $input,int $total): array {
 $method=$input['method']??null;$outcome=$input['outcome']??null;
 must(is_string($method)&&is_string($outcome)&&in_array($outcome,['success','failed'],true),'Select a valid demo payment outcome.');
 if($total===0){must($method==='free'&&$outcome==='success','Use free checkout for a zero-total order.');return ['free',null,'success'];}
 $options=bookingPaymentOptions();must($total>0&&isset($options[$method]),'Choose a valid payment method.');
 $providers=$options[$method]['providers'];$provider=null;
 if($providers){$values=$input['provider']??[];must(is_array($values),'Invalid provider selection.');$provider=$values[$method]??null;must(is_string($provider)&&isset($providers[$provider]),'Choose a provider for your selected payment method.');}
 return [$method,$provider,$outcome];
}
function bookingPaymentProfiles(string $method,?string $provider): array {
 return match($method){
  'fpx'=>[
   'fpx_amina'=>'Amina Rahman · fictional bank account •••• 1024',
   'fpx_daniel'=>'Daniel Lim · fictional bank account •••• 2048',
  ],
  'card'=>match($provider){
   'visa'=>['visa_amina'=>'Fictional Visa card ·•••• 4242','visa_daniel'=>'Fictional Visa card ·•••• 1881'],
   'mastercard'=>['mastercard_amina'=>'Fictional Mastercard ·•••• 5555','mastercard_daniel'=>'Fictional Mastercard ·•••• 9012'],
   default=>[],
  },
  'ewallet'=>[
   'wallet_amina'=>'Amina · fictional mobile account •••• 0137',
   'wallet_daniel'=>'Daniel · fictional mobile account •••• 0264',
  ],
  'duitnow_qr'=>[],
  default=>[],
 };
}
function bookingPaymentVerificationOutcomes(string $method): array {
 return match($method){
  'fpx'=>['bank_approved'=>'success','bank_declined'=>'failed'],
  'card'=>['card_verified'=>'success','card_declined'=>'failed'],
  'ewallet'=>['pin_verified'=>'success','pin_rejected'=>'failed'],
  'duitnow_qr'=>['qr_confirmed'=>'success','qr_declined'=>'failed'],
  default=>[],
 };
}
function bookingRequireSimulationAuthorisation(array $input,string $method,?string $provider,string $outcome): void {
 if($method==='free')return;
 $rejectCredentials=function(array $values)use(&$rejectCredentials):void{
  foreach($values as $key=>$value){
   $field=strtolower(str_replace(['_','-'],'',(string)$key));
   must(!in_array($field,['username','password','bankingusername','bankingpassword','cardnumber','cvv','cvc','phone','phonenumber','mobile','mobilenumber','pin','otp'],true),'Real payment credentials are not accepted.');
   if(is_array($value))$rejectCredentials($value);
  }
 };
 $rejectCredentials($input);
 if($method!=='duitnow_qr'){
  $profiles=bookingPaymentProfiles($method,$provider);$profileValues=$input['profile']??null;
  must(is_array($profileValues),'Choose a fictional payment profile.');
  $profile=$profileValues[$method]??null;
  must(is_string($profile)&&isset($profiles[$profile]),'Choose a valid fictional profile for your selected payment method.');
 }
 $verificationValues=$input['verification']??null;
 must(is_array($verificationValues),'Complete the simulated payment verification.');
 $verification=$verificationValues[$method]??null;$outcomes=bookingPaymentVerificationOutcomes($method);
 must(is_string($verification)&&isset($outcomes[$verification]),'Choose a valid simulated verification result.');
 must($outcomes[$verification]===$outcome,'The payment result does not match the selected simulated verification.');
}
function bookingPaymentLabel(string $method,?string $provider=null): string {
 $options=bookingPaymentOptions();$label=$method==='free'?'Free / complimentary':($method==='ewallet'?'E-wallet':($options[$method]['label']??$method));
 if($provider!==null&&isset($options[$method]['providers'][$provider]))$label.=' · '.$options[$method]['providers'][$provider];
 return $label;
}
function bookingPaymentIcon(string $icon): string {
 $paths=['bank'=>'<path d="M3 9 12 4l9 5M4 10h16M6 11v7m6-7v7m6-7v7M3 20h18"/>','card'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18M7 15h4"/>','wallet'=>'<rect x="3" y="5" width="18" height="14" rx="3"/><path d="M21 10h-6a2 2 0 0 0 0 4h6"/>','qr'=>'<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h3v3h-3zM21 14v7h-7"/>'];
 return '<svg aria-hidden="true" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round">'.($paths[$icon]??'').'</svg>';
}
function bookingPaymentView(array $order,string $version): void {
 $free=cents($order['grand_total'])===0;
 $amount=money($order['grand_total']);
 echo '<link rel="stylesheet" href="assets/booking-payment.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-payment.css')).'">';
 echo '<section class="t4y-payment" aria-labelledby="t4y-payment-title"><div class="t4y-pay-heading"><div><span class="t4y-pay-kicker">'.e(tr('CHECKOUT')).'</span><h3 id="t4y-payment-title">'.e(tr($free?'Confirm your tickets':'Choose your payment method')).'</h3></div><div class="t4y-pay-total"><span>'.e(tr('Total payable')).'</span><strong>'.money($order['grand_total']).'</strong></div></div>';
 if(!$free)echo '<p class="t4y-pay-notice">'.e(tr('Payment simulation. No real money is collected.')).'</p>';
 if($order['status']==='failed')echo '<p class="alert alert-warning" role="status">'.e(tr('Your last payment failed. Choose a method and try again before the reservation expires.')).'</p>';
 echo '<p class="t4y-pay-timer" data-t4y-hold="'.max(0,strtotime($order['hold_expires_at'])-time()).'">'.e(tr('Reservation expires at')).' <strong>'.e($order['hold_expires_at']).' MYT</strong> <span data-t4y-countdown aria-live="polite"></span></p>';
 startForm('pay',['order_id'=>$order['id'],'attempt_key'=>token(16),'checkout_version'=>$version]);
 if($free){echo '<input type="hidden" name="method" value="free"><input type="hidden" name="outcome" value="success"><p>'.e(tr('No payment is required. Confirm to receive your tickets.')).'</p><button class="btn btn-primary t4y-pay-submit" data-t4y-submit>'.e(tr('Confirm free booking')).'</button>';}
 else{
  echo '<div data-t4y-selection><fieldset class="t4y-pay-methods"><legend class="visually-hidden">'.e(tr('Payment method')).'</legend>';
  foreach(bookingPaymentOptions() as $key=>$option){
   echo '<div class="t4y-pay-option" data-t4y-method="'.e($key).'"><label class="t4y-pay-choice"><input type="radio" name="method" value="'.e($key).'" required><span class="t4y-pay-icon">'.bookingPaymentIcon($option['icon']).'</span><span><strong>'.e(tr($option['label'])).'</strong><small>'.e(tr($option['hint'])).'</small></span></label></div>';
  }
  echo '</fieldset><button class="btn btn-primary t4y-pay-submit" type="button" data-t4y-proceed>'.e(tr('Proceed to payment')).'</button></div>';
  echo '<section class="t4y-pay-stage" data-t4y-stage hidden aria-labelledby="t4y-stage-title"><h4 id="t4y-stage-title" tabindex="-1">'.e(tr('Payment authorisation')).'</h4>';
  foreach(bookingPaymentOptions() as $key=>$option){
   echo '<div class="t4y-pay-details" data-t4y-provider-panel="'.e($key).'" hidden><h5>'.e(tr($option['label'])).'</h5>';
   if($option['providers']){echo '<label for="t4y-provider-'.e($key).'">'.e(tr($option['hint'])).'</label><select disabled class="form-select" id="t4y-provider-'.e($key).'" name="provider['.e($key).']"><option value="">'.e(tr('Select an option')).'</option>';foreach($option['providers'] as $id=>$name)echo '<option value="'.e($id).'">'.e($name).'</option>';echo '</select>';}
   if(in_array($key,['fpx','card','ewallet'],true)){
    $profileLabelTarget=$key==='card'?'t4y-profile-card-visa':'t4y-profile-'.$key;
    echo '<label id="t4y-profile-label-'.e($key).'" for="'.e($profileLabelTarget).'">'.e(tr(match($key){'fpx'=>'Fictional banking profile','card'=>'Fictional card profile',default=>'Fictional mobile account'})).'</label>';
    if($key==='card'){
     foreach($option['providers'] as $network=>$networkName){
      echo '<div data-t4y-profile-network="'.e($network).'" hidden><select disabled required class="form-select" id="t4y-profile-'.e($key).'-'.e($network).'" name="profile['.e($key).']" data-t4y-profile-select><option value="">'.e(tr('Select a fictional profile')).'</option>';
      foreach(bookingPaymentProfiles($key,$network) as $id=>$name)echo '<option value="'.e($id).'">'.e(tr($name)).'</option>';
      echo '</select></div>';
     }
    }else{
     echo '<select disabled required class="form-select" id="t4y-profile-'.e($key).'" name="profile['.e($key).']" data-t4y-profile-select><option value="">'.e(tr('Select a fictional profile')).'</option>';
     foreach(bookingPaymentProfiles($key,null) as $id=>$name)echo '<option value="'.e($id).'">'.e(tr($name)).'</option>';
     echo '</select>';
    }
   }else{
    echo '<p class="t4y-pay-qr"><img class="t4y-demo-qr" src="assets/booking-demo-qr.svg" alt="'.e(tr('Sample QR containing demo text only, not a payment request')).'"><span>'.e(tr('Non-payable demonstration QR. Do not scan with a banking app.')).'</span><strong>'.e(tr('Payment amount')).': '.$amount.'</strong></p>';
   }
   echo '<label for="t4y-verification-'.e($key).'">'.e(tr(match($key){'fpx'=>'Simulated bank authentication','card'=>'Simulated card verification','ewallet'=>'Simulated PIN verification',default=>'Simulated QR confirmation'})).'</label><select disabled required class="form-select" id="t4y-verification-'.e($key).'" name="verification['.e($key).']" data-t4y-verification><option value="">'.e(tr('Choose a simulated result')).'</option>';
   $verificationLabels=match($key){
    'fpx'=>['bank_approved'=>'Approve simulated bank authentication','bank_declined'=>'Decline simulated bank authentication'],
    'card'=>['card_verified'=>'Approve simulated card verification','card_declined'=>'Decline simulated card verification'],
    'ewallet'=>['pin_verified'=>'Simulate successful PIN verification','pin_rejected'=>'Simulate failed PIN verification'],
    default=>['qr_confirmed'=>'Confirm simulated QR payment','qr_declined'=>'Decline simulated QR payment'],
   };
   foreach($verificationLabels as $value=>$label)echo '<option value="'.e($value).'">'.e(tr($label)).'</option>';
   echo '</select>';
   echo '</div>';
  }
  echo '<input type="hidden" name="outcome" value="success" data-t4y-outcome><button class="btn btn-primary t4y-pay-submit" data-t4y-submit data-t4y-pay-label="'.e(tr('Pay')).' '.e($amount).'" data-t4y-qr-label="'.e(tr('Confirm payment')).'" type="submit" disabled>'.e(tr('Pay')).' '.$amount.'</button><button class="btn btn-outline-secondary t4y-pay-back" type="button" data-t4y-back>'.e(tr('Back to checkout')).'</button></section>';
 }
 echo '</form><script src="assets/booking-payment.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-payment.js')).'" defer></script></section>';
}
