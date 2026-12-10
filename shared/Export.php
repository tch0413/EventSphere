<?php
declare(strict_types=1);
require_once __DIR__.'/ReportExport.php';
require_once __DIR__.'/ReportCentre.php';
require_once __DIR__.'/CustomerTickets.php';
require_once dirname(__DIR__).'/app/organiser_events.php';
/** The existing ticket, event and refund access rules remain authoritative. */
function pdfOutput(string $file,string $heading,array $lines): never {
 esReportDeliver(pathinfo($file,PATHINFO_FILENAME),$heading,[['Details',85]],array_map(fn($line)=>[(string)$line],$lines),'pdf','Selected document',false);
}
function esReportRefundSummary(array $u,int $id): never {
 $case=one('SELECT * FROM support_cases WHERE id=?',[$id]);
 must((bool)$case&&$case['type']==='refund'&&((int)$case['user_id']===(int)$u['id']||supportCanManage($case)),'Refund request not accessible.');
 [$format]=esReportOptions();must($format==='pdf','Choose PDF for an individual refund summary.');
 $kind=refundCaseReason($case);$withdrawn=refundIsWithdrawn($case);
 $rows=[['Request reference','#'.$case['id']],['Submitted at',esReportDate($case['submitted_at']??null)],['Refund reason',$kind?refundReasonOptions()[$kind]:'Unclassified / legacy'],['Frozen request estimate',$case['estimate']===null?'Not available':money($case['estimate'])],['Decision',$withdrawn?'Request withdrawn':$case['approval_status']],['Payout status',$withdrawn?'Not applicable':$case['financial_status']]];
 foreach(refundStatusStages($case) as [$label,$state])$rows[]=[$label,['done'=>'Recorded','stop'=>'Attention','current'=>'Current stage','waiting'=>'Not reached'][$state]??$state];
 esReportDeliver('Refund_Summary_'.$id,'Refund request summary',[['Information',34],['Details',80]],$rows,'pdf','Selected request',false,[$withdrawn?'No refund will be paid for this withdrawn request.':'The frozen estimate is not a payout confirmation. Approval and financial settlement are separate.']);
}
function exportHandle(string $page): void {
 if($page==='ticket_pdf'){
  $document=$_GET['document']??null;
  if($document!==null){must(is_string($document)&&in_array($document,['receipt','admission'],true),'Invalid ticket document.');customerTicketExport($document);}
  $u=requireLogin();$id=(int)($_GET['order_id']??0);
  $o=one('SELECT * FROM booking_orders WHERE id=?',[$id]);must((bool)$o&&((int)$o['user_id']===(int)$u['id']||isAdmin())&&$o['status']==='paid','Ticket export not permitted.');
  $tickets=all('SELECT t.* FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id WHERE bi.order_id=?'.(isAdmin()?'':' AND LOWER(t.holder_email)=LOWER(?)').' ORDER BY t.id',isAdmin()?[$id]:[$id,$u['email']]);
  $rows=[];foreach($tickets as $t)$rows[]=[$t['ticket_code'],$t['status'],$t['status']==='valid'&&empty($t['checked_in_at'])?ticketPayload($t):'—'];
  esReportDeliver('Tickets_'.$o['booking_ref'],'Booking and ticket summary',[['Ticket reference',24],['Status',18],['Signed QR payload',85]],$rows,'pdf','Selected paid booking',true,['Booking: '.$o['booking_ref'].' · Paid: '.money($o['grand_total']),'Private ticket reference: keep this document secure. This summary does not replace live ticket validation.']);
 }
 if($page==='report'&&esReportRequested()&&isset($_GET['organiser_performance']))oePerformanceExport(oeInt($_GET['event_id']??null));
 if($page==='report'&&esReportRequested()&&isset($_GET['report_kind']))esReportCentreDownload();
 if($page==='report'&&(isset($_GET['pdf'])||esReportRequested())){
  $u=requireRole('admin','organiser');$scope=oeInt($_GET['event_id']??null);
  if(!isAdmin()){if(!esReportRequested())$_GET['report_format']='pdf';oePerformanceExport($scope);}
  $where=[];$params=[];if($scope){$where[]='e.id=?';$params[]=$scope;}
  $filter=$where?' WHERE '.implode(' AND ',$where):'';
  esReportLimit((int)scalar('SELECT COUNT(*) FROM events e'.$filter,$params));
  $events=all('SELECT e.id,e.title,e.status,COUNT(DISTINCT o.id) booking_orders,COUNT(DISTINCT t.id) tickets_issued FROM events e LEFT JOIN event_sessions s ON s.event_id=e.id LEFT JOIN booking_orders o ON o.session_id=s.id LEFT JOIN booking_items bi ON bi.order_id=o.id LEFT JOIN tickets t ON t.booking_item_id=bi.id'.$filter.' GROUP BY e.id,e.title,e.status ORDER BY e.id',$params);
  $rows=[];foreach($events as $ev)$rows[]=[$ev['id'],$ev['title'],$ev['status'],(int)$ev['booking_orders'],(int)$ev['tickets_issued']];
  [$format,,$summary]=esReportRequested()?esReportOptions():['pdf','filtered',true];
  esReportDeliver('Event_Report','Event status and ticket report',[['Event ID',16],['Event',55],['Status',22,'status'],['Booking orders',22,'integer'],['Tickets issued',22,'integer']],$rows,$format,$scope?'Selected event':'All authorised events',$summary,$summary?['Booking orders: '.number_format(array_sum(array_column($rows,3))).' · Tickets issued: '.number_format(array_sum(array_column($rows,4)))]:[]);
 }
}
function guestTicketView(): void {
 $raw=(string)($_GET['token']??'');$row=one('SELECT g.*,t.* FROM guest_ticket_access g JOIN tickets t ON t.id=g.ticket_id WHERE g.token_hash=? AND g.expires_at>NOW()', [hash('sha256',$raw)]);
 must((bool)$row,'Restricted guest ticket link has expired.');
 panel('Transferred guest ticket');echo '<p>Ticket: '.e($row['ticket_code']).' · Status: '.b($row['status']).'</p><p>Recipient: '.e($row['holder_email']).'</p>';
 if($row['status']==='valid'&&empty($row['checked_in_at'])){
  $payload=ticketPayload($row);customerTicketAssets();echo '<div class="es-ticket-qr"><canvas width="232" height="232" data-admission-qr="'.e($payload).'" aria-label="'.e(tr('Admission QR')).'"></canvas></div><div class="es-ticket-manual"><small>'.e(tr('Manual admission code')).'</small><code>'.e($row['ticket_code']).'</code></div>';
 }else echo '<p>This ticket is no longer valid.</p>';
 endPanel();
}
