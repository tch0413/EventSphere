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
/** Test identities are synthetic fixtures, never real payment credentials. */
function bookingRejectRealPaymentCredentials(array $input): void {
 foreach($input as $key=>$value){
  $field=strtolower(str_replace(['_','-'],'',(string)$key));
  must(!in_array($field,['username','password','bankingusername','bankingpassword','cardnumber','cvv','cvc','phone','phonenumber','mobile','mobilenumber','pin','otp'],true),'Real payment credentials are not accepted.');
  if(is_array($value))bookingRejectRealPaymentCredentials($value);
 }
}
function bookingDemoIdentityResult(array $input,string $method,?string $provider): string {
 $identity=$input['demo_identity']??null;
 must(is_array($identity)&&count($identity)===1&&isset($identity[$method])&&is_array($identity[$method]),'Enter a valid demo identity.');
 $entry=$identity[$method];$id=$entry['id']??null;$name=$entry['name']??'';
 must(count($entry)===($method==='duitnow_qr'?1:2)&&is_string($id)&&is_string($name)&&strlen($id)<=32&&strlen($name)<=64,'Enter a valid demo identity.');
 // Only these explicit non-financial fixture formats are accepted.
 $pattern=match($method){'fpx'=>'/\AFPX-[0-9]{3}-[0-9]{3}\z/','card'=>'/\A(?:VISA|MC)-[0-9]{4}\z/','ewallet'=>'/\A000[0-9]{7,8}\z/','duitnow_qr'=>'/\AQR-[0-9]{4}-[0-9]{3}\z/',default=>'/a^/'};
 must(preg_match($pattern,$id)===1,'Enter a valid demo identity.');
 $name=strtolower(trim(preg_replace('/ +/',' ',$name)));
 $fixtures=match($method){
  'fpx'=>['FPX-122-333'=>['ariff ariffin muhammad ali','success'],'FPX-134-244'=>['shelly wendler','failed']],
  'card'=>match($provider){
   'visa'=>['VISA-4821'=>['alexander tan','success'],'VISA-7392'=>['emily wong','failed']],
   'mastercard'=>['MC-4821'=>['alexander tan','success'],'MC-7392'=>['emily wong','failed']],
   default=>[],
  },
  'ewallet'=>['0001234567'=>['muhammad aiman','success'],'00012345678'=>['jessica lim','failed']],
  'duitnow_qr'=>['QR-2026-001'=>['','success'],'QR-2026-002'=>['','failed']],
  default=>[],
 };
 $fixture=$fixtures[$id]??null;
 must($fixture!==null&&$fixture[0]===$name,'Enter a valid demo identity.');
 return $fixture[1];
}
function bookingPaymentSelection(array $input,int $total): array {
 bookingRejectRealPaymentCredentials($input);
 $method=$input['method']??null;
 must(is_string($method),'Choose a valid payment method.');
 if($total===0){must($method==='free'&&($input['outcome']??null)==='success','Use free checkout for a zero-total order.');return ['free',null,'success'];}
 $options=bookingPaymentOptions();must($total>0&&isset($options[$method]),'Choose a valid payment method.');
 $providers=$options[$method]['providers'];$provider=null;
 if($providers){$values=$input['provider']??[];must(is_array($values)&&count($values)===1,'Invalid provider selection.');$provider=$values[$method]??null;must(is_string($provider)&&isset($providers[$provider]),'Choose a provider for your selected payment method.');}
 // A paid request cannot supply its own result or use legacy verification controls.
 must(!array_key_exists('outcome',$input)&&!array_key_exists('verification',$input)&&!array_key_exists('profile',$input),'Enter a valid demo identity.');
 return [$method,$provider,bookingDemoIdentityResult($input,$method,$provider)];
}
/** Non-payable QR challenge. All state is temporary, scoped to the owning session. */
function bookingIssueDemoQr(array $order,string $version,int $now): array {
 $deadline=strtotime($order['hold_expires_at']);
 must(in_array($order['status'],['pending','failed'],true)&&$deadline>$now&&cents($order['grand_total'])>0,'Booking is not awaiting payment.');
 $entries=$_SESSION['booking_demo_qr']??[];
 foreach($entries as $id=>$entry)if($entry['expires']<=$now)unset($entries[$id]);
 $id=(int)$order['id'];unset($entries[$id]);
 while(count($entries)>=20)unset($entries[array_key_first($entries)]);
 $entry=['token'=>bin2hex(random_bytes(16)),'expires'=>min($now+300,$deadline),'version'=>$version,'user_id'=>(int)$order['user_id']];
 $entries[$id]=$entry;$_SESSION['booking_demo_qr']=$entries;
 return ['token'=>$entry['token'],'seconds'=>$entry['expires']-$now];
}
function bookingConsumeDemoQr(array $input,array $order,string $version,int $now): void {
 $id=(int)$order['id'];$entry=$_SESSION['booking_demo_qr'][$id]??null;$token=$input['demo_qr_token']??null;
 must(is_array($entry)&&is_string($token)&&$entry['user_id']===(int)$order['user_id']&&hash_equals($entry['version'],$version)&&$entry['expires']>$now&&strtotime($order['hold_expires_at'])>$now&&hash_equals($entry['token'],$token),'QR expired or invalid. Refresh the QR and try again.');
 unset($_SESSION['booking_demo_qr'][$id]);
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
/** Checkout-only labels avoid changes to shared language files. */
function bookingNavigationText(string $label): string {
 $labels=[
  'Back to my bookings'=>['ms'=>'Kembali ke tempahan saya','zh-CN'=>'返回我的预订','zh-TW'=>'返回我的預訂'],
  'Back to event details'=>['ms'=>'Kembali ke butiran acara','zh-CN'=>'返回活动详情','zh-TW'=>'返回活動詳情'],
  'Edit ticket quantities'=>['ms'=>'Edit kuantiti tiket','zh-CN'=>'修改票数','zh-TW'=>'修改票數'],
  'Back to payment method'=>['ms'=>'Kembali ke kaedah pembayaran','zh-CN'=>'返回付款方式','zh-TW'=>'返回付款方式'],
  'Decrease quantity'=>['ms'=>'Kurangkan kuantiti','zh-CN'=>'减少票数','zh-TW'=>'減少票數'],
  'Increase quantity'=>['ms'=>'Tambah kuantiti','zh-CN'=>'增加票数','zh-TW'=>'增加票數'],
  'Updated price preview'=>['ms'=>'Pratonton harga baharu','zh-CN'=>'更新价格预览','zh-TW'=>'更新價格預覽'],
  'Select at least one ticket within the available limits.'=>['ms'=>'Pilih sekurang-kurangnya satu tiket dalam had yang tersedia.','zh-CN'=>'请在可用限额内至少选择一张票。','zh-TW'=>'請在可用限額內至少選擇一張票。'],
  'Preview only. Save your new quantities before paying.'=>['ms'=>'Pratonton sahaja. Kemas kini tempahan untuk menyimpan kuantiti baharu.','zh-CN'=>'仅供预览。更新预订以保存新票数。','zh-TW'=>'僅供預覽。更新預訂以儲存新票數。'],
  'Update booking'=>['ms'=>'Kemas kini tempahan','zh-CN'=>'更新预订','zh-TW'=>'更新預訂'],
  'Remove the selected discount before changing ticket quantities. You can select an eligible discount again after updating.'=>['ms'=>'Buang diskaun yang dipilih sebelum mengubah kuantiti tiket. Anda boleh memilih semula diskaun yang layak selepas kemas kini.','zh-CN'=>'修改票数前请移除已选优惠。更新后可重新选择符合条件的优惠。','zh-TW'=>'修改票數前請移除已選優惠。更新後可重新選擇符合條件的優惠。'],
  'Original ticket categories only. Updating does not extend the reservation. Review your new total before paying.'=>['ms'=>'Kategori tiket asal sahaja. Kemas kini tidak melanjutkan tempoh tempahan. Semak jumlah baharu sebelum membayar.','zh-CN'=>'仅限原有票种。更新不会延长预留时间。付款前请核对新金额。','zh-TW'=>'僅限原有票種。更新不會延長預留時間。付款前請核對新金額。'],
  'Payment details are kept when you change methods or review this page. After saving a booking change, enter your demo details again.'=>['ms'=>'Butiran bayaran dikekalkan apabila anda menukar kaedah atau menyemak halaman ini. Selepas menyimpan perubahan tempahan, masukkan semula butiran demo.','zh-CN'=>'切换付款方式或查看本页时会保留付款资料。保存预订修改后，请重新输入演示资料。','zh-TW'=>'切換付款方式或查看本頁時會保留付款資料。儲存預訂修改後，請重新輸入示範資料。'],
  'Ticket quantities are locked after a payment attempt. You may retry payment while the reservation is valid.'=>['ms'=>'Kuantiti tiket dikunci selepas percubaan pembayaran. Anda boleh cuba membayar semula selagi tempahan sah.','zh-CN'=>'尝试付款后票数将锁定。预留有效期间可重试付款。','zh-TW'=>'嘗試付款後票數將鎖定。預留有效期間可重試付款。'],
 ];
 $locale=function_exists('localeCode')?localeCode():'en';return $labels[$label][$locale]??tr($label);
}
function bookingPaymentView(array $order,string $version): void {
 $free=cents($order['grand_total'])===0;
 $amount=money($order['grand_total']);
 echo '<link rel="stylesheet" href="assets/booking-payment.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-payment.css')).'">';
 echo '<section id="booking-payment" class="t4y-payment" aria-labelledby="t4y-payment-title"><div class="t4y-pay-heading"><div><span class="t4y-pay-kicker">'.e(tr('CHECKOUT')).'</span><h3 id="t4y-payment-title">'.e(tr($free?'Confirm your tickets':'Choose your payment method')).'</h3></div><div class="t4y-pay-total"><span>'.e(tr('Total payable')).'</span><strong>'.money($order['grand_total']).'</strong></div></div>';
 if(!$free)echo '<p class="t4y-pay-notice">'.e(tr('Payment simulation. Use supplied demo identities only. Do not enter real personal or financial details.')).'</p>';
 if($order['status']==='failed')echo '<p class="alert alert-warning" role="status">'.e(tr('Your last payment failed. Choose a method and try again before the reservation expires.')).'</p>';
 echo '<p class="t4y-pay-timer" data-t4y-hold="'.max(0,strtotime($order['hold_expires_at'])-time()).'">'.e(tr('Reservation expires at')).' <strong>'.e($order['hold_expires_at']).' MYT</strong> <span data-t4y-countdown aria-live="polite"></span></p>';
 startForm('pay',['order_id'=>$order['id'],'attempt_key'=>token(16),'checkout_version'=>$version]);
 if($free){echo '<input type="hidden" name="method" value="free"><input type="hidden" name="outcome" value="success"><p>'.e(tr('No payment is required. Confirm to receive your tickets.')).'</p><button class="btn btn-primary t4y-pay-submit" data-t4y-submit>'.e(tr('Confirm free booking')).'</button>';}
 else{
  echo '<ol class="t4y-checkout-steps" aria-label="'.e(tr('Booking progress')).'"><li data-t4y-step="method" aria-current="step">1. '.e(tr('Payment method')).'</li><li data-t4y-step="details">2. '.e(tr('Payment authorisation')).'</li></ol><p class="small text-muted">'.e(bookingNavigationText('Payment details are kept when you change methods or review this page. After saving a booking change, enter your demo details again.')).'</p>';
  echo '<div data-t4y-selection><fieldset class="t4y-pay-methods"><legend class="visually-hidden">'.e(tr('Payment method')).'</legend>';
  foreach(bookingPaymentOptions() as $key=>$option){
   echo '<div class="t4y-pay-option" data-t4y-method="'.e($key).'"><label class="t4y-pay-choice"><input type="radio" name="method" value="'.e($key).'" required><span class="t4y-pay-icon">'.bookingPaymentIcon($option['icon']).'</span><span><strong>'.e(tr($option['label'])).'</strong><small>'.e(tr($option['hint'])).'</small></span></label></div>';
  }
  echo '</fieldset><button class="btn btn-primary t4y-pay-submit" type="button" data-t4y-proceed>'.e(tr('Proceed to payment')).'</button></div>';
  echo '<section class="t4y-pay-stage" data-t4y-stage hidden aria-labelledby="t4y-stage-title"><h4 id="t4y-stage-title" tabindex="-1">'.e(tr('Payment authorisation')).'</h4><button class="btn btn-outline-secondary t4y-pay-back" type="button" data-t4y-back aria-label="'.e(bookingNavigationText('Back to payment method')).'">← '.e(bookingNavigationText('Back to payment method')).'</button>';
  foreach(bookingPaymentOptions() as $key=>$option){
   echo '<div class="t4y-pay-details" data-t4y-provider-panel="'.e($key).'" hidden><h5>'.e(tr($option['label'])).'</h5>';
   if($option['providers']){echo '<label for="t4y-provider-'.e($key).'">'.e(tr($option['hint'])).'</label><select disabled class="form-select" id="t4y-provider-'.e($key).'" name="provider['.e($key).']"><option value="">'.e(tr('Select an option')).'</option>';foreach($option['providers'] as $id=>$name)echo '<option value="'.e($id).'">'.e($name).'</option>';echo '</select>';}
   if($key==='duitnow_qr'){
    echo '<p class="t4y-pay-qr"><canvas class="t4y-demo-qr" data-t4y-qr-canvas width="232" height="232" role="img" aria-label="'.e(tr('Sample QR containing demo text only, not a payment request')).'" hidden></canvas><span>'.e(tr('Non-payable demonstration QR. Do not scan with a banking app.')).'</span><strong>'.e(tr('Payment amount')).': '.$amount.'</strong><span>'.e(tr('QR validity')).' · <strong data-t4y-qr-countdown>--:--</strong></span><span data-t4y-qr-status role="status" data-loading="'.e(tr('Generating demonstration QR…')).'" data-error="'.e(tr('QR unavailable. Refresh QR to try again.')).'"></span><button class="btn btn-outline-secondary" type="button" data-t4y-qr-refresh>'.e(tr('Refresh QR')).'</button></p><input type="hidden" name="demo_qr_token" data-t4y-qr-token disabled>';
   }else{
    echo '<label for="t4y-demo-name-'.e($key).'">'.e(tr('Full name')).'</label><input disabled required class="form-control" id="t4y-demo-name-'.e($key).'" name="demo_identity['.e($key).'][name]" type="text" maxlength="64" pattern="[A-Za-z ]{1,64}" autocomplete="off" spellcheck="false">';
   }
   $label=match($key){'fpx'=>'Account ID','card'=>'Card ID','ewallet'=>'Mobile ID (10–11 digits)','duitnow_qr'=>'Transfer reference'};
   $pattern=match($key){'fpx'=>'FPX\\-[0-9]{3}\\-[0-9]{3}','card'=>'(?:VISA|MC)\\-[0-9]{4}','ewallet'=>'000[0-9]{7,8}','duitnow_qr'=>'QR\\-[0-9]{4}\\-[0-9]{3}'};
   echo '<label for="t4y-demo-id-'.e($key).'">'.e(tr($label)).'</label><input disabled required class="form-control" id="t4y-demo-id-'.e($key).'" name="demo_identity['.e($key).'][id]" type="text" maxlength="'.($key==='ewallet'?11:32).'" pattern="'.e($pattern).'" autocomplete="off" spellcheck="false"'.($key==='ewallet'?' inputmode="numeric" minlength="10"':'').'>';
   echo '</div>';
  }
  echo '<button class="btn btn-primary t4y-pay-submit" data-t4y-submit data-t4y-pay-label="'.e(tr('Pay')).' '.e($amount).'" data-t4y-qr-label="'.e(tr('Confirm payment')).'" type="submit" disabled>'.e(tr('Pay')).' '.$amount.'</button></section>';
 }
 echo '</form>';if(!$free)echo '<script src="assets/booking-demo-qr-encoder.js"></script>';echo '<script src="assets/booking-payment.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-payment.js')).'" defer></script></section>';
}
