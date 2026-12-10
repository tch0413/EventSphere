<?php
declare(strict_types=1);
/** V5 presentation helpers. Never write to the database. */
function rf(string $label): string {return e(tr($label));}
function refundCaseReason(array $case): ?string {
 if(($case['type']??'')!=='refund')return null;
 foreach(refundReasonOptions() as $kind=>$label){
  $prefix='Reason: '.$label.'.';$description=(string)($case['description']??'');
  if($description===$prefix||str_starts_with($description,$prefix."\n"))return $kind;
 }return null;
}
function refundCaseDescriptionView(array $case): string {
 $kind=refundCaseReason($case);if($kind===null)return nl2br(e($case['description']??''));
 $prefix='Reason: '.refundReasonOptions()[$kind].'.';
 $details=ltrim(substr((string)$case['description'],strlen($prefix)),"\n");
 return rf('Reason').': '.rf(refundReasonOptions()[$kind]).($details!==''?'<br>'.nl2br(e($details)):'');
}
function refundFilterCases(array $cases,array $input): array {
 $kind=is_string($input['refund_reason_filter']??null)?$input['refund_reason_filter']:'';
 if($kind!==''&&$kind!=='legacy'&&!isset(refundReasonOptions()[$kind]))$kind='';
 $search=is_string($input['refund_q']??null)?mbSafe(trim($input['refund_q']),160):'';
 $rows=array_values(array_filter($cases,function($c)use($kind,$search){
  if($kind===''&&$search==='')return true;
  if(($c['type']??'')!=='refund')return false;
  $r=refundCaseReason($c);
  if($kind!==''&&($kind==='legacy'?$r!==null:$r!==$kind))return false;
  if($search==='')return true;
  $text=implode(' ',[$c['id']??'', $c['subject']??'', $c['description']??'', $r?tr(refundReasonOptions()[$r]):tr('Unclassified / legacy')]);
  return function_exists('mb_stripos')?mb_stripos($text,$search)!==false:stripos($text,$search)!==false;
 }));return [$rows,$kind,$search];
}
function refundQueueFilter(array $cases): array {
 [$rows,$kind,$search]=refundFilterCases($cases,$_GET);
 echo '<form method="get" class="row g-2 align-items-end mb-3 refund-ui"><input type="hidden" name="page" value="support">';
 if(adminTaskEnabled())echo '<input type="hidden" name="task" value="refunds">';
 echo '<div class="col-md-5"><label for="rf-search" class="form-label">'.rf('Search refund requests').'</label><input id="rf-search" class="form-control" name="refund_q" maxlength="160" value="'.e($search).'"></div><div class="col-md-5"><label for="rf-filter" class="form-label">'.rf('Refund reason').'</label><select id="rf-filter" name="refund_reason_filter" class="form-select">';
 foreach([''=>'All refund reasons']+refundReasonOptions()+['legacy'=>'Unclassified / legacy'] as $key=>$label)echo '<option value="'.e($key).'"'.($kind===$key?' selected':'').'>'.rf($label).'</option>';
 echo '</select></div><div class="col-md-2"><button class="btn btn-primary" type="submit">'.rf('Filter').'</button> <a href="'.e(url('support',adminTaskEnabled()?['task'=>'refunds']:[])).'">'.rf('Clear').'</a></div></form><p class="small text-muted">'.rf('Filters apply to the cases already available in this queue.').'</p>';return $rows;
}
function refundStatusStages(array $case): array {
 if(refundIsWithdrawn($case))return [['Request submitted','done'],['Request withdrawn','stop']];
 $a=$case['approval_status']??'';$f=$case['financial_status']??'';
 if($a==='rejected')return [['Request submitted','done'],['Request rejected','stop'],['Refund approved','waiting'],['Refund completed','waiting']];
 if($a==='approved')return [['Request submitted','done'],['Pending approval','done'],['Refund approved','done'],[$f==='completed'?'Refund completed':($f==='needs_action'?'Payout needs attention':'Payout pending'),$f==='completed'?'done':($f==='needs_action'?'stop':'current')]];
 return [['Request submitted','done'],[$a==='pending'?'Pending approval':'Decision not recorded','current'],['Refund approved','waiting'],['Refund completed','waiting']];
}
function refundAssets(): void {
 // Each of these views is rendered once per request.
 foreach(['refund-interface.css','refund-reason.js'] as $file){$path='assets/'.$file;$v=(string)filemtime(dirname(__DIR__).'/'.$path);echo str_ends_with($file,'.css')?'<link rel="stylesheet" href="'.e($path.'?v='.$v).'">':'<script src="'.e($path.'?v='.$v).'" defer></script>';}
}
function refundCaseSummary(array $case): void {
 refundAssets();$kind=refundCaseReason($case);
 $linked=!empty($case['ticket_id'])?one("SELECT t.ticket_code,t.paid_amount,t.fee_paid,o.booking_ref,e.title event_title,s.label session_label,s.start_at,v.name venue_name,c.name category_name,u.full_name,p.id payment_id,p.method,p.provider FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN users u ON u.id=o.user_id JOIN ticket_categories c ON c.id=bi.category_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id LEFT JOIN payment_transactions p ON p.id=(SELECT MIN(pt.id) FROM payment_transactions pt WHERE pt.order_id=o.id AND pt.status='success') WHERE t.id=?",[(int)$case['ticket_id']]):null;
 echo '<section id="refund-print-summary" class="refund-ui border rounded p-3 mb-3"><h3 class="h5">'.rf('Refund request summary').' #'.e($case['id']).'</h3><dl class="refund-facts"><dt>'.rf('Submitted at').'</dt><dd>'.e($case['submitted_at']??'—').' MYT</dd><dt>'.rf('Refund reason').'</dt><dd>'.rf($kind?refundReasonOptions()[$kind]:'Unclassified / legacy').'</dd><dt>'.rf('Frozen request estimate').'</dt><dd>'.money($case['estimate']).'</dd>';
 if($linked){foreach(['Full name'=>$linked['full_name'],'Booking'=>$linked['booking_ref'],'Ticket'=>$linked['ticket_code'].' · '.$linked['category_name'],'Event'=>$linked['event_title'],'Session'=>$linked['session_label'].' · '.$linked['start_at'].' MYT','Venue'=>$linked['venue_name'],'Total paid'=>money(myr(cents($linked['paid_amount'])+cents($linked['fee_paid']))),'Receipt reference'=>$linked['payment_id']?'RCP-'.$linked['payment_id']:'—','Original payment method'=>$linked['method']?bookingPaymentLabel($linked['method'],$linked['provider']):'—'] as $label=>$value)echo '<dt>'.rf($label).'</dt><dd>'.e($value).'</dd>';}
 echo '</dl><h4 class="h6">'.rf('Refund status tracker').'</h4><ol class="refund-stages">';
 foreach(refundStatusStages($case) as [$label,$state])echo '<li class="refund-stage refund-'.e($state).'"'.($state==='current'?' aria-current="step"':'').'><span>'.rf($label).'</span><small>'.rf(['done'=>'Recorded','stop'=>'Attention','current'=>'Current stage','waiting'=>'Not reached'][$state]).'</small></li>';
 echo '</ol><p class="small text-muted">'.rf(refundIsWithdrawn($case)?'No refund will be paid for this withdrawn request.':'The frozen estimate is not a payout confirmation. Approval and financial settlement are separate.').'</p><button type="button" class="btn btn-outline-secondary refund-no-print" data-refund-print>'.rf('Print refund summary').'</button> <a class="btn btn-outline-secondary refund-no-print" href="'.e(url('support',['id'=>$case['id'],'report_format'=>'pdf'])).'">'.rf('Download PDF').'</a></section>';
}
/** Use the same visibility and sale conditions as the existing event pages. A link never reserves inventory. */
function refundReplacementRoute(string $kind,int $eventId): array {
 if(!in_array($kind,['wrong_session','wrong_category'],true)||$eventId<=0)return ['home',[]];
 $candidates=all("SELECT s.id session_id,c.id category_id FROM events e JOIN venues v ON v.id=e.venue_id JOIN event_sessions s ON s.event_id=e.id JOIN ticket_categories c ON c.session_id=s.id WHERE e.id=? AND e.status='published' AND (e.visible_before_sales=1 OR e.sales_start<=NOW()) AND e.sales_start<=NOW() AND e.sales_end>=NOW() AND s.status='scheduled' AND s.start_at>NOW() AND c.status='active' AND c.type!='complimentary' ORDER BY s.start_at,c.id",[$eventId]);
 foreach($candidates as $c)if(inventory((int)$c['session_id'],(int)$c['category_id'])['available']>0)return ['event_details',['event_id'=>$eventId]];
 return ['home',[]];
}
/** Amounts reconcile to the authoritative quote; the engine itself is not duplicated. */
function refundBreakdown(array $ticket,?array $policy,int $quote): array {
 $paid=cents($ticket['paid_amount']);$fee=cents($ticket['fee_paid']);
 $cancelled=($ticket['event_status']??'')==='cancelled'||($ticket['session_status']??'')==='cancelled';
 $feeRefunded=$cancelled||!empty($policy['fee_refundable'])?$fee:0;
 return ['paid'=>$paid,'fee'=>$fee,'total'=>$paid+$fee,'ticket_refund'=>$quote-$feeRefunded,'fee_refund'=>$feeRefunded,'withheld'=>$paid+$fee-$quote,'quote'=>$quote];
}
function refundBreakdownView(array $ticket,?array $policy,int $quote): void {
 $b=refundBreakdown($ticket,$policy,$quote);echo '<section class="refund-ui border rounded p-3 mb-3"><h3 class="h6">'.rf('Refund breakdown').'</h3><dl class="refund-facts">';
 foreach(['paid'=>'Original ticket price','fee'=>'Additional fee','total'=>'Total paid','ticket_refund'=>'Refundable ticket amount','fee_refund'=>'Refundable fee','withheld'=>'Amount not refunded','quote'=>'Estimated refund'] as $key=>$label)echo '<dt>'.rf($label).'</dt><dd>'.money(myr($b[$key])).'</dd>';
 echo '</dl></section>';
}
function refundDeadlineRows(array $ticket,array $tiers): array {
 $start=max(strtotime($ticket['start_at']),!empty($ticket['original_session_start'])?strtotime($ticket['original_session_start']):0);
 $rows=[];foreach($tiers as $tier){$seconds=(int)$tier['minimum_seconds'];if($seconds<=0)continue;$rows[]=['seconds'=>$seconds,'rate'=>(float)$tier['percentage'],'deadline'=>date('Y-m-d H:i:s',$start-$seconds)];}return $rows;
}
function refundDeadlineView(array $ticket,array $tiers,string $requestAt): void {
 $rows=refundDeadlineRows($ticket,$tiers);
 $remaining=max(0,strtotime($ticket['start_at'])-strtotime($requestAt));
 $postponed=!empty($ticket['postponed_at'])?date('Y-m-d H:i:s',strtotime($ticket['postponed_at'])+max(1,(int)($ticket['postpone_window_days']??14))*86400):null;
 echo '<section class="refund-ui border rounded p-3 mb-3"><h3 class="h6">'.rf('Ordinary refund tier deadlines').'</h3><p class="small text-muted">'.rf('Inclusive MYT deadlines use the later of the original and current session start. Exceptions and refundable fees may still apply; the quote is authoritative.').'</p>';
 echo '<dl class="refund-facts mb-3"><dt>'.rf('Current session starts').'</dt><dd>'.e($ticket['start_at']).' MYT</dd><dt>'.rf('Days before session').'</dt><dd>'.e((string)intdiv($remaining,86400)).'</dd>';
 if(!empty($ticket['original_session_start']))echo '<dt>'.rf('Original session starts').'</dt><dd>'.e($ticket['original_session_start']).' MYT</dd>';
 if($postponed)echo '<dt>'.rf('Postponement exception deadline').'</dt><dd>'.e($postponed).' MYT</dd>';echo '</dl>';
 if($rows)tbl(['Minimum time before session (inclusive)','Ticket amount refunded','Deadline (MYT)','Deadline status'],array_map(fn($r)=>[e($r['seconds']%86400===0?($r['seconds']/86400).' '.tr('days or more'):$r['seconds'].' '.tr('seconds or more')),e($r['rate']).'%',e($r['deadline']),rf(strtotime($requestAt)<=strtotime($r['deadline'])?'Not passed':'Passed')],$rows));echo '</section>';
}
function refundTierEditor(): void {
 refundAssets();echo '<div class="refund-ui mb-3" data-refund-tiers data-days="'.rf('Minimum days').'" data-rate="'.rf('Refund percentage').'" data-remove="'.rf('Remove tier').'" data-invalid="'.rf('Use unique whole-day thresholds, a zero-day tier and rates from 0 to 100 (up to two decimals).').'" data-too-long="'.rf('Too many tiers for the existing policy input limit.').'">';
 // Existing textarea is a progressive fallback and still the sole submitted field.
 area('tiers','Minimum days = refund percentage','31=100; 16=50; 8=25; 0=0');
 echo '<div data-tier-enhanced hidden><div data-tier-rows></div><button type="button" class="btn btn-outline-secondary btn-sm" data-tier-add>'.rf('Add refund tier').'</button><p class="small text-muted mt-2" data-tier-preview aria-live="polite"></p><p class="text-danger small" data-tier-error role="alert"></p></div></div>';
}
