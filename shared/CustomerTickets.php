<?php
declare(strict_types=1);
/** Customer ticket wallet. Admission always uses the existing signed payload and ticket_code. */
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
 return one("SELECT o.id,o.booking_ref,o.subtotal,o.discount_total,o.fee_total,o.grand_total,o.paid_at,e.title,s.start_at,v.name AS venue_name,p.id AS payment_id,p.method,p.provider,p.amount,p.created_at AS payment_at FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id JOIN payment_transactions p ON p.order_id=o.id AND p.status='success' WHERE o.id=? AND o.user_id=? AND o.status='paid' ORDER BY p.id LIMIT 1",[$id,$u['id']]);
}
function customerTicketReceiptRows(array $r): array {
 return [['Receipt reference','RCP-'.$r['payment_id']],['Booking reference',$r['booking_ref']],['Event',$r['title']],['Session',$r['start_at'].' MYT'],['Venue',$r['venue_name']],['Payment method',bookingPaymentLabel($r['method'],$r['provider']??null)],['Payment recorded at',$r['payment_at'].' MYT'],['Subtotal',money($r['subtotal'])],['Discount','−'.money($r['discount_total'])],['Fees',money($r['fee_total'])],['Total paid',money($r['amount'])]];
}
function customerTicketAssets(): void {
 foreach(['customer-tickets.css'] as $asset)echo '<link rel="stylesheet" href="assets/'.$asset.'?v='.e((string)filemtime(dirname(__DIR__).'/assets/'.$asset)).'">';
 foreach(['booking-demo-qr-encoder.js','customer-tickets.js'] as $asset)echo '<script defer src="assets/'.$asset.'?v='.e((string)filemtime(dirname(__DIR__).'/assets/'.$asset)).'"></script>';
}
function customerTicketFacts(array $rows): void {
 echo '<dl class="es-ticket-facts">';foreach($rows as [$label,$value])echo '<div><dt>'.e(tr($label)).'</dt><dd>'.e($value).'</dd></div>';echo '</dl>';
}
function customerTicketCard(array $t,array $u,bool $printing=false): void {
 $present=customerTicketCanPresent($t);$status=customerTicketStatus($t);$id=(int)$t['id'];
 echo '<article class="es-ticket-card"><header class="es-ticket-header"><small>EventSphere · '.e(tr('ADMISSION TICKET')).'</small><h3>'.e($t['title']).'</h3><p>Sabah International Convention Centre</p></header><div class="es-ticket-body"><div class="es-ticket-status"><span class="badge '.($present?'text-bg-success':'text-bg-secondary').'">'.e(tr($status)).'</span><strong>'.e($t['category_name']).'</strong></div>';
 customerTicketFacts([['Ticket holder',$u['full_name']??$t['holder_email']],['Ticket number',$t['ticket_code']],['Session',$t['session_label']],['Date & time',$t['start_at'].' MYT'],['Venue',$t['venue_name']],['Ticket price',money($t['paid_amount'])]]);
 if($present){
  $payload=ticketPayload($t);echo '<div class="es-ticket-qr"><canvas width="232" height="232" data-admission-qr="'.e($payload).'" aria-label="'.e(tr('Admission QR')).'"></canvas><strong>'.e(tr('Admission QR')).'</strong><p>'.e(tr('Present this ticket to event staff for live validation.')).'</p></div><div class="es-ticket-manual"><small>'.e(tr('Manual admission code')).'</small><code>'.e($t['ticket_code']).'</code><p>'.e(tr('Provide this code if the QR cannot be scanned.')).'</p>';
  if(!$printing)echo '<button type="button" class="btn btn-sm btn-outline-primary" data-ticket-copy="'.e($t['ticket_code']).'" data-copied="'.e(tr('Copied')).'">'.e(tr('Copy code')).'</button>';
  echo '</div>';
  if(!$printing)echo '<button type="button" class="btn btn-primary w-100" data-ticket-expand="ticket-qr-'.$id.'">'.e(tr('View full-screen QR')).'</button><dialog class="es-ticket-dialog" id="ticket-qr-'.$id.'"><div class="es-ticket-dialog-inner"><h3>'.e(tr('Admission QR')).'</h3><canvas width="232" height="232" data-admission-qr="'.e($payload).'" aria-label="'.e(tr('Admission QR')).'"></canvas><code>'.e($t['ticket_code']).'</code><p>'.e(tr('Present this ticket to event staff for live validation.')).'</p><button type="button" class="btn btn-outline-primary" data-ticket-close>'.e(tr('Close')).'</button></div></dialog>';
 }else echo '<p class="es-ticket-unavailable">'.e(tr('Admission is unavailable for this ticket.')).'</p>';
 if(!$printing){echo '<div class="es-ticket-actions"><a class="btn btn-outline-primary" href="'.e(url('ticket_pdf',['document'=>'admission','ticket_id'=>$id])).'">'.e(tr('Print / save ticket PDF')).'</a>';
 if($t['status']==='valid'&&empty($t['checked_in_at'])){echo '<a class="btn btn-outline-primary" href="'.e(url('support',['ticket_id'=>$id])).'">'.e(tr('Request refund')).'</a>';}
 echo '</div>';if($t['status']==='valid'&&empty($t['checked_in_at'])){echo '<details class="es-ticket-transfer"><summary>'.e(tr('Formal ticket transfer')).'</summary>';startForm('transfer_request',['ticket_id'=>$id]);field('recipient_email','Formal transfer recipient email','email');endForm('Invite transfer');echo '</details>';}}
 echo '</div></article>';
}
function customerTicketReceiptView(array $r): void {
 echo '<details class="es-ticket-receipt"><summary>'.e(tr('View receipt')).' · '.e(money($r['amount'])).'</summary><h3>'.e(tr('Payment receipt')).'</h3><p>'.e(tr('Simulated payment — no real money collected.')).'</p>';
 customerTicketFacts(customerTicketReceiptRows($r));echo '<p>'.e(tr('Original payment receipt; subsequent refunds are recorded separately.')).'</p><a class="btn btn-outline-primary" href="'.e(url('ticket_pdf',['document'=>'receipt','order_id'=>$r['id']])).'">'.e(tr('Receipt PDF / print')).'</a></details>';
}
function customerTicketsView(array $u): void {
 $bucket=$_GET['status']??'all';if(!is_string($bucket)||!in_array($bucket,['all','upcoming','past','unavailable'],true))$bucket='all';
 $order=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:0;
 $tickets=all(customerTicketSelect().customerTicketBucketSql($bucket).' ORDER BY (o.id=?) DESC,o.id DESC,t.id ASC LIMIT 150',[$u['id'],$u['email'],$order]);
 customerTicketAssets();echo '<section class="customer-section-heading"><div><div class="customer-section-kicker">'.e(tr('YOUR ADMISSIONS')).'</div><h2>'.e(tr('My tickets')).'</h2><p>'.e(tr('Your admission tickets and payment receipts.')).'</p></div></section>';
 echo '<nav class="es-ticket-tabs" aria-label="'.e(tr('Ticket status')).'">';foreach(['all'=>'All tickets','upcoming'=>'Upcoming','past'=>'Past events','unavailable'=>'Unavailable'] as $key=>$label)echo '<a class="btn '.($bucket===$key?'btn-primary':'btn-outline-primary').'"'.($bucket===$key?' aria-current="page"':'').' href="'.e(url('customer_tickets',['status'=>$key])).'">'.e(tr($label)).'</a>';echo '</nav>';
 if(!$tickets){if($bucket==='all')customerEmpty('No tickets issued yet','Your tickets will appear after a successful checkout.','customer_events','Explore events');else echo '<p class="es-ticket-unavailable">'.e(tr('No tickets match the selected status.')).'</p>';return;}
 $groups=[];foreach($tickets as $t)$groups[(int)$t['order_id']][]=$t;
 foreach($groups as $id=>$group){echo '<section class="es-ticket-group"><header class="es-ticket-group-heading"><h3>'.e(tr('Booking reference')).' · '.e($group[0]['booking_ref']).'</h3></header>';$receipt=customerTicketReceipt($u,$id);if($receipt)customerTicketReceiptView($receipt);
 echo '<div class="es-ticket-grid">';foreach($group as $t)customerTicketCard($t,$u);echo '</div></section>';}
}
function customerTicketExport(string $document): never {
 $u=requireRole('customer');
 if($document==='receipt'){
  $id=filter_var($_GET['order_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);must((bool)$id,'Invalid booking reference.');$r=customerTicketReceipt($u,(int)$id);must((bool)$r,'Receipt not accessible.');
  esReportDeliver('Receipt_'.$r['booking_ref'],tr('Payment receipt'),[[tr('Information'),34],[tr('Details'),80]],array_map(fn($row)=>[tr($row[0]),$row[1]],customerTicketReceiptRows($r)),'pdf',tr('Selected paid booking'),false,[tr('Simulated payment — no real money collected.'),tr('Original payment receipt; subsequent refunds are recorded separately.')]);
 }
 $id=filter_var($_GET['ticket_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);must((bool)$id,'Invalid ticket reference.');
 $t=one(customerTicketSelect().' AND t.id=?',[$u['id'],$u['email'],(int)$id]);must((bool)$t,'Ticket export not permitted.');
 // Dependency-free printable ticket including the actual locally rendered QR.
 while(ob_get_level()>0)ob_end_clean();header('Cache-Control: no-store, private');header('Content-Type: text/html; charset=UTF-8');echo '<!doctype html><html lang="'.e(localeCode()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e(tr('Admission ticket')).'</title>';customerTicketAssets();echo '</head><body class="es-ticket-print"><div class="es-ticket-print-controls"><button type="button" data-ticket-print>'.e(tr('Print / save ticket PDF')).'</button> <a href="'.e(url('customer_tickets')).'">'.e(tr('Back to my tickets')).'</a></div>';customerTicketCard($t,$u,true);echo '</body></html>';exit;
}
