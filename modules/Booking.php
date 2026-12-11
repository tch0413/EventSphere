<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/search.php';
require_once dirname(__DIR__).'/app/demo_email_policy.php';
require_once dirname(__DIR__).'/app/venue_booking_policy.php';
require_once dirname(__DIR__).'/features/BundleOffers.php';
require_once dirname(__DIR__).'/features/EarlyBird.php';
require_once dirname(__DIR__).'/features/RewardLedger.php';
require_once __DIR__.'/BookingPayment.php';
function bookingText(string $message): string {return function_exists('tr')?tr($message):$message;}
function proportionalDiscounts(array $prices,int $discount): array {
 $subtotal=array_sum($prices);must($discount>=0&&$discount<=$subtotal,'Invalid allocated discount.');
 if(!$subtotal)return array_fill(0,count($prices),0);
 $result=[];$remainders=[];
 foreach($prices as $i=>$price){$exact=$discount*$price/$subtotal;$result[$i]=(int)floor($exact);$remainders[$i]=$exact-$result[$i];}
 $remaining=$discount-array_sum($result);arsort($remainders,SORT_NUMERIC);
 foreach(array_keys($remainders) as $i){if($remaining--<=0)break;$result[$i]++;}
 ksort($result);return array_values($result);
}
function bookingPromotionDiscountCents(array $promotion,int $eligibleSpend): int {
 must($eligibleSpend>0,'Promotions require an eligible paid ticket subtotal.');
 must(cents($promotion['minimum_spend']??'0')<=$eligibleSpend,'Promotion minimum spend not met.');
 if($promotion['type']==='percentage'){
  $percent=(float)$promotion['value'];
  must($percent>=1&&$percent<=10,'Campaign percentage is outside the permitted 1–10% range.');
  if(($promotion['campaign_category']??'')==='creator')must($percent>=3&&$percent<=5,'Creator campaign percentage is outside the permitted 3–5% range.');
  if(($promotion['campaign_category']??'')==='early_bird')must($percent>=5&&$percent<=10,'Early Bird campaign percentage is outside the permitted 5–10% range.');
  $discount=(int)round($eligibleSpend*$percent/100,0,PHP_ROUND_HALF_UP);
 }else{
  must($promotion['type']==='fixed','Invalid campaign discount type.');
  $discount=cents($promotion['value']);
 }
 if(($promotion['maximum_discount']??null)!==null)$discount=min($discount,cents($promotion['maximum_discount']));
 return min($eligibleSpend,max(0,$discount));
}
function bookingEventCategoryId(int $eventId): ?int {
 $id=scalar('SELECT ec.id FROM events e JOIN event_categories ec ON LOWER(TRIM(ec.name))=LOWER(TRIM(e.category_tag)) WHERE e.id=? LIMIT 1',[$eventId]);
 return $id===false||$id===null?null:(int)$id;
}
function bookingAutomaticPromotion(int $eventId,?int $eventCategoryId,int $paidSubtotal,int $userId): array {
 if(!function_exists('promotionSchemaReady')||!promotionSchemaReady()||$paidSubtotal<=0)return [null,0];
 $rows=all("SELECT * FROM promotions WHERE active=1 AND application_mode='automatic' AND starts_at<=NOW() AND ends_at>NOW() AND (event_id IS NULL OR event_id=?) AND (event_category_id IS NULL OR event_category_id=?) ORDER BY id",[$eventId,$eventCategoryId]);
 $best=null;$bestDiscount=0;
 foreach($rows as $promotion){
  if(!promotionRulesEligible($promotion,$eventId,$eventCategoryId,$paidSubtotal,time()))continue;
  if(!promotionUsesAvailable($promotion,$userId))continue;
  $discount=bookingPromotionDiscountCents($promotion,$paidSubtotal);
  if($discount>$bestDiscount){$best=$promotion;$bestDiscount=$discount;}
 }
 return [$best,$bestDiscount];
}
function bookingLoyaltySummary(int $userId,int $subtotal): array {
 $program=one('SELECT * FROM reward_programs WHERE active=1 ORDER BY id LIMIT 1');
 $balance=$program?rewardsBalance($userId):0;$rate=$program?(float)$program['redeem_myr_per_point']:0.0;$maximum=0;
 if($program&&$subtotal>0&&$balance>0&&$rate>0&&is_finite($rate)){
  $cap=intdiv($subtotal,10);$maximum=min($balance,(int)floor($cap/($rate*100)));
  while($maximum>0&&(int)round($maximum*$rate*100,0,PHP_ROUND_HALF_UP)>$cap)$maximum--;
 }
 return ['enabled'=>(bool)$program,'balance'=>$balance,'rate'=>$rate,'maximum_points'=>$maximum];
}
function bookingDiscountCandidates(array $order,array $items,int $userId,string $promoCode=''): array {
 $subtotal=cents($order['subtotal']??'0');$paidSubtotal=0;$paidQuantity=0;
 foreach($items as $item){
  $quantity=(int)$item['qty'];
  if(($item['category_type']??'')==='paid'){$paidSubtotal+=cents($item['unit_price'])*$quantity;$paidQuantity+=$quantity;}
 }
 $eventId=(int)($order['event_id']??0);$eventCategoryId=isset($order['event_category_id'])?(int)$order['event_category_id']:null;
 if($eventId<1)return [];
 $candidates=[];$seen=[];
 $add=static function(array $candidate)use(&$candidates,&$seen):void{
  if($candidate['discount']<=0)return;
  $key=$candidate['source'].':'.$candidate['ref'];
  if(isset($seen[$key])){$index=$seen[$key];$candidates[$index]['manual_code']=$candidates[$index]['manual_code']||$candidate['manual_code'];return;}
  $seen[$key]=count($candidates);$candidates[]=$candidate;
 };
 if(function_exists('promotionSchemaReady')&&promotionSchemaReady()&&$paidSubtotal>0){
  $promotions=all("SELECT * FROM promotions WHERE active=1 AND application_mode='automatic' AND starts_at<=NOW() AND ends_at>NOW() AND (event_id IS NULL OR event_id=?) AND (event_category_id IS NULL OR event_category_id=?) ORDER BY id",[$eventId,$eventCategoryId]);
  if(($order['discount_source']??null)==='promo'){
   $current=one('SELECT * FROM promotions WHERE id=?',[$order['discount_ref']]);
   if($current)$promotions[]=$current;
  }
  foreach($promotions as $promotion){
   $manual=($promotion['application_mode']??'')==='manual';
   if(!promotionRulesEligible($promotion,$eventId,$eventCategoryId,$paidSubtotal,time(),$manual)||!promotionUsesAvailable($promotion,$userId))continue;
   $discount=bookingPromotionDiscountCents($promotion,$paidSubtotal);
   $category=promotionCategoryOptions()[$promotion['campaign_category']??'']??'Promotion';
   $label=$category.' · '.(string)$promotion['label'];
   if(($promotion['campaign_category']??'')==='early_bird'&&!empty($promotion['booking_deadline']))$label.=' · book by '.$promotion['booking_deadline'].' MYT';
   $add(['choice'=>'promo:'.(int)$promotion['id'],'source'=>'promo','ref'=>(int)$promotion['id'],'discount'=>$discount,
    'label'=>$label,'confirmation_required'=>false,'manual_code'=>false]);
  }
  if($promoCode!==''){
   [$promotion,$discount]=promoByCode($promoCode,$eventId,$paidSubtotal,$userId,$eventCategoryId);
   $category=promotionCategoryOptions()[$promotion['campaign_category']??'']??'Promotion';
   $label=$category.' · '.(string)$promotion['label'];
   if(($promotion['campaign_category']??'')==='early_bird'&&!empty($promotion['booking_deadline']))$label.=' · book by '.$promotion['booking_deadline'].' MYT';
   $add(['choice'=>'promo:'.(int)$promotion['id'],'source'=>'promo','ref'=>(int)$promotion['id'],'discount'=>$discount,
    'label'=>$label,'confirmation_required'=>false,'manual_code'=>true]);
  }
 }
 if(function_exists('bundleOfferSchemaReady')&&bundleOfferSchemaReady()&&$paidSubtotal>0&&$paidQuantity>0){
  $offers=all("SELECT b.*,(SELECT COUNT(*) FROM bundle_redemptions r WHERE r.bundle_offer_id=b.id) redemption_count FROM bundle_offers b WHERE b.active=1 AND b.discount_percent IS NOT NULL AND (b.event_id IS NULL OR b.event_id=?) ORDER BY b.id",[$eventId]);
  foreach($offers as $offer){
   if(!bundleOfferEligible($offer,$eventId,$paidQuantity,$paidSubtotal,time(),(int)$offer['redemption_count']))continue;
   $discount=bundleOfferDiscountCents($offer,$paidSubtotal);
   $add(['choice'=>'bundle:'.(int)$offer['id'],'source'=>'bundle','ref'=>(int)$offer['id'],'discount'=>$discount,
    'label'=>'Bundle · '.(string)$offer['name'],'confirmation_required'=>false,'manual_code'=>false]);
  }
 }
 $bundleSql=bundleOfferSchemaReady()
  ?"SELECT id,name,price FROM bundle_offers WHERE session_id=? AND active=1 AND discount_percent IS NULL"
  :"SELECT id,name,price FROM bundle_offers WHERE session_id=? AND active=1";
 foreach(all($bundleSql,[(int)$order['session_id']]) as $offer){
  if(!bookingFixedBundleMatchesItems((int)$offer['id'],$items))continue;
  $discount=$subtotal-cents($offer['price']);
  $add(['choice'=>'bundle:'.(int)$offer['id'],'source'=>'bundle','ref'=>(int)$offer['id'],'discount'=>$discount,
   'label'=>'Fixed bundle · '.(string)$offer['name'],'confirmation_required'=>false,'manual_code'=>false]);
 }
 $loyalty=bookingLoyaltySummary($userId,$subtotal);
 if($loyalty['maximum_points']>0){
  $maxPoints=$loyalty['maximum_points'];$rate=$loyalty['rate'];
  $discount=rewardPointsDiscountCents($maxPoints,$rate,$subtotal);
  $add(['choice'=>'points','source'=>'points','ref'=>$maxPoints,'discount'=>$discount,'points'=>$maxPoints,'rate'=>$rate,
   'label'=>'Loyalty points · up to '.$maxPoints.' points','confirmation_required'=>true,'manual_code'=>false]);
 }
 usort($candidates,static fn(array $a,array $b):int=>$b['discount']<=>$a['discount']);
 return $candidates;
}
function bookingBestDiscount(array $candidates): ?array {
 $best=null;
 foreach($candidates as $candidate)if($candidate['discount']>0&&($best===null||$candidate['discount']>$best['discount']))$best=$candidate;
 return $best;
}
function bookingFixedBundleMatchesItems(int $bundleId,array $items): bool {
 $configured=[];
 foreach(all('SELECT category_id,qty FROM bundle_components WHERE bundle_id=?',[$bundleId]) as $component)$configured[(int)$component['category_id']]=(int)$component['qty'];
 $held=[];
 foreach($items as $item)$held[(int)$item['category_id']]=(int)$item['qty'];
 ksort($configured);ksort($held);
 return $configured!==[]&&$configured===$held;
}
function bookingFixedBundleDiscountCents(array $bundle,array $items,int $subtotal): int {
 must((int)($bundle['active']??0)===1&&$subtotal>=0,'Bundle offer is no longer available.');
 must(bookingFixedBundleMatchesItems((int)$bundle['id'],$items),'Bundle contents changed after reservation. Create a new booking.');
 $price=cents($bundle['price']??'0');
 must($price<=$subtotal,'Bundle price cannot exceed regular category subtotal.');
 return $subtotal-$price;
}
function promoByCode(string $code,int $eventId,int $subtotal,?int $userId=null,?int $eventCategoryId=null): array {
 if(function_exists('promotionSchemaReady')&&promotionSchemaReady()){
  must($userId!==null,'Customer identity is required for promotion validation.');
  $digest=promotionCodeHash($code);
  $p=one("SELECT * FROM promotions WHERE code_hash=? AND active=1 AND starts_at<=NOW() AND ends_at>NOW() AND (event_id IS NULL OR event_id=?) AND (event_category_id IS NULL OR event_category_id=?)",[$digest,$eventId,$eventCategoryId]);
  must((bool)$p&&promotionRulesEligible($p,$eventId,$eventCategoryId,$subtotal,time(),true),bookingText('This code is invalid, expired or unavailable for this booking.'));
  must(promotionUsesAvailable($p,$userId),bookingText('This promotion has reached its redemption limit.'));
  return [$p,bookingPromotionDiscountCents($p,$subtotal)];
 }
 $digest=hash_hmac('sha256',strtoupper(trim($code)),secret());
 $p=one("SELECT * FROM promotions WHERE code_hash=? AND active=1 AND starts_at<=NOW() AND ends_at>NOW() AND (event_id IS NULL OR event_id=?)",[$digest,$eventId]);
 must((bool)$p,bookingText('This code is invalid, expired or unavailable for this booking.'));
 $used=(int)scalar('SELECT COUNT(*) FROM promo_redemptions WHERE promotion_id=?',[$p['id']]);must($used<(int)$p['max_uses'],bookingText('This promotion has reached its redemption limit.'));
 $d=$p['type']==='percentage'?(int)round($subtotal*(float)$p['value']/100,0,PHP_ROUND_HALF_UP):cents($p['value']);
 return [$p,min($subtotal,$d)];
}
/** A reservation selection error can be shown on the original booking page. */
class BookingSelectionException extends DomainException {}
/** Validate category quantities without accepting malformed or duplicate IDs. */
function bookingQuantities(mixed $input): array {
 must(is_array($input),'Invalid ticket quantities.');
 $out=[];
 foreach($input as $id=>$qty){
  must(ctype_digit((string)$id)&&(int)$id>0&&!array_key_exists((int)$id,$out),'Invalid category identifier.');
  $v=is_scalar($qty)?filter_var($qty,FILTER_VALIDATE_INT):false;
  must($v!==false&&$v>=0&&$v<=100,'Invalid ticket quantity.');
  $out[(int)$id]=(int)$v;
 }
 ksort($out);return $out;
}
/** A stable checkout fingerprint invalidates stale payment forms after a quantity change. */
function bookingCheckoutVersion(array $order,array $items): string {
 $lines=[];foreach($items as $item)$lines[]=[(int)$item['id'],(int)$item['category_id'],(int)$item['qty'],cents($item['unit_price']),cents($item['unit_fee'])];
 usort($lines,fn($a,$b)=>$a[0]<=>$b[0]);
 return hash('sha256',json_encode([(int)$order['id'],cents($order['grand_total']),cents($order['discount_total']),$order['discount_source']??null,$order['discount_ref']??null,$order['hold_expires_at'],$lines],JSON_THROW_ON_ERROR));
}
function bookingEditable(array $o,int $attempts,int $now): bool {
 return $o['status']==='pending'&&strtotime($o['hold_expires_at'])>$now&&$attempts===0&&empty($o['discount_source'])&&cents($o['discount_total'])===0;
}
/** Recalculate using the original price/fee snapshots; inventory includes this order's current hold. */
function bookingRevision(array $items,array $requested,array $available,int $sessionAvailable,int $limit): array {
 $byCategory=[];$oldTotal=0;$subtotal=0;$fee=0;$qtyTotal=0;
 foreach($items as $item){$byCategory[(int)$item['category_id']]=$item;$oldTotal+=(int)$item['qty'];}
 must(count($requested)===count($byCategory)&&!array_diff_key($requested,$byCategory),'Edit the original categories only.');
 foreach($requested as $cat=>$qty){
  $item=$byCategory[$cat];
  must($qty<=($available[$cat]??0)+(int)$item['qty'],'Not enough tickets available in category '.$cat.'.');
  $qtyTotal+=$qty;$subtotal+=cents($item['unit_price'])*$qty;$fee+=cents($item['unit_fee'])*$qty;
 }
 must($qtyTotal>=1&&$qtyTotal<=$limit,'Quantity must be within the per-order limit.');
 must($qtyTotal<=$sessionAvailable+$oldTotal,'Session has insufficient available tickets.');
 return ['subtotal'=>$subtotal,'fee'=>$fee,'total'=>$subtotal+$fee,'qty'=>$qtyTotal];
}
/** Reservation holds and account closure serialize on the same user row. */
function bookingLockPurchaser(int $id): void {
 $current=one('SELECT * FROM users WHERE id=? FOR UPDATE',[$id]);
 must($current&&$current['status']==='active'&&!(int)$current['force_password_change'],'Your account is no longer eligible to reserve tickets. Sign in again or contact support.');
 $key=$_SESSION['login_key']??null;
 must((int)($_SESSION['uid']??0)===$id&&is_string($key)&&$key!==''&&hash_equals((string)($current['current_session_hash']??''),hash('sha256',$key)),'Your sign-in session changed. Sign in again before reserving tickets.');
 must((bool)one("SELECT user_id FROM user_roles WHERE user_id=? AND role='customer' FOR UPDATE",[$id]),'Customer role required. Sign in with an eligible account.');
}
function bookingHandle(): void {
 $a=(string)($_POST['action']??'');$page=(string)($_GET['page']??'');
 if($page==='transfer'&&isset($_GET['token'])){
  $raw=(string)$_GET['token'];$guestToken=tx(function()use($raw){
   $tr=one('SELECT * FROM ticket_transfers WHERE token_hash=? AND accepted_at IS NULL AND expires_at>NOW() FOR UPDATE',[hash('sha256',$raw)]);
   must((bool)$tr,'Transfer link expired or already used.');
   $t=one('SELECT * FROM tickets WHERE id=? FOR UPDATE',[$tr['ticket_id']]);must((bool)$t && $t['status']==='valid' && !$t['checked_in_at'],'Ticket is no longer transferable.');
   $s=one('SELECT s.start_at,e.transfers_enabled,e.status FROM booking_items bi JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE bi.id=?',[$t['booking_item_id']]);
   must($s&&$s['transfers_enabled']&&$s['status']==='published'&&strtotime($s['start_at'])>time(),'Event transfer cutoff has passed.');
   q('UPDATE tickets SET token_nonce=?,holder_email=?,ticket_code=? WHERE id=?',[token(16),$tr['recipient_email'],'TK-'.strtoupper(substr(token(9),0,16)),$t['id']]);
   q('UPDATE guest_ticket_access SET expires_at=NOW() WHERE ticket_id=? AND expires_at>NOW()',[$t['id']]);
   q('UPDATE ticket_transfers SET accepted_at=NOW() WHERE id=?',[$tr['id']]);
   $guest=token(24);q('INSERT INTO guest_ticket_access(ticket_id,token_hash,expires_at) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 120 DAY))',[$t['id'],hash('sha256',$guest)]);
   externalMail($tr['recipient_email'],APP_NAME.' ticket transfer accepted','Your ticket: '.mailLink('guest',$guest));
   $owner=one('SELECT o.user_id FROM booking_items bi JOIN booking_orders o ON o.id=bi.order_id WHERE bi.id=?',[$t['booking_item_id']]);if($owner)notify((int)$owner['user_id'],'Official ticket transfer accepted','Ticket '.$t['ticket_code'].' transferred successfully. Its old QR payload and manual admission code have been invalidated; the original purchaser remains responsible for applicable refunds.');
   audit('ticket_transfer_accepted','tickets',(int)$t['id']);return $guest;
  });message('Ticket transfer accepted; former QR invalidated. Guest-access link queued by email.');go('guest',['token'=>$guestToken]);
 }
 if($a==='comp_issue'){
  requireRole('admin','organiser');$catId=positive('category_id');$uid=positive('recipient_id');$qty=positive('qty',100);
  $eventId=tx(function()use($catId,$uid,$qty){
   $c=one("SELECT c.*,s.event_id,s.capacity,s.status session_status,e.max_per_order FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id JOIN events e ON e.id=s.event_id WHERE c.id=? AND c.type='complimentary' AND c.status='active'",[$catId]);
   must((bool)$c && $c['session_status']==='scheduled' && $qty<=(int)$c['max_per_order'],'Invalid complimentary allocation or order maximum.');
   must(eventAllowed((int)$c['event_id'],'operate'),'You do not have permission to issue tickets for this event.');
   one('SELECT id FROM event_sessions WHERE id=? FOR UPDATE',[$c['session_id']]);must(venueSessionBookingAllowed((int)$c['session_id']),venueBookingMessage());
   $recipient=one("SELECT u.* FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='customer' WHERE u.id=? AND u.status='active'",[$uid]);must((bool)$recipient&&emailActionAllowed($recipient),'Recipient must be an eligible active '.APP_NAME.' customer.');
   must($qty<=inventory((int)$c['session_id'],(int)$catId)['available'],'Complimentary allocation exhausted.');
   $ref='COMP-'.strtoupper(substr(token(9),0,16));
   q("INSERT INTO booking_orders(booking_ref,user_id,session_id,status,hold_expires_at,paid_at) VALUES(?,?,?,'paid',NOW(),NOW())",[$ref,$uid,$c['session_id']]);
   $oid=(int)db()->lastInsertId();
   q('INSERT INTO booking_items(order_id,category_id,qty,unit_price,unit_fee) VALUES(?,?,?,0,0)',[$oid,$catId,$qty]);$item=(int)db()->lastInsertId();
   for($i=0;$i<$qty;$i++)q('INSERT INTO tickets(booking_item_id,ticket_code,token_nonce,holder_email) VALUES(?,?,?,?)',[$item,'TK-'.strtoupper(substr(token(9),0,16)),token(16),$recipient['email']]);
   q("INSERT INTO payment_transactions(order_id,attempt_key,method,status,amount) VALUES(?,?,'free','success',0)",[$oid,'complimentary-'.$oid]);
   notify($uid,'Complimentary SICC tickets issued','Authorised complimentary tickets were issued under '.$ref.'. View your dashboard.');audit('complimentary_issue','booking_orders',$oid);
   return (int)$c['event_id'];
  });message('Complimentary entitlement issued without payment and counted against capacity.');go('booking',['task'=>'complimentary','event_id'=>$eventId]);
 }
 if($a==='reserve'){
  $u=requireLogin();must(in_array('customer',$u['roles'],true),'Customer role required.');
  $sessionId=positive('session_id');
  $returnEventId=0;
  try{tx(function()use($u,$sessionId,&$returnEventId){
   $s=one('SELECT * FROM event_sessions WHERE id=? FOR UPDATE',[$sessionId]);must((bool)$s,'Unknown session.');
   bookingLockPurchaser((int)$u['id']);
   must(venueSessionBookingAllowed($sessionId),venueBookingMessage());
   $info=sessionBookingInfo($sessionId);must($info && eventIsOnSale($info),'Sales are not open for this published session.');
   $returnEventId=(int)$info['event_id'];
   try{$quantities=array_filter(bookingQuantities($_POST['qty']??[]));}
   catch(DomainException $e){throw new BookingSelectionException('Enter valid non-negative whole ticket quantities.',0,$e);}
   $bundleId=isset($_POST['bundle_id'])?nonnegative('bundle_id'):0;$promoCode=optional('promo_code',100);$points=isset($_POST['redeem_points'])?nonnegative('redeem_points'):0;
   must($points>=0,'Negative points not permitted.');
   must(($bundleId?1:0)+($promoCode!==''?1:0)+($points>0?1:0)<=1,'Only one discount type (bundle, promo or points) may apply.');
   $bundle=null;if($bundleId){$bundle=one('SELECT * FROM bundle_offers WHERE id=? AND session_id=? AND active=1',[$bundleId,$sessionId]);must((bool)$bundle,'Bundle unavailable.');$quantities=[];foreach(all('SELECT category_id,qty FROM bundle_components WHERE bundle_id=?',[$bundleId]) as $component)$quantities[(int)$component['category_id']]=(int)$component['qty'];}
   $totalQty=array_sum($quantities);
   if($totalQty<1)throw new BookingSelectionException('Select at least one ticket or a valid bundle.');
   if($totalQty>(int)$info['max_per_order'])throw new BookingSelectionException('The selected quantity exceeds the booking limit.');
   ksort($quantities);$cats=[];$subtotal=0;$paidSubtotal=0;$paidQuantity=0;$fee=0;
   foreach($quantities as $id=>$qty){
    $c=one("SELECT * FROM ticket_categories WHERE id=? AND session_id=? AND status='active' FOR UPDATE",[$id,$sessionId]);
    must((bool)$c && $c['type']!=='complimentary','Ticket category unavailable for public checkout.');
    must($qty<=inventory($sessionId,$id)['available'],'Not enough tickets available in category '.$c['name'].'.');
    $cats[$id]=$c;$subtotal+=cents($c['price'])*$qty;if($c['type']==='paid'){$paidSubtotal+=cents($c['price'])*$qty;$paidQuantity+=$qty;}
    if($c['type']==='paid')$fee+=cents($info['fee_per_ticket'])*$qty;
   }
   must($totalQty<=inventory($sessionId)['available'],'Session has insufficient available tickets.');
   $discount=0;$discountSource=null;$discountRef=null;
   if($bundle){$price=cents($bundle['price']);must($price<=$subtotal,'Bundle price cannot exceed regular category subtotal.');$discount=$subtotal-$price;$discountSource='bundle';$discountRef=$bundleId;}
   elseif($promoCode!==''){
    $eventCategoryId=function_exists('promotionSchemaReady')&&promotionSchemaReady()?bookingEventCategoryId((int)$info['event_id']):null;
    $pr=promoByCode($promoCode,(int)$info['event_id'],$paidSubtotal,(int)$u['id'],$eventCategoryId);$discount=$pr[1];$discountSource='promo';$discountRef=(int)$pr[0]['id'];
   }
   elseif($points>0){$program=one('SELECT * FROM reward_programs WHERE active=1 ORDER BY id LIMIT 1');must((bool)$program,'Rewards not enabled');must(rewardsBalance((int)$u['id'])>=$points,'Insufficient loyalty points.');$discount=rewardPointsDiscountCents($points,(float)$program['redeem_myr_per_point'],$subtotal);$discountSource='points';$discountRef=$points;}
   else{
    $eventCategoryId=function_exists('promotionSchemaReady')&&promotionSchemaReady()?bookingEventCategoryId((int)$info['event_id']):null;
    [$automatic,$automaticDiscount]=bookingAutomaticPromotion((int)$info['event_id'],$eventCategoryId,$paidSubtotal,(int)$u['id']);
    [$bundleOffer,$bundleDiscount]=bundleAutomaticOffer((int)$info['event_id'],$paidQuantity,$paidSubtotal,time());
    if($bundleOffer&&$bundleDiscount>$automaticDiscount){$discount=$bundleDiscount;$discountSource='bundle';$discountRef=(int)$bundleOffer['id'];}
    elseif($automatic){$discount=$automaticDiscount;$discountSource='promo';$discountRef=(int)$automatic['id'];}
   }
   $total=$subtotal-$discount+$fee;
   $ref='T4Y-'.date('ymd').'-'.strtoupper(substr(token(6),0,10));
   q('INSERT INTO booking_orders(booking_ref,user_id,session_id,subtotal,discount_total,fee_total,grand_total,discount_source,discount_ref,hold_expires_at) VALUES(?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL ? MINUTE))',[$ref,$u['id'],$sessionId,myr($subtotal),myr($discount),myr($fee),myr($total),$discountSource,$discountRef,(int)$info['hold_minutes']]);
   $orderId=(int)db()->lastInsertId();
   foreach($quantities as $id=>$qty){$c=$cats[$id];$policy=resolvePolicy((int)$info['event_id'],$id);
    q('INSERT INTO booking_items(order_id,category_id,qty,unit_price,unit_fee,policy_id) VALUES(?,?,?,?,?,?)',[$orderId,$id,$qty,$c['price'],$c['type']==='paid'?$info['fee_per_ticket']:'0.00',$policy['id']??null]);}
   audit('booking_reserve','booking_orders',$orderId,'session='.$sessionId.',units='.$totalQty);
   $_SESSION['reserved_order']=$orderId;
  });}catch(BookingSelectionException $e){
   if(!$returnEventId)throw $e;
   message($e->getMessage(),'warning');go('booking',['event_id'=>$returnEventId]);
  }
  message('Tickets reserved for checkout. Payment attempt must finish before the original hold expires.');go('booking',['order_id'=>(int)$_SESSION['reserved_order']]);
 }
 if($a==='select_booking_discount'){
  $u=requireLogin();$id=positive('order_id');
  $lookup=one('SELECT session_id FROM booking_orders WHERE id=? AND user_id=?',[$id,$u['id']]);must((bool)$lookup,'Booking access denied.');
  $choice='';
  tx(function()use($u,$id,$lookup,&$choice){
   one('SELECT id FROM event_sessions WHERE id=? FOR UPDATE',[$lookup['session_id']]);
   $o=one('SELECT o.*,e.id event_id,e.category_tag FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.id=? FOR UPDATE',[$id]);
   must((bool)$o&&(int)$o['user_id']===(int)$u['id'],'Booking access denied.');
   must(in_array($o['status'],['pending','failed'],true)&&strtotime($o['hold_expires_at'])>time(),'Booking is no longer available for discount selection.');
   must((int)scalar('SELECT COUNT(*) FROM payment_transactions WHERE order_id=?',[$id])===0,'Discount selection is locked after a payment attempt.');
   bookingLockPurchaser((int)$u['id']);
   $items=all('SELECT bi.*,c.type category_type FROM booking_items bi JOIN ticket_categories c ON c.id=bi.category_id WHERE bi.order_id=? ORDER BY bi.id FOR UPDATE',[$id]);
   must(hash_equals(bookingCheckoutVersion($o,$items),req('checkout_version',64)),'Booking changed. Reopen checkout before selecting a discount.');
   $o['event_category_id']=function_exists('promotionSchemaReady')&&promotionSchemaReady()?bookingEventCategoryId((int)$o['event_id']):null;
   $choice=req('discount_choice',64);$promoCode='';$candidates=[];
   if($choice==='promo_code'){
    $promoCode=optional('promo_code',100);must($promoCode!=='',bookingText('Enter a promo or creator code.'));
   }
   $candidates=bookingDiscountCandidates($o,$items,(int)$u['id'],$promoCode);
   $selected=null;
   if($choice==='promo_code'){
    foreach($candidates as $candidate)if($candidate['manual_code']){$selected=$candidate;break;}
   }elseif($choice!=='none'){
    foreach($candidates as $candidate)if($candidate['choice']===$choice){$selected=$candidate;break;}
   }
   if($choice!=='none')must((bool)$selected,bookingText('This offer is no longer available for this booking. Select another eligible discount.'));
   $discount=0;$source=null;$reference=null;
   if($selected){
    $source=$selected['source'];
    if($source==='points'){
     $points=nonnegative('redeem_points');must($points>0&&$points<=(int)$selected['points'],bookingText('Choose a positive number of points within your available balance and the 10% limit.'));
     $discount=rewardPointsDiscountCents($points,(float)$selected['rate'],cents($o['subtotal']));$reference=$points;
    }else{$discount=(int)$selected['discount'];$reference=(int)$selected['ref'];}
   }
   $total=cents($o['subtotal'])-$discount+cents($o['fee_total']);
   must($total>=0,'Discount exceeds the booking total.');
   q('UPDATE booking_orders SET discount_total=?,grand_total=?,discount_source=?,discount_ref=? WHERE id=?',[myr($discount),myr($total),$source,$reference,$id]);
   audit('booking_discount_select','booking_orders',$id,$source??'none');
  });
  message(bookingText($choice==='none'?'Discount removed.':'Discount applied. Eligibility, points balance and savings will be checked again before payment.'));go('booking',['order_id'=>$id]);
 }
 if($a==='update_booking'){
  $u=requireLogin();$id=positive('order_id');$requested=bookingQuantities($_POST['qty']??[]);
  $lookup=one('SELECT session_id FROM booking_orders WHERE id=? AND user_id=?',[$id,$u['id']]);
  must((bool)$lookup,'Booking access denied.');
  tx(function()use($u,$id,$requested,$lookup){
   one('SELECT id FROM event_sessions WHERE id=? FOR UPDATE',[$lookup['session_id']]);
   $o=one('SELECT * FROM booking_orders WHERE id=? FOR UPDATE',[$id]);
   must((bool)$o&&(int)$o['user_id']===(int)$u['id'],'Booking access denied.');
   $attempts=(int)scalar('SELECT COUNT(*) FROM payment_transactions WHERE order_id=?',[$id]);
   must(bookingEditable($o,$attempts,time()),'Only an active undiscounted hold before its first payment attempt can be edited.');
   must(venueSessionBookingAllowed((int)$o['session_id']),venueBookingMessage());
   $info=sessionBookingInfo((int)$o['session_id']);must($info&&eventIsOnSale($info),'Sales are closed; cancel the hold or complete the existing checkout if permitted.');
   $items=all('SELECT * FROM booking_items WHERE order_id=? ORDER BY category_id FOR UPDATE',[$id]);
   must(hash_equals(bookingCheckoutVersion($o,$items),req('checkout_version',64)),'Booking changed. Reopen the checkout and try again.');
   $available=[];
   foreach($items as $item){
    $cat=(int)$item['category_id'];
    $c=one('SELECT status,type FROM ticket_categories WHERE id=? AND session_id=? FOR UPDATE',[$cat,$o['session_id']]);
    must($c&&$c['status']==='active'&&$c['type']!=='complimentary','A category is no longer available.');
    $available[$cat]=inventory((int)$o['session_id'],$cat)['available'];
   }
   $totals=bookingRevision($items,$requested,$available,inventory((int)$o['session_id'])['available'],(int)$info['max_per_order']);
   foreach($items as $item){
    $qty=$requested[(int)$item['category_id']];
    if($qty===0)q('DELETE FROM booking_items WHERE id=?',[$item['id']]);
    else q('UPDATE booking_items SET qty=? WHERE id=?',[$qty,$item['id']]);
   }
   q('UPDATE booking_orders SET subtotal=?,fee_total=?,grand_total=? WHERE id=?',[myr($totals['subtotal']),myr($totals['fee']),myr($totals['total']),$id]);
   audit('booking_update_unpaid','booking_orders',$id,'units='.$totals['qty']);
  });message('Booking updated. The original checkout deadline is unchanged.');go('booking',['order_id'=>$id]);
 }
 if($a==='pay'){
  $u=requireLogin();$orderId=positive('order_id');
  if(array_key_exists('demo_qr_refresh',$_POST)){
   // Same authenticated, CSRF-protected pay route; this branch performs reads only.
   must($_POST['demo_qr_refresh']==='1','Invalid QR refresh request.');
   $o=one('SELECT * FROM booking_orders WHERE id=? AND user_id=?',[$orderId,$u['id']]);
   must((bool)$o,'Unknown booking.');
   $items=all('SELECT * FROM booking_items WHERE order_id=? ORDER BY id',[$orderId]);
   $version=bookingCheckoutVersion($o,$items);
   must(hash_equals($version,req('checkout_version',64)),'Booking changed. Reopen checkout before paying.');
   $challenge=bookingIssueDemoQr($o,$version,time());
   header('Content-Type: application/json; charset=UTF-8');header('Cache-Control: no-store, private');
   echo json_encode($challenge,JSON_THROW_ON_ERROR);exit;
  }
  $key=req('attempt_key',100);
  $orderInfo=one('SELECT session_id FROM booking_orders WHERE id=? AND user_id=?',[$orderId,$u['id']]);must((bool)$orderInfo,'Unknown booking.');
  $paidRedirect=false;
  $notice=tx(function()use($u,$orderId,$key,$orderInfo,&$paidRedirect){
   one('SELECT id FROM event_sessions WHERE id=? FOR UPDATE',[$orderInfo['session_id']]);
   $o=one('SELECT * FROM booking_orders WHERE id=? FOR UPDATE',[$orderId]);must((bool)$o && (int)$o['user_id']===(int)$u['id'],'Not your booking.');
   $prior=one('SELECT * FROM payment_transactions WHERE attempt_key=?',[$key]);if($prior){must((int)$prior['order_id']===$orderId,'Attempt key belongs to another booking');$paidRedirect=$o['status']==='paid';return 'Repeated payment submission safely ignored.';}
   if($o['status']==='paid'){$paidRedirect=true;return 'Booking already paid. Tickets were not issued again.';}
   must(in_array($o['status'],['pending','failed'],true),'Booking is not awaiting payment.');
   if(strtotime($o['hold_expires_at'])<=time()){
    q("UPDATE booking_orders SET status='expired' WHERE id=?",[$orderId]);return 'Hold expired. Please reserve the tickets again.';
   }
   $priorSuccess=one("SELECT id FROM payment_transactions WHERE order_id=? AND status='success' FOR UPDATE",[$orderId]);
   must(!$priorSuccess,'A successful payment is already recorded for this booking.');
   $checkoutItems=all('SELECT * FROM booking_items WHERE order_id=? ORDER BY id',[$orderId]);
   must(hash_equals(bookingCheckoutVersion($o,$checkoutItems),req('checkout_version',64)),'Booking changed. Reopen checkout before paying.');
   $snapshotSubtotal=cents($o['subtotal']);$snapshotDiscount=cents($o['discount_total']);$snapshotFees=cents($o['fee_total']);
   must($snapshotDiscount<=$snapshotSubtotal&&cents($o['grand_total'])===$snapshotSubtotal-$snapshotDiscount+$snapshotFees,'Booking price snapshot is inconsistent.');
   $discountSource=$o['discount_source']??null;$discountRef=(int)($o['discount_ref']??0);
   must(($discountSource===null&&$discountRef===0&&$snapshotDiscount===0)||($discountSource!==null&&in_array($discountSource,['promo','bundle','points'],true)&&$discountRef>0),'Booking discount selection is inconsistent.');
   must(venueSessionBookingAllowed((int)$o['session_id']),venueBookingMessage());
   $s=sessionBookingInfo((int)$o['session_id']);must($s&&$s['event_status']==='published'&&$s['status']==='scheduled'&&strtotime($s['start_at'])>time(),'Event unavailable.');
   [$method,$provider,$result]=bookingPaymentSelection($_POST,cents($o['grand_total']));
   if($method==='duitnow_qr')bookingConsumeDemoQr($_POST,$o,bookingCheckoutVersion($o,$checkoutItems),time());
   $state=$result==='success'?'success':'failed';
   q('INSERT INTO payment_transactions(order_id,attempt_key,method,provider,status,amount) VALUES(?,?,?,?,?,?)',[$orderId,$key,$method,$provider,$state,$o['grand_total']]);
   if($state==='failed'){q("UPDATE booking_orders SET status='failed' WHERE id=?",[$orderId]);audit('payment_failed','booking_orders',$orderId);return 'Simulated payment failed; retry before original hold deadline.';}
   // Lock purchaser and any promotion to serialize reward entitlement and redemption checks.
   one('SELECT id FROM users WHERE id=? FOR UPDATE',[$u['id']]);
   $items=all('SELECT bi.*,c.type FROM booking_items bi JOIN ticket_categories c ON c.id=bi.category_id WHERE bi.order_id=? ORDER BY bi.id',[$orderId]);
   $paidSubtotal=0;foreach($items as $item)if($item['type']==='paid')$paidSubtotal+=cents($item['unit_price'])*(int)$item['qty'];
   $eventCategoryId=function_exists('promotionSchemaReady')&&promotionSchemaReady()?bookingEventCategoryId((int)$s['event_id']):null;
   $bundleOfferId=null;
   if($o['discount_source']==='bundle'){
    if(bundleOfferSchemaReady()){
     $bundleOffer=one('SELECT * FROM bundle_offers WHERE id=? AND discount_percent IS NOT NULL FOR UPDATE',[$o['discount_ref']]);
     if($bundleOffer){
      $paidQuantity=0;foreach($items as $item)if($item['type']==='paid')$paidQuantity+=(int)$item['qty'];
      $redemptions=all('SELECT id FROM bundle_redemptions WHERE bundle_offer_id=? FOR UPDATE',[$bundleOffer['id']]);
      must(bundleOfferEligible($bundleOffer,(int)$s['event_id'],$paidQuantity,$paidSubtotal,time(),count($redemptions)),'Bundle offer is no longer eligible or has reached its redemption limit.');
      must(bundleOfferDiscountCents($bundleOffer,$paidSubtotal)===cents($o['discount_total']),'Bundle offer value changed after reservation. Create a new booking.');
      $bundleOfferId=(int)$bundleOffer['id'];
     }else{
      $legacy=one('SELECT * FROM bundle_offers WHERE id=? AND session_id=? AND active=1 AND discount_percent IS NULL FOR UPDATE',[$o['discount_ref'],$o['session_id']]);
      must((bool)$legacy,'Bundle offer is no longer available.');
      must(bookingFixedBundleDiscountCents($legacy,$items,cents($o['subtotal']))===cents($o['discount_total']),'Bundle price changed after reservation. Create a new booking.');
     }
    }else{
     $legacy=one('SELECT * FROM bundle_offers WHERE id=? AND session_id=? AND active=1 FOR UPDATE',[$o['discount_ref'],$o['session_id']]);
     must((bool)$legacy,'Bundle offer is no longer available.');
     must(bookingFixedBundleDiscountCents($legacy,$items,cents($o['subtotal']))===cents($o['discount_total']),'Bundle price changed after reservation. Create a new booking.');
    }
   }
   if($o['discount_source']==='points'){
    $redeemed=(int)$o['discount_ref'];$redemptionProgram=one('SELECT * FROM reward_programs WHERE active=1 ORDER BY id LIMIT 1');
    must($redeemed>0&&(bool)$redemptionProgram&&rewardsBalance((int)$u['id'])>=$redeemed,bookingText('You no longer have enough points for this redemption. Choose fewer points or remove the discount.'));
    must(rewardPointsDiscountCents($redeemed,(float)$redemptionProgram['redeem_myr_per_point'],cents($o['subtotal']))===cents($o['discount_total']),'Loyalty redemption value changed after reservation. Create a new booking.');
   }elseif($o['discount_source']==='promo'){
    $promo=one('SELECT * FROM promotions WHERE id=? FOR UPDATE',[$o['discount_ref']]);
    must((bool)$promo&&$promo['active']&&strtotime($promo['starts_at'])<=time()&&strtotime($promo['ends_at'])>time(),'Promo no longer valid at payment confirmation.');
    if(function_exists('promotionSchemaReady')&&promotionSchemaReady()){
     must(promotionRulesEligible($promo,(int)$s['event_id'],$eventCategoryId,$paidSubtotal,time()),'Promotion eligibility changed before payment confirmation.');
     must(promotionUsesAvailable($promo,(int)$u['id']),'Promotion redemption limit reached at confirmation.');
     must(bookingPromotionDiscountCents($promo,$paidSubtotal)===cents($o['discount_total']),'Promotion value changed after reservation. Create a new booking.');
    }else must((int)scalar('SELECT COUNT(*) FROM promo_redemptions WHERE promotion_id=?',[$promo['id']])<(int)$promo['max_uses'],'Promo redemptions exhausted at confirmation.');
   }
   $prices=[];$units=[];
   foreach($items as $item)for($i=0;$i<(int)$item['qty'];$i++){$prices[]=cents($item['unit_price']);$units[]=$item;}
   $discounts=proportionalDiscounts($prices,cents($o['discount_total']));
   foreach($units as $i=>$item){
    $paid=$prices[$i]-$discounts[$i];$ticketCode='TK-'.strtoupper(substr(token(9),0,16));
    q('INSERT INTO tickets(booking_item_id,ticket_code,token_nonce,holder_email,paid_amount,fee_paid,discount_amount,policy_id,original_session_start) VALUES(?,?,?,?,?,?,?,?,?)',[$item['id'],$ticketCode,token(16),$u['email'],myr($paid),$item['unit_fee'],myr($discounts[$i]),$item['policy_id'],$s['start_at']]);
   }
   q("UPDATE booking_orders SET status='paid',paid_at=NOW() WHERE id=?",[$orderId]);
   if($o['discount_source']==='promo')q('INSERT INTO promo_redemptions(promotion_id,order_id,user_id) VALUES(?,?,?)',[$o['discount_ref'],$orderId,$u['id']]);
   if($bundleOfferId!==null)q('INSERT INTO bundle_redemptions(bundle_offer_id,order_id,user_id) VALUES(?,?,?)',[$bundleOfferId,$orderId,$u['id']]);
   if($o['discount_source']==='points')rewardsRecordDebit((int)$u['id'],(int)$o['discount_ref'],$orderId,'redeem','redeem-'.$orderId);
   $program=one('SELECT * FROM reward_programs WHERE active=1 ORDER BY id LIMIT 1');
   if($program && cents($o['grand_total'])>0){$earned=rewardEarnedPoints(cents($o['grand_total']),(float)$program['points_per_myr']);
    if($earned>0){$expiry=rewardsSchemaReady()?rewardsExpiryAt((int)($program['points_expiry_days']??0)):null;rewardsWriteLedgerEntry((int)$u['id'],$orderId,$earned,'earn','earn-'.$orderId,$expiry);}}
   notify((int)$u['id'],'Booking confirmed: '.$o['booking_ref'],'Tickets issued. Access your individual QR tickets in your '.APP_NAME.' dashboard.');
   audit('booking_paid','booking_orders',$orderId);
   $paidRedirect=true;return 'Simulated payment successful. Individual QR tickets issued.';
  });message($notice);if($paidRedirect)go('customer_tickets',['order_id'=>$orderId]);go('booking',['order_id'=>$orderId]);
 }
 if($a==='cancel_order'){
  $u=requireLogin();$id=positive('order_id');$lookup=one('SELECT session_id FROM booking_orders WHERE id=? AND user_id=?',[$id,$u['id']]);must((bool)$lookup,'Booking access denied.');tx(function()use($u,$id,$lookup){
   one('SELECT id FROM event_sessions WHERE id=? FOR UPDATE',[$lookup['session_id']]);
   $o=one('SELECT * FROM booking_orders WHERE id=? FOR UPDATE',[$id]);must((bool)$o&&(int)$o['user_id']===(int)$u['id']&&in_array($o['status'],['pending','failed'],true),'Only your unpaid hold can be cancelled.');
   $status=strtotime($o['hold_expires_at'])<=time()?'expired':'cancelled';
   q('UPDATE booking_orders SET status=? WHERE id=?',[$status,$id]);
   audit('booking_cancel_unpaid','booking_orders',$id,$status);
  });message('Unpaid hold closed and inventory released. Booking history retained.');go('booking',['order_id'=>$id]);
 }
 if($a==='transfer_request'){
  $u=requireVerified();$tid=positive('ticket_id');$email=ensureEmail(req('recipient_email'));
  tx(function()use($u,$tid,$email){
   $t=one('SELECT * FROM tickets WHERE id=? FOR UPDATE',[$tid]);must((bool)$t && isTicketOwner($tid,(int)$u['id']),'Not the purchaser of this ticket.');
   $s=one('SELECT s.start_at,s.status session_status,e.transfers_enabled,e.status event_status FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE t.id=?',[$tid]);
   must($t['status']==='valid'&&!$t['checked_in_at']&&$s['transfers_enabled']&&$s['event_status']==='published'&&$s['session_status']==='scheduled'&&strtotime($s['start_at'])>time(),'Ticket transfer not available.');
   q('UPDATE ticket_transfers SET expires_at=NOW() WHERE ticket_id=? AND accepted_at IS NULL',[$tid]);
   $raw=token();$expiration=min(strtotime($s['start_at']),time()+48*3600);
   q('INSERT INTO ticket_transfers(ticket_id,recipient_email,token_hash,expires_at) VALUES(?,?,?,?)',[$tid,$email,hash('sha256',$raw),date('Y-m-d H:i:s',$expiration)]);
   externalMail($email,'Accept '.APP_NAME.' ticket transfer','Accept the transfer using this single-use verified-email link: '.mailLink('transfer',$raw));audit('ticket_transfer_invited','tickets',$tid);
  });message('A single-use transfer acceptance email has been queued.');go('booking');
 }
}
function bookingDisplayStatus(array $order,?int $now=null): string {
 return in_array($order['status'],['pending','failed'],true)&&!empty($order['hold_expires_at'])&&strtotime($order['hold_expires_at'])<=($now??time())?'expired':$order['status'];
}
function bookingHistoryFilters(?int $userId,array $query): array {
 $where=[];$params=[];$search=is_string($query['booking_search']??null)?trim(substr($query['booking_search'],0,100)):'';
 $status=is_string($query['booking_status']??null)?$query['booking_status']:'';
 if($userId!==null){$where[]='o.user_id=?';$params[]=$userId;}
 if($search!=='')$where[]=esSearchSql(['o.booking_ref','o.id','e.title','e.id','s.label','s.id','o.status','(SELECT full_name FROM users WHERE id=o.user_id)'],$search,$params);
 $expr="CASE WHEN o.status IN ('pending','failed') AND o.hold_expires_at<=NOW() THEN 'expired' ELSE o.status END";
 if(in_array($status,['pending','failed','paid','cancelled','expired'],true)){$where[]="($expr)=?";$params[]=$status;}else $status='';
 return ['where'=>$where?' WHERE '.implode(' AND ',$where):'','params'=>$params,'search'=>$search,'status'=>$status];
}
function bookingHistoryForm(string $page,array $filters): void {
 echo '<form method="get" class="row g-2 mb-3"><input type="hidden" name="page" value="'.e($page).'"><div class="col-md-5"><label class="form-label" for="booking_search">Booking reference or event</label><input class="form-control" id="booking_search" name="booking_search" maxlength="100" value="'.e($filters['search']).'"></div><div class="col-md-4"><label class="form-label" for="booking_status">Status</label><select class="form-select" id="booking_status" name="booking_status">';
 foreach([''=>'All statuses','pending'=>'Pending','failed'=>'Failed','paid'=>'Paid','cancelled'=>'Cancelled','expired'=>'Expired'] as $v=>$label)echo '<option value="'.e($v).'"'.($filters['status']===$v?' selected':'').'>'.e($label).'</option>';
 echo '</select></div><div class="col-md-3 align-self-end"><button class="btn btn-primary">Filter</button> <a class="btn btn-outline-secondary" href="'.e(url($page)).'">Clear</a></div></form>';
}
function bookingManagementText(string $text): string {
 static $copy=[
  'Booking management'=>['ms'=>'Pengurusan tempahan','zh-CN'=>'预订管理','zh-TW'=>'預訂管理'],
  'Booking Management'=>['ms'=>'Pengurusan Tempahan','zh-CN'=>'预订管理','zh-TW'=>'預訂管理'],
  'Ticket Operations'=>['ms'=>'Operasi Tiket','zh-CN'=>'票务操作','zh-TW'=>'票務操作'],
  'Bookings'=>['ms'=>'Tempahan','zh-CN'=>'预订','zh-TW'=>'預訂'],
  'Issued tickets'=>['ms'=>'Tiket dikeluarkan','zh-CN'=>'已发行门票','zh-TW'=>'已發行門票'],
  'Ticket types'=>['ms'=>'Jenis tiket','zh-CN'=>'票种','zh-TW'=>'票種'],
  'Payment transaction details'=>['ms'=>'Butiran transaksi pembayaran','zh-CN'=>'支付交易详情','zh-TW'=>'付款交易詳情'],
  'Booking details'=>['ms'=>'Butiran tempahan','zh-CN'=>'预订详情','zh-TW'=>'預訂詳情'],
  'Loading results...'=>['ms'=>'Memuatkan hasil...','zh-CN'=>'正在加载结果...','zh-TW'=>'正在載入結果...'],
  'Event details'=>['ms'=>'Butiran acara','zh-CN'=>'活动详情','zh-TW'=>'活動詳情'],
  'Event ticket operations'=>['ms'=>'Operasi tiket acara','zh-CN'=>'活动票务操作','zh-TW'=>'活動票務操作'],
  'Payment date'=>['ms'=>'Tarikh pembayaran','zh-CN'=>'付款日期','zh-TW'=>'付款日期'],
  'Transaction date'=>['ms'=>'Tarikh transaksi','zh-CN'=>'交易日期','zh-TW'=>'交易日期'],
  'Event tickets'=>['ms'=>'Tiket acara','zh-CN'=>'活动门票','zh-TW'=>'活動門票'],
  'Event booking'=>['ms'=>'Tempahan acara','zh-CN'=>'活动预订','zh-TW'=>'活動預訂'],
  'Select an event'=>['ms'=>'Pilih acara','zh-CN'=>'选择活动','zh-TW'=>'選擇活動'],
  'Search events'=>['ms'=>'Cari acara','zh-CN'=>'搜索活动','zh-TW'=>'搜尋活動'],
  'All statuses'=>['ms'=>'Semua status','zh-CN'=>'所有状态','zh-TW'=>'所有狀態'],
  'From date'=>['ms'=>'Dari tarikh','zh-CN'=>'开始日期','zh-TW'=>'開始日期'],
  'To date'=>['ms'=>'Hingga tarikh','zh-CN'=>'结束日期','zh-TW'=>'結束日期'],
  'Apply filters'=>['ms'=>'Gunakan penapis','zh-CN'=>'应用筛选','zh-TW'=>'套用篩選'],
  'Clear'=>['ms'=>'Kosongkan','zh-CN'=>'清除','zh-TW'=>'清除'],
  'Event name'=>['ms'=>'Nama acara','zh-CN'=>'活动名称','zh-TW'=>'活動名稱'],
  'Event date'=>['ms'=>'Tarikh acara','zh-CN'=>'活动日期','zh-TW'=>'活動日期'],
  'Status'=>['ms'=>'Status','zh-CN'=>'状态','zh-TW'=>'狀態'],
  'Total bookings'=>['ms'=>'Jumlah tempahan','zh-CN'=>'预订总数','zh-TW'=>'預訂總數'],
  'Successful payments'=>['ms'=>'Pembayaran berjaya','zh-CN'=>'成功付款','zh-TW'=>'成功付款'],
  'Revenue'=>['ms'=>'Hasil','zh-CN'=>'收入','zh-TW'=>'收入'],
  'Revenue recorded'=>['ms'=>'Hasil direkodkan','zh-CN'=>'已记录收入','zh-TW'=>'已記錄收入'],
  'More details'=>['ms'=>'Maklumat lanjut','zh-CN'=>'更多详情','zh-TW'=>'更多詳情'],
  'Back to events'=>['ms'=>'Kembali ke acara','zh-CN'=>'返回活动列表','zh-TW'=>'返回活動列表'],
  'Issued tickets count'=>['ms'=>'Jumlah tiket dikeluarkan','zh-CN'=>'已发行门票数','zh-TW'=>'已發行門票數'],
  'Ticket types count'=>['ms'=>'Jenis tiket','zh-CN'=>'票种','zh-TW'=>'票種'],
  'Complimentary tickets count'=>['ms'=>'Tiket percuma','zh-CN'=>'赠票','zh-TW'=>'贈票'],
  'Open'=>['ms'=>'Buka','zh-CN'=>'打开','zh-TW'=>'開啟'],
  'No events found'=>['ms'=>'Tiada acara ditemui','zh-CN'=>'未找到活动','zh-TW'=>'未找到活動'],
  'No ticketing or payment records'=>['ms'=>'Tiada rekod tiket atau pembayaran','zh-CN'=>'暂无票务或付款记录','zh-TW'=>'暫無票務或付款記錄'],
  'Payment transactions'=>['ms'=>'Transaksi pembayaran','zh-CN'=>'支付交易','zh-TW'=>'付款交易'],
  'Search records'=>['ms'=>'Cari rekod','zh-CN'=>'搜索记录','zh-TW'=>'搜尋紀錄'],
  'Booking ID or customer'=>['ms'=>'ID tempahan atau pelanggan','zh-CN'=>'预订 ID 或客户','zh-TW'=>'預訂 ID 或客戶'],
  'Transaction or payment reference'=>['ms'=>'ID transaksi atau rujukan pembayaran','zh-CN'=>'交易或付款参考','zh-TW'=>'交易或付款參考'],
  'Booking status'=>['ms'=>'Status tempahan','zh-CN'=>'预订状态','zh-TW'=>'預訂狀態'],
  'Payment status'=>['ms'=>'Status pembayaran','zh-CN'=>'付款状态','zh-TW'=>'付款狀態'],
  'Payment method'=>['ms'=>'Kaedah pembayaran','zh-CN'=>'付款方式','zh-TW'=>'付款方式'],
  'All sessions'=>['ms'=>'Semua sesi','zh-CN'=>'所有场次','zh-TW'=>'所有場次'],
  'Session'=>['ms'=>'Sesi','zh-CN'=>'场次','zh-TW'=>'場次'],
  'Booking reference'=>['ms'=>'Rujukan tempahan','zh-CN'=>'预订编号','zh-TW'=>'預訂編號'],
  'Customer'=>['ms'=>'Pelanggan','zh-CN'=>'客户','zh-TW'=>'客戶'],
  'Total'=>['ms'=>'Jumlah','zh-CN'=>'总计','zh-TW'=>'總計'],
  'Paid at'=>['ms'=>'Tarikh dibayar','zh-CN'=>'付款时间','zh-TW'=>'付款時間'],
  'View'=>['ms'=>'Lihat','zh-CN'=>'查看','zh-TW'=>'檢視'],
  'Attempt key'=>['ms'=>'Kunci percubaan','zh-CN'=>'尝试密钥','zh-TW'=>'嘗試金鑰'],
  'Method'=>['ms'=>'Kaedah','zh-CN'=>'方式','zh-TW'=>'方式'],
  'Amount'=>['ms'=>'Amaun','zh-CN'=>'金额','zh-TW'=>'金額'],
  'Recorded at'=>['ms'=>'Direkod pada','zh-CN'=>'记录时间','zh-TW'=>'記錄時間'],
  'No booking records'=>['ms'=>'Tiada rekod tempahan','zh-CN'=>'暂无预订记录','zh-TW'=>'暫無預訂紀錄'],
  'No payment records'=>['ms'=>'Tiada rekod pembayaran','zh-CN'=>'暂无付款记录','zh-TW'=>'暫無付款紀錄'],
  'Previous'=>['ms'=>'Sebelumnya','zh-CN'=>'上一页','zh-TW'=>'上一頁'],
  'Next'=>['ms'=>'Seterusnya','zh-CN'=>'下一页','zh-TW'=>'下一頁'],
  'Complimentary tickets'=>['ms'=>'Tiket percuma','zh-CN'=>'赠票','zh-TW'=>'贈票'],
  'Ticket ID or booking ID, customer or event'=>['ms'=>'ID tiket/tempahan, pelanggan atau acara','zh-CN'=>'门票/预订编号、客户或活动','zh-TW'=>'門票/預訂編號、客戶或活動'],
  'Session ID'=>['ms'=>'ID sesi','zh-CN'=>'场次 ID','zh-TW'=>'場次 ID'],
  'Customer ID'=>['ms'=>'ID pelanggan','zh-CN'=>'客户 ID','zh-TW'=>'客戶 ID'],
  'Category ID'=>['ms'=>'ID kategori','zh-CN'=>'类别 ID','zh-TW'=>'類別 ID'],
  'Transaction ID'=>['ms'=>'ID transaksi','zh-CN'=>'交易 ID','zh-TW'=>'交易 ID'],
  'Ticket reference'=>['ms'=>'Rujukan tiket','zh-CN'=>'门票参考编号','zh-TW'=>'門票參考編號'],
  'Booking ID'=>['ms'=>'ID tempahan','zh-CN'=>'预订编号','zh-TW'=>'預訂編號'],
  'Event'=>['ms'=>'Acara','zh-CN'=>'活动','zh-TW'=>'活動'],
  'Checked in'=>['ms'=>'Daftar masuk','zh-CN'=>'已签到','zh-TW'=>'已報到'],
  'Event / Session'=>['ms'=>'Acara / Sesi','zh-CN'=>'活动／场次','zh-TW'=>'活動／場次'],
  'Category'=>['ms'=>'Kategori','zh-CN'=>'类别','zh-TW'=>'類別'],
  'Type'=>['ms'=>'Jenis','zh-CN'=>'类型','zh-TW'=>'類型'],
  'Paid'=>['ms'=>'Berbayar','zh-CN'=>'付费','zh-TW'=>'付費'],
  'Public free'=>['ms'=>'Percuma untuk umum','zh-CN'=>'公众免费','zh-TW'=>'公眾免費'],
  'Price'=>['ms'=>'Harga','zh-CN'=>'价格','zh-TW'=>'價格'],
  'Quota'=>['ms'=>'Kuota','zh-CN'=>'配额','zh-TW'=>'配額'],
  'Quantity'=>['ms'=>'Kuantiti','zh-CN'=>'数量','zh-TW'=>'數量'],
  'Action'=>['ms'=>'Tindakan','zh-CN'=>'操作','zh-TW'=>'操作'],
  'Ticket type'=>['ms'=>'Jenis tiket','zh-CN'=>'票种','zh-TW'=>'票種'],
  'All ticket types'=>['ms'=>'Semua jenis tiket','zh-CN'=>'所有票种','zh-TW'=>'所有票種'],
  'Ticket status'=>['ms'=>'Status tiket','zh-CN'=>'门票状态','zh-TW'=>'門票狀態'],
  'All ticket statuses'=>['ms'=>'Semua status tiket','zh-CN'=>'所有门票状态','zh-TW'=>'所有門票狀態'],
  'Ticket ID'=>['ms'=>'ID tiket','zh-CN'=>'门票编号','zh-TW'=>'門票編號'],
  'Session date'=>['ms'=>'Tarikh sesi','zh-CN'=>'场次日期','zh-TW'=>'場次日期'],
  'Session time'=>['ms'=>'Masa sesi','zh-CN'=>'场次时间','zh-TW'=>'場次時間'],
  'Payment time'=>['ms'=>'Masa pembayaran','zh-CN'=>'付款时间','zh-TW'=>'付款時間'],
  'Issued date'=>['ms'=>'Tarikh dikeluarkan','zh-CN'=>'发行日期','zh-TW'=>'發行日期'],
  'Issued time'=>['ms'=>'Masa dikeluarkan','zh-CN'=>'发行时间','zh-TW'=>'發行時間'],
  'Reserved capacity'=>['ms'=>'Kapasiti diperuntukkan','zh-CN'=>'预留容量','zh-TW'=>'預留容量'],
  'Issued complimentary tickets'=>['ms'=>'Tiket percuma dikeluarkan','zh-CN'=>'已发放赠票','zh-TW'=>'已發放贈票'],
  'Available to issue'=>['ms'=>'Baki untuk dikeluarkan','zh-CN'=>'可发放数量','zh-TW'=>'可發放數量'],
  'Session selection'=>['ms'=>'Pilihan sesi','zh-CN'=>'选择场次','zh-TW'=>'選擇場次'],
  'Actions'=>['ms'=>'Tindakan','zh-CN'=>'操作','zh-TW'=>'操作'],
  'Issued at'=>['ms'=>'Dikeluarkan pada','zh-CN'=>'发行时间','zh-TW'=>'發行時間'],
  'Holder'=>['ms'=>'Pemegang','zh-CN'=>'持票人','zh-TW'=>'持票人'],
  'Ticket details'=>['ms'=>'Butiran tiket','zh-CN'=>'门票详情','zh-TW'=>'門票詳情'],
  'No ticket records'=>['ms'=>'Tiada rekod tiket','zh-CN'=>'暂无门票记录','zh-TW'=>'暫無門票紀錄'],
  'No eligible complimentary categories for this event or session.'=>['ms'=>'Tiada kategori percuma yang layak untuk acara atau sesi ini.','zh-CN'=>'此活动或场次没有符合条件的赠票类别。','zh-TW'=>'此活動或場次沒有符合條件的贈票類別。'],
  'No eligible customers are available to receive tickets.'=>['ms'=>'Tiada pelanggan yang layak untuk menerima tiket.','zh-CN'=>'目前没有符合条件的客户可接收门票。','zh-TW'=>'目前沒有符合條件的客戶可接收門票。'],
  'Available allocation'=>['ms'=>'Peruntukan tersedia','zh-CN'=>'可用配额','zh-TW'=>'可用配額'],
  'Issue complimentary tickets'=>['ms'=>'Keluarkan tiket percuma','zh-CN'=>'发放赠票','zh-TW'=>'發放贈票'],
  'Eligible complimentary category'=>['ms'=>'Kategori tiket percuma yang layak','zh-CN'=>'符合条件的赠票类别','zh-TW'=>'符合條件的贈票類別'],
  'Verified customer recipient'=>['ms'=>'Penerima pelanggan yang disahkan','zh-CN'=>'已验证客户接收人','zh-TW'=>'已驗證客戶接收人'],
  'Number of separate tickets'=>['ms'=>'Bilangan tiket berasingan','zh-CN'=>'独立门票数量','zh-TW'=>'獨立門票數量'],
  'Issuance history'=>['ms'=>'Sejarah pengeluaran','zh-CN'=>'发放记录','zh-TW'=>'發放記錄'],
  'No complimentary tickets issued for this event yet.'=>['ms'=>'Belum ada tiket percuma dikeluarkan untuk acara ini.','zh-CN'=>'此活动尚未发放赠票。','zh-TW'=>'此活動尚未發放贈票。'],
  'Allocation exhausted'=>['ms'=>'Peruntukan habis','zh-CN'=>'配额已用尽','zh-TW'=>'配額已用盡'],
  'Select a session to load eligible categories.'=>['ms'=>'Pilih sesi untuk memuatkan kategori yang layak.','zh-CN'=>'请选择场次以载入符合条件的类别。','zh-TW'=>'請選擇場次以載入符合條件的類別。'],
 ];
 $locale=localeCode();
 return $copy[$text][$locale]??tr($text);
}
function bookingManagementQuery(array $input,string $prefix=''): array {
 $clean=static function($value,int $max): string{
  return is_string($value)?trim(substr($value,0,$max)):'';
 };
 $search=$clean($input[$prefix.'search']??null,100);
 $status=$clean($input[$prefix.'status']??null,32);
 $method=$clean($input[$prefix.'method']??null,32);
 $session=$clean($input[$prefix.'session']??null,20);
 $from=$clean($input[$prefix.'from']??null,10);
 $to=$clean($input[$prefix.'to']??null,10);
 $validDate=static function(string $date): bool{
  if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date))return false;
  [$year,$month,$day]=array_map('intval',explode('-',$date));
  return checkdate($month,$day,$year);
 };
 if(!$validDate($from))$from='';
 if(!$validDate($to))$to='';
 $pageKey=$prefix===''?'record_page':$prefix.'page';$page=max(1,is_scalar($input[$pageKey]??null)?(int)$input[$pageKey]:1);
 $sessionId=preg_match('/^\d+$/D',$session)?(int)$session:0;
 return ['search'=>$search,'status'=>$status,'method'=>$method,'session'=>$sessionId,'from'=>$from,'to'=>$to,'page'=>$page];
}
function bookingPaymentProviderColumnReady(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 return $ready=(int)scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_transactions' AND COLUMN_NAME='provider'")===1;
}
function bookingManagementEventScope(array $u): array {
 if(isAdmin())return ['',[]];
 if(in_array('organiser',$u['roles'],true)){
  return [' AND EXISTS (SELECT 1 FROM event_organisers eo WHERE eo.event_id=e.id AND eo.user_id=?)',[(int)$u['id']]];
 }
 return [' AND 1=0',[]];
}
function bookingManagementFormatDate(?string $value): string {
 if(!$value)return '—';
 return (new DateTimeImmutable($value,new DateTimeZone(APP_TZ)))->format('d M Y');
}
function bookingManagementFormatDateTime(?string $value): string {
 if(!$value)return '—';
 $date=new DateTimeImmutable($value,new DateTimeZone(APP_TZ));
 return $date->format('d M Y').' · '.$date->format('g:i A').' MYT';
}
function bookingManagementFormatTime(?string $value): string {
 if(!$value)return '—';
 return (new DateTimeImmutable($value,new DateTimeZone(APP_TZ)))->format('g:i A');
}
function bookingManagementFormatTimeRange(?string $start,?string $end): string {
 if(!$start)return '—';
 return bookingManagementFormatTime($start).($end?' – '.bookingManagementFormatTime($end):'').' MYT';
}
function bookingManagementIdentity(string $value,string $idLabel,int|string $id): string {
 return '<span class="booking-management-primary">'.e($value).'</span><small class="booking-management-record-id">'.e(bookingManagementText($idLabel)).': #'.e((string)$id).'</small>';
}
function bookingManagementStatusBadge(string $status): string {
 $normalized=strtolower(trim($status));
 $tone=match($normalized){
  'success','paid','valid','active','published','ongoing'=>'success',
  'pending','refund_pending','postponed'=>'warning',
  'failed','cancelled','expired','void'=>'danger',
  'archived','refunded','completed','draft'=>'neutral',
  default=>'neutral'
 };
 $label=ucwords(str_replace('_',' ',$status));
 return '<span class="booking-management-status-badge booking-management-status-badge--'.$tone.'" data-status="'.e($normalized).'"><span class="booking-management-status-dot" aria-hidden="true"></span><span>'.e(tr($label)).'</span></span>';
}
function bookingManagementTable(array $headers,array $rows,string $class=''): void {
 echo '<div class="table-responsive booking-management-table-wrap"><table class="table table-hover align-middle booking-management-table'.($class!==''?' '.e($class):'').'"><thead><tr>';
 foreach($headers as $header)echo '<th scope="col">'.e(tr($header)).'</th>';
 echo '</tr></thead><tbody>';
 foreach($rows as $row){echo '<tr>';foreach($row as $cell)echo '<td>'.$cell.'</td>';echo '</tr>';}
 if(!$rows)echo '<tr><td colspan="'.count($headers).'" class="text-muted py-4">'.e(tr('No records yet.')).'</td></tr>';
 echo '</tbody></table></div>';
}
function bookingManagementSurfaceStart(string $label=''): void {
 echo '<section class="booking-management-surface"'.($label!==''?' aria-label="'.e(bookingManagementText($label)).'"':'').'>';
}
function bookingManagementSurfaceEnd(): void {echo '</section>';}
function bookingManagementFilterLoading(): string {
 return '<span class="booking-management-loading" data-ticket-operations-loading role="status" aria-live="polite" hidden>'.e(bookingManagementText('Loading results...')).'</span>';
}
function bookingManagementEvents(array $u): void {
 $f=bookingManagementQuery($_GET,'event_');
 $validStatuses=['draft','published','ongoing','completed','postponed','cancelled','archived'];
 if(!in_array($f['status'],$validStatuses,true))$f['status']='';
 [$scope,$scopeParams]=bookingManagementEventScope($u);
 $where=ltrim($scope);if(str_starts_with($where,'AND '))$where=substr($where,4);
 $params=$scopeParams;
 if($f['search']!=='')$where.=($where?' AND ':'').esSearchSql(['e.title','e.category_tag','e.id','e.description','e.status'],$f['search'],$params);
 if($f['status']!==''){$where.=($where?' AND ':'').' e.status=?';$params[]=$f['status'];}
 if($f['from']!==''){$where.=($where?' AND ':'').' EXISTS (SELECT 1 FROM event_sessions df WHERE df.event_id=e.id AND DATE(df.start_at)>=?)';$params[]=$f['from'];}
 if($f['to']!==''){$where.=($where?' AND ':'').' EXISTS (SELECT 1 FROM event_sessions dt WHERE dt.event_id=e.id AND DATE(dt.start_at)<=?)';$params[]=$f['to'];}
 $where=$where?' WHERE '.$where:'';
 $total=(int)scalar('SELECT COUNT(*) FROM events e'.$where,$params);
 $perPage=9;$pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
 $sql="SELECT e.id,e.title,e.status,v.name venue_name,COALESCE(ds.next_event_date,ds.event_date) event_date,
  COALESCE(b.booking_count,0) booking_count,COALESCE(p.success_count,0) success_count,
  COALESCE(p.gross_revenue,0)-COALESCE(r.refunded_amount,0) revenue,
  COALESCE(t.issued_count,0) issued_count
  FROM events e JOIN venues v ON v.id=e.venue_id
  LEFT JOIN (SELECT event_id,MIN(start_at) event_date,MIN(CASE WHEN start_at>=NOW() AND status='scheduled' THEN start_at END) next_event_date FROM event_sessions GROUP BY event_id) ds ON ds.event_id=e.id
  LEFT JOIN (SELECT s.event_id,COUNT(DISTINCT o.id) booking_count FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id GROUP BY s.event_id) b ON b.event_id=e.id
  LEFT JOIN (SELECT s.event_id,COUNT(DISTINCT pay.id) success_count,SUM(pay.amount) gross_revenue FROM payment_transactions pay JOIN booking_orders o ON o.id=pay.order_id JOIN event_sessions s ON s.id=o.session_id WHERE pay.status='success' GROUP BY s.event_id) p ON p.event_id=e.id
  LEFT JOIN (SELECT s.event_id,SUM(rf.amount) refunded_amount FROM refund_transactions rf JOIN tickets t ON t.id=rf.ticket_id JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE rf.status='completed' GROUP BY s.event_id) r ON r.event_id=e.id
  LEFT JOIN (SELECT s.event_id,COUNT(DISTINCT t.id) issued_count
   FROM event_sessions s JOIN ticket_categories c ON c.session_id=s.id LEFT JOIN booking_items bi ON bi.category_id=c.id LEFT JOIN tickets t ON t.booking_item_id=bi.id GROUP BY s.event_id) t ON t.event_id=e.id";
 $rows=all($sql.$where.esSortOrder('booking_events')." LIMIT ".$perPage.' OFFSET '.$offset,$params);
 esSortBar('booking_events');
 echo '<section class="booking-management-event-selector" aria-label="'.e(bookingManagementText('Select an event')).'"><form method="get" class="booking-management-filters" data-ticket-operations-filter><input type="hidden" name="page" value="booking"><input type="hidden" name="task" value="list"><label><span>'.e(bookingManagementText('Search events')).'</span><input class="form-control" type="search" name="event_search" maxlength="100" value="'.e($f['search']).'" placeholder="'.e(bookingManagementText('Search events')).'"></label><label><span>'.e(bookingManagementText('Status')).'</span><select class="form-select" name="event_status"><option value="">'.e(bookingManagementText('All statuses')).'</option>';
 foreach($validStatuses as $status)echo '<option value="'.e($status).'"'.($f['status']===$status?' selected':'').'>'.e(ucfirst($status)).'</option>';
 echo '</select></label><label><span>'.e(bookingManagementText('From date')).'</span><input class="form-control" type="date" name="event_from" value="'.e($f['from']).'"></label><label><span>'.e(bookingManagementText('To date')).'</span><input class="form-control" type="date" name="event_to" value="'.e($f['to']).'"></label><button class="btn btn-primary" type="submit">'.e(bookingManagementText('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(url('booking')).'">'.e(bookingManagementText('Clear')).'</a>'.bookingManagementFilterLoading().'</form>';
 if($rows){
  echo '<div class="admin-event-grid" role="list">';
  foreach($rows as $row){
   $eventId=(int)$row['id'];$date=$row['event_date']?bookingManagementFormatDate((string)$row['event_date']):tr('Not scheduled');
   echo '<article class="admin-event-card" role="listitem"><div class="admin-event-card__cover" aria-hidden="true"><span>SICC</span></div><div class="admin-event-card__body"><div class="admin-event-card__meta"><span>'.e($date).'</span>'.bookingManagementStatusBadge((string)$row['status']).'</div><h3>'.e($row['title']).'</h3><p class="admin-event-card__event-id">Event ID: #'.e($eventId).'</p><p class="admin-event-card__venue">'.e($row['venue_name']).'</p><dl class="admin-event-card__stats">';
   foreach([
    [bookingManagementText('Total bookings'),number_format((int)$row['booking_count'])],
    [bookingManagementText('Successful payments'),number_format((int)$row['success_count'])],
    [bookingManagementText('Issued tickets count'),number_format((int)$row['issued_count'])],
    [bookingManagementText('Revenue recorded'),money($row['revenue'])],
   ] as [$label,$value])echo '<div><dt>'.e($label).'</dt><dd>'.e($value).'</dd></div>';
   $eventParams=['task'=>'list']+bookingManagementEventContextParams($eventId);
   echo '</dl><a class="btn btn-outline-primary admin-event-card__action" href="'.e(url('booking',$eventParams)).'">'.e(bookingManagementText('More details')).'</a></div></article>';
  }
  echo '</div>';
 }
 if(!$rows)echo '<p class="text-muted">'.e(bookingManagementText('No events found')).'</p>';
 echo '<div class="event-pagination booking-management-pagination"><span>'.($total?($offset+1).'–'.min($offset+$perPage,$total):'0').' / '.$total.'</span><nav aria-label="'.e(tr('Pagination')).'">';
 if($page>1)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url('booking',['task'=>'list','event_search'=>$f['search'],'event_status'=>$f['status'],'event_from'=>$f['from'],'event_to'=>$f['to'],'event_page'=>$page-1])).'">'.e(bookingManagementText('Previous')).'</a>';
 echo '<span>Page '.$page.' / '.$pages.'</span>';
 if($page<$pages)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url('booking',['task'=>'list','event_search'=>$f['search'],'event_status'=>$f['status'],'event_from'=>$f['from'],'event_to'=>$f['to'],'event_page'=>$page+1])).'">'.e(bookingManagementText('Next')).'</a>';
 echo '</nav></div></section>';
}
function bookingManagementEventsReturn(string $page,string $task): void {
 $params=['task'=>$task];
 foreach(['event_search','event_status','event_from','event_to','event_page'] as $key){
  if(isset($_GET[$key])&&is_scalar($_GET[$key]))$params[$key]=(string)$_GET[$key];
 }
 echo '<a class="admin-back" href="'.e(url($page,$params)).'">← '.e(bookingManagementText('Back to events')).'</a>';
}
function bookingManagementEventContextParams(int $eventId): array {
 $params=['event_id'=>$eventId];
 foreach(['event_search','event_status','event_from','event_to','event_page'] as $key){
  if(isset($_GET[$key])&&is_scalar($_GET[$key]))$params[$key]=(string)$_GET[$key];
 }
 return $params;
}
function bookingManagementEvent(int $eventId,array $u): ?array {
 must($eventId>0,'Select an event.');
 must(eventAllowed($eventId,'view'),'You do not have permission to access this event.');
 $event=one("SELECT e.*,v.name venue_name,COALESCE(ds.next_event_date,ds.event_date) event_date FROM events e JOIN venues v ON v.id=e.venue_id LEFT JOIN (SELECT event_id,MIN(start_at) event_date,MIN(CASE WHEN start_at>=NOW() AND status='scheduled' THEN start_at END) next_event_date FROM event_sessions GROUP BY event_id) ds ON ds.event_id=e.id WHERE e.id=?",[$eventId]);
 must((bool)$event,'Event not found.');
 return $event;
}
function bookingManagementEventHeader(array $event,int $eventId): void {
 [$title]=eventText($eventId,(string)$event['title'],(string)($event['description']??''));
 $status=(string)$event['status'];
 echo '<section class="booking-management-event-header" data-ops-event="'.(int)$eventId.'" aria-label="'.e(bookingManagementText('Event details')).'"><div class="booking-management-event-header__title"><p>Event ID: #'.e($eventId).'</p><h2>'.e($title).'</h2></div><dl><div><dt>'.e(bookingManagementText('Event date')).'</dt><dd>'.e($event['event_date']?bookingManagementFormatDate((string)$event['event_date']):tr('Not scheduled')).'</dd></div><div><dt>'.e(tr('Venue')).'</dt><dd>'.e($event['venue_name']).'</dd></div></dl>'.bookingManagementStatusBadge($status).'<span class="ops-status" data-ops-status>Checking availability…</span></section>';
}
function bookingManagementTabs(int $eventId,string $task,string $page='booking'): void {
 $activeKey=$page==='category'?'types':match($task){
  'payments','payment_detail'=>'payments',
  'tickets'=>'tickets',
  'complimentary'=>'complimentary',
  default=>'bookings'
 };
 echo '<nav class="booking-management-tabs" aria-label="'.e(bookingManagementText('Booking Management')).'">';
 foreach([
  ['booking','list','bookings','Bookings'],
  ['booking','payments','payments','Payment transactions'],
  ['booking','tickets','tickets','Issued tickets'],
  ['category','list','types','Ticket types'],
  ['booking','complimentary','complimentary','Complimentary tickets']
 ] as [$route,$key,$tabKey,$label]){
  $active=$activeKey===$tabKey;
  echo '<a class="admin-task-link'.($active?' active':'').'" href="'.e(adminTaskLink($route,$key,bookingManagementEventContextParams($eventId))).'"'.($active?' aria-current="page"':'').'>'.e(bookingManagementText($label)).'</a>';
 }
 echo '</nav>';
}
function bookingTicketPagination(string $route,string $task,int $eventId,array $filters,int $page,int $pages,int $offset,int $total,int $perPage,string $pageKey='page'): void {
 echo '<div class="event-pagination booking-management-pagination"><span>'.($total?($offset+1).'–'.min($offset+$perPage,$total):'0').' / '.$total.'</span><nav aria-label="'.e(tr('Pagination')).'">';
 if($page>1)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url($route,$filters+[$pageKey=>$page-1])).'">'.e(bookingManagementText('Previous')).'</a>';
 echo '<span>Page '.$page.' / '.$pages.'</span>';
 if($page<$pages)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url($route,$filters+[$pageKey=>$page+1])).'">'.e(bookingManagementText('Next')).'</a>';
 echo '</nav></div>';
}
function bookingTicketFilterForm(string $route,string $task,int $eventId,array $filters,array $sessions,array $categories,string $statusField='ticket_status'): void {
 echo '<form method="get" class="booking-management-filters" data-ticket-operations-filter><input type="hidden" name="page" value="'.e($route).'"><input type="hidden" name="task" value="'.e($task).'"><input type="hidden" name="event_id" value="'.$eventId.'"><label><span>'.e(bookingManagementText('Search records')).'</span><input class="form-control" type="search" name="ticket_search" maxlength="100" value="'.e($filters['search']).'" placeholder="'.e(bookingManagementText('Ticket ID or booking ID, customer or event')).'"></label>';
 echo '<label><span>'.e(bookingManagementText('Session')).'</span><select class="form-select" name="ticket_session"><option value="">'.e(bookingManagementText('All sessions')).'</option>';
 foreach($sessions as $session)echo '<option value="'.e($session['id']).'"'.($filters['session']===(int)$session['id']?' selected':'').'>'.e($session['label'].' · Session ID: #'.$session['id'].' · '.bookingManagementFormatDateTime((string)$session['start_at'])).'</option>';
 echo '</select></label><label><span>'.e(bookingManagementText('Ticket type')).'</span><select class="form-select" name="ticket_category"><option value="">'.e(bookingManagementText('All ticket types')).'</option>';
 foreach($categories as $category)echo '<option value="'.e($category['id']).'"'.($filters['category']===(int)$category['id']?' selected':'').'>'.e($category['name']).'</option>';
 echo '</select></label><label><span>'.e(bookingManagementText('Ticket status')).'</span><select class="form-select" name="'.$statusField.'"><option value="">'.e(bookingManagementText('All ticket statuses')).'</option>';
 foreach(['valid','refund_pending','refunded','void'] as $status)echo '<option value="'.e($status).'"'.($filters['status']===$status?' selected':'').'>'.e(ucwords(str_replace('_',' ',$status))).'</option>';
 echo '</select></label><label><span>'.e(bookingManagementText('From date')).'</span><input class="form-control" type="date" name="ticket_from" value="'.e($filters['from']).'"></label><label><span>'.e(bookingManagementText('To date')).'</span><input class="form-control" type="date" name="ticket_to" value="'.e($filters['to']).'"></label><button class="btn btn-primary" type="submit">'.e(bookingManagementText('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(url($route,['task'=>$task,'event_id'=>$eventId])).'">'.e(bookingManagementText('Clear')).'</a>'.bookingManagementFilterLoading().'</form>';
}
function bookingTicketManagementView(array $u): void {
 requireRole('admin','organiser');
 $task=is_string($_GET['task']??null)?$_GET['task']:'tickets';
 if(!in_array($task,['tickets','complimentary'],true))$task='tickets';
 $eventId=filter_var($_GET['event_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $eventId=$eventId===false?0:(int)$eventId;
 if($eventId===0){bookingManagementEvents($u);return;}
 $event=bookingManagementEvent($eventId,$u);
 bookingManagementEventsReturn('booking','list');
 bookingManagementEventHeader($event,$eventId);
 bookingManagementTabs($eventId,$task);
 if($task==='complimentary')bookingComplimentaryManagementView($eventId,$u);
 else bookingIssuedTicketManagementView($eventId);
}
function bookingIssuedTicketManagementView(int $eventId): void {
 $ticketId=filter_var($_GET['ticket_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $ticketId=$ticketId===false?0:(int)$ticketId;
 if($ticketId){
  $ticket=one('SELECT t.*,c.id category_id,c.name category_name,c.type category_type,o.id order_id,o.booking_ref,o.status booking_status,u.id customer_id,u.full_name,u.email,s.id session_id,s.label session_label,s.start_at,s.end_at FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE t.id=? AND e.id=?',[$ticketId,$eventId]);
  must((bool)$ticket,'Ticket record not found.');
  bookingManagementSurfaceStart(bookingManagementText('Ticket details'));
  bookingManagementTable(['Ticket reference','Ticket type','Session','Session date','Session time',bookingManagementText('Customer'),bookingManagementText('Holder'),bookingManagementText('Ticket status'),'Issued date','Issued time','Checked in'],[[
   bookingManagementIdentity((string)$ticket['ticket_code'],'Ticket ID',(int)$ticket['id']),bookingManagementIdentity((string)$ticket['category_name'],'Category ID',(int)$ticket['category_id']).'<small class="booking-management-record-meta">'.e(bookingManagementText('Type')).': '.e(bookingManagementText((string)$ticket['category_type'])).'</small>',bookingManagementIdentity((string)$ticket['session_label'],'Session ID',(int)$ticket['session_id']),e(bookingManagementFormatDate((string)$ticket['start_at'])),e(bookingManagementFormatTimeRange((string)$ticket['start_at'],(string)$ticket['end_at'])),bookingManagementIdentity((string)$ticket['full_name'],'Customer ID',(int)$ticket['customer_id']),e($ticket['holder_email']),bookingManagementStatusBadge((string)$ticket['status']),e(bookingManagementFormatDate((string)$ticket['issued_at'])),e(bookingManagementFormatTime((string)$ticket['issued_at']).' MYT'),e($ticket['checked_in_at']?bookingManagementFormatDateTime((string)$ticket['checked_in_at']):'—')
  ]],'booking-management-table--ticket-detail');
  bookingManagementTable(['Booking reference','Booking status'],[[bookingManagementIdentity((string)$ticket['booking_ref'],'Booking ID',(int)$ticket['order_id']),bookingManagementStatusBadge((string)$ticket['booking_status'])]],'booking-management-table--compact');
  echo '<a class="btn btn-outline-secondary" href="'.e(url('booking',['task'=>'tickets','event_id'=>$eventId])).'">← '.e(tr('Back')).'</a>';
  bookingManagementSurfaceEnd();return;
 }
 $f=bookingManagementQuery($_GET,'ticket_');$f['category']=filter_var($_GET['ticket_category']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);$f['category']=$f['category']===false?0:(int)$f['category'];
 $f['status']=is_string($_GET['ticket_status']??null)?substr(trim($_GET['ticket_status']),0,32):'';
 $sessions=all('SELECT id,label,start_at,end_at FROM event_sessions WHERE event_id=? ORDER BY start_at',[$eventId]);
 $categories=all('SELECT c.id,c.name FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id WHERE s.event_id=? ORDER BY c.name,c.id',[$eventId]);
 bookingTicketFilterForm('booking','tickets',$eventId,$f,$sessions,$categories,'ticket_status');
 bookingManagementSurfaceStart(bookingManagementText('Issued tickets'));
 $where=['s.event_id=?'];$params=[$eventId];
 if($f['search']!=='')$where[]=esSearchSql(['e.title','e.id','t.id','t.ticket_code','o.id','o.booking_ref','u.full_name','u.email','t.holder_email','s.label','t.status','c.name','u.id'],$f['search'],$params);
 if(in_array($f['status'],['valid','refund_pending','refunded','void'],true)){$where[]='t.status=?';$params[]=$f['status'];}
 if($f['session']>0){$where[]='s.id=?';$params[]=$f['session'];}
 if($f['category']>0){$where[]='c.id=?';$params[]=$f['category'];}
 if($f['from']!==''){$where[]='DATE(t.issued_at)>=?';$params[]=$f['from'];}
 if($f['to']!==''){$where[]='DATE(t.issued_at)<=?';$params[]=$f['to'];}
 $from='tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id';
 $clause=' WHERE '.implode(' AND ',$where);$total=(int)scalar('SELECT COUNT(*) FROM '.$from.$clause,$params);
 $perPage=20;$pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
 $rows=all('SELECT t.id,t.ticket_code,t.status,t.issued_at,t.holder_email,c.id category_id,c.name category_name,c.type category_type,o.id order_id,o.booking_ref,u.id customer_id,u.full_name,s.id session_id,s.label session_label,s.start_at,s.end_at FROM '.$from.$clause.esSortOrder('issued_tickets').' LIMIT '.$perPage.' OFFSET '.$offset,$params);
 esSortBar('issued_tickets');
 $table=array_map(fn(array $r):array=>[bookingManagementIdentity((string)$r['ticket_code'],'Ticket ID',(int)$r['id']),bookingManagementIdentity((string)$r['booking_ref'],'Booking ID',(int)$r['order_id']),bookingManagementIdentity((string)$r['full_name'],'Customer ID',(int)$r['customer_id']),bookingManagementIdentity((string)$r['session_label'],'Session ID',(int)$r['session_id']),e(bookingManagementFormatDate((string)$r['start_at'])),e(bookingManagementFormatTimeRange((string)$r['start_at'],(string)$r['end_at'])),bookingManagementIdentity((string)$r['category_name'],'Category ID',(int)$r['category_id']).'<small class="booking-management-record-meta">'.e(bookingManagementText('Type')).': '.e(bookingManagementText((string)$r['category_type'])).'</small>',bookingManagementStatusBadge((string)$r['status']),e(bookingManagementFormatDate((string)$r['issued_at'])),e(bookingManagementFormatTime((string)$r['issued_at']).' MYT'),'<a class="btn btn-sm btn-outline-primary booking-management-action" href="'.e(url('booking',['task'=>'tickets','event_id'=>$eventId,'ticket_id'=>$r['id']])).'">'.e(bookingManagementText('View')).'</a>'],$rows);
 bookingManagementTable(['Ticket reference',bookingManagementText('Booking reference'),bookingManagementText('Customer'),'Session',bookingManagementText('Session date'),bookingManagementText('Session time'),bookingManagementText('Ticket type'),bookingManagementText('Ticket status'),'Issued date','Issued time',bookingManagementText('Actions')],$table,'booking-management-table--tickets');
 if(!$rows)echo '<p class="text-muted">'.e(bookingManagementText('No ticket records')).'</p>';
 bookingTicketPagination('booking','tickets',$eventId,['task'=>'tickets','event_id'=>$eventId,'ticket_search'=>$f['search'],'ticket_status'=>$f['status'],'ticket_session'=>$f['session']?:'','ticket_category'=>$f['category']?:'','ticket_from'=>$f['from'],'ticket_to'=>$f['to']],$page,$pages,$offset,$total,$perPage,'ticket_page');bookingManagementSurfaceEnd();
}
function bookingComplimentaryManagementView(int $eventId,array $u): void {
 $sessions=all('SELECT id,label,start_at,end_at,status FROM event_sessions WHERE event_id=? ORDER BY start_at,id',[$eventId]);
 $sessionId=filter_var($_GET['comp_session']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $sessionId=$sessionId===false?0:(int)$sessionId;
 if($sessionId&&!in_array($sessionId,array_map('intval',array_column($sessions,'id')),true))$sessionId=0;
 echo '<section class="booking-management-section" aria-label="'.e(bookingManagementText('Session selection')).'"><h3 class="booking-management-section-title">'.e(bookingManagementText('Session selection')).'</h3><form method="get" class="booking-management-filters" data-ticket-operations-filter><input type="hidden" name="page" value="booking"><input type="hidden" name="task" value="complimentary"><input type="hidden" name="event_id" value="'.$eventId.'"><label><span>'.e(bookingManagementText('Session')).'</span><select class="form-select" name="comp_session" data-ticket-operations-autosubmit onchange="this.form.submit()"><option value="">'.e(bookingManagementText('Select a session to load eligible categories.')).'</option>';
 foreach($sessions as $session)echo '<option value="'.e($session['id']).'"'.($sessionId===(int)$session['id']?' selected':'').'>'.e($session['label'].' · Session ID: #'.$session['id'].' · '.bookingManagementFormatDate((string)$session['start_at']).' · '.bookingManagementFormatTimeRange((string)$session['start_at'],(string)$session['end_at'])).'</option>';
 echo '</select></label><noscript><button class="btn btn-primary" type="submit">'.e(bookingManagementText('Apply filters')).'</button></noscript>'.bookingManagementFilterLoading().'</form></section>';
 $categories=$sessionId?all("SELECT c.id,c.name,c.eligibility,c.quota,s.id session_id,s.label session_label,s.start_at,s.end_at,COALESCE(issued.issued_count,0) issued_count FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id LEFT JOIN (SELECT bi.category_id,COUNT(t.id) issued_count FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id GROUP BY bi.category_id) issued ON issued.category_id=c.id WHERE s.event_id=? AND s.id=? AND s.status='scheduled' AND c.type='complimentary' AND c.status='active' ORDER BY c.name,c.id",[$eventId,$sessionId]):[];
 $availableCategories=[];foreach($categories as $category){$inventory=inventory($sessionId,(int)$category['id']);$category['available']=$inventory['available'];$availableCategories[]=$category;}
 $eligible=array_values(array_filter($availableCategories,fn(array $category):bool=>$category['available']>0&&venueSessionBookingAllowed($sessionId)));
 $selectedSession=null;foreach($sessions as $session)if((int)$session['id']===$sessionId){$selectedSession=$session;break;}
 echo '<section class="booking-management-section" aria-label="'.e(bookingManagementText('Available allocation')).'"><h3 class="booking-management-section-title">'.e(bookingManagementText('Available allocation')).'</h3>';
 if(!$sessionId)echo '<p class="text-muted">'.e(bookingManagementText('Select a session to load eligible categories.')).'</p>';
 elseif(!$availableCategories)echo '<p class="text-muted">'.e(bookingManagementText('No eligible complimentary categories for this event or session.')).'</p>';
 else{
  if($selectedSession)echo '<div class="booking-management-selected-session">'.bookingManagementIdentity((string)$selectedSession['label'],'Session ID',(int)$selectedSession['id']).'<span>'.e(bookingManagementFormatDate((string)$selectedSession['start_at'])).'</span><span>'.e(bookingManagementFormatTimeRange((string)$selectedSession['start_at'],(string)$selectedSession['end_at'])).'</span></div>';
  bookingManagementTable(['Eligible complimentary category','Reserved capacity','Issued complimentary tickets','Available to issue'],array_map(fn(array $c):array=>[bookingManagementIdentity((string)$c['name'],'Category ID',(int)$c['id']).($c['eligibility']?'<small class="booking-management-record-meta">'.e($c['eligibility']).'</small>':''),e(number_format((int)$c['quota'])),e(number_format((int)$c['issued_count'])),e(number_format((int)$c['available']))],$availableCategories),'booking-management-table--allocation');
  if(!$eligible)echo '<p class="text-muted">'.e(bookingManagementText('No eligible complimentary categories for this event or session.')).'</p>';
 }
 echo '</section>';
 if($eligible&&venueSessionBookingAllowed($sessionId)){
  $recipients=all("SELECT u.id,u.full_name FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='customer' WHERE u.status='active'".(demoEmailMode()?'':' AND u.verified_at IS NOT NULL').' ORDER BY u.full_name');
  echo '<section class="booking-management-section" aria-label="'.e(bookingManagementText('Issue complimentary tickets')).'"><h3 class="booking-management-section-title">'.e(bookingManagementText('Issue complimentary tickets')).'</h3>';
  if(!$recipients)echo '<p class="text-muted">'.e(bookingManagementText('No eligible customers are available to receive tickets.')).'</p>';
  else{
   startForm('comp_issue',['event_id'=>$eventId,'comp_session'=>$sessionId]);
   choices('category_id',bookingManagementText('Eligible complimentary category'),array_column($eligible,'name','id'));
   choices('recipient_id',bookingManagementText('Verified customer recipient'),array_column($recipients,'full_name','id'));
   field('qty',bookingManagementText('Number of separate tickets'),'number',1,'min="1" max="100"');
   endForm(bookingManagementText('Issue complimentary tickets'));
  }
  echo '</section>';
 }elseif($sessionId&&!venueSessionBookingAllowed($sessionId)){
  echo '<p class="alert alert-warning">'.e(venueBookingMessage()).'</p>';
 }
 bookingComplimentaryHistory($eventId);
}
function bookingComplimentaryHistory(int $eventId): void {
 $f=bookingManagementQuery($_GET,'comp_');$f['status']=is_string($_GET['comp_status']??null)?substr(trim($_GET['comp_status']),0,32):'';
 $sessions=all('SELECT id,label,start_at,end_at FROM event_sessions WHERE event_id=? ORDER BY start_at,id',[$eventId]);
 echo '<section class="booking-management-surface" aria-label="'.e(bookingManagementText('Issuance history')).'"><form method="get" class="booking-management-filters" data-ticket-operations-filter><input type="hidden" name="page" value="booking"><input type="hidden" name="task" value="complimentary"><input type="hidden" name="event_id" value="'.$eventId.'"><label><span>'.e(bookingManagementText('Search records')).'</span><input class="form-control" type="search" name="comp_search" maxlength="100" value="'.e($f['search']).'" placeholder="'.e(bookingManagementText('Ticket ID or booking ID, customer or event')).'"></label><label><span>'.e(bookingManagementText('Session')).'</span><select class="form-select" name="comp_session"><option value="">'.e(bookingManagementText('All sessions')).'</option>';
 foreach($sessions as $session)echo '<option value="'.e($session['id']).'"'.($f['session']===(int)$session['id']?' selected':'').'>'.e($session['label'].' · Session ID: #'.$session['id'].' · '.bookingManagementFormatDate((string)$session['start_at']).' · '.bookingManagementFormatTimeRange((string)$session['start_at'],(string)$session['end_at'])).'</option>';
 echo '</select></label><label><span>'.e(bookingManagementText('Ticket status')).'</span><select class="form-select" name="comp_status"><option value="">'.e(bookingManagementText('All ticket statuses')).'</option>';
 foreach(['valid','refund_pending','refunded','void'] as $status)echo '<option value="'.e($status).'"'.($f['status']===$status?' selected':'').'>'.e(ucwords(str_replace('_',' ',$status))).'</option>';
 echo '</select></label><label><span>'.e(bookingManagementText('From date')).'</span><input class="form-control" type="date" name="comp_from" value="'.e($f['from']).'"></label><label><span>'.e(bookingManagementText('To date')).'</span><input class="form-control" type="date" name="comp_to" value="'.e($f['to']).'"></label><button class="btn btn-primary" type="submit">'.e(bookingManagementText('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(url('booking',['task'=>'complimentary','event_id'=>$eventId])).'">'.e(bookingManagementText('Clear')).'</a>'.bookingManagementFilterLoading().'</form>';
 $where=["s.event_id=?","c.type='complimentary'"];$params=[$eventId];
 if($f['search']!=='')$where[]=esSearchSql(['e.title','e.id','t.id','t.ticket_code','o.id','o.booking_ref','u.full_name','u.email','t.holder_email','s.label','t.status','c.name','u.id'],$f['search'],$params);
 if(in_array($f['status'],['valid','refund_pending','refunded','void'],true)){$where[]='t.status=?';$params[]=$f['status'];}
 if($f['session']>0){$where[]='s.id=?';$params[]=$f['session'];}
 if($f['from']!==''){$where[]='DATE(t.issued_at)>=?';$params[]=$f['from'];}
 if($f['to']!==''){$where[]='DATE(t.issued_at)<=?';$params[]=$f['to'];}
 $from='tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id';
 $clause=' WHERE '.implode(' AND ',$where);$total=(int)scalar('SELECT COUNT(*) FROM '.$from.$clause,$params);
 $perPage=20;$pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
 $rows=all('SELECT t.id ticket_id,t.ticket_code,t.status ticket_status,t.issued_at,o.id order_id,o.booking_ref,u.id customer_id,u.full_name,c.id category_id,c.name category_name,s.id session_id,s.label session_label,s.start_at,s.end_at FROM '.$from.$clause.esSortOrder('complimentary_tickets').' LIMIT '.$perPage.' OFFSET '.$offset,$params);
 esSortBar('complimentary_tickets');
 echo '<h3 class="booking-management-section-title">'.e(bookingManagementText('Issuance history')).'</h3>';
 bookingManagementTable(['Ticket reference',bookingManagementText('Booking reference'),bookingManagementText('Customer'),'Session',bookingManagementText('Session date'),bookingManagementText('Session time'),bookingManagementText('Eligible complimentary category'),bookingManagementText('Ticket status'),'Issued date','Issued time'],array_map(fn(array $r):array=>[bookingManagementIdentity((string)$r['ticket_code'],'Ticket ID',(int)$r['ticket_id']),bookingManagementIdentity((string)$r['booking_ref'],'Booking ID',(int)$r['order_id']),bookingManagementIdentity((string)$r['full_name'],'Customer ID',(int)$r['customer_id']),bookingManagementIdentity((string)$r['session_label'],'Session ID',(int)$r['session_id']),e(bookingManagementFormatDate((string)$r['start_at'])),e(bookingManagementFormatTimeRange((string)$r['start_at'],(string)$r['end_at'])),bookingManagementIdentity((string)$r['category_name'],'Category ID',(int)$r['category_id']),bookingManagementStatusBadge((string)$r['ticket_status']),e(bookingManagementFormatDate((string)$r['issued_at'])),e(bookingManagementFormatTime((string)$r['issued_at']).' MYT')],$rows),'booking-management-table--complimentary-history');
 if(!$rows)echo '<p class="text-muted">'.e(bookingManagementText('No complimentary tickets issued for this event yet.')).'</p>';
 bookingTicketPagination('booking','complimentary',$eventId,['task'=>'complimentary','event_id'=>$eventId,'comp_search'=>$f['search'],'comp_status'=>$f['status'],'comp_session'=>$f['session']?:'','comp_from'=>$f['from'],'comp_to'=>$f['to']],$page,$pages,$offset,$total,$perPage,'comp_page');bookingManagementSurfaceEnd();
}
function bookingManagementView(array $u): void {
 $eventId=filter_var($_GET['event_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $eventId=$eventId===false?0:(int)$eventId;
 if($eventId===0){bookingManagementEvents($u);return;}
 $event=bookingManagementEvent($eventId,$u);
 $task=is_string($_GET['task']??null)?$_GET['task']:'list';
 if(!in_array($task,['list','detail','payments','payment_detail','order_tickets','order_payments'],true))$task='list';
 bookingManagementEventsReturn('booking','list');
 bookingManagementEventHeader($event,$eventId);
 $orderId=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $orderId=$orderId===false?0:(int)$orderId;
 if(!$orderId)bookingManagementTabs($eventId,$task);
 $paymentId=filter_var($_GET['payment_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 $paymentId=$paymentId===false?0:(int)$paymentId;
 if($task==='payment_detail'&&$paymentId>0){
  $sql='SELECT p.*,o.id order_id,o.booking_ref,o.status order_status,o.grand_total,u.id customer_id,u.full_name,u.email,s.id session_id,s.label session_label,s.start_at,s.end_at,e.title event_title FROM payment_transactions p JOIN booking_orders o ON o.id=p.order_id JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE p.id=? AND e.id=?';
  $payment=one($sql,[$paymentId,$eventId]);
  must((bool)$payment,'Payment transaction not found.');
  bookingManagementSurfaceStart(bookingManagementText('Payment transaction details'));
  bookingManagementTable(['Transaction reference',bookingManagementText('Booking reference'),bookingManagementText('Customer'),'Session',bookingManagementText('Session date'),bookingManagementText('Session time'),bookingManagementText('Amount'),bookingManagementText('Payment method'),bookingManagementText('Payment status'),bookingManagementText('Transaction date'),bookingManagementText('Transaction time')],[[
   bookingManagementIdentity((string)$payment['attempt_key'],'Transaction ID',(int)$payment['id']),bookingManagementIdentity((string)$payment['booking_ref'],'Booking ID',(int)$payment['order_id']),bookingManagementIdentity((string)$payment['full_name'],'Customer ID',(int)$payment['customer_id']),bookingManagementIdentity((string)$payment['session_label'],'Session ID',(int)$payment['session_id']),e(bookingManagementFormatDate((string)$payment['start_at'])),e(bookingManagementFormatTimeRange((string)$payment['start_at'],(string)$payment['end_at'])),money($payment['amount']),e(bookingPaymentLabel($payment['method'],$payment['provider']??null)),bookingManagementStatusBadge((string)$payment['status']),e(bookingManagementFormatDate((string)$payment['created_at'])),e(bookingManagementFormatTime((string)$payment['created_at']).' MYT')
  ]],'booking-management-table--payment-detail');
  echo '<a class="btn btn-outline-secondary" href="'.e(url('booking',['task'=>'payments','event_id'=>$eventId])).'">← '.e(tr('Back')).'</a>';bookingManagementSurfaceEnd();return;
 }
 if($task==='detail'&&$orderId>0){
  $order=one('SELECT o.*,u.id customer_id,u.full_name,u.email,s.id session_id,s.label session_label,s.start_at,s.end_at FROM booking_orders o JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id WHERE o.id=? AND s.event_id=?',[$orderId,$eventId]);
  must((bool)$order,'Booking record not found.');
  $items=all('SELECT bi.*,c.id category_id,c.name category_name,c.type category_type FROM booking_items bi JOIN ticket_categories c ON c.id=bi.category_id WHERE bi.order_id=? ORDER BY bi.id',[$orderId]);
  bookingManagementSurfaceStart(bookingManagementText('Booking details'));
  bookingManagementTable(['Booking reference',bookingManagementText('Customer'),'Session',bookingManagementText('Session date'),bookingManagementText('Session time'),bookingManagementText('Booking status'),'Subtotal','Discount','Fees','Total','Payment date','Payment time'],[[bookingManagementIdentity((string)$order['booking_ref'],'Booking ID',(int)$order['id']),bookingManagementIdentity((string)$order['full_name'],'Customer ID',(int)$order['customer_id']).'<small class="booking-management-record-meta">'.e((string)$order['email']).'</small>',bookingManagementIdentity((string)$order['session_label'],'Session ID',(int)$order['session_id']),e(bookingManagementFormatDate((string)$order['start_at'])),e(bookingManagementFormatTimeRange((string)$order['start_at'],(string)$order['end_at'])),bookingManagementStatusBadge(bookingDisplayStatus($order)),money($order['subtotal']),money($order['discount_total']),money($order['fee_total']),money($order['grand_total']),e(bookingManagementFormatDate($order['paid_at']??null)),e($order['paid_at']?bookingManagementFormatTime((string)$order['paid_at']).' MYT':'—')]],'booking-management-table--booking-detail');
  bookingManagementTable(['Ticket type','Type','Quantity','Unit price','Unit fee'],array_map(fn(array $item):array=>[bookingManagementIdentity((string)$item['category_name'],'Category ID',(int)$item['category_id']),e(bookingManagementText((string)$item['category_type'])),e($item['qty']),money($item['unit_price']),money($item['unit_fee'])],$items),'booking-management-table--compact');
  $payments=all('SELECT * FROM payment_transactions WHERE order_id=? ORDER BY id DESC',[$orderId]);
  bookingManagementTable(['Transaction reference','Payment method','Payment status',bookingManagementText('Amount'),'Transaction date','Transaction time'],array_map(fn(array $row):array=>[bookingManagementIdentity((string)$row['attempt_key'],'Transaction ID',(int)$row['id']),e(bookingPaymentLabel($row['method'],$row['provider']??null)),bookingManagementStatusBadge((string)$row['status']),money($row['amount']),e(bookingManagementFormatDate((string)$row['created_at'])),e(bookingManagementFormatTime((string)$row['created_at']).' MYT')],$payments),'booking-management-table--compact');
  echo '<a class="btn btn-outline-secondary" href="'.e(url('booking',['task'=>'list','event_id'=>$eventId]+bookingManagementEventContextParams($eventId))).'">← '.e(tr('Back')).'</a>';bookingManagementSurfaceEnd();return;
 }
 bookingManagementSurfaceStart($task==='payments'?bookingManagementText('Payment transactions'):bookingManagementText('Bookings'));
 $f=bookingManagementQuery($_GET,'');
 $sessions=all('SELECT id,label,start_at,end_at FROM event_sessions WHERE event_id=? ORDER BY start_at',[$eventId]);
 echo '<form method="get" class="booking-management-filters" data-ticket-operations-filter><input type="hidden" name="page" value="booking"><input type="hidden" name="task" value="'.e($task).'"><input type="hidden" name="event_id" value="'.$eventId.'"><label><span>'.e(bookingManagementText('Search records')).'</span><input class="form-control" type="search" name="search" maxlength="100" value="'.e($f['search']).'" placeholder="'.e($task==='payments'?bookingManagementText('Transaction or payment reference'):bookingManagementText('Booking ID or customer')).'"></label>';
 if($task==='payments'){
  echo '<label><span>'.e(bookingManagementText('Payment status')).'</span><select class="form-select" name="status"><option value="">'.e(bookingManagementText('All statuses')).'</option>';
  foreach(['success','failed'] as $status)echo '<option value="'.e($status).'"'.($f['status']===$status?' selected':'').'>'.e(ucfirst($status)).'</option>';
  echo '</select></label><label><span>'.e(bookingManagementText('Payment method')).'</span><select class="form-select" name="method"><option value="">'.e(tr('All')).'</option>';
  foreach(['fpx','card','ewallet','duitnow_qr','free'] as $method)echo '<option value="'.e($method).'"'.($f['method']===$method?' selected':'').'>'.e(bookingPaymentLabel($method)).'</option>';
  echo '</select></label>';
 }else{
  echo '<label><span>'.e(bookingManagementText('Booking status')).'</span><select class="form-select" name="status"><option value="">'.e(bookingManagementText('All statuses')).'</option>';
  foreach(['pending','paid','cancelled','failed','expired'] as $status)echo '<option value="'.e($status).'"'.($f['status']===$status?' selected':'').'>'.e(ucfirst($status)).'</option>';
  echo '</select></label>';
 }
 echo '<label><span>'.e(bookingManagementText('Session')).'</span><select class="form-select" name="session"><option value="">'.e(bookingManagementText('All sessions')).'</option>';
 foreach($sessions as $session)echo '<option value="'.$session['id'].'"'.($f['session']===(int)$session['id']?' selected':'').'>'.e($session['label'].' · Session ID: #'.$session['id'].' · '.bookingManagementFormatDate((string)$session['start_at']).' · '.bookingManagementFormatTimeRange((string)$session['start_at'],(string)$session['end_at'])).'</option>';
 echo '</select></label><label><span>'.e(bookingManagementText('From date')).'</span><input class="form-control" type="date" name="from" value="'.e($f['from']).'"></label><label><span>'.e(bookingManagementText('To date')).'</span><input class="form-control" type="date" name="to" value="'.e($f['to']).'"></label><button class="btn btn-primary" type="submit">'.e(bookingManagementText('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(url('booking',['task'=>$task,'event_id'=>$eventId])).'">'.e(bookingManagementText('Clear')).'</a>'.bookingManagementFilterLoading().'</form>';
 $perPage=20;$offset=($f['page']-1)*$perPage;
 if($task==='payments'){
  $validStatus=['','success','failed'];if(!in_array($f['status'],$validStatus,true))$f['status']='';
  $validMethods=['','fpx','card','ewallet','free','duitnow_qr'];if(!in_array($f['method'],$validMethods,true))$f['method']='';
  $where=['s.event_id=?'];$params=[$eventId];
  if($f['search']!==''){$fields=['p.id','p.attempt_key','o.id','o.booking_ref','u.full_name','u.email','s.label','p.status','p.method'];if(bookingPaymentProviderColumnReady())$fields[]='p.provider';$where[]=esSearchSql($fields,$f['search'],$params);}
  if($f['status']!==''){$where[]='p.status=?';$params[]=$f['status'];}
  if($f['method']!==''){$where[]='p.method=?';$params[]=$f['method'];}
  if($f['session']>0){$where[]='s.id=?';$params[]=$f['session'];}
  if($f['from']!==''){$where[]='DATE(p.created_at)>=?';$params[]=$f['from'];}
  if($f['to']!==''){$where[]='DATE(p.created_at)<=?';$params[]=$f['to'];}
  $clause=' WHERE '.implode(' AND ', $where);
  $from='payment_transactions p JOIN booking_orders o ON o.id=p.order_id JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id';
  $total=(int)scalar('SELECT COUNT(*) FROM '.$from.$clause,$params);
  $pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
  $rows=all('SELECT p.*,o.id order_id,o.booking_ref,u.full_name,u.email,s.id session_id,s.label session_label,s.start_at,s.end_at FROM '.$from.$clause.esSortOrder('payments').' LIMIT '.$perPage.' OFFSET '.$offset,$params);
 esSortBar('payments');
  $table=array_map(fn(array $row):array=>[bookingManagementIdentity((string)$row['attempt_key'],'Transaction ID',(int)$row['id']),bookingManagementIdentity((string)$row['booking_ref'],'Booking ID',(int)$row['order_id']),bookingManagementIdentity((string)$row['session_label'],'Session ID',(int)$row['session_id']),e(bookingManagementFormatDate((string)$row['start_at'])),e(bookingManagementFormatTimeRange((string)$row['start_at'],(string)$row['end_at'])),money($row['amount']),e(bookingPaymentLabel($row['method'],$row['provider']??null)),bookingManagementStatusBadge((string)$row['status']),e(bookingManagementFormatDate((string)$row['created_at'])),e(bookingManagementFormatTime((string)$row['created_at']).' MYT'),'<a class="btn btn-sm btn-outline-primary booking-management-action" href="'.e(url('booking',['task'=>'payment_detail','event_id'=>$eventId,'payment_id'=>$row['id'],'order_id'=>$row['order_id']])).'">'.e(bookingManagementText('View')).'</a>'],$rows);
  bookingManagementTable(['Transaction reference',bookingManagementText('Booking reference'),'Session',bookingManagementText('Session date'),bookingManagementText('Session time'),bookingManagementText('Amount'),bookingManagementText('Payment method'),bookingManagementText('Payment status'),bookingManagementText('Transaction date'),bookingManagementText('Transaction time'),bookingManagementText('Actions')],$table,'booking-management-table--payments');
  if(!$rows)echo '<p class="text-muted">'.e(bookingManagementText('No payment records')).'</p>';
  $base=['task'=>'payments','event_id'=>$eventId,'search'=>$f['search'],'status'=>$f['status'],'method'=>$f['method'],'session'=>$f['session']?$f['session']:'','from'=>$f['from'],'to'=>$f['to']];
 }else{
  $validStatus=['','pending','paid','cancelled','failed','expired'];if(!in_array($f['status'],$validStatus,true))$f['status']='';
  $where=['s.event_id=?'];$params=[$eventId];
  if($f['search']!=='')$where[]=esSearchSql(['o.id','o.booking_ref','u.full_name','u.email','s.label','s.id','o.status','(SELECT title FROM events WHERE id=s.event_id)'],$f['search'],$params);
  if($f['status']!=='' && in_array($f['status'],['pending','failed','paid','cancelled','expired'],true)){if($f['status']==='expired')$where[]="(o.status IN ('pending','failed') AND o.hold_expires_at<=NOW())";else{$where[]='o.status=?';$params[]=$f['status'];}}
  if($f['session']>0){$where[]='s.id=?';$params[]=$f['session'];}
  if($f['from']!==''){$where[]='DATE(o.created_at)>=?';$params[]=$f['from'];}
  if($f['to']!==''){$where[]='DATE(o.created_at)<=?';$params[]=$f['to'];}
  $clause=' WHERE '.implode(' AND ', $where);
  $from='booking_orders o JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id';
  $total=(int)scalar('SELECT COUNT(*) FROM '.$from.$clause,$params);
  $pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
  $rows=all('SELECT o.*,u.id customer_id,u.full_name,u.email,s.id session_id,s.label session_label,s.start_at,s.end_at FROM '.$from.$clause.esSortOrder('bookings').' LIMIT '.$perPage.' OFFSET '.$offset,$params);
 esSortBar('bookings');
  $table=array_map(fn(array $row):array=>[bookingManagementIdentity((string)$row['booking_ref'],'Booking ID',(int)$row['id']),bookingManagementIdentity((string)$row['full_name'],'Customer ID',(int)$row['customer_id']).'<small class="booking-management-record-meta">'.e((string)$row['email']).'</small>',bookingManagementIdentity((string)$row['session_label'],'Session ID',(int)$row['session_id']),e(bookingManagementFormatDate((string)$row['start_at'])),e(bookingManagementFormatTimeRange((string)$row['start_at'],(string)$row['end_at'])),bookingManagementStatusBadge(bookingDisplayStatus($row)),money($row['grand_total']),e(bookingManagementFormatDate($row['paid_at']??null)),e($row['paid_at']?bookingManagementFormatTime((string)$row['paid_at']).' MYT':'—'),'<a class="btn btn-sm btn-outline-primary booking-management-action" href="'.e(url('booking',['task'=>'detail','event_id'=>$eventId,'order_id'=>$row['id']])).'">'.e(bookingManagementText('View')).'</a>'],$rows);
  bookingManagementTable([bookingManagementText('Booking reference'),bookingManagementText('Customer'),'Session',bookingManagementText('Session date'),bookingManagementText('Session time'),bookingManagementText('Booking status'),bookingManagementText('Total'),bookingManagementText('Payment date'),bookingManagementText('Payment time'),bookingManagementText('Actions')],$table,'booking-management-table--bookings');
  if(!$rows)echo '<p class="text-muted">'.e(bookingManagementText('No booking records')).'</p>';
  $base=['task'=>'list','event_id'=>$eventId,'search'=>$f['search'],'status'=>$f['status'],'session'=>$f['session']?$f['session']:'','from'=>$f['from'],'to'=>$f['to']];
 }
 echo '<div class="event-pagination booking-management-pagination"><span>'.($total?($offset+1).'–'.min($offset+$perPage,$total):'0').' / '.$total.'</span><nav aria-label="'.e(tr('Pagination')).'">';
 if($page>1)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url('booking',$base+['record_page'=>$page-1])).'">'.e(bookingManagementText('Previous')).'</a>';
 echo '<span>Page '.$page.' / '.$pages.'</span>';
 if($page<$pages)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url('booking',$base+['record_page'=>$page+1])).'">'.e(bookingManagementText('Next')).'</a>';
 echo '</nav></div>';bookingManagementSurfaceEnd();
}
function bookingProgress(string $active): void {
 $steps=['choose'=>'Choose tickets','checkout'=>'Review & pay','confirmed'=>'Confirmation'];
 $order=array_keys($steps);
 $current=array_search($active,$order,true);
 echo '<nav class="customer-booking-progress" aria-label="'.e(tr('Booking progress')).'"><ol>';
 foreach($order as $index=>$key){
  $state=$index<$current?' is-complete':($key===$active?' is-current':'');
  echo '<li class="customer-booking-progress__step'.$state.'"'.($key===$active?' aria-current="step"':'').'><span class="customer-booking-progress__number">'.($index+1).'</span><span>'.e(tr($steps[$key])).'</span></li>';
 }
 echo '</ol></nav>';
}
function bookingView(): void {
 $u=user();$id=(int)($_GET['order_id']??0);$eventId=(int)($_GET['event_id']??0);
 $bookingTask=is_string($_GET['task']??null)?$_GET['task']:'';
 $managementBookingTask=in_array($bookingTask,['','list','payments','detail','payment_detail','tickets','complimentary'],true);
 $managementRole=(bool)$u&&(isAdmin()||((in_array('organiser',$u['roles']??[],true))&&($_SESSION['login_portal']??'')==='organiser'))&&$managementBookingTask;
 if($managementRole){
  if(in_array($bookingTask,['tickets','complimentary'],true))bookingTicketManagementView($u);
  else bookingManagementView($u);
  return;
 }
 if($eventId){
  $ev=one("SELECT e.*,v.name AS venue_name FROM events e JOIN venues v ON v.id=e.venue_id WHERE e.id=? AND e.status='published' AND (e.visible_before_sales=1 OR e.sales_start<=NOW())",[$eventId]);must((bool)$ev,'Event not open to public.');must(venueBookingAllowed((int)$ev['venue_id']),venueBookingMessage());
  [$eventTitle,$eventDescription]=eventText((int)$ev['id'],$ev['title'],$ev['description']);
  echo '<p class="mb-3"><a class="btn btn-outline-secondary" href="'.e(url('event_details',['event_id'=>$eventId])).'">← '.e(bookingNavigationText('Back to event details')).'</a></p>';
  bookingProgress('choose');
  echo '<section class="customer-booking-event" aria-labelledby="customer-booking-event-title"><p class="customer-booking-eyebrow">'.e(tr('Choose tickets')).'</p><h2 id="customer-booking-event-title">'.e($eventTitle).'</h2><p>'.e($eventDescription).'</p><dl><div><dt>'.e(tr('Venue')).'</dt><dd>'.e($ev['venue_name']).'</dd></div><div><dt>'.e(tr('Maximum tickets per booking')).'</dt><dd>'.e($ev['max_per_order']).'</dd></div><div><dt>'.e(tr('Booking hold')).'</dt><dd>'.e($ev['hold_minutes']).' '.e(tr('minutes')).'</dd></div><div><dt>'.e(tr('Fee per paid ticket')).'</dt><dd>'.e(money($ev['fee_per_ticket'])).'</dd></div></dl></section>';
  echo '<p class="customer-booking-intro">'.e(tr('Select a session and quantity. Availability is checked again when you reserve.')).'</p>';
  $ss=all("SELECT s.*,v.name AS session_venue,v.level_no AS session_level FROM event_sessions s JOIN venues v ON v.id=s.venue_id WHERE s.event_id=? AND s.status='scheduled' AND s.end_at>NOW() ORDER BY s.start_at",[$eventId]);
  foreach($ss as $s){
   $sessionAvailable=(int)inventory((int)$s['id'])['available'];
   $cats=all("SELECT * FROM ticket_categories WHERE session_id=? AND status='active' AND type!='complimentary' ORDER BY price ASC,id",[$s['id']]);
   $availableByCategory=[];foreach($cats as $category)$availableByCategory[(int)$category['id']]=(int)inventory((int)$s['id'],(int)$category['id'])['available'];
   $hasAvailableCategory=(bool)array_filter($availableByCategory,static fn(int $available):bool=>$available>0);
   $info=sessionBookingInfo((int)$s['id']);$open=$info&&venueSessionBookingAllowed((int)$s['id'])&&eventIsOnSale($info);$canReserve=$u&&!(int)$u['force_password_change']&&in_array('customer',$u['roles'],true)&&$cats;$sessionAvailable=min($sessionAvailable,array_sum($availableByCategory));
   $start=strtotime((string)$s['start_at']);$end=strtotime((string)$s['end_at']);
   echo '<article class="customer-booking-session" data-ops-session="'.(int)$s['id'].'" data-ops-order-limit="'.(int)$ev['max_per_order'].'"><header class="customer-booking-session__head"><div><p class="customer-booking-eyebrow">'.e(tr('Session')).'</p><h3>'.e($s['label']).'</h3><p>'.e(date('D, d M Y',$start)).' · '.e(date('g:i A',$start)).'–'.e(date('g:i A',$end)).' MYT</p><p class="customer-booking-session__venue">'.e(tr('Venue')).': '.e($s['session_venue']).' · '.e(tr('Level')).' '.e($s['session_level']).'</p></div><div class="customer-booking-availability"><span>'.e(tr('Tickets available')).'</span><strong data-ops-count>'.e($sessionAvailable).'</strong><small>'.e(tr('of')).' '.e($s['capacity']).' '.e(tr('allocated')).'</small></div></header>';
   echo '<p class="ops-status" data-ops-status role="status">'.e($open?($sessionAvailable?'Available':'No tickets currently available'):'Ticket sales are currently closed.').'</p>';
   if(!$cats)echo '<p class="text-muted">'.e(tr('No public ticket categories are available for this session.')).'</p>';
   elseif($canReserve)startForm('reserve',['session_id'=>$s['id']]);
   if($cats){
    echo '<div class="customer-booking-ticket-list">';
    foreach($cats as $c){
     $available=$availableByCategory[(int)$c['id']]??0;
     $quantityMax=min(100,(int)$ev['max_per_order'],$available);
     $fieldId='booking-qty-'.(int)$s['id'].'-'.(int)$c['id'];
     echo '<article class="customer-booking-ticket"><div class="customer-booking-ticket__details"><h4>'.e($c['name']).'</h4><span class="customer-booking-ticket__type">'.e(tr($c['type']==='free'?'Free admission':'Paid ticket')).'</span>';
     if(!empty($c['eligibility']))echo '<p>'.e(tr('Eligibility')).': '.e($c['eligibility']).'</p>';
     if(!empty($c['description']))echo '<p>'.e($c['description']).'</p>';
     echo '<strong class="customer-booking-ticket__price">'.e($c['type']==='free'?tr('Free admission'):money($c['price'])).'</strong>';
     if($c['type']==='paid'&&(float)$ev['fee_per_ticket']>0)echo '<small>'.e(tr('Plus fee per ticket')).': '.e(money($ev['fee_per_ticket'])).'</small>';
     echo '<small data-ops-category="'.(int)$c['id'].'">'.e($available).' '.e(tr('available')).'</small></div>';
     if($canReserve)echo '<div class="customer-booking-quantity"><label for="'.e($fieldId).'">'.e(tr('Quantity')).'</label><div class="t4y-selection-stepper" data-selection-stepper><button type="button" data-selection-minus hidden aria-label="'.e(bookingNavigationText('Decrease quantity').' — '.$c['name']).'">−</button><input id="'.e($fieldId).'" aria-label="'.e(tr('Quantity')).' '.e($c['name']).'" aria-describedby="'.e($fieldId).'-help" class="form-control" type="number" inputmode="numeric" name="qty['.(int)$c['id'].']" min="0" max="'.$quantityMax.'" step="1" value="0"'.('').'><button type="button" data-selection-plus hidden aria-label="'.e(bookingNavigationText('Increase quantity').' — '.$c['name']).'">+</button></div><small id="'.e($fieldId).'-help">'.e(tr('Maximum')).' '.$quantityMax.'</small></div>';
     elseif(!$available)echo '<span class="badge text-bg-secondary">'.e(tr('Sold out')).'</span>';
     echo '</article>';
    }
    echo '</div>';
   }
   if($canReserve){
    echo '<p class="small text-muted">'.e(tr('The per-order limit applies across all selected ticket categories. Free admission has no payment fee.')).'</p>';
    if(bundleOfferSchemaReady()){
     $offers=all("SELECT b.name,b.discount_percent,b.minimum_quantity,b.max_uses,b.starts_at,b.ends_at,b.event_id,b.active,(SELECT COUNT(*) FROM bundle_redemptions r WHERE r.bundle_offer_id=b.id) used FROM bundle_offers b WHERE b.active=1 AND b.discount_percent IS NOT NULL AND (b.event_id IS NULL OR b.event_id=?) ORDER BY b.discount_percent DESC",[$info['event_id']]);
     $offers=array_values(array_filter($offers,fn(array $offer):bool=>bundleOfferEligible($offer,(int)$info['event_id'],(int)$offer['minimum_quantity'],1,time(),(int)$offer['used'])));
     if($offers){
      echo '<aside class="checkout-bundle-offers mb-3" aria-label="'.e(tr('Automatic bundle offers')).'"><h3 class="h6">'.e(tr('Automatic bundle offers')).'</h3><p class="small text-muted">'.e(tr('Offers are shown in checkout when your event and ticket quantity qualify. Compare them with other discounts before confirming.')).'</p><ul class="checkout-bundle-list mb-0">';
      foreach($offers as $offer)echo '<li><strong>'.e($offer['name']).'</strong><span>'.e($offer['discount_percent']).'% '.e(tr('off')).' · '.e(tr('Minimum')).' '.e($offer['minimum_quantity']).' '.e(tr('paid tickets')).'</span><small>'.e($offer['starts_at']).' – '.e($offer['ends_at']).' '.e(tr('MYT')).'</small></li>';
      echo '</ul></aside>';
     }
    }
    $legacyFilter=bundleOfferSchemaReady()?' AND discount_percent IS NULL':'';
    $bundles=all('SELECT id,name,price,(SELECT COALESCE(SUM(bc.qty),0) FROM bundle_components bc WHERE bc.bundle_id=bundle_offers.id) AS ticket_count FROM bundle_offers WHERE session_id=? AND active=1'.$legacyFilter,[$s['id']]);
    $bundleField='booking-bundle-'.(int)$s['id'];
    echo '<div class="mb-3"><label class="form-label" for="'.$bundleField.'">'.e(tr('Optional bundle offer')).'</label><select class="form-select" id="'.$bundleField.'" name="bundle_id"><option value="0" data-ticket-count="0">'.e(tr('None (use category quantities)')).'</option>';
    foreach($bundles as $bundle)echo '<option value="'.(int)$bundle['id'].'" data-ticket-count="'.(int)$bundle['ticket_count'].'">'.e($bundle['name'].' · '.money($bundle['price'])).'</option>';
    echo '</select></div>';
    echo '<p class="small text-muted" data-booking-selection data-ops-open="'.($open&&$sessionAvailable>0&&$hasAvailableCategory?'1':'0').'" role="status" aria-live="polite" data-limit="'.min((int)$info['max_per_order'],$sessionAvailable).'" data-empty="'.e(tr('Select at least one ticket or a valid bundle.')).'" data-invalid="'.e(tr('Enter valid non-negative whole ticket quantities.')).'" data-over="'.e(tr('The selected quantity exceeds the booking limit.')).'" data-ready="'.e(tr('Ready to reserve.')).'">'.e(tr('Select at least one ticket or a valid bundle.')).'</p>';
    endForm(tr('Reserve selected tickets'));
   }elseif($u&&$open&&!in_array('customer',$u['roles'],true))echo '<p>'.e(tr('Only customer accounts can book tickets.')).'</p>';
  }
  if(!$ss)echo '<p class="alert alert-info">'.e(tr('No upcoming sessions are available for this event.')).'</p>';
  echo '<link rel="stylesheet" href="assets/booking-selection.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-selection.css')).'"><script defer src="assets/booking-selection.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-selection.js')).'"></script>';
  echo '<p><a class="btn btn-outline-primary" href="'.e(url(user()?'customer_events':'home')).'">← '.e(tr('Back to events')).'</a></p>';
  return;
 }
 if(!$u){echo '<p>Browse <a href="?page=home">public events</a> or sign in to view bookings.</p>';return;}
 if(!$id && in_array('customer',$u['roles'],true) && ($_SESSION['login_portal']??'customer')==='customer'){ customerBookingsView($u);return; }
 if($id){
  $o=one('SELECT o.*,s.start_at,s.end_at,s.label session_label,v.name venue_name,e.id event_id,e.category_tag,e.title event_title FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN venues v ON v.id=s.venue_id JOIN events e ON e.id=s.event_id WHERE o.id=?',[$id]);
  must((bool)$o && ((int)$o['user_id']===(int)$u['id']||isAdmin()),'Booking access denied.');
  $owner=(int)$o['user_id']===(int)$u['id'];
  $items=all('SELECT bi.*,c.name category_name,c.type category_type FROM booking_items bi JOIN ticket_categories c ON c.id=bi.category_id WHERE bi.order_id=? ORDER BY bi.id',[$id]);
  $o['event_category_id']=function_exists('promotionSchemaReady')&&promotionSchemaReady()?bookingEventCategoryId((int)$o['event_id']):null;
  $status=bookingDisplayStatus($o);
  if(!adminTaskEnabled()&&$owner&&$status==='paid'){
   bookingProgress('confirmed');
   echo '<section class="customer-booking-confirmation" aria-labelledby="customer-booking-confirmation-title"><p class="customer-booking-eyebrow">'.e(tr('Booking reference')).' · '.e($o['booking_ref']).'</p><h2 id="customer-booking-confirmation-title">'.e(tr('Booking confirmed')).'</h2><p role="status">'.e(tr('Your booking is confirmed. Your tickets are ready in My tickets.')).'</p><dl><div><dt>'.e(tr('Event')).'</dt><dd>'.e($o['event_title']).'</dd></div><div><dt>'.e(tr('Session')).'</dt><dd>'.e($o['session_label']).' · '.e($o['start_at']).' MYT</dd></div><div><dt>'.e(tr('Venue')).'</dt><dd>'.e($o['venue_name']).'</dd></div></dl><dl class="customer-booking-totals"><div><dt>'.e(tr('Subtotal')).'</dt><dd>'.e(money($o['subtotal'])).'</dd></div><div><dt>'.e(tr('Discount')).'</dt><dd>−'.e(money($o['discount_total'])).'</dd></div><div><dt>'.e(tr('Fees')).'</dt><dd>'.e(money($o['fee_total'])).'</dd></div><div class="customer-booking-totals__grand"><dt>'.e(tr('Total paid')).'</dt><dd>'.e(money($o['grand_total'])).'</dd></div></dl><div class="customer-booking-confirmation__actions"><a class="btn btn-primary" href="'.e(url('customer_tickets',['order_id'=>$id])).'">'.e(tr('View my tickets')).'</a><a class="btn btn-outline-primary" href="'.e(url('customer_bookings')).'">'.e(tr('View my bookings')).'</a><a class="btn btn-outline-primary" href="'.e(url('ticket_pdf',['order_id'=>$id,'document'=>'receipt'])).'">'.e(tr('Payment receipt')).'</a></div></section>';
   return;
  }
  if(!adminTaskEnabled()&&$owner){
   echo '<p class="mb-3"><a class="btn btn-outline-secondary" href="'.e(url('customer_bookings')).'">← '.e(bookingNavigationText('Back to my bookings')).'</a></p>';
   bookingProgress('checkout');
  }
  if(adminTaskEnabled()&&adminTaskIs('order_payments')){panel('Payment attempts');$pay=all('SELECT method,status,amount,created_at FROM payment_transactions WHERE order_id=? ORDER BY id DESC',[$id]);tbl(['Method','Status','Amount','Recorded at'],array_map(fn($t)=>[e($t['method']),b($t['status']),money($t['amount']),e($t['created_at'])],$pay));endPanel();return;}
  if(adminTaskIs('detail')){panel('Order '.$o['booking_ref']);if(!adminTaskEnabled()&&$owner)echo '<div id="booking-review" tabindex="-1" class="t4y-booking-review"></div>';echo '<p>Event: '.e($o['event_title']).' · Session: '.e($o['session_label']).' · '.e($o['start_at']).' MYT · Status: '.b($status).'</p>';
  if(!adminTaskEnabled())echo '<p class="customer-booking-context">'.e(tr('Venue')).': '.e($o['venue_name']).'</p>';
  if(!adminTaskEnabled()){
   echo '<div class="table-responsive customer-booking-summary-table"><table class="table"><thead><tr><th>'.e(tr('Ticket')).'</th><th>'.e(tr('Quantity')).'</th><th>'.e(tr('Ticket price')).'</th><th>'.e(tr('Fee')).'</th><th>'.e(tr('Line total')).'</th></tr></thead><tbody>';
   foreach($items as $item){$price=cents($item['unit_price']);$unitFee=cents($item['unit_fee']);$quantity=(int)$item['qty'];echo '<tr><td>'.e($item['category_name']).'</td><td>'.$quantity.'</td><td>'.e($price===0?tr('Free admission'):money($item['unit_price'])).'</td><td>'.e(money($item['unit_fee'])).'</td><td>'.e(money(myr(($price+$unitFee)*$quantity))).'</td></tr>';}
   echo '</tbody></table></div><dl class="customer-booking-totals"><div><dt>'.e(tr('Subtotal')).'</dt><dd>'.e(money($o['subtotal'])).'</dd></div><div><dt>'.e(tr('Discount')).'</dt><dd>−'.e(money($o['discount_total'])).'</dd></div><div><dt>'.e(tr('Fees')).'</dt><dd>'.e(money($o['fee_total'])).'</dd></div><div class="customer-booking-totals__grand"><dt>'.e(tr('Total payable')).'</dt><dd>'.e(money($o['grand_total'])).'</dd></div></dl>';
  }
  if(adminTaskEnabled()){
   tbl(['Category','Quantity','Unit price','Unit fee','Before discounts'],array_map(fn($item)=>[e($item['category_name']),e($item['qty']),money($item['unit_price']),money($item['unit_fee']),money(myr((cents($item['unit_price'])+cents($item['unit_fee']))*(int)$item['qty']))],$items));
   tbl(['Subtotal','Discount','Fees','Grand total'],[[money($o['subtotal']),money($o['discount_total']),money($o['fee_total']),money($o['grand_total'])]]);
  }
  if($o['discount_source']==='bundle'&&bundleOfferSchemaReady()){
   $bundleOffer=one('SELECT name FROM bundle_offers WHERE id=? AND discount_percent IS NOT NULL',[$o['discount_ref']]);
   if($bundleOffer){panel('Bundle price breakdown');echo '<p>'.e($bundleOffer['name']).' · '.e(tr('Bundle savings apply to eligible paid tickets; ticket fees remain included.')).'</p>';tbl(['Original price (including fees)','Discount','Savings','Final payable'],[[money(myr(cents($o['subtotal'])+cents($o['fee_total']))),money($o['discount_total']),money($o['discount_total']),money($o['grand_total'])]]);endPanel();}
  }
  if($o['discount_source']==='promo'&&function_exists('promotionSchemaReady')&&promotionSchemaReady()){
   $promotion=earlyBirdSchemaReady()
    ?one('SELECT label,campaign_category,booking_deadline FROM promotions WHERE id=?',[$o['discount_ref']])
    :one('SELECT label,campaign_category FROM promotions WHERE id=?',[$o['discount_ref']]);
   if(($promotion['campaign_category']??'')==='early_bird'&&!empty($promotion['booking_deadline'])){
    panel('Early Bird price breakdown');
    echo '<p>'.e($promotion['label']).' · book before '.e($promotion['booking_deadline']).' MYT.</p>';
    tbl(['Original price (including fees)','Discount','Savings','Final payable'],[[money(myr(cents($o['subtotal'])+cents($o['fee_total']))),money($o['discount_total']),money($o['discount_total']),money($o['grand_total'])]]);
    endPanel();
   }
  }
  if(in_array($status,['pending','failed'],true)&&$owner){
   $version=bookingCheckoutVersion($o,$items);
   $attempts=(int)scalar('SELECT COUNT(*) FROM payment_transactions WHERE order_id=?',[$id]);
   $canEdit=bookingEditable($o,$attempts,time());
   $canRemoveForEdit=$attempts===0&&$o['status']==='pending'&&!empty($o['discount_source']);
   if($attempts===0){
    $candidates=bookingDiscountCandidates($o,$items,(int)$u['id']);$recommended=bookingBestDiscount($candidates);
    panel('Rewards & Discounts');
    $loyalty=bookingLoyaltySummary((int)$u['id'],cents($o['subtotal']));
    $loyaltyRateLabel=rtrim(rtrim(number_format((float)$loyalty['rate'],4,'.',''),'0'),'.');
    $selectedChoice=($o['discount_source']??null)==='points'?'points':(($o['discount_source']??null)!==null?$o['discount_source'].':'.(int)$o['discount_ref']:'');
    $selectedLabel=null;
    foreach($candidates as $candidate)if($candidate['source']===$o['discount_source']&&($candidate['source']==='points'||(int)$candidate['ref']===(int)$o['discount_ref'])){$selectedLabel=$candidate['label'];break;}
    if($o['discount_source']==='points'&&$selectedLabel!==null)$selectedLabel='Loyalty points · '.number_format((int)$o['discount_ref']).' '.tr('points');
    if(($o['discount_source']??null)!==null){
     if($selectedLabel===null)echo '<p class="alert alert-warning" role="status">'.e(tr('This offer is no longer available for this booking. Select another eligible discount or remove it.')).'</p>';
     $selectedLabel??=tr('Selected discount will be revalidated before payment');
     echo '<div class="checkout-discount-current mb-3" role="status"><div><span>'.e(tr('Currently selected')).'</span><strong>'.e($selectedLabel).'</strong></div><strong class="checkout-discount-amount">−'.money($o['discount_total']).'</strong></div>';
    }
    $baseSubtotal=cents($o['subtotal']);$baseFees=cents($o['fee_total']);$bestChoice=$recommended['choice']??'';
    echo '<div class="checkout-discounts" data-checkout-discounts data-subtotal-cents="'.$baseSubtotal.'" data-fee-cents="'.$baseFees.'" data-points-balance="'.(int)$loyalty['balance'].'" data-currency-format="'.e(money('0.00')).'">';
    echo '<p class="small text-muted">'.e(tr('Choose one eligible discount. Offers cannot be combined. Preview values are estimates; the server recalculates eligibility, savings and payment totals.')).'</p>';
    if($candidates){
     startForm('select_booking_discount',['order_id'=>$id,'checkout_version'=>$version]);
     echo '<fieldset class="checkout-discount-options"><legend>'.e(tr('Eligible offers')).'</legend>';
     $optionIndex=0;
     foreach($candidates as $candidate){
      $choice=(string)$candidate['choice'];$isPoints=$candidate['source']==='points';$isBest=$choice===$bestChoice;$optionId='checkout-discount-choice-'.$optionIndex++;
      echo '<div class="checkout-discount-option'.($isBest?' is-best':'').($choice===$selectedChoice?' is-selected':'').'"><input id="'.$optionId.'" type="radio" name="discount_choice" value="'.e($choice).'" data-discount-cents="'.(int)$candidate['discount'].'"'.($isPoints?' data-points-option data-rate="'.e((string)$candidate['rate']).'"':'').' '.($choice===$selectedChoice?'checked':'').' required><span class="checkout-discount-option__body"><label class="checkout-discount-option__heading" for="'.$optionId.'"><strong>'.e($candidate['label']).'</strong>'.($isBest?'<span class="checkout-discount-best">'.e(tr('Best eligible discount')).'</span>':'').'</label><span class="checkout-discount-option__saving">'.e(tr('Savings')).': '.money(myr((int)$candidate['discount'])).'</span>';
      if($isPoints){
       echo '<span class="checkout-loyalty-facts">'.e(tr('Available points')).': <strong>'.number_format((int)$loyalty['balance']).'</strong> · '.e(tr('Redemption rate')).': <strong>'.e($loyaltyRateLabel).' MYR '.e(tr('per point')).'</strong> · '.e(tr('Maximum redeemable points')).': <strong>'.number_format((int)$loyalty['maximum_points']).'</strong></span>';
       $pointsValue=($o['discount_source']??null)==='points'?(int)$o['discount_ref']:(int)$loyalty['maximum_points'];
       $pointsValue=max(1,min((int)$loyalty['maximum_points'],$pointsValue));
       echo '<span class="checkout-points-controls" data-points-controls hidden><span class="checkout-points-control"><span>'.e(tr('Points to redeem')).'</span><input id="checkout-points-slider" type="range" min="1" max="'.(int)$loyalty['maximum_points'].'" value="'.$pointsValue.'" aria-label="'.e(tr('Points to redeem')).'" data-points-slider disabled></span><span class="checkout-points-control"><span>'.e(tr('Enter points')).'</span><input id="checkout-points-number" class="form-control" type="number" name="redeem_points" min="1" max="'.(int)$loyalty['maximum_points'].'" step="1" value="'.$pointsValue.'" aria-label="'.e(tr('Enter points')).'" data-points-number disabled></span><button class="btn btn-sm btn-outline-secondary" type="button" data-use-max disabled>'.e(tr('Use maximum points')).'</button></span>';
      }
      echo '</span></div>';
     }
     echo '<div class="checkout-discount-option checkout-discount-code-option"><input id="checkout-discount-code-choice" type="radio" name="discount_choice" value="promo_code" data-code-option '.($selectedChoice==='promo_code'?'checked':'').' required><span class="checkout-discount-option__body"><label class="checkout-discount-option__heading" for="checkout-discount-code-choice"><strong>'.e(tr('Promo or creator code')).'</strong></label><span class="small">'.e(tr('Enter a manual promotion or creator code. Codes and offer eligibility are checked securely before applying.')).'</span></span></div>';
     echo '<div class="checkout-discount-code" data-code-controls hidden><label for="checkout-promo-code">'.e(tr('Enter promo or creator code')).'</label><input id="checkout-promo-code" class="form-control" type="text" name="promo_code" maxlength="100" autocomplete="off" disabled></div>';
     echo '</fieldset><div class="checkout-discount-preview" data-discount-preview role="status" aria-live="polite"><h4>'.e(tr('Your checkout preview')).'</h4><dl><div><dt>'.e(tr('Savings preview')).'</dt><dd data-preview-savings>'.e(money('0.00')).'</dd></div><div><dt>'.e(tr('Remaining points')).'</dt><dd data-preview-points>'.number_format((int)$loyalty['balance']).'</dd></div><div><dt>'.e(tr('Total payable')).'</dt><dd data-preview-total>'.e(money(myr($baseSubtotal+$baseFees))).'</dd></div></dl><p class="small mb-0">'.e(tr('This preview does not change your booking total until you apply the discount.')).'</p></div>';
     echo '<button class="btn btn-primary" type="submit">'.e(tr('Apply discount')).'</button></form>';
    }else{
     echo '<p class="checkout-discount-empty">'.e(tr('No campaign or bundle offers are eligible for this booking yet. You can still try a manual promotion or creator code.')).'</p>';
     startForm('select_booking_discount',['order_id'=>$id,'checkout_version'=>$version]);
     echo '<fieldset class="checkout-discount-options"><legend>'.e(tr('Promo or creator code')).'</legend><div class="checkout-discount-code"><label for="checkout-promo-code">'.e(tr('Enter promo or creator code')).'</label><input id="checkout-promo-code" class="form-control" type="text" name="promo_code" maxlength="100" autocomplete="off" required></div><input type="hidden" name="discount_choice" value="promo_code"></fieldset>';
     echo '<div class="checkout-discount-preview" data-discount-preview role="status"><h4>'.e(tr('Your checkout preview')).'</h4><dl><div><dt>'.e(tr('Savings preview')).'</dt><dd>'.e(money('0.00')).'</dd></div><div><dt>'.e(tr('Remaining points')).'</dt><dd>'.number_format((int)$loyalty['balance']).'</dd></div><div><dt>'.e(tr('Total payable')).'</dt><dd>'.e(money(myr($baseSubtotal+$baseFees))).'</dd></div></dl><p class="small mb-0">'.e(tr('This preview does not change your booking total until you apply the discount.')).'</p></div>';
     echo '<button class="btn btn-primary" type="submit">'.e(tr('Apply discount')).'</button></form>';
    }
    if($loyalty['enabled']&&$loyalty['maximum_points']===0){
     echo '<aside class="checkout-loyalty-unavailable"><h4>'.e(tr('Loyalty points')).'</h4><p>'.e(tr('Available points')).': <strong>'.number_format((int)$loyalty['balance']).'</strong> · '.e(tr('Redemption rate')).': <strong>'.e($loyaltyRateLabel).' MYR '.e(tr('per point')).'</strong> · '.e(tr('Maximum redeemable points')).': <strong>0</strong></p><p class="mb-0">'.e($loyalty['balance']>0?tr('No points can be redeemed for this booking under the configured rate and 10% limit.'):tr('You do not have enough available points to redeem for this booking.')).'</p></aside>';
    }elseif(!$loyalty['enabled']){
     echo '<aside class="checkout-loyalty-unavailable"><h4>'.e(tr('Loyalty points')).'</h4><p class="mb-0">'.e(tr('Loyalty redemption is currently unavailable.')).'</p></aside>';
    }
    if(($o['discount_source']??null)!==null){
     startForm('select_booking_discount',['order_id'=>$id,'checkout_version'=>$version]);
     echo '<input type="hidden" name="discount_choice" value="none"><button class="btn btn-outline-secondary mt-2" type="submit">'.e(tr('Remove discount')).'</button></form>';
    }
    echo '<script defer src="assets/checkout-discounts.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/checkout-discounts.js')).'"></script></div>';
    endPanel();
   }
   if($canEdit){
    echo '<section id="booking-edit" class="t4y-booking-editor" aria-labelledby="booking-edit-title"><h3 id="booking-edit-title" class="h6">'.e(bookingNavigationText('Edit ticket quantities')).'</h3><p class="small text-muted">'.e(bookingNavigationText('Original ticket categories only. Updating does not extend the reservation. Review your new total before paying.')).'</p>';
    startForm('update_booking',['order_id'=>$id,'checkout_version'=>$version]);
    $sessionId=(int)$o['session_id'];$editInfo=sessionBookingInfo($sessionId);
    $oldQuantity=array_sum(array_map(fn($item)=>(int)$item['qty'],$items));
    $editLimit=max(0,min((int)($editInfo['max_per_order']??0),$oldQuantity+(int)inventory($sessionId)['available']));
    echo '<div data-booking-editor-quantities data-limit="'.$editLimit.'" data-invalid="'.e(bookingNavigationText('Select at least one ticket within the available limits.')).'" data-unsaved="'.e(bookingNavigationText('Preview only. Save your new quantities before paying.')).'">';
    foreach($items as $item){
     $category=(int)$item['category_id'];$qty=(int)$item['qty'];$price=cents($item['unit_price']);$fee=cents($item['unit_fee']);
     $max=max(0,min(100,$editLimit,$qty+(int)inventory($sessionId,$category)['available']));$inputId='booking-edit-qty-'.$category;
     echo '<div class="t4y-editor-ticket" data-editor-ticket data-unit-cents="'.($price+$fee).'"><div><label class="t4y-editor-ticket-name" for="'.$inputId.'">'.e($item['category_name']).'</label><div class="small text-muted">'.e(money($item['unit_price'])).' '.e(tr('per ticket')).($fee>0?' · '.e(tr('Fee')).': '.e(money($item['unit_fee'])):'').'</div></div><div class="t4y-editor-stepper"><button type="button" data-editor-minus hidden aria-label="'.e(bookingNavigationText('Decrease quantity').' — '.$item['category_name']).'">−</button><input class="form-control" id="'.$inputId.'" type="number" name="qty['.$category.']" value="'.$qty.'" min="0" max="'.$max.'" step="1" inputmode="numeric" required data-editor-qty><button type="button" data-editor-plus hidden aria-label="'.e(bookingNavigationText('Increase quantity').' — '.$item['category_name']).'">+</button></div></div>';
    }
    echo '<div class="t4y-editor-preview"><span>'.e(bookingNavigationText('Updated price preview')).'</span><strong data-editor-total aria-live="polite" aria-atomic="true">'.e(money($o['grand_total'])).'</strong></div><p class="small text-muted mb-2" data-editor-note role="status">'.e(bookingNavigationText('Preview only. Save your new quantities before paying.')).'</p></div>';
    echo '<button class="btn btn-primary t4y-editor-update" type="submit" data-editor-save>'.e(bookingNavigationText('Update booking')).'</button></form><script defer src="assets/booking-edit-quantity.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-edit-quantity.js')).'"></script>';
    echo '</section>';
   }elseif($canRemoveForEdit){
    echo '<section id="booking-edit" class="t4y-booking-editor"><h3 class="h6">'.e(bookingNavigationText('Edit ticket quantities')).'</h3><p class="small text-muted">'.e(bookingNavigationText('Remove the selected discount before changing ticket quantities. You can select an eligible discount again after updating.')).'</p>';
    echo '</section>';
   }elseif($attempts>0){
    echo '<p class="small text-muted">'.e(bookingNavigationText('Ticket quantities are locked after a payment attempt. You may retry payment while the reservation is valid.')).'</p>';
   }
   bookingPaymentView($o,$version);echo '<div class="mt-3">'.postButton('cancel_order','Cancel booking','btn btn-outline-danger',['order_id'=>$id]).'</div>';
  }elseif($status==='expired')echo '<p class="alert alert-warning">This reservation expired. Inventory has been released. Make a new booking to continue.</p>';
  if(adminTaskEnabled())endPanel();}
  if(adminTaskIs('order_tickets')){if(adminTaskEnabled())panel('Issued tickets');if($o['status']==='paid'){
   echo '<p>Paid: '.e($o['paid_at']).'. <a href="'.e(url('ticket_pdf',['order_id'=>$id])).'">Download ticket summary (PDF)</a></p>';
   $ts=all('SELECT t.*,c.name category_name FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id WHERE bi.order_id=? ORDER BY t.id',[$id]);
   echo '<div class="row g-3">';foreach($ts as $t){
    echo '<div class="col-lg-6"><div class="card"><div class="card-body"><h3 class="h6">'.e($t['ticket_code']).' · '.e($t['category_name']).'</h3><p>Status: '.b($t['status']).' · '.e($t['holder_email']).'</p><p>Paid ticket: '.money($t['paid_amount']).' + fee '.money($t['fee_paid']).'</p>';
    if(($owner||!adminTaskEnabled())&&$t['status']==='valid'&&!$t['checked_in_at']){echo '<a href="'.e(url('support',['ticket_id'=>$t['id']])).'">Request refund</a> · ';startForm('transfer_request',['ticket_id'=>$t['id']]);field('recipient_email','Formal transfer recipient email','email');endForm('Invite transfer');}
    echo '</div></div></div>';
   }echo '</div>';
  }
  if(adminTaskEnabled()){if($o['status']!=='paid')echo '<p>No tickets issued for this booking yet.</p>';endPanel();}}
  if(!adminTaskEnabled()){$pay=all('SELECT * FROM payment_transactions WHERE order_id=? ORDER BY id DESC',[$id]);if($pay){echo '<h3 class="h6 mt-3">Payment attempt history</h3>';tbl(['Method','Status','Amount','At'],array_map(fn($t)=>[e(bookingPaymentLabel($t['method'],$t['provider']??null)),b($t['status']),money($t['amount']),e($t['created_at'])],$pay));}
  endPanel();}return;
 }
 if(adminTaskEnabled()&&(adminTaskIs('tickets')||adminTaskIs('payments'))){adminTaskRecordList(adminTaskCurrent('booking'));return;}
 if(!adminTaskIs('list'))return;
 $filters=bookingHistoryFilters(isAdmin()?null:(int)$u['id'],$_GET);
 $orders=all('SELECT o.*,s.label,s.start_at,e.title FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id'.$filters['where'].esSortOrder('booking_history').' LIMIT 100',$filters['params']);
 esSortBar('booking_history');
 panel('Booking history');bookingHistoryForm('booking',$filters);
 tbl(['Reference','Event','Session','Status','Total','Hold / Paid','View'],array_map(fn($o)=>[e($o['booking_ref']),e($o['title']),e($o['label'].' · '.$o['start_at']),b(bookingDisplayStatus($o)),money($o['grand_total']),e($o['paid_at']??$o['hold_expires_at']),'<a href="'.e(url('booking',['order_id'=>$o['id']])).'">Open</a>'],$orders));endPanel();
 if(!adminTaskEnabled())echo '<a href="?page=home" class="btn btn-primary">Browse public events</a>';
}
/** JAY-owned financial settlement: called only after Support approval under a transaction. */
function bookingRefundSettlement(array $case,string $outcome): void {
 must($case['type']==='refund'&&$case['approval_status']==='approved','A separate approved Support decision is required.');
 must(in_array($outcome,['success','failed'],true),'Invalid refund simulation result.');
 must($case['financial_status']!=='completed','Refund was already completed.');
 $t=one('SELECT * FROM tickets WHERE id=? FOR UPDATE',[$case['ticket_id']]);must((bool)$t&&$t['status']==='refund_pending','Ticket not pending eligible refund.');
 $attempts=all('SELECT id,status FROM refund_transactions WHERE case_id=? FOR UPDATE',[$case['id']]);
 foreach($attempts as $attempt)must(($attempt['status']??'')!=='completed','A completed refund is already recorded for this request.');
 $completedForTicket=one("SELECT id FROM refund_transactions WHERE ticket_id=? AND status='completed' FOR UPDATE",[$t['id']]);
 must(!$completedForTicket,'A completed refund is already recorded for this ticket.');
 $idempotency='RFD-'.$case['id'].'-'.substr(token(8),0,12);
 q('INSERT INTO refund_transactions(case_id,ticket_id,amount,status,idempotency_key) VALUES(?,?,?,?,?)',[$case['id'],$t['id'],$case['estimate'],$outcome==='success'?'completed':'failed',$idempotency]);
 if($outcome==='failed'){
  q("UPDATE support_cases SET financial_status='needs_action' WHERE id=?",[$case['id']]);audit('refund_financial_failure','support_cases',(int)$case['id']);return;
 }
 q("UPDATE support_cases SET financial_status='completed',status='resolved' WHERE id=?",[$case['id']]);
 q("UPDATE tickets SET status='refunded' WHERE id=?",[$t['id']]);
 $o=one('SELECT o.*,bi.unit_price FROM booking_orders o JOIN booking_items bi ON bi.order_id=o.id WHERE bi.id=?',[$t['booking_item_id']]);
 if($o)bookingRefundRewardEntries($o,(int)$t['id']);
 notify((int)$case['user_id'],'Refund completed','Your approved refund '.money($case['estimate']).' is complete (simulation). Ticket '.$t['ticket_code'].' is no longer valid.');
 audit('refund_completed','support_cases',(int)$case['id']);
}

function bookingRefundRewardEntries(array $order,int $ticketId): void {
 $userId=(int)$order['user_id'];$orderId=(int)$order['id'];
 one('SELECT id FROM users WHERE id=? FOR UPDATE',[$userId]);
 $refunds=all("SELECT rt.amount FROM refund_transactions rt JOIN tickets t ON t.id=rt.ticket_id JOIN booking_items bi ON bi.id=t.booking_item_id WHERE bi.order_id=? AND rt.status='completed' ORDER BY rt.id",[$orderId]);
 $refundedPaid=0;foreach($refunds as $row)$refundedPaid+=cents($row['amount']);
 $earningRows=all("SELECT id,points_delta FROM reward_ledger WHERE order_id=? AND entry_type='earn' AND points_delta>0",[$orderId]);
 $earned=0;$earningIds=[];foreach($earningRows as $row){$earned+=(int)$row['points_delta'];$earningIds[]=(int)$row['id'];}
 $alreadyReversed=abs((int)scalar("SELECT COALESCE(SUM(points_delta),0) FROM reward_ledger WHERE order_id=? AND entry_type='refund_reversal'",[$orderId]));
 $toReverse=rewardRefundTargetPoints($earned,$refundedPaid,cents($order['grand_total']),$alreadyReversed);
 if($toReverse>0)rewardsRecordDebit($userId,$toReverse,$orderId,'refund_reversal','refund-reversal-'.$ticketId,true,$earningIds);
 $discountTotal=cents($order['discount_total']);
 if(($order['discount_source']??null)!=='points'||$discountTotal<=0||$refundedPaid<=0)return;
 if(rewardsSchemaReady()){
  $redemptions=all("SELECT id,points_delta,source_ledger_id,expires_at FROM reward_ledger WHERE order_id=? AND entry_type='redeem' AND points_delta<0 ORDER BY id",[$orderId]);
  $alreadyByRedemption=[];
  foreach($redemptions as $redemption){
   $redemptionId=(int)$redemption['id'];
   $alreadyByRedemption[$redemptionId]=(int)scalar("SELECT COALESCE(SUM(points_delta),0) FROM reward_ledger WHERE reverses_ledger_id=? AND entry_type='redeem_restore'",[$redemptionId]);
  }
  $allocations=rewardRestorationAllocations($redemptions,$refundedPaid,cents($order['grand_total']),$alreadyByRedemption);
  foreach($redemptions as $redemption){
   $redemptionId=(int)$redemption['id'];$restore=(int)($allocations[$redemptionId]??0);if($restore<=0)continue;
   rewardsWriteLedgerEntry($userId,$orderId,$restore,'redeem_restore','restore-'.$ticketId.'-'.$redemptionId,$redemption['expires_at']??null,$redemption['source_ledger_id']?(int)$redemption['source_ledger_id']:null,$redemptionId);
  }
  return;
 }
 $redemptions=all("SELECT points_delta FROM reward_ledger WHERE order_id=? AND entry_type='redeem' AND points_delta<0",[$orderId]);
 $redeemed=0;foreach($redemptions as $redemption)$redeemed+=abs((int)$redemption['points_delta']);
 $already=(int)scalar("SELECT COALESCE(SUM(points_delta),0) FROM reward_ledger WHERE order_id=? AND entry_type='redeem_restore'",[$orderId]);
 $restore=rewardRestoreTargetPoints($redeemed,$refundedPaid,cents($order['grand_total']),$already);
 if($restore>0)rewardsWriteLedgerEntry($userId,$orderId,$restore,'redeem_restore','restore-'.$ticketId);
}
