<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');

$customerBookingUser=['id'=>9,'full_name'=>'Test Customer','email'=>'customer@example.test','roles'=>['customer'],'verified_at'=>null,'force_password_change'=>0];
$bookingViewMode='event';
$privateBookingEvent=false;
$bookingEventQuery='';
$bookingOrder=[];
$bookingItems=[];
$bookingSession=['id'=>51,'event_id'=>5,'venue_id'=>2,'label'=>'Morning session','session_venue'=>'Kinabatangan I','session_level'=>2,'start_at'=>'2027-02-01 10:00:00','end_at'=>'2027-02-01 12:00:00','status'=>'scheduled','capacity'=>80];
$bookingSessionInfo=['id'=>51,'event_id'=>5,'event_status'=>'published','status'=>'scheduled','start_at'=>'2027-02-01 10:00:00','sales_start'=>'2026-01-01 00:00:00','sales_end'=>'2027-01-31 23:59:59','max_per_order'=>4,'hold_minutes'=>10,'fee_per_ticket'=>'2.00','category_tag'=>'Community'];
$bookingRewardProgram=null;
$bookingRewardBalance=0;

function user():?array{return $GLOBALS['customerBookingUser'];}
function isAdmin():bool{return false;}
function e(mixed $value):string{return htmlspecialchars((string)($value??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function b(string $value):string{return e($value);}
function tr(string $label):string{return $label;}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function cents(mixed $value):int{return (int)round((float)$value*100);}
function myr(int $value):string{return number_format($value/100,2,'.','');}
function money(mixed $value):string{return 'RM '.number_format((float)$value,2);}
function eventText(int $id,string $title,string $description):array{return [$title,$description];}
function eventIsOnSale(array $session):bool{return true;}
function sessionBookingInfo(int $sessionId):?array{return $GLOBALS['bookingSessionInfo'];}
function inventory(int $sessionId,?int $categoryId=null):array{return ['available'=>$categoryId===42?6:($categoryId===43?9:30),'issued'=>0,'held'=>0,'capacity'=>80];}
function one(string $sql,array $params=[]):?array{
 global $privateBookingEvent,$bookingEventQuery,$bookingOrder,$bookingViewMode,$bookingRewardProgram;
 if(str_contains($sql,'FROM events e JOIN venues v')){$bookingEventQuery=$sql;return $privateBookingEvent?null:['id'=>5,'title'=>'Community arts night','description'=>'A family event','venue_id'=>2,'venue_name'=>'Kinabatangan I','max_per_order'=>4,'hold_minutes'=>10,'fee_per_ticket'=>'2.00','visible_before_sales'=>1,'sales_start'=>'2026-01-01 00:00:00'];}
 if(str_contains($sql,'FROM venues WHERE id=?'))return ['id'=>2,'name'=>'Kinabatangan I','code'=>'KIN-I','status'=>'active','capacity'=>100,'parent_id'=>null];
 if(str_contains($sql,'SELECT s.venue_id,e.venue_id assigned_venue_id'))return ['venue_id'=>2,'assigned_venue_id'=>2];
 if(str_contains($sql,'JOIN payment_transactions p'))return $bookingOrder['status']==='paid'?['id'=>31,'booking_ref'=>'T4Y-OFFLINE','payment_id'=>77,'attempt_key'=>'DEMO-TXN','method'=>'fpx','provider'=>null,'amount'=>'20.00','payment_at'=>'2026-12-11 10:00:00','title'=>'Community arts night','session_label'=>'Morning session','start_at'=>$bookingOrder['start_at'],'end_at'=>$bookingOrder['end_at'],'venue_name'=>'Kinabatangan I','subtotal'=>'18.00','discount_total'=>'0.00','fee_total'=>'2.00']:null;
 if(str_contains($sql,'FROM booking_orders o JOIN event_sessions'))return $bookingViewMode==='checkout'?$bookingOrder:null;
 if(str_contains($sql,'FROM reward_programs'))return $bookingRewardProgram;
 return null;
}
function all(string $sql,array $params=[]):array{
 global $bookingSession,$bookingItems,$bookingViewMode;
 if(str_contains($sql,'FROM event_sessions s JOIN venues v'))return [$bookingSession];
 if(str_contains($sql,'FROM ticket_categories WHERE session_id=?'))return [
  ['id'=>42,'name'=>'Standard','description'=>'General admission','eligibility'=>'Open to all','type'=>'paid','price'=>'18.00'],
  ['id'=>43,'name'=>'Community pass','description'=>'No charge','eligibility'=>'Open admission','type'=>'free','price'=>'0.00'],
 ];
 if(str_contains($sql,'FROM booking_items bi JOIN ticket_categories'))return $bookingItems;
 return [];
}
function scalar(string $sql,array $params=[]):int{if(str_contains($sql,'reward_ledger')&&str_contains($sql,'SUM(points_delta)'))return $GLOBALS['bookingRewardBalance'];return 0;}
function panel(string $title):void{echo '<section><h2>'.e($title).'</h2>';}
function endPanel():void{echo '</section>';}
function tbl(array $headers,array $rows):void{echo '<table><thead><tr>';foreach($headers as $header)echo '<th>'.e($header).'</th>';echo '</tr></thead><tbody>';foreach($rows as $row){echo '<tr>';foreach($row as $cell)echo '<td>'.$cell.'</td>';echo '</tr>';}echo '</tbody></table>';}
function choices(string $key,string $label,array $options,mixed $current=null):void{echo '<label>'.e($label).'</label><select name="'.e($key).'">';foreach($options as $value=>$text)echo '<option value="'.e($value).'">'.e((string)$text).'</option>';echo '</select>';}
function field(string $key,string $label,string $type='text',mixed $value='',string $extra=''):void{echo '<label>'.e($label).'<input name="'.e($key).'" value="'.e($value).'"></label>';}
function csrfInput():string{return '<input type="hidden" name="csrf" value="offline">';}
function token(int $bytes=24):string{return str_repeat('a',$bytes*2);}
function startForm(string $action,array $hidden=[]):void{echo '<form method="post">'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'">';foreach($hidden as $key=>$value)echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';}
function endForm(string $label='Save'):void{echo '<button type="submit">'.e(tr($label)).'</button></form>';}
function postButton(string $action,string $label,string $css='',array $extra=[]):string{return '<button data-action="'.e($action).'">'.e($label).'</button>';}
function adminTaskEnabled():bool{return false;}
function adminTaskIs(string $task):bool{return true;}

require_once dirname(__DIR__).'/modules/Booking.php';
function bookingSmokeCheck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}

$_SESSION=['login_portal'=>'customer','uid'=>9];
$_GET=['page'=>'booking','event_id'=>'5'];
ob_start();bookingView();$eventView=(string)ob_get_clean();
bookingSmokeCheck(str_contains($eventView,'Community arts night')&&str_contains($eventView,'Kinabatangan I')&&str_contains($eventView,'Morning session'),'Customer sees the selected event, session and venue');
bookingSmokeCheck(str_contains($eventView,'Tickets available')&&str_contains($eventView,'6')&&str_contains($eventView,'RM 18.00')&&str_contains($eventView,'RM 2.00'),'Ticket availability and paid ticket pricing/fees are readable');
bookingSmokeCheck(str_contains($eventView,'Free admission')&&str_contains($eventView,'name="qty[42]"')&&str_contains($eventView,'name="qty[43]"')&&str_contains($eventView,'max="4"'),'Free and paid admission share accessible quantity controls and per-order limit');
bookingSmokeCheck(str_contains($eventView,'aria-label="Booking progress"')&&str_contains($eventView,'Reserve selected tickets'),'Booking selection has progress and submits through the existing reservation action');
bookingSmokeCheck(str_contains($eventView,'data-booking-selection')&&str_contains($eventView,'data-limit="4"')&&str_contains($eventView,'booking-selection.js')&&str_contains($eventView,'Select at least one ticket or a valid bundle.'),'Reservation form has scoped quantity validation and inline feedback');
bookingSmokeCheck(!str_contains($eventView,'Verify your email to reserve.')&&str_contains($eventView,'Reserve selected tickets'),'Unverified customer can reserve without an account verification prompt');
bookingSmokeCheck(str_contains($bookingEventQuery,'visible_before_sales=1 OR e.sales_start<=NOW()'),'Direct booking links respect pre-sale event visibility');

$privateBookingEvent=true;
try{ob_start();bookingView();ob_end_clean();bookingSmokeCheck(false,'Hidden pre-sale events cannot be opened through a direct booking link');}
catch(DomainException){if(ob_get_level()>0)ob_end_clean();bookingSmokeCheck(true,'Hidden pre-sale events cannot be opened through a direct booking link');}
$privateBookingEvent=false;

$bookingViewMode='checkout';
$bookingRewardProgram=['redeem_myr_per_point'=>'0.0100'];
$bookingRewardBalance=400;
$bookingOrder=['id'=>31,'user_id'=>9,'session_id'=>51,'event_id'=>5,'booking_ref'=>'T4Y-OFFLINE','status'=>'pending','subtotal'=>'18.00','discount_total'=>'0.00','fee_total'=>'2.00','grand_total'=>'20.00','discount_source'=>null,'discount_ref'=>null,'hold_expires_at'=>date('Y-m-d H:i:s',time()+600),'event_title'=>'Community arts night','session_label'=>'Morning session','start_at'=>'2027-02-01 10:00:00','end_at'=>'2027-02-01 12:00:00','venue_name'=>'Kinabatangan I','category_tag'=>'Community'];
$bookingItems=[['id'=>71,'category_id'=>42,'qty'=>1,'unit_price'=>'18.00','unit_fee'=>'2.00','category_name'=>'Standard','category_type'=>'paid']];
$_GET=['page'=>'booking','order_id'=>'31'];
ob_start();bookingView();$checkout=(string)ob_get_clean();
bookingSmokeCheck(str_contains($checkout,'Review &amp; pay')&&str_contains($checkout,'Morning session')&&str_contains($checkout,'Kinabatangan I'),'Checkout summarizes event, session, venue and current progress');
bookingSmokeCheck(str_contains($checkout,'Subtotal')&&str_contains($checkout,'Discount')&&str_contains($checkout,'Fees')&&str_contains($checkout,'Total payable'),'Checkout exposes a readable price and discount breakdown');
bookingSmokeCheck(str_contains($checkout,'Eligible offers')&&str_contains($checkout,'Best eligible discount')&&str_contains($checkout,'Available points')&&str_contains($checkout,'Redemption rate')&&str_contains($checkout,'0.01 MYR per point')&&str_contains($checkout,'Maximum redeemable points'),'Discount choices show configured loyalty details with concise rate formatting');
bookingSmokeCheck(str_contains($checkout,'type="range"')&&str_contains($checkout,'name="redeem_points"')&&str_contains($checkout,'Use maximum points')&&str_contains($checkout,'Savings preview')&&str_contains($checkout,'Remaining points')&&str_contains($checkout,'checkout-discounts.js'),'Points controls synchronize with an informational savings preview');
bookingSmokeCheck(str_contains($checkout,'data-points-controls hidden')&&str_contains($checkout,'data-code-controls hidden')&&str_contains($checkout,'data-points-number disabled')&&!str_contains($checkout,'name="discount_total"'),'Only the selected discount input is enabled and preview amounts are never submitted');
bookingSmokeCheck(str_contains($checkout,'Promo or creator code')&&str_contains($checkout,'Apply discount')&&!str_contains($checkout,'<select class="form-select" id="f_discount_choice"'),'Checkout uses selectable discount cards and a distinct apply action');
$bookingOrder['discount_source']='points';$bookingOrder['discount_ref']=50;$bookingOrder['discount_total']='1.00';$bookingOrder['grand_total']='19.00';
ob_start();bookingView();$appliedCheckout=(string)ob_get_clean();
bookingSmokeCheck(str_contains($appliedCheckout,'Remove discount')&&str_contains($appliedCheckout,'Currently selected'),'An applied reward discount can be clearly removed');
$bookingOrder['discount_source']=null;$bookingOrder['discount_ref']=null;$bookingOrder['discount_total']='0.00';$bookingOrder['grand_total']='20.00';
bookingSmokeCheck(str_contains($checkout,'Choose your payment method')&&str_contains($checkout,'Proceed to payment')&&str_contains($checkout,'Pay RM 20.00')&&str_contains($checkout,'Confirm payment'),'Paid booking offers the existing payment selection flow');

bookingSmokeCheck(str_contains($eventView,'Back to event details')&&str_contains($eventView,'?page=event_details&amp;event_id=5'),'Ticket selection has one explicit return to event details');
bookingSmokeCheck(substr_count($checkout,'Back to my bookings')===1&&str_contains($checkout,'href="?page=customer_bookings"')&&str_contains($checkout,'id="booking-edit"')&&str_contains($checkout,'id="booking-payment"'),'Checkout provides one page-level return and visible editing/payment sections');
bookingSmokeCheck(!str_contains($checkout,'href="#booking-review"')&&!str_contains($checkout,'href="#booking-edit"')&&!str_contains($checkout,'href="#booking-payment"')&&!str_contains($checkout,'Back to booking')&&!str_contains($checkout,'Edit booking')&&substr_count($checkout,'Proceed to payment')===1&&substr_count($checkout,'Update booking')===1&&substr_count($checkout,'data-t4y-back')===1,'Redundant navigation removed; update, proceed and authorisation back remain');
bookingSmokeCheck(str_contains($checkout,'data-booking-editor-quantities data-limit="4"')&&str_contains($checkout,'data-unit-cents="2000"')&&str_contains($checkout,'name="qty[42]" value="1" min="0" max="4"')&&str_contains($checkout,'data-editor-minus hidden')&&str_contains($checkout,'data-editor-plus hidden')&&str_contains($checkout,'data-editor-total')&&str_contains($checkout,'booking-edit-quantity.js'),'Quantity stepper uses original posted fields, live price including fees and server-derived limits');
bookingSmokeCheck(!str_contains($appliedCheckout,'data-booking-editor-quantities'),'Discounted booking does not expose editable stepper');
bookingSmokeCheck(substr_count($appliedCheckout,'value="none"')===1,'Discount removal is available once, not duplicated in quantity editor');
$originalHold=$bookingOrder['hold_expires_at'];
$originalVersion=bookingCheckoutVersion($bookingOrder,$bookingItems);
$bookingItems[0]['qty']=2;$bookingOrder['subtotal']='36.00';$bookingOrder['fee_total']='4.00';$bookingOrder['grand_total']='40.00';
ob_start();bookingView();$updatedCheckout=(string)ob_get_clean();
bookingSmokeCheck(str_contains($updatedCheckout,'Pay RM 40.00')&&str_contains($updatedCheckout,'<strong>RM 40.00</strong>')&&str_contains($updatedCheckout,'data-subtotal-cents="3600"')&&str_contains($updatedCheckout,'data-fee-cents="400"')&&str_contains($updatedCheckout,$originalHold)&&bookingCheckoutVersion($bookingOrder,$bookingItems)!==$originalVersion,'Fresh checkout reflects saved quantities, totals, discount preview and original deadline');
$bookingItems[0]['qty']=1;$bookingOrder['subtotal']='18.00';$bookingOrder['fee_total']='2.00';$bookingOrder['grand_total']='20.00';
bookingSmokeCheck(str_contains($checkout,'data-t4y-step="method" aria-current="step"')&&str_contains($checkout,'data-t4y-step="details"'),'Payment method and authorisation steps are labelled');
bookingSmokeCheck(str_contains($appliedCheckout,'Remove the selected discount before changing ticket quantities')&&!str_contains($appliedCheckout,'name="action" value="update_booking"'),'Discounted checkout guides removal without bypassing edit restrictions');
$bookingOrder['status']='paid';
ob_start();bookingView();$confirmation=(string)ob_get_clean();
bookingSmokeCheck(str_contains($confirmation,'Payment successful!')&&str_contains($confirmation,'T4Y-OFFLINE')&&str_contains($confirmation,'View my tickets'),'Paid booking renders confirmation and ticket access');

$bookingOrder['status']='pending';$bookingOrder['grand_total']='0.00';$bookingOrder['subtotal']='0.00';$bookingOrder['fee_total']='0.00';$bookingItems=[['id'=>72,'category_id'=>43,'qty'=>1,'unit_price'=>'0.00','unit_fee'=>'0.00','category_name'=>'Community pass','category_type'=>'free']];
ob_start();bookingView();$freeCheckout=(string)ob_get_clean();
bookingSmokeCheck(str_contains($freeCheckout,'No payment is required')&&str_contains($freeCheckout,'Confirm free booking')&&!str_contains($freeCheckout,'Payment method'),'Free admission confirms without requesting a payment method');

bookingSmokeCheck(substr_count($checkout,'data-t4y-provider-panel=')===4&&str_contains($checkout,'data-t4y-stage hidden')&&!str_contains($checkout,'Test scenario code')&&!str_contains($checkout,'simulation_scenario')&&!str_contains($checkout,'TEST-CUSTOMER')&&!str_contains($checkout,'TEST-CARD')&&!str_contains($checkout,'TEST-PHONE-001'),'Separate method-specific authorisation stage without displayed test codes');
bookingSmokeCheck(str_contains($checkout,'Full name')&&str_contains($checkout,'Account ID')&&str_contains($checkout,'Card ID')&&str_contains($checkout,'Mobile ID (10–11 digits)')&&str_contains($checkout,'Transfer reference')&&!str_contains($checkout,'Demo name'),'Method-specific manual demo identity fields');
bookingSmokeCheck(substr_count($checkout,'name="demo_identity[')===7&&!str_contains($checkout,'name="verification[')&&!str_contains($checkout,'name="profile[')&&!str_contains($checkout,'data-t4y-outcome'),'No client result or profile selection');
bookingSmokeCheck(!str_contains($checkout,'FPX-122-333')&&!str_contains($checkout,'VISA-4821')&&!str_contains($checkout,'0001234567')&&!str_contains($checkout,'QR-2026-001')&&!str_contains($checkout,'Ariff Ariffin Muhammad Ali')&&!str_contains($checkout,'Shelly Wendler'),'Demo answers not rendered');
bookingSmokeCheck(str_contains($checkout,'Use supplied demo identities only')&&str_contains($checkout,'Do not enter real personal or financial details')&&str_contains($checkout,'pattern="000[0-9]{7,8}"'),'Explicit simulation notice and restricted mobile format');
bookingSmokeCheck(!str_contains($checkout,'name="password"')&&!str_contains($checkout,'name="pin"')&&!str_contains($checkout,'name="card_number"')&&!str_contains($checkout,'name="cvv"')&&!str_contains($checkout,'name="phone"'),'No real financial credential inputs');
bookingSmokeCheck(!str_contains($freeCheckout,'data-t4y-stage'),'Free booking has no authorisation panel');

bookingSmokeCheck(str_contains($checkout,'data-t4y-proceed')&&str_contains($checkout,'data-t4y-submit')&&str_contains($checkout,'type="submit" disabled')&&!str_contains($checkout,'Testing options')&&str_contains($checkout,'Back to payment method'),'Paid checkout requires a separate stage and hides developer controls');

bookingSmokeCheck(str_contains($checkout,'data-t4y-qr-canvas')&&str_contains($checkout,'data-t4y-qr-refresh')&&str_contains($checkout,'data-t4y-qr-countdown')&&str_contains($checkout,'name="demo_qr_token"')&&str_contains($checkout,'Non-payable demonstration QR')&&!str_contains($freeCheckout,'data-t4y-qr-refresh'),'Dynamic non-payable QR controls only on paid checkout');

bookingSmokeCheck(str_contains($checkout,'<dialog class="t4y-confirm-dialog"')&&str_contains($checkout,'Yes, confirm')&&str_contains($checkout,'data-t4y-confirm-cancel')&&!str_contains($freeCheckout,'data-t4y-confirm'),'Paid checkout renders simple native confirmation; free bookings remain direct');
bookingSmokeCheck(str_contains($confirmation,'DEMO-TXN')&&str_contains($confirmation,'document=receipt_pass')&&!str_contains($confirmation,'View my bookings')&&!str_contains($confirmation,'Remaining admissions'),'Receipt has payment reference, combined printable link and no duplicate booking action or counters');
bookingSmokeCheck(str_contains($checkout,'data-es-qr-enlarge')&&str_contains($checkout,'es-payment-qr-frame')&&str_contains($checkout,'assets/brand/eventsphere-mark.svg')&&str_contains($checkout,'booking-qr-viewer.js')&&!str_contains($freeCheckout,'data-es-qr-enlarge'),'Branded QR viewer is rendered only for paid checkout');

bookingSmokeCheck(str_contains($checkout,'data-t4y-result="failed" hidden')&&str_contains($checkout,'Payment unsuccessful')&&str_contains($checkout,'Check payment status')&&str_contains($checkout,'data-t4y-retry')&&!str_contains($confirmation,'data-t4y-results'),'Checkout provides dedicated retry and verification states; paid receipt is separate');
$bookingOrder['status']='failed';$bookingOrder['grand_total']='20.00';$bookingOrder['subtotal']='18.00';$bookingOrder['fee_total']='2.00';
ob_start();bookingView();$failedCheckout=(string)ob_get_clean();
bookingSmokeCheck(str_contains($failedCheckout,'data-initial-state="failed"')&&str_contains($failedCheckout,'data-t4y-result="failed"')&&str_contains($failedCheckout,'Change payment method'),'Reloaded failed booking has a dedicated recovery state');
$bookingOrder['hold_expires_at']=date('Y-m-d H:i:s',time()-1);
ob_start();bookingView();$expiredCheckout=(string)ob_get_clean();
bookingSmokeCheck(str_contains($expiredCheckout,'Reservation expired')&&str_contains($expiredCheckout,'Book again')&&str_contains($expiredCheckout,'?page=booking&amp;event_id=5')&&!str_contains($expiredCheckout,'data-t4y-submit')&&!str_contains($expiredCheckout,'data-es-qr-enlarge'),'Expired booking has a new-booking link and no payment or admission controls');
