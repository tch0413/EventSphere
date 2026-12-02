<?php
declare(strict_types=1);
/** V6 review build. Reuses the existing per-ticket refund engine and case records. */
function refundBatchSelection(array $input,int $anchor): array {
 if(($input['refund_batch']??null)!=='1')return [$anchor];
 $raw=$input['refund_tickets']??null;
 must(is_array($raw)&&array_is_list($raw)&&count($raw)>0&&count($raw)<=100,tr('Select between 1 and 100 tickets.'));
 $ids=[];foreach($raw as $id){$n=is_string($id)?filter_var($id,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]):false;must($n!==false,tr('Invalid ticket selection.'));$ids[]=$n;}
 must(count(array_unique($ids))===count($ids),tr('Invalid ticket selection.'));sort($ids,SORT_NUMERIC);return $ids;
}
final class RefundQuoteChanged extends DomainException {}
function refundCheckDisplayedQuote(array $input,int $id,int $quote): void {
 if(($input['refund_batch']??null)!=='1')return;
 $map=$input['refund_quote']??null;$v=is_array($map)?($map[$id]??null):null;
 if(!is_string($v)||!preg_match('/^\d{1,12}$/D',$v)||(int)$v!==$quote)throw new RefundQuoteChanged(tr('Your refund estimate has changed. Nothing was submitted. Review the updated amounts and confirm again.'));
}
function refundPaymentView(int $orderId): void {
 // Only called after booking ownership or existing support-case authorization.
 $p=one("SELECT method,amount,created_at FROM payment_transactions WHERE order_id=? AND status='success' ORDER BY id DESC LIMIT 1",[$orderId]);
 echo '<details class="refund-ui border rounded p-3 mb-3"><summary class="fw-semibold">'.rf('Refund payment information').'</summary><dl class="refund-facts mt-3">';
 if($p){$label=['fpx'=>'FPX online banking','card'=>'Card','ewallet'=>'E-wallet','duitnow_qr'=>'DuitNow QR','free'=>'Free booking'][$p['method']]??'Unknown payment method';echo '<dt>'.rf('Original payment method').'</dt><dd>'.rf($label).'</dd><dt>'.rf('Original booking payment').'</dt><dd>'.money($p['amount']).'</dd>';}
 else echo '<dt>'.rf('Original payment method').'</dt><dd>'.rf('No successful payment recorded').'</dd>';
 echo '</dl><p class="small text-muted mt-2 mb-0">'.rf('Payments and refunds are simulated. No real transfer or processing time is promised. You do not need to enter bank details here.').'</p></details>';
}
function refundBatchOptions(array $anchor,int $uid,int $quote,string $at): void {
 $rows=all("SELECT t.*,c.name category_name FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN ticket_categories c ON c.id=bi.category_id WHERE o.id=? AND o.user_id=? AND t.id<>? ORDER BY t.id",[(int)$anchor['order_id'],$uid,(int)$anchor['id']]);
 $items=[[$anchor,$quote,'']];
 foreach($rows as $t){$amount=0;$why='';
  if($t['status']!=='valid')$why='Ticket unavailable for refund';
  elseif(scalar("SELECT COUNT(*) FROM support_cases WHERE ticket_id=? AND type='refund' AND approval_status IN ('pending','approved')",[$t['id']]))$why='An active refund request already exists.';
  else{try{$p=$t['policy_id']?one('SELECT * FROM refund_policy_versions WHERE id=?',[$t['policy_id']]):null;$amount=refundQuote($t,['status'=>$anchor['session_status'],'start_at'=>$anchor['start_at']],['status'=>$anchor['event_status'],'postponed_at'=>$anchor['postponed_at'],'postpone_window_days'=>$anchor['postpone_window_days']],$p,$at);if($amount<=0)$why='No refund is available under the purchased policy at this time.';}catch(DomainException $e){$why=$e->getMessage();}}
  $items[]=[$t,$amount,$why];
 }
 echo '<input type="hidden" name="refund_batch" value="1"><fieldset class="refund-ui border rounded p-3 mb-3" data-refund-batch data-empty="'.rf('Select at least one ticket.').'"><legend class="h6">'.rf('Select tickets to refund').'</legend><p class="small text-muted">'.rf('Choose tickets from this booking. Each ticket keeps its own refund policy and request.').'</p>';
 if(count($items)>1)echo '<label class="form-check mb-2" data-refund-select-all-wrap hidden><input class="form-check-input" type="checkbox" data-refund-select-all> '.rf('Select all eligible tickets').'</label>';
 foreach($items as [$t,$amount,$why]){$id=(int)$t['id'];$eligible=$why===''&&$amount>0;echo '<div class="refund-ticket-row"><label><input class="form-check-input me-2" type="checkbox" name="refund_tickets[]" value="'.$id.'" data-quote="'.$amount.'"'.($eligible?'':' disabled').($id===(int)$anchor['id']?' checked':'').'> '.e($t['category_name']).' <small class="text-muted">'.e($t['ticket_code']).'</small></label><strong>'.($eligible?money(myr($amount)):rf('Unavailable')).'</strong>';
 if($eligible)echo '<input type="hidden" name="refund_quote['.$id.']" value="'.$amount.'">';else echo '<small class="text-muted refund-ticket-note">'.rf($why).'</small>';
 if($id!==(int)$anchor['id'])echo '<small class="refund-ticket-note"><a href="'.e(url('support',['ticket_id'=>$id])).'">'.rf('View ticket refund details').'</a></small>';echo '</div>';}
 echo '<div data-refund-total-wrap hidden class="mt-3"><strong>'.rf('Total estimated refund').': <output data-refund-total aria-live="polite">'.money(myr($quote)).'</output></strong></div></fieldset>';
}
function refundIsWithdrawn(array $case): bool {
 return ($case['type']??'')==='refund'&&($case['subject']??'')==='Ticket refund (withdrawn)'&&($case['approval_status']??'')==='none'&&($case['financial_status']??'')==='none';
}
function refundWithdrawalEligible(array $case,array $t,int $uid,string $at,int $transactions,int $otherActive): bool {
 return ($case['type']??'')==='refund'&&($case['subject']??'')==='Ticket refund'&&(int)($case['user_id']??0)===$uid&&(int)($t['user_id']??0)===$uid&&(int)($case['ticket_id']??0)===(int)($t['id']??0)&&($case['approval_status']??'')==='pending'&&($case['financial_status']??'')==='pending'&&in_array($case['status']??'', ['open','in_review'],true)&&($t['status']??'')==='refund_pending'&&empty($t['checked_in_at'])&&($t['order_status']??'')==='paid'&&in_array($t['event_status']??'', ['published','ongoing'],true)&&($t['session_status']??'')==='scheduled'&&strtotime($t['start_at']??'')>strtotime($at)&&$transactions===0&&$otherActive===0;
}
function refundWithdrawalTicket(int $ticketId,bool $lock=false): ?array {
 return one('SELECT t.*,o.user_id,o.status order_status,o.id order_id,s.id session_id,s.start_at,s.status session_status,e.id event_id,e.status event_status FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE t.id=?'.($lock?' FOR UPDATE':''),[$ticketId]);
}
function refundWithdrawalCounts(array $case,bool $lock=false): array {
 if($lock)return [count(all('SELECT id FROM refund_transactions WHERE case_id=? FOR UPDATE',[$case['id']])),count(all("SELECT id FROM support_cases WHERE ticket_id=? AND id<>? AND type='refund' AND approval_status IN ('pending','approved') FOR UPDATE",[$case['ticket_id'],$case['id']]))];
 return [(int)scalar('SELECT COUNT(*) FROM refund_transactions WHERE case_id=?',[$case['id']]),(int)scalar("SELECT COUNT(*) FROM support_cases WHERE ticket_id=? AND id<>? AND type='refund' AND approval_status IN ('pending','approved')",[$case['ticket_id'],$case['id']])];
}
function refundWithdrawalView(array $case,int $uid): void {
 if(($case['type']??'')!=='refund'||(int)$case['user_id']!==$uid||empty($case['ticket_id']))return;
 $t=refundWithdrawalTicket((int)$case['ticket_id']);if(!$t||(int)$t['user_id']!==$uid)return;
 refundPaymentView((int)$t['order_id']);
 if(refundIsWithdrawn($case))return;
 [$attempts,$other]=refundWithdrawalCounts($case);
 if(!refundWithdrawalEligible($case,$t,$uid,date('Y-m-d H:i:s'),$attempts,$other))return;
 echo '<details class="refund-ui border rounded p-3 mb-3"><summary class="fw-semibold">'.rf('Withdraw refund request').'</summary><p class="mt-2">'.rf('If you withdraw this pending request, no refund will be paid and your eligible ticket will be valid again.').'</p>';
 startForm('refund_withdraw',['id'=>$case['id']]);echo '<label class="form-check mb-3"><input class="form-check-input" name="withdraw_confirm" type="checkbox" value="1" required> '.rf('I want to withdraw this refund request.').'</label>';endForm('Withdraw refund request');echo '</details>';
}
/** Candidate state transition for leader/Ivan acceptance. The original decision and payout paths are untouched. */
function refundWithdraw(int $id,int $uid): void {
 tx(function()use($id,$uid){
  $initial=one('SELECT * FROM support_cases WHERE id=?',[$id]);must((bool)$initial&&(int)$initial['user_id']===$uid&&$initial['type']==='refund'&&!empty($initial['ticket_id']),tr('Refund request cannot be withdrawn.'));
  $t0=refundWithdrawalTicket((int)$initial['ticket_id']);must((bool)$t0&&(int)$t0['user_id']===$uid,tr('Refund request cannot be withdrawn.'));
  // Serialize with cancellation and rescheduling before locking ticket and case. Deadlocks roll back via tx().
  one('SELECT id FROM events WHERE id=? FOR UPDATE',[$t0['event_id']]);one('SELECT id FROM event_sessions WHERE id=? FOR UPDATE',[$t0['session_id']]);
  $t=refundWithdrawalTicket((int)$initial['ticket_id'],true);$case=one('SELECT * FROM support_cases WHERE id=? FOR UPDATE',[$id]);
  must((bool)$t&&(bool)$case,tr('Refund request cannot be withdrawn.'));
  [$attempts,$other]=refundWithdrawalCounts($case,true);
  must(refundWithdrawalEligible($case,$t,$uid,date('Y-m-d H:i:s'),$attempts,$other),tr('Refund request cannot be withdrawn. Contact Customer Support if you need help.'));
  q("UPDATE support_cases SET subject='Ticket refund (withdrawn)',approval_status='none',financial_status='none',status='closed' WHERE id=?",[$id]);
  q("UPDATE tickets SET status='valid' WHERE id=? AND status='refund_pending'",[$case['ticket_id']]);
  audit('refund_withdrawn','support_cases',$id,'Original purchaser withdrew pending request');
 });
}
function refundAnalyticsCounts(array $rows): array {
 $out=['total'=>0,'pending'=>0,'completed'=>0,'withdrawn'=>0,'reasons'=>array_fill_keys(array_merge(array_keys(refundReasonOptions()),['legacy']),0)];
 foreach($rows as $c){if(($c['type']??'')!=='refund')continue;$n=(int)($c['case_count']??1);$out['total']+=$n;if(refundIsWithdrawn($c))$out['withdrawn']+=$n;elseif($c['approval_status']==='pending')$out['pending']+=$n;elseif($c['approval_status']==='approved'&&$c['financial_status']==='completed')$out['completed']+=$n;$out['reasons'][refundCaseReason($c)??'legacy']+=$n;}
 arsort($out['reasons'],SORT_NUMERIC);return $out;
}
function refundAnalyticsOverview(array $period,int $eventId): void {
 requireRole('admin');$p=[$period['from'].' 00:00:00',$period['end_exclusive'].' 00:00:00'];$scope=$eventId?' AND c.event_id=?':'';if($eventId)$p[]=$eventId;
 // Only fixed prefixes leave the database; do not load free-text explanations into analytics.
 $cases=[];$params=[];foreach(refundReasonOptions() as $label){$prefix='Reason: '.$label.'.';$cases[]="WHEN BINARY c.description=BINARY ? OR BINARY LEFT(c.description,CHAR_LENGTH(?)+1)=BINARY CONCAT(?,CHAR(10)) THEN ?";array_push($params,$prefix,$prefix,$prefix,$prefix);}
 $projection='CASE '.implode(' ',$cases)." ELSE '' END";
 $sql="SELECT type,approval_status,financial_status,subject,reason_prefix description,COUNT(*) case_count FROM (SELECT c.type,c.approval_status,c.financial_status,CASE WHEN c.subject='Ticket refund (withdrawn)' THEN 'Ticket refund (withdrawn)' ELSE '' END subject,$projection reason_prefix FROM support_cases c WHERE c.type='refund' AND c.submitted_at>=? AND c.submitted_at<?".$scope.") cohort GROUP BY type,approval_status,financial_status,subject,reason_prefix";
 $a=refundAnalyticsCounts(all($sql,array_merge($params,$p)));
 echo '<section class="analytics-card mt-3"><h3>'.rf('Refund analytics overview').'</h3><p class="small text-muted">'.rf('Requests submitted in the selected period; current status of those requests.').'</p><div class="row g-3">';
 foreach(['total'=>'Total refund requests','pending'=>'Pending approval','completed'=>'Completed refunds','withdrawn'=>'Withdrawn requests'] as $k=>$label)echo '<div class="col-6 col-lg-3"><div class="border rounded p-3 h-100"><div class="small text-muted">'.rf($label).'</div><strong class="fs-4">'.number_format($a[$k]).'</strong></div></div>';
 echo '</div><p class="small text-muted mt-2">'.rf('Each ticket is counted as one refund request.').'</p><p class="mt-3"><strong>'.rf('Completed refund amount (processed in selected period)').': '.e(analyticsValue(array_sum(analyticsSeries('refunds',$period,$eventId)),'money')).'</strong></p><h4 class="h6 mt-3">'.rf('Most common refund reasons').'</h4>';$labels=refundReasonOptions()+['legacy'=>'Unclassified / legacy'];$series=[];foreach($a['reasons'] as $k=>$n)$series[tr($labels[$k])]=$n;echo analyticsBarSvg($series,'count');echo '<p class="small text-muted">'.rf('Older requests without a recognized reason remain unclassified.').'</p></section>';
}
