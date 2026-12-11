<?php
declare(strict_types=1);
require_once __DIR__.'/BookingQrLabels.php';
/** Customer ticket wallet. Group admission uses one signed booking payload; individual records remain for refunds and history. */
function customerTicketSelect(): string {
 return "SELECT t.*,c.name AS category_name,o.id AS order_id,o.booking_ref,o.status AS order_status,e.title,e.status AS event_status,s.label AS session_label,s.start_at,s.end_at,s.status AS session_status,v.name AS venue_name FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN ticket_categories c ON c.id=bi.category_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id WHERE o.user_id=? AND o.status='paid' AND LOWER(t.holder_email)=LOWER(?)";
}
function customerTicketBucketSql(string $bucket): string {
 $available="t.status='valid' AND t.checked_in_at IS NULL AND e.status IN ('published','ongoing') AND s.status='scheduled' AND s.end_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)";
 $unavailable="t.status<>'valid' OR e.status IN ('cancelled','postponed','draft','archived') OR s.status<>'scheduled'";
 return match($bucket){'upcoming'=>' AND ('.$available.')','unavailable'=>' AND ('.$unavailable.')','past'=>' AND NOT ('.$available.') AND NOT ('.$unavailable.')',default=>''};
}
function customerTicketCanPresent(array $t,?int $now=null): bool {
 return $t['order_status']==='paid'&&$t['status']==='valid'&&empty($t['checked_in_at'])&&in_array($t['event_status'],['published','ongoing'],true)&&$t['session_status']==='scheduled'&&($now??time())<=strtotime($t['end_at'])+3600;
}
function customerTicketStatus(array $t): string {
 if($t['status']!=='valid')return (string)$t['status'];
 if(!empty($t['checked_in_at']))return 'Checked in';
 if($t['event_status']==='cancelled'||$t['session_status']==='cancelled')return 'Cancelled';
 if(in_array($t['event_status'],['postponed','draft','archived'],true)||$t['session_status']!=='scheduled')return 'Unavailable';
 return customerTicketCanPresent($t)?'Valid ticket':'Past event';
}
function customerTicketReceipt(array $u,int $id): ?array {
 // Never reconstruct a receipt from a failed attempt or from someone else's order.
 return one("SELECT o.id,o.booking_ref,o.subtotal,o.discount_total,o.fee_total,o.grand_total,o.paid_at,e.title,s.label AS session_label,s.start_at,s.end_at,v.name AS venue_name,p.id AS payment_id,p.attempt_key,p.method,p.provider,p.amount,p.created_at AS payment_at FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id JOIN payment_transactions p ON p.order_id=o.id AND p.status='success' WHERE o.id=? AND o.user_id=? AND o.status='paid' ORDER BY p.id LIMIT 1",[$id,$u['id']]);
}
function customerTicketReceiptRows(array $r): array {
 return [['Receipt reference','RCP-'.$r['payment_id']],['Booking reference',$r['booking_ref']],['Event',$r['title']],['Session',$r['start_at'].' MYT'],['Venue',$r['venue_name']],['Payment method',bookingPaymentLabel($r['method'],$r['provider']??null)],['Payment recorded at',$r['payment_at'].' MYT'],['Subtotal',money($r['subtotal'])],['Discount','−'.money($r['discount_total'])],['Fees',money($r['fee_total'])],['Total paid',money($r['amount'])]];
}
/** The receipt uses the successful payment and the original purchase lines, not admission counters. */
function customerReceiptPurchaseRows(array $r,array $items): array {
 $rows=[['Receipt reference','RCP-'.$r['payment_id']],['Booking reference',$r['booking_ref']],['Transaction reference',$r['attempt_key']],['Payment method',bookingPaymentLabel($r['method'],$r['provider']??null)],['Payment recorded at',$r['payment_at'].' MYT'],['Event',$r['title']],['Session',$r['session_label']],['Date & time',$r['start_at'].' – '.$r['end_at'].' MYT'],['Venue',$r['venue_name']]];
 foreach($items as $item)$rows[]=['Ticket category',$item['category_name'].' × '.$item['qty']];
 return $rows;
}
function customerReceiptPass(array $group,bool $printing=false): void {
 $eligible=array_values(array_filter($group,'customerTicketCanPresent'));
 echo '<section class="es-receipt-panel es-receipt-pass"><h3>'.e(tr('Your admission pass')).'</h3>';
 if(!$eligible){echo '<p class="es-ticket-unavailable">'.e(tr('Admission is unavailable for this ticket.')).'</p></section>';return;}
 $first=$eligible[0];
 echo '<div class="es-ticket-qr"><strong>EventSphere.</strong><canvas width="232" height="232" data-admission-qr="'.e(bookingAdmissionPayload((int)$first['order_id'],(string)$first['booking_ref'])).'" '.($printing?'':'data-es-qr-enlarge="'.e(bookingQrViewText('Enlarge QR code')).'" data-es-qr-close="'.e(tr('Close')).'"').' aria-label="'.e(tr('Booking admission QR')).'"></canvas>'.($printing?'':'<span class="es-qr-hint">'.e(bookingQrViewText('Click QR to enlarge')).'</span>').'<strong>'.e(tr('Booking admission QR')).'</strong><p>'.e(tr('Present this QR code to staff at the entrance.')).'</p></div>';
 // Staff manual admission currently accepts a real TK code per ticket, not a booking reference.
 echo '<div class="es-ticket-manual"><strong>'.e(tr(count($eligible)===1?'Manual admission code':'Manual admission codes')).'</strong>';
 foreach($eligible as $ticket){$code=(string)$ticket['ticket_code'];echo '<div class="es-receipt-code"><code>'.e($code).'</code>';if(!$printing)echo '<button class="btn btn-sm btn-outline-secondary" type="button" data-ticket-copy="'.e($code).'" data-copied="'.e(tr('Copied')).'">'.e(tr('Copy code')).'</button>';echo '</div>';}
 echo '<p>'.e(tr('If the QR cannot be scanned, present the appropriate manual code to staff.')).'</p></div></section>';
}
function customerReceiptContent(array $r,array $items,array $group,bool $printing=false): void {
 echo '<div class="es-receipt-layout"><section class="es-receipt-success"><div class="es-receipt-check" aria-hidden="true">✓</div><h2>'.e(tr($r['method']==='free'?'Booking confirmed':'Payment successful!')).'</h2><p>'.e(tr('Your booking has been confirmed.')).'</p><strong>'.e(money($r['amount'])).'</strong><p>'.e(tr('Simulated payment — no real money collected.')).'</p></section><section class="es-receipt-panel"><h3>'.e(tr('Payment receipt')).'</h3><dl class="es-receipt-facts">';
 foreach(customerReceiptPurchaseRows($r,$items) as [$label,$value])echo '<div><dt>'.e(tr($label)).'</dt><dd>'.e($value).'</dd></div>';
 foreach([['Subtotal',money($r['subtotal'])],['Discount','−'.money($r['discount_total'])],['Fees',money($r['fee_total'])],['Total paid',money($r['amount'])]] as [$label,$value])echo '<div'.($label==='Total paid'?' class="es-receipt-total"':'').'><dt>'.e(tr($label)).'</dt><dd>'.e($value).'</dd></div>';
 echo '</dl><p class="es-receipt-note">'.e(tr('Original payment receipt; subsequent refunds are recorded separately.')).'</p></section>';
 customerReceiptPass($group,$printing);
 if(!$printing)echo '<div class="es-receipt-actions"><a class="btn btn-primary" href="'.e(url('ticket_pdf',['order_id'=>$r['id'],'document'=>'receipt_pass'])).'">'.e(tr('Print / Save as PDF')).'</a><a class="btn btn-outline-primary" href="'.e(url('customer_tickets',['order_id'=>$r['id']])).'">'.e(tr('View my tickets')).'</a></div>';
 echo '</div>';
}
function customerBookingReceiptPage(array $u,array $order,array $items): void {
 $r=customerTicketReceipt($u,(int)$order['id']);
 // Legacy paid orders with no successful payment record must not display a fabricated receipt.
 if(!$r){echo '<p>'.e(tr('Booking confirmed')).'. '.e(tr('Receipt not accessible.')).'</p><a class="btn btn-primary" href="'.e(url('customer_tickets',['order_id'=>$order['id']])).'">'.e(tr('View my tickets')).'</a>';return;}
 $group=all(customerTicketSelect().' AND o.id=? ORDER BY t.id',[$u['id'],$u['email'],(int)$order['id']]);
 customerTicketAssets();customerReceiptContent($r,$items,$group);
}
function customerTicketAssets(): void {
 foreach(['customer-tickets.css','booking-qr-viewer.css'] as $asset)echo '<link rel="stylesheet" href="assets/'.$asset.'?v='.e((string)filemtime(dirname(__DIR__).'/assets/'.$asset)).'">';
 foreach(['booking-demo-qr-encoder.js','customer-tickets.js','booking-qr-viewer.js'] as $asset)echo '<script defer src="assets/'.$asset.'?v='.e((string)filemtime(dirname(__DIR__).'/assets/'.$asset)).'"></script>';
}
function customerTicketFacts(array $rows): void {
 echo '<dl class="es-ticket-facts">';foreach($rows as [$label,$value])echo '<div><dt>'.e(tr($label)).'</dt><dd>'.e($value).'</dd></div>';echo '</dl>';
}
function customerBookingTicketCard(array $group,array $u,bool $printing=false,?array $receipt=null): void {
 $t=$group[0];$id=(int)$t['order_id'];$total=count($group);
 $remaining=count(array_filter($group,'customerTicketCanPresent'));
 $admitted=count(array_filter($group,static fn($ticket)=>!empty($ticket['checked_in_at'])));
 $categories=array_count_values(array_column($group,'category_name'));
 $categoryLabel=implode(' · ',array_map(static fn($name,$qty)=>$qty.' × '.$name,array_keys($categories),array_values($categories)));
 $status=$remaining?'Valid ticket':($admitted===$total?'Checked in':(in_array('Past event',array_map('customerTicketStatus',$group),true)?'Past event':'Unavailable'));
 echo '<article class="es-ticket-card"><header class="es-ticket-header"><small>EventSphere · '.e(tr('ADMISSION TICKETS')).'</small><h3>'.e($t['title']).'</h3><p>Sabah International Convention Centre</p></header><div class="es-ticket-body"><div class="es-ticket-status"><span class="badge '.($remaining?'text-bg-success':'text-bg-secondary').'">'.e(tr($status)).'</span><strong>'.e($categoryLabel).'</strong></div>';
 customerTicketFacts([['Booking reference',$t['booking_ref']],['Ticket holder',$u['full_name']??$t['holder_email']],['Session',$t['session_label']],['Date & time',$t['start_at'].' MYT'],['Venue',$t['venue_name']],['Total tickets',(string)$total]]);
 if($receipt)customerTicketReceiptView($receipt);
 if(!$printing)echo '<details class="es-booking-ticket-details" data-booking-tickets><summary class="btn btn-primary">'.e(tr('View tickets')).'</summary><div class="es-booking-ticket-expanded">';
 if($remaining){
  echo '<div class="es-ticket-qr"><canvas width="232" height="232" data-admission-qr="'.e(bookingAdmissionPayload($id,(string)$t['booking_ref'])).'" '.($printing?'':'data-es-qr-enlarge="'.e(bookingQrViewText('Enlarge QR code')).'" data-es-qr-close="'.e(tr('Close')).'"').' aria-label="'.e(tr('Booking admission QR')).'"></canvas>'.($printing?'':'<span class="es-qr-hint">'.e(bookingQrViewText('Click QR to enlarge')).'</span>').'<strong>'.e(tr('Booking admission QR')).'</strong><p>'.e(tr('Share this QR manually with your group. Staff admit only the attendees present.')).'</p></div>';
 }else echo '<p class="es-ticket-unavailable">'.e(tr('Admission is unavailable for this ticket.')).'</p>';
 echo '<div class="es-booking-ticket-records">';foreach($group as $ticket){
  echo '<div class="es-booking-ticket-record"><div><strong>'.e($ticket['ticket_code']).'</strong><small>'.e($ticket['category_name']).' · '.e(money($ticket['paid_amount'])).'</small></div><span>'.e(tr(customerTicketStatus($ticket))).'</span>';
  if(!$printing){
   if($ticket['status']==='valid'&&(empty($ticket['checked_in_at'])||$ticket['event_status']==='cancelled'||$ticket['session_status']==='cancelled'))echo '<a class="btn btn-sm btn-outline-danger" href="'.e(url('support',['ticket_id'=>$ticket['id']])).'">'.e(tr('Request refund')).'</a>';
   elseif(in_array($ticket['status'],['refund_pending','refunded'],true))echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url('support',['ticket_id'=>$ticket['id']])).'">'.e(tr('View refund status')).'</a>';
  }
  echo '</div>';
 }echo '</div>';
 if(!$printing)echo '<a class="btn btn-outline-primary" href="'.e(url('ticket_pdf',['document'=>'admission','order_id'=>$id])).'">'.e(tr('Print / save ticket PDF')).'</a></div></details>';
 echo '</div></article>';
}
function customerTicketReceiptView(array $r): void {
 echo '<details class="es-ticket-receipt"><summary>'.e(tr('View receipt')).' · '.e(money($r['amount'])).'</summary><h3>'.e(tr('Payment receipt')).'</h3><p>'.e(tr('Simulated payment — no real money collected.')).'</p>';
 customerTicketFacts(customerTicketReceiptRows($r));echo '<p>'.e(tr('Original payment receipt; subsequent refunds are recorded separately.')).'</p><a class="btn btn-outline-primary" href="'.e(url('ticket_pdf',['document'=>'receipt','order_id'=>$r['id']])).'">'.e(tr('Receipt PDF / print')).'</a></details>';
}
function customerTicketsView(array $u): void {
 $bucket=$_GET['status']??'all';if(!is_string($bucket)||!in_array($bucket,['all','upcoming','past','unavailable'],true))$bucket='all';
 $order=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 // Limit bookings, not ticket rows, so a booking is never truncated by pagination.
 $select=customerTicketSelect();$from=strstr($select,' FROM tickets t');
 $orders=all('SELECT DISTINCT o.id AS order_id,(o.id=?) AS preferred,o.booking_ref,e.title,s.start_at'.$from.customerTicketBucketSql($bucket).esSortOrder('customer_tickets').' LIMIT 150',[$order,$u['id'],$u['email']]);
 $ids=array_map(static fn($row)=>(int)$row['order_id'],$orders);
 $tickets=$ids?all($select.' AND o.id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY (o.id=?) DESC,o.id DESC,t.id ASC',array_merge([$u['id'],$u['email']],$ids,[$order])):[];
 customerTicketAssets();echo '<section class="customer-section-heading"><div><div class="customer-section-kicker">'.e(tr('YOUR ADMISSIONS')).'</div><h2>'.e(tr('My tickets')).'</h2><p>'.e(tr('Your admission tickets and payment receipts.')).'</p></div></section>';
 echo '<nav class="es-ticket-tabs" aria-label="'.e(tr('Ticket status')).'">';foreach(['all'=>'All tickets','upcoming'=>'Upcoming','past'=>'Past events','unavailable'=>'Unavailable'] as $key=>$label)echo '<a class="btn '.($bucket===$key?'btn-primary':'btn-outline-primary').'"'.($bucket===$key?' aria-current="page"':'').' href="'.e(url('customer_tickets',['status'=>$key])).'">'.e(tr($label)).'</a>';echo '</nav>';
 esSortBar('customer_tickets');
 if(!$tickets){if($bucket==='all')customerEmpty('No tickets issued yet','Your tickets will appear after a successful checkout.','customer_events','Explore events');else echo '<p class="es-ticket-unavailable">'.e(tr('No tickets match the selected status.')).'</p>';return;}
 $groups=[];foreach($tickets as $t)$groups[(int)$t['order_id']][]=$t;
 foreach($ids as $id){$group=$groups[$id]??[];if(!$group)continue;echo '<section class="es-ticket-group">';customerBookingTicketCard($group,$u,false,customerTicketReceipt($u,$id));echo '</section>';}

}
function customerTicketExport(string $document): never {
 $u=requireRole('customer');
 if($document==='receipt_pass'){
  $id=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);must((bool)$id,'Invalid booking reference.');
  $r=customerTicketReceipt($u,(int)$id);must((bool)$r,'Receipt not accessible.');
  $items=all('SELECT bi.*,c.name category_name FROM booking_items bi JOIN ticket_categories c ON c.id=bi.category_id WHERE bi.order_id=? ORDER BY bi.id',[(int)$id]);
  $group=all(customerTicketSelect().' AND o.id=? ORDER BY t.id',[$u['id'],$u['email'],(int)$id]);
  while(ob_get_level()>0)ob_end_clean();header('Cache-Control: no-store, private');header('Content-Type: text/html; charset=UTF-8');header('X-EventSphere-Printable: 1');
  echo '<!doctype html><html lang="'.e(localeCode()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e(tr('Payment receipt')).'</title>';customerTicketAssets();echo '</head><body class="es-ticket-print"><div class="es-ticket-print-controls"><button type="button" data-ticket-print disabled>'.e(tr('Print / Save as PDF')).'</button><a href="'.e(url('booking',['order_id'=>$id])).'">'.e(tr('Back')).'</a></div>';customerReceiptContent($r,$items,$group,true);echo '</body></html>';exit;
 }
 if($document==='receipt'){
  $id=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);must((bool)$id,'Invalid booking reference.');$r=customerTicketReceipt($u,(int)$id);must((bool)$r,'Receipt not accessible.');
  esReportDeliver('Receipt_'.$r['booking_ref'],tr('Payment receipt'),[[tr('Information'),34],[tr('Details'),80]],array_map(fn($row)=>[tr($row[0]),$row[1]],customerTicketReceiptRows($r)),'pdf',tr('Selected paid booking'),false,[tr('Simulated payment — no real money collected.'),tr('Original payment receipt; subsequent refunds are recorded separately.')]);
 }
 $orderId=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 if(!$orderId){ // Legacy individual print link resolves to its authorised booking.
  $id=filter_var($_GET['ticket_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);must((bool)$id,'Invalid ticket reference.');
  $t=one(customerTicketSelect().' AND t.id=?',[$u['id'],$u['email'],(int)$id]);must((bool)$t,'Ticket export not permitted.');$orderId=(int)$t['order_id'];
 }
 $group=all(customerTicketSelect().' AND o.id=? ORDER BY t.id',[$u['id'],$u['email'],(int)$orderId]);must((bool)$group,'Ticket export not permitted.');
 // Dependency-free printable ticket including the actual locally rendered QR.
 while(ob_get_level()>0)ob_end_clean();header('Cache-Control: no-store, private');header('Content-Type: text/html; charset=UTF-8');header('X-EventSphere-Printable: 1');echo '<!doctype html><html lang="'.e(localeCode()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e(tr('Admission ticket')).'</title>';customerTicketAssets();echo '</head><body class="es-ticket-print"><div class="es-ticket-print-controls"><strong>'.e(tr('Print preview')).'</strong><button type="button" data-ticket-print disabled>'.e(tr('Print / save ticket PDF')).'</button> <a href="'.e(url('customer_tickets')).'">'.e(tr('Back to my tickets')).'</a></div>';customerBookingTicketCard($group,$u,true);echo '</body></html>';exit;
}
