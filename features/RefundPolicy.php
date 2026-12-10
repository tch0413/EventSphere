<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/demo_email_policy.php';
require_once dirname(__DIR__).'/app/security_hardening.php';
require_once dirname(__DIR__).'/app/i18n.php';
require_once __DIR__.'/RefundInterface.php';
require_once __DIR__.'/RefundV6.php';
require_once __DIR__.'/CareDashboard.php';
function policyTiers(string $input): array {
 // Zero-based minimum elapsed days. Sorting adjacent thresholds makes overlaps/gaps impossible.
 $rows=preg_split('/[,;\n]+/',trim($input));$tiers=[];
 foreach($rows as $r){$r=trim($r);if(!$r)continue;
  must((bool)preg_match('/^(\d{1,5})\s*[:=]\s*(\d{1,3}(?:\.\d{1,2})?)$/',$r,$m),tr('Tier format: days=percentage, e.g. 31=100;16=50;8=25;0=0'));
  $days=(int)$m[1];$rate=(float)$m[2];must($rate>=0&&$rate<=100,tr('Refund rate must be 0–100%.'));
  must(!isset($tiers[$days]),tr('Duplicate minimum days in policy.'));$tiers[$days]=$rate;
 }
 must(isset($tiers[0]),tr('Refund tiers must begin at 0 days to cover every ordinary request.'));
 ksort($tiers,SORT_NUMERIC);return $tiers;
}
function policyHandle(): void {
 $a=(string)($_POST['action']??'');if(!in_array($a,['policy_publish','policy_template'],true))return;requireRole('admin');
 if($a==='policy_template'){
  q('INSERT INTO refund_policy_templates(name,created_by) VALUES(?,?)',[req('name',160),$_SESSION['uid']]);audit('policy_template_create','refund_policy_templates',(int)db()->lastInsertId());
  message(tr('Reusable refund-policy template created.'));go('policy');
 }
 $name=req('name',160);$event=(int)($_POST['event_id']??0);$category=(int)($_POST['category_id']??0);$template=(int)($_POST['template_id']??0);
 $fee=isset($_POST['fee_refundable'])?1:0;$tiers=policyTiers(req('tiers',800));
 if($event)must((bool)one('SELECT id FROM events WHERE id=?',[$event]),tr('Unknown event.'));
 if($category){$c=one('SELECT s.event_id FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id WHERE c.id=?',[$category]);must((bool)$c&&(int)$c['event_id']===$event,tr('Category policy must target its parent event.'));}
 if($template)must((bool)one('SELECT id FROM refund_policy_templates WHERE id=?',[$template]),tr('Unknown template.'));
 tx(function()use($name,$event,$category,$template,$fee,$tiers){
  $old=(int)scalar('SELECT COALESCE(MAX(version_no),0) FROM refund_policy_versions WHERE event_id <=> ? AND category_id <=> ?',[$event?:null,$category?:null]);
  q('INSERT INTO refund_policy_versions(name,template_id,event_id,category_id,version_no,fee_refundable,created_by) VALUES(?,?,?,?,?,?,?)',[$name,$template?:null,$event?:null,$category?:null,$old+1,$fee,$_SESSION['uid']]);
  $id=(int)db()->lastInsertId();
  foreach($tiers as $days=>$pct)q('INSERT INTO refund_tiers(policy_id,minimum_seconds,percentage) VALUES(?,?,?)',[$id,$days*86400,$pct]);
  audit('policy_published_immutable','refund_policy_versions',$id,'version='.($old+1));
 });message(tr('New immutable refund policy version published. Earlier purchases keep original version.'));go('policy');
}
/** Presentation helpers; calculations and submission remain in the original domain and Support handlers. */
function refundPolicyScope(array $v): string {
 if(!empty($v['category_id']))return 'Ticket category';
 if(!empty($v['event_id']))return 'Event';
 return 'Platform default';
}
function refundPolicyTierTable(array $tiers): void {
 $rows=[];
 foreach($tiers as $t){
  $seconds=(int)$t['minimum_seconds'];
  $threshold=$seconds%86400===0?($seconds/86400).' '.tr('days or more'):$seconds.' '.tr('seconds or more');
  $rate=rtrim(rtrim(number_format((float)$t['percentage'],2,'.',''),'0'),'.');
  $rows[]=[e($threshold),e($rate).'%'];
 }
 tbl(['Minimum time before session (inclusive)','Ticket amount refunded'],$rows);
}
function refundPolicyHistoryFilters(array $input): array {
 $search=is_string($input['q']??null)?trim($input['q']):'';
 $scope=is_string($input['scope']??null)?$input['scope']:'';
 $scope=in_array($scope,['platform','event','category'],true)?$scope:'';
 return [mbSafe($search,160),$scope];
}
function policyView(): void {
 requireRole('admin');
 $view=careQueryText('policy_view')==='previous'?'previous':'published';
 echo '<div class="care-workspace care-dash">';carePolicyHeader(adminTaskCurrent('policy'),$view);
 if(adminTaskIs('list'))careAdminPolicyHistory($view);
 if(adminTaskIs('template')){
  panel('Create reusable template');echo '<p class="text-muted">'.rf('A template is a reusable label for policy versions; creating it does not publish a policy.').'</p>';startForm('policy_template');field('name','Template name','text','','required maxlength="160"');endForm('Create template');endPanel();
  panel('Existing templates');$templates=all('SELECT id,name,active FROM refund_policy_templates ORDER BY name LIMIT 100');tbl(['Template','Status'],array_map(fn($t)=>[e($t['name']),rf($t['active']?'Active':'Inactive')],$templates));endPanel();
 }
 if(adminTaskIs('publish')){
  panel('Publish refund policy');echo '<p>'.rf('Choose the scope and define the time thresholds. Publishing creates a new version; earlier tickets keep their original policy.').'</p>';startForm('policy_publish');field('name','Policy version name','text','Ordinary refund policy','required maxlength="160"');
  $templates=all('SELECT id,name FROM refund_policy_templates WHERE active=1');choices('template_id','Template',['0'=>'No linked template']+array_column($templates,'name','id'));
  $events=all('SELECT id,title FROM events ORDER BY title');choices('event_id','Event override',['0'=>'Platform default']+array_column($events,'title','id'));
  $cats=all('SELECT c.id,CONCAT(e.title," / ",s.label," / ",c.name) label FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id JOIN events e ON e.id=s.event_id ORDER BY e.title,s.start_at,c.name');choices('category_id','Category override',['0'=>'No category override']+array_column($cats,'label','id'));
  echo '<p class="small text-muted">'.rf('For a category override, select its parent event as well. Leave both at their default to publish a platform-wide policy.').'</p>';
  echo '<div class="border rounded p-3 mb-3"><h3 class="h6">'.rf('Default tier reference').'</h3>';
  refundPolicyTierTable([['minimum_seconds'=>31*86400,'percentage'=>100],['minimum_seconds'=>16*86400,'percentage'=>50],['minimum_seconds'=>8*86400,'percentage'=>25],['minimum_seconds'=>0,'percentage'=>0]]);
  echo '<p class="small text-muted mb-0">'.rf('Example only. The greatest matching threshold applies. The zero-day tier is required.').'</p></div>';
  refundTierEditor();echo '<label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="fee_refundable" value="1"><span class="form-check-label">'.rf('Refund customer-paid additional fees on ordinary requests').'</span></label>';
  echo '<div class="alert alert-warning">'.rf('Publishing changes the terms for future purchases in the selected scope. Review the scope and tiers before submitting.').'</div>';
  endForm('Publish a new policy version');endPanel();
 }
 echo '</div>';
}
/** Shared allowlist for the form, submission validation and rebooking prompt. */
function refundReasonOptions(): array {
 return [
  'wrong_ticket'=>'Bought the wrong ticket',
  'wrong_session'=>'Selected the wrong session or date',
  'wrong_category'=>'Selected the wrong ticket category',
  'duplicate_purchase'=>'Accidental or duplicate purchase',
  'unable_to_attend'=>'Unable to attend the event',
  'personal_emergency'=>'Personal emergency',
  'postponed'=>'Event postponed or rescheduled',
  'other'=>'Other reason',
 ];
}
function refundReasonOffersRebooking(string $kind): bool {
 return in_array($kind,['wrong_ticket','wrong_session','wrong_category'],true);
}
/** Keep the reason in the existing support-case description; no new DB fields. */
function refundRequestDescription(mixed $kind,mixed $details): string {
 $options=refundReasonOptions();
 must(is_string($kind)&&isset($options[$kind]),tr('Choose a valid refund reason.'));
 must($details===null||is_string($details),tr('Invalid refund description.'));
 must(strlen($details??'')<=2500,tr('Refund description is too long.'));
 $details=securityPlainText($details??'');
 must($kind!=='other'||$details!=='',tr('Please describe your reason when choosing Other reason.'));
 $description="Reason: ".$options[$kind].".".($details!==''?"\n".$details:'');
 must(strlen($description)<=2500,tr('Refund description is too long.'));
 return $description;
}
function refundCaseRebookingReason(array $case,int $userId): ?string {
 if(refundIsWithdrawn($case)||($case['type']??'')!=='refund'||$userId<=0||(int)($case['user_id']??0)!==$userId)return null;
 $kind=refundCaseReason($case);if($kind!==null&&refundReasonOffersRebooking($kind))return $kind;
 return null;
}
function refundRebookingPrompt(array $case,int $userId): void {
 $kind=refundCaseRebookingReason($case,$userId);if($kind===null)return;
 $guidance=match($kind){
  'wrong_session'=>'Browse events and check the available session dates and times before choosing your replacement.',
  'wrong_category'=>'Browse events and check the available ticket categories and prices before choosing your replacement.',
  default=>'You can browse available events and choose the correct ticket.',
 };
 [$page,$params]=refundReplacementRoute($kind,(int)($case['event_id']??0));
 echo '<section class="refund-ui border rounded p-3 mb-3" aria-labelledby="refund-rebook-title"><h3 class="h5" id="refund-rebook-title">'.rf('Would you like to purchase a new ticket?').'</h3><p>'.rf($guidance).' '.rf('Your refund request and any new booking are separate. A new purchase is subject to availability and normal payment; a refund is not guaranteed or automatically credited.').'</p><div class="d-flex flex-wrap gap-2"><a class="btn btn-primary" href="'.e(url($page,$params)).'">'.rf($page==='event_details'?'Yes, view original event':'Yes, browse events').'</a><a class="btn btn-outline-secondary" href="'.e(url('support')).'">'.rf('No, view my refund requests').'</a></div></section>';
}
/** Read-only customer preview. Uses exactly the existing refundQuote engine. */
function refundPolicyTicketPreview(int $ticketId,array $u,bool $single=true): void {
 $t=one('SELECT t.*,o.id order_id,o.booking_ref,o.status order_status,c.name category_name,s.label session_label,s.start_at,s.status session_status,e.title event_title,e.status event_status,e.postponed_at,e.postpone_window_days,v.name venue_name FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN ticket_categories c ON c.id=bi.category_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id WHERE t.id=? AND o.user_id=?',[$ticketId,(int)$u['id']]);
 must((bool)$t,tr('Ticket not accessible. Only the original purchaser may request a refund.'));
 $policy=$t['policy_id']?one('SELECT * FROM refund_policy_versions WHERE id=?',[$t['policy_id']]):null;
 $active=one("SELECT id,approval_status,financial_status,estimate,submitted_at FROM support_cases WHERE user_id=? AND ticket_id=? AND type='refund' AND approval_status IN ('pending','approved') ORDER BY id DESC LIMIT 1",[(int)$u['id'],$ticketId]);
 $requestAt=date('Y-m-d H:i:s');$estimate=null;$reason='';
 if($active)$reason='An active or approved refund request already exists for this ticket.';
 elseif(($t['order_status']??'')!=='paid'||$t['status']!=='valid')$reason='This ticket is not eligible for another refund request.';
 else{
  try{$estimate=refundQuote($t,['start_at'=>$t['start_at'],'status'=>$t['session_status']],['status'=>$t['event_status'],'postponed_at'=>$t['postponed_at'],'postpone_window_days'=>$t['postpone_window_days']],$policy,$requestAt);if($estimate<=0)$reason='No refund is available under the purchased policy at this time.';}
  catch(DomainException $ex){$reason=$ex->getMessage();}
 }
 refundAssets();if($single)echo '<p><a class="btn btn-outline-secondary" href="'.e(url('customer_tickets')).'">'.rf('Back to my tickets').'</a></p>';panel($single?'Request refund':'Refund eligibility & estimate');
 echo '<p class="text-muted">'.rf($single?'Review the selected ticket and its refund amount.':'Review your purchased terms before sending a request to Customer Support. This preview does not create a request or change your ticket.').'</p><div class="row g-3 mb-3"><div class="col-md-7"><dl class="row mb-0"><dt class="col-sm-4">'.rf('Event').'</dt><dd class="col-sm-8">'.e($t['event_title']).'</dd><dt class="col-sm-4">'.rf('Session').'</dt><dd class="col-sm-8">'.e($t['session_label']).' · '.e($t['start_at']).' MYT</dd><dt class="col-sm-4">'.rf('Venue').'</dt><dd class="col-sm-8">'.e($t['venue_name']??'—').'</dd><dt class="col-sm-4">'.rf('Booking').'</dt><dd class="col-sm-8">'.e($t['booking_ref']).'</dd><dt class="col-sm-4">'.rf('Ticket').'</dt><dd class="col-sm-8">'.e($t['ticket_code']).' · '.e($t['category_name']).'</dd><dt class="col-sm-4">'.rf('Status').'</dt><dd class="col-sm-8">'.b($t['status']).'</dd><dt class="col-sm-4">'.rf('Amount paid').'</dt><dd class="col-sm-8">'.money($t['paid_amount']).' + '.money($t['fee_paid']).' '.rf('Additional fee').'</dd></dl></div><div class="col-md-5"><div class="border rounded p-3 h-100"><div class="text-muted small">'.rf($active?'Frozen request estimate':'This ticket’s estimated refund').'</div><div class="fs-2 fw-bold">'.($active?money($active['estimate']):($estimate!==null?money(myr($estimate)):'—')).'</div><div class="small text-muted">'.e($active['submitted_at']??$requestAt).' MYT · '.rf('Not a payout confirmation').'</div></div></div></div>';
 if(!$active&&$estimate!==null){echo '<details class="refund-ui border rounded p-3 mb-3"><summary class="fw-semibold">'.rf('View refund breakdown').'</summary><div class="mt-3">';refundBreakdownView($t,$policy,$estimate);echo '</div></details>';}
 refundPaymentView((int)$t['order_id']);
 if($reason!=='')echo '<div class="alert alert-info" role="status">'.rf($reason).'</div>';
 if($active)echo '<p><a class="btn btn-outline-primary" href="'.e(url('support',['id'=>$active['id']])).'">'.rf('View existing refund request').'</a></p>';
 echo '<details class="border rounded p-3 mb-3"><summary class="fw-semibold">'.rf('Purchased refund policy').'</summary><div class="mt-3">';
 if($policy){echo '<p>'.e($policy['name']).' · v'.e($policy['version_no']).' · Policy #'.e($policy['id']).'</p>';$tiers=all('SELECT minimum_seconds,percentage FROM refund_tiers WHERE policy_id=? ORDER BY minimum_seconds DESC',[$policy['id']]);refundPolicyTierTable($tiers);echo '<p>'.rf('Ordinary additional fees').': '.rf($policy['fee_refundable']?'refundable':'not refundable').'.</p>';}
 else echo '<p>'.rf('No purchased ordinary refund policy is recorded. Existing cancellation or postponement rules may still apply.').'</p>';
 echo '<p class="small text-muted">'.rf('The original engine evaluates exact timestamps, original and current session starts, and applicable cancellation or postponement exceptions. Checked-in tickets cannot use the ordinary refund process.').'</p></div></details>';
 if(!$active){echo '<details class="refund-ui border rounded p-3 mb-3"><summary class="fw-semibold">'.rf('View refund deadlines').'</summary><div class="mt-3">';refundDeadlineView($t,$tiers??[],$requestAt);echo '</div></details>';}
 if($estimate!==null&&$estimate>0&&$reason===''){
  if(!emailActionAllowed($u))echo '<p class="alert alert-warning">'.rf('Verify your email before submitting a refund request.').'</p>';
  else{echo '<h3 class="h6">'.rf('Submit to Customer Support').'</h3><p class="small text-muted">'.rf($single?'Only the selected ticket is included in this request. Confirm the amount and reason.':'Choose your tickets and reason, then confirm. We check the amount again before submission.').'</p>';startForm($single?'refund_create_single':'refund_create',['ticket_id'=>$ticketId]);if($single){echo '<input type="hidden" name="refund_quote['.$ticketId.']" value="'.$estimate.'">';}else refundBatchOptions($t,(int)$u['id'],$estimate,$requestAt);echo '<div class="mb-3"><label class="form-label" for="refund-reason-type">'.rf('Reason for requesting a refund').'</label><select class="form-select" id="refund-reason-type" name="refund_reason" data-required-label="'.rf('Additional details (required)').'" data-optional-label="'.rf('Additional details (optional)').'" data-other-error="'.rf('Please explain your other reason.').'" required><option value="" selected disabled>'.rf('Select a reason').'</option>';foreach(refundReasonOptions() as $kind=>$label)echo '<option value="'.e($kind).'">'.rf($label).'</option>';echo '</select></div><div class="mb-3"><label class="form-label" id="refund-reason-label" for="refund-reason">'.rf('Additional details (optional; required for Other reason)').'</label><textarea class="form-control" id="refund-reason" name="description" rows="4" maxlength="2400" aria-describedby="refund-reason-help"></textarea><p class="form-text" id="refund-reason-help">'.rf('Details are optional except for Other reason. Do not include sensitive personal information.').'</p></div>';echo '<div class="refund-ui border rounded p-3 mb-3"><h4 class="h6">'.rf('Confirm refund request').'</h4><p>'.rf($single?'This ticket cannot be used while its refund request is pending. If the amount changes, you must confirm again.':'Selected tickets cannot be used while their refund requests are pending. If an amount changes, you must confirm again.').'</p><label class="form-check"><input type="checkbox" class="form-check-input" name="refund_confirm" value="1" required><span class="form-check-label">'.rf('I understand and wish to proceed.').'</span></label></div>';endForm('Submit refund request');}
 }
 echo '<div class="mt-3 d-flex flex-wrap gap-2"><a class="btn btn-outline-secondary" href="'.e($single?url('customer_tickets'):url('booking',['order_id'=>$t['order_id']])).'">'.rf($single?'Back to my tickets':'Back to booking').'</a><a class="btn btn-outline-secondary" href="'.e(url('support')).'">'.rf('Support & refund history').'</a><a class="btn btn-outline-secondary" href="'.e(url('support',['ticket_id'=>$ticketId])).'">'.rf('Refresh estimate').'</a></div>';endPanel();
}
