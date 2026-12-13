<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/search.php';
require_once dirname(__DIR__).'/app/role_workspace.php';
require_once dirname(__DIR__).'/app/organiser_events.php';
require_once dirname(__DIR__).'/app/demo_email_policy.php';
require_once dirname(__DIR__).'/app/security_hardening.php';
require_once dirname(__DIR__).'/app/venue_booking_policy.php';
require_once dirname(__DIR__).'/app/event_images.php';
require_once dirname(__DIR__).'/app/ops_automation.php';
require_once dirname(__DIR__).'/app/ops_holds.php';
function eventStatusTransitions(): array {
 return [
  'draft'=>['published'],
  'published'=>['ongoing','completed','postponed','cancelled'],
  'ongoing'=>['completed','cancelled','postponed'],
  'postponed'=>['published','cancelled'],
  'completed'=>['archived'],
  'cancelled'=>['archived'],
  'archived'=>[]
 ];
}
function sessionStatusTransitions(): array {
 return [
  'scheduled'=>['postponed','cancelled','archived'],
  'postponed'=>['scheduled','cancelled','archived'],
  'cancelled'=>['scheduled','postponed','archived'],
  'archived'=>['scheduled','postponed','cancelled']
 ];
}
function cancellationRefundRequests(int $eventId,array $sessionIds,string $reason,string $subject): void {
 $sessionIds=array_values(array_unique(array_filter(array_map('intval',$sessionIds),fn($id)=>$id>0)));
 if(!$sessionIds)return;
 $marks=implode(',',array_fill(0,count($sessionIds),'?'));
 $tickets=all("SELECT t.id,t.paid_amount,t.fee_paid,o.user_id FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id WHERE c.type='paid' AND o.session_id IN ($marks) AND o.status='paid' AND t.status IN ('valid','refund_pending') FOR UPDATE",$sessionIds);
 foreach($tickets as $ticket){
  $prior=one("SELECT id,financial_status FROM support_cases WHERE ticket_id=? AND type='refund' AND approval_status IN ('pending','approved') ORDER BY id DESC LIMIT 1 FOR UPDATE",[$ticket['id']]);
  $amount=myr(cents($ticket['paid_amount'])+cents($ticket['fee_paid']));
  $description=mbSafe($subject.'; refund review required. Reason: '.$reason,4000);
  if($prior){
   if($prior['financial_status']!=='completed')q('UPDATE support_cases SET estimate=?,subject=?,description=?,priority=\'urgent\' WHERE id=?',[$amount,$subject,$description,$prior['id']]);
  }else{
   q("INSERT INTO support_cases(user_id,event_id,ticket_id,type,subject,description,priority,approval_status,financial_status,estimate) VALUES(?,?,?,'refund',?,?,'urgent','pending','pending',?)",[$ticket['user_id'],$eventId,$ticket['id'],$subject,$description,$amount]);
  }
  q("UPDATE tickets SET status='refund_pending' WHERE id=? AND status='valid'",[$ticket['id']]);
 }
}
/** Applications belong to the active Organiser role only. */
function eventApplicantAllowed(array $roles): bool {
 return in_array('organiser',$roles,true)&&!array_intersect(['admin','staff'],$roles);
}
function eventHandle(): void {
 $a=(string)($_POST['action']??'');if(!$a)return;
 if($a==='event_translate'){
  requireRole('admin');$id=positive('id');$loc=req('locale');must(in_array($loc,['ms','zh-CN','zh-TW'],true),'Unsupported translation locale.');
  must((bool)one('SELECT id FROM events WHERE id=?',[$id]),'Unknown event.');
  q('INSERT INTO event_translations(event_id,locale,title,description,approved) VALUES(?,?,?,?,1) ON DUPLICATE KEY UPDATE title=VALUES(title),description=VALUES(description),approved=1',[$id,$loc,req('title',190),req('description',5000)]);
  audit('event_translation_approved','event_translations',$id,$loc);message('Approved event translation saved.');go('events',['id'=>$id]);
 }
 if($a==='apply_event'||$a==='edit_application'){
  $u=requireLogin();must(eventApplicantAllowed($u['roles']),'Only organisers can submit event applications.');
  $id=$a==='edit_application'?positive('id'):0;
  try {
   $data=eventApplicationData($_POST);
   must(eventImageReady(),eventImageCopy('Image uploads are unavailable. Apply the event image database upgrade first.'));
   $upload=eventImageUpload();
   $autoApproved=tx(function()use($u,$id,$data,$upload){
    venueAllocationLock();
    $app=null;
    if($id){$app=one('SELECT * FROM event_applications WHERE id=? FOR UPDATE',[$id]);must((bool)$app&&(int)$app['applicant_id']===(int)$u['id']&&in_array($app['status'],['pending','revision'],true),'Application cannot be changed at this stage.');}
    must($upload!==null||($id>0&&eventImageExists($id)),eventImageCopy('Upload an event photo or poster.'));
    $data[2]=eventCategoryPostedTag($app['category_tag']??null);
    [$title,$description,$tag,$contact,$attendance,$venue,$start,$end,$staff,$remarks]=$data;
    must((bool)one('SELECT id FROM venues WHERE id=?',[$venue]),'The selected venue does not exist. Select another venue.');
    venueAllocationLimits($venue,$attendance);
    eventApplicationPeriod($start,$end);
    eventApplicationCheckVenue($venue,$attendance,$start,$end,$id);
    if(!$id){
     q('INSERT INTO event_applications(applicant_id,title,description,category_tag,contact_phone,expected_attendance,preferred_venue_id,preferred_start,preferred_end,staffing_plan,remarks) VALUES(?,?,?,?,?,?,?,?,?,?,?)',array_merge([$u['id']],$data));
     $newApplicationId=(int)db()->lastInsertId();
     eventImageSave($newApplicationId,$upload);
     audit('application_create','event_applications',$newApplicationId);
     esHoldCreate($newApplicationId,$venue,$start,$end);
    }else{
     q("UPDATE event_applications SET title=?,description=?,category_tag=?,contact_phone=?,expected_attendance=?,preferred_venue_id=?,preferred_start=?,preferred_end=?,staffing_plan=?,remarks=?,status='pending' WHERE id=?",array_merge($data,[$id]));if($upload!==null)eventImageSave($id,$upload);audit('application_update','event_applications',$id);esHoldCreate($id,$venue,$start,$end);
    }
    return esOpsTryApprove($id?:$newApplicationId,($_POST['standard_configuration']??'')==='1');
   });
  }catch(DomainException $ex){
   if(($_SERVER['HTTP_X_ES_INLINE']??'')==='1'){esOpsJson(['error'=>$ex->getMessage()],422);}
   $_SESSION['event_application_draft']=['uid'=>(int)$u['id'],'id'=>$id,'values'=>eventApplicationDraft($_POST)];
   message($ex->getMessage(),'warning');go('events',$id?['application_id'=>$id]:[]);
  }
  unset($_SESSION['event_application_draft']);
  message($autoApproved?'Venue reservation confirmed automatically. Your draft event is ready.':'Event request submitted. Your venue is temporarily held for review.');if(($_SERVER['HTTP_X_ES_INLINE']??'')==='1')esOpsJson(['ok'=>true,'redirect'=>url('events',['organiser_view'=>'requests'])]);go('events');
 }
 if($a==='withdraw_application'){
  $u=requireLogin();must(eventApplicantAllowed($u['roles']),'Only organisers can submit event applications.');$id=positive('id');tx(function()use($u,$id){
   venueAllocationLock();
   $app=one('SELECT * FROM event_applications WHERE id=? FOR UPDATE',[$id]);
   must((bool)$app&&(int)$app['applicant_id']===(int)$u['id']&&in_array($app['status'],['pending','under_review','revision'],true),'Cannot withdraw this application.');
   q("UPDATE event_applications SET status='withdrawn' WHERE id=?",[$id]);esHoldRelease($id);audit('application_delete_withdraw','event_applications',$id);
  });message(in_array('organiser',$u['roles'],true)?'Event request withdrawn.':'Application withdrawn.');go('events');
 }
 if($a==='review_application'){
  requireRole('admin');$id=positive('id');$state=req('status');must(in_array($state,['under_review','revision','rejected','approved'],true),'Invalid application state');
  $reason=in_array($state,['revision','rejected'],true)?safeText(req('reason',500),5,500):optional('reason',500);
  tx(function()use($id,$state,$reason){
   venueAllocationLock();
   $app=one('SELECT * FROM event_applications WHERE id=? FOR UPDATE',[$id]);must((bool)$app&&in_array($app['status'],['pending','under_review','revision'],true),'Application is already closed.');
   must($app['status']!=='revision'||$state==='rejected'||$state==='revision','The organiser must resubmit this application before approval or review.');
   if($state==='approved'){
    $hold=one('SELECT expires_at FROM venue_reservation_holds WHERE application_id=? FOR UPDATE',[$id]);must(!$hold||strtotime($hold['expires_at'])>time(),'The venue hold has expired. Request a revision before approving.');
    esOpsApproveApplication($app);
   }
   q('UPDATE event_applications SET status=? WHERE id=?',[$state,$id]);if(in_array($state,['approved','rejected','revision'],true))esHoldRelease($id);
   $notice='Your proposal "'.$app['title'].'" is now '.str_replace('_',' ',$state).'.';
   if($reason!=='')$notice.=' Admin note: '.$reason;
   notify((int)$app['applicant_id'],'Event application: '.str_replace('_',' ',$state),$notice);
   audit('application_review','event_applications',$id,$state.($reason!==''?': '.$reason:''));
  });message('Application reviewed.');go('events');
 }
 if($a==='event_update'){
  $eid=positive('id');must(eventAllowed($eid,'operate'),'Event scope restricted.');$title=req('title',190);$descr=req('description',5000);
  $changed=tx(function()use($eid,$title,$descr){
  $e=one('SELECT * FROM events WHERE id=? FOR UPDATE',[$eid]);must((bool)$e && !in_array($e['status'],['cancelled','archived'],true),'Event cannot be changed.');
  if(!isAdmin()&&hasRole('organiser')){
   oeAssignedEvent($eid);
   must(oeEditable($e,all('SELECT status,start_at FROM event_sessions WHERE event_id=? FOR UPDATE',[$eid])),'Only upcoming events may be edited.');
  }
  $tag=eventCategoryPostedTag($e['category_tag']);
  if(isAdmin()){
   $max=positive('max_per_order',100);$hold=positive('hold_minutes',60);$postponeWindow=positive('postpone_window_days',90);$fee=myr(cents(req('fee_per_ticket')));
   $from=at('sales_start');$to=at('sales_end');validatePeriod($from,$to);
   q('UPDATE events SET title=?,description=?,category_tag=?,max_per_order=?,hold_minutes=?,fee_per_ticket=?,sales_start=?,sales_end=?,transfers_enabled=?,postpone_window_days=? WHERE id=?',[$title,$descr,$tag,$max,$hold,$fee,$from,$to,isset($_POST['transfers_enabled'])?1:0,$postponeWindow,$eid]);
  }else q('UPDATE events SET title=?,description=?,category_tag=? WHERE id=?',[$title,$descr,$tag,$eid]);
  $notified=!isAdmin()&&hasRole('organiser')&&oeNotifyDetailsChanged($e,$title,$descr,$tag);
  audit('event_update','events',$eid);return $notified;});message($changed?oeText('Event updated. Affected customers and administrators notified.'):'Event updated.');go('events',['id'=>$eid]);
 }
 if($a==='event_state'){
  requireRole('admin');$eid=positive('id');$new=req('status');
  $reason=in_array($new,['postponed','cancelled'],true)?safeText(req('reason',500),5,500):optional('reason',500);
  tx(function()use($eid,$new,$reason){
   venueAllocationLock();
   $e=one('SELECT * FROM events WHERE id=? FOR UPDATE',[$eid]);must((bool)$e,'Unknown event');
   must(in_array($new,eventStatusTransitions()[$e['status']]??[],true),'Invalid event status transition.');
   if($new==='published'){
    foreach(all("SELECT * FROM event_sessions WHERE event_id=? AND status IN ('scheduled','postponed') ORDER BY id FOR UPDATE",[$eid]) as $session)sessionValidateAllocation($e,$session);
    must(eventPublishable($eid),'Requires valid sales window, a scheduled session, capacity and active category before publishing.');
   }
   if($new==='published')q('UPDATE events SET status=?,published_at=COALESCE(published_at,NOW()) WHERE id=?',[$new,$eid]);
   elseif($new==='postponed')q('UPDATE events SET status=?,postponed_at=NOW() WHERE id=?',[$new,$eid]);
   else q('UPDATE events SET status=? WHERE id=?',[$new,$eid]);
   if($new==='postponed'){
    $sessionRows=all("SELECT id,status FROM event_sessions WHERE event_id=? AND status='scheduled' FOR UPDATE",[$eid]);
    q("UPDATE event_sessions SET status='postponed',postponed_at=NOW() WHERE event_id=? AND status='scheduled'",[$eid]);
    foreach($sessionRows as $session)audit('session_state','event_sessions',(int)$session['id'],'scheduled → postponed; Event postponed: '.$reason);
   }
   if($new==='cancelled'){
    $sessionRows=all('SELECT id,status FROM event_sessions WHERE event_id=? FOR UPDATE',[$eid]);
    $sessionIds=array_map('intval',array_column($sessionRows,'id'));
    q("UPDATE event_sessions SET status='cancelled' WHERE event_id=? AND status IN ('scheduled','postponed')",[$eid]);
    foreach($sessionRows as $session)if(in_array($session['status'],['scheduled','postponed'],true))audit('session_state','event_sessions',(int)$session['id'],$session['status'].' → cancelled; Event cancellation: '.$reason);
    cancellationRefundRequests($eid,$sessionIds,$reason,'Event cancelled');
   }
   if($new==='archived'){
    $sessionRows=all("SELECT id,status FROM event_sessions WHERE event_id=? AND status IN ('scheduled','postponed') FOR UPDATE",[$eid]);
    q("UPDATE event_sessions SET status='archived' WHERE event_id=? AND status IN ('scheduled','postponed')",[$eid]);
    foreach($sessionRows as $session)audit('session_state','event_sessions',(int)$session['id'],$session['status'].' → archived; Event archived');
   }
   $users=all('SELECT DISTINCT o.user_id FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=?',[$eid]);
   foreach($users as $x)notify((int)$x['user_id'],'Event '.ucfirst($new),$e['title'].' status changed to '.$new.'. Check your booking dashboard.');
   foreach(all('SELECT user_id FROM event_organisers WHERE event_id=?',[$eid]) as $x)notify((int)$x['user_id'],'Organiser event update',$e['title'].' status changed to '.$new.'.');
   foreach(all("SELECT DISTINCT staff_user_id FROM staff_shifts WHERE event_id=? AND status='scheduled'",[$eid]) as $x)notify((int)$x['staff_user_id'],'Staff event update',$e['title'].' status changed to '.$new.'. Review your shifts.');
   foreach(all('SELECT DISTINCT t.holder_email,u.id user_id FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id LEFT JOIN users u ON u.email=t.holder_email WHERE s.event_id=? AND t.holder_email<> (SELECT email FROM users WHERE id=o.user_id)',[$eid]) as $x){if($x['user_id'])notify((int)$x['user_id'],'Transferred ticket event update',$e['title'].' status changed to '.$new.'.');else externalMail($x['holder_email'],APP_NAME.' event update',$e['title'].' status changed to '.$new.'.');}
   audit('event_state','events',$eid,$e['status'].' → '.$new.($reason!==''?'; '.$reason:''));
  });message('Event status updated and affected users notified.');go('events',['id'=>$eid,'task'=>'status']);
 }
 if($a==='favourite'){
  $u=requireVerified();$eid=positive('event_id');$exists=one('SELECT 1 FROM favorites WHERE user_id=? AND event_id=?',[$u['id'],$eid]);
  if($exists)q('DELETE FROM favorites WHERE user_id=? AND event_id=?',[$u['id'],$eid]);else q('INSERT INTO favorites(user_id,event_id) VALUES(?,?)',[$u['id'],$eid]);go('home');
 }
}
function publicEventsView(): void {
 require_once dirname(__DIR__).'/app/public_home.php';
 $upcoming=homeUpcomingEvents();
 echo '<section class="sicc-home-hero" aria-labelledby="sicc-home-heading"><div class="sicc-home-hero__image" role="img" aria-label="Sabah International Convention Centre"></div><div class="sicc-home-hero__copy"><p class="sicc-home-hero__eyebrow">'.e(homeCopy('Sabah International Convention Centre')).'</p><h1 id="sicc-home-heading">'.e(homeCopy('Discover Events')).' <span>'.e(homeCopy('at SICC')).'</span></h1><p class="sicc-home-hero__description">'.e(homeCopy('Your one-stop platform to explore, book tickets, and manage events at the Sabah International Convention Centre.')).'</p><div class="sicc-hero-actions"><a class="btn sicc-home-hero__button" href="#upcoming-events">'.e(homeCopy('View Events')).'</a><a class="btn sicc-hero-venue" href="#about-sicc">'.e(siccPublicText('Explore SICC')).'</a></div></div></section><div class="sicc-home-content">';
 homeEventSection($upcoming,false);homeAboutVenue();echo '</div>';
}
function eventStatusControl(array $event): string {
 $status=(string)$event['status'];$options=eventStatusTransitions()[$status]??[];$label=ucfirst(str_replace('_',' ',$status));
 $html='<form method="post" class="event-lifecycle-form" data-lifecycle-form data-event-name="'.e($event['title']).'">'.csrfInput().'<input type="hidden" name="action" value="event_state"><input type="hidden" name="id" value="'.(int)$event['id'].'">';
 $html.='<label class="form-label" for="eventStatus_'.(int)$event['id'].'">Event Status</label><select class="form-select form-select-sm" id="eventStatus_'.(int)$event['id'].'" name="status" data-lifecycle-select data-reason-when="postponed,cancelled"><option value="'.e($status).'" selected>'.e($label).' (current)</option>';
 foreach($options as $option)$html.='<option value="'.e($option).'">'.e(ucfirst(str_replace('_',' ',$option))).'</option>';
 $html.='</select><div class="mt-2" data-lifecycle-reason hidden><label class="form-label" for="eventReason_'.(int)$event['id'].'">Reason</label><textarea class="form-control form-control-sm" id="eventReason_'.(int)$event['id'].'" name="reason" minlength="5" maxlength="500" rows="2"></textarea></div>';
 if($options)$html.='<button class="btn btn-sm btn-primary mt-2" type="submit">Review status change</button>';
 else $html.='<span class="small text-muted">No further status transitions.</span>';
 return $html.'</form>';
}
function sessionStatusControl(array $session): string {
 $status=(string)$session['status'];
 $eventName=(string)($session['event_title']??'');
 $start=(string)($session['start_at']??'');
 $end=(string)($session['end_at']??'');
 $venue=(string)($session['venue_name']??'');
 return sessionStatusBadge($status).'<button type="button" class="btn btn-sm btn-outline-primary mt-2" data-bs-toggle="modal" data-bs-target="#sessionStatusModal" data-session-status-id="'.(int)$session['id'].'" data-session-status-current="'.e($status).'" data-session-event="'.e($eventName).'" data-session-label="'.e((string)$session['label']).'" data-session-start="'.e($start).'" data-session-end="'.e($end).'" data-session-venue="'.e($venue).'">'.e(tr('Update Status')).'</button>';
}
function sessionStatusModal(): string {
 $statuses=['scheduled','postponed','cancelled','archived'];
 $html='<div class="modal fade" id="sessionStatusModal" tabindex="-1" aria-labelledby="sessionStatusModalTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content session-status-modal">';
 $html.='<form method="post" data-session-status-form novalidate>'.csrfInput().'<input type="hidden" name="action" value="session_state"><input type="hidden" name="id" value="0" data-session-status-id>';
 $html.='<div class="modal-header"><h2 class="modal-title fs-5" id="sessionStatusModalTitle">'.e(tr('Update Status')).'</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.e(tr('Close')).'"></button></div>';
 $html.='<div class="modal-body"><dl class="session-status-details"><dt>'.e(tr('Event name')).'</dt><dd data-session-status-event></dd><dt>'.e(tr('Session')).'</dt><dd data-session-status-label></dd><dt>'.e(tr('Date and time')).'</dt><dd data-session-status-schedule></dd><dt>'.e(tr('Venue')).'</dt><dd data-session-status-venue></dd><dt>'.e(tr('Current status')).'</dt><dd data-session-status-current-badge></dd></dl>';
 $html.='<label class="form-label" for="sessionStatusNew">'.e(tr('New status')).'</label><select class="form-select" id="sessionStatusNew" name="status" data-session-status-new>';
 foreach($statuses as $status)$html.='<option value="'.e($status).'">'.e(tr(ucfirst($status))).'</option>';
 $html.='</select><div class="invalid-feedback d-block" data-session-status-error role="alert" hidden></div>';
 $html.='<div class="alert alert-warning mt-3" data-session-status-warning role="alert" hidden></div>';
 $html.='<label class="form-label mt-3" for="sessionStatusReason">'.e(tr('Reason for status change')).'</label><textarea class="form-control" id="sessionStatusReason" name="reason" maxlength="255" rows="3" required data-session-status-reason></textarea><div class="invalid-feedback d-block" data-session-status-reason-error role="alert" hidden></div>';
 $html.='</div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">'.e(tr('Cancel')).'</button><button type="submit" class="btn btn-primary" data-session-status-confirm>'.e(tr('Confirm')).'</button></div>';
 $html.='</form></div></div></div>';
 return $html;
}
function applicationReviewControl(array $application): string {
 $id=(int)$application['id'];
 $html='<form method="post" class="application-review-form" data-application-review>'.csrfInput().'<input type="hidden" name="action" value="review_application"><input type="hidden" name="id" value="'.$id.'">';
 $html.='<label class="form-label" for="applicationDecision_'.$id.'">Decision</label><select class="form-select form-select-sm" id="applicationDecision_'.$id.'" name="status" data-review-select data-reason-when="revision,rejected"><option value="">Select decision</option>';
 foreach($application['status']==='revision'?['revision','rejected']:['under_review','revision','approved','rejected'] as $state)$html.='<option value="'.e($state).'">'.e(ucfirst(str_replace('_',' ',$state))).'</option>';
 $html.='</select><div class="mt-2" data-review-reason hidden><label class="form-label" for="applicationReason_'.$id.'">Decision reason</label><textarea class="form-control form-control-sm" id="applicationReason_'.$id.'" name="reason" minlength="5" maxlength="500" rows="2"></textarea></div><button class="btn btn-sm btn-primary mt-2" type="submit">Confirm decision</button></form>';
 return $html;
}
function eventAdminOverview(): void {
 $stats=[
  'Total events'=>(int)scalar('SELECT COUNT(*) FROM events'),
  'Pending applications'=>(int)scalar("SELECT COUNT(*) FROM event_applications WHERE status IN ('pending','under_review','revision')"),
  'Upcoming events'=>(int)scalar("SELECT COUNT(DISTINCT e.id) FROM events e JOIN event_sessions s ON s.event_id=e.id WHERE e.status='published' AND s.status='scheduled' AND s.start_at>NOW()"),
  'Ongoing events'=>(int)scalar("SELECT COUNT(*) FROM events WHERE status='ongoing'"),
  'Completed events'=>(int)scalar("SELECT COUNT(*) FROM events WHERE status='completed'"),
  'Cancelled events'=>(int)scalar("SELECT COUNT(*) FROM events WHERE status='cancelled'")
 ];
 echo '<section class="event-overview-grid" aria-label="Event overview">';
 foreach($stats as $label=>$value)echo '<article class="event-overview-card"><span>'.e($label).'</span><strong>'.number_format($value).'</strong></article>';
 echo '</section>';
}
function eventAdminList(): void {
 $validStatuses=array_keys(eventStatusTransitions());$status=is_string($_GET['status']??null)?$_GET['status']:'';if(!in_array($status,$validStatuses,true))$status='';
 $search=mbSafe(trim(is_string($_GET['search']??null)?$_GET['search']:''),100);$page=max(1,is_scalar($_GET['list_page']??null)?(int)$_GET['list_page']:1);$perPage=15;$offset=($page-1)*$perPage;
 $where=[];$params=[];
 if($status!==''){$where[]='e.status=?';$params[]=$status;}
 if($search!=='')$where[]=esSearchSql(['e.title','e.id','e.description','e.category_tag','v.name','e.status'],$search,$params);
 $clause=$where?' WHERE '.implode(' AND ',$where):'';
 $total=(int)scalar('SELECT COUNT(*) FROM events e JOIN venues v ON v.id=e.venue_id'.$clause,$params);
 $lastPage=max(1,(int)ceil($total/$perPage));$page=min($page,$lastPage);$offset=($page-1)*$perPage;
 $events=all("SELECT e.id,e.title,e.category_tag,e.status,v.name venue_name,COALESCE(ss.session_count,0) session_count,ss.first_session FROM events e JOIN venues v ON v.id=e.venue_id LEFT JOIN (SELECT event_id,COUNT(*) session_count,MIN(CASE WHEN status IN ('scheduled','postponed') THEN start_at END) first_session FROM event_sessions GROUP BY event_id) ss ON ss.event_id=e.id".$clause.esSortOrder('events')." LIMIT ".$perPage." OFFSET ".$offset,$params);
 esSortBar('events');
 panel('Event management');
 echo '<form method="get" class="event-management-filters"><input type="hidden" name="page" value="events"><input type="hidden" name="task" value="list"><label><span>Search events</span><input class="form-control" type="search" name="search" value="'.e($search).'" placeholder="Event name, venue, or category"></label><label><span>Filter by status</span><select class="form-select" name="status"><option value="">All statuses</option>';
 foreach($validStatuses as $state)echo '<option value="'.e($state).'"'.($state===$status?' selected':'').'>'.e(ucfirst($state)).'</option>';
 echo '</select></label><button class="btn btn-primary" type="submit">Apply filters</button><a class="btn btn-outline-secondary" href="'.e(url('events',['task'=>'list'])).'">Clear</a></form>';
 $rows=[];foreach($events as $event){
  $poster=eventImageMarkup($event,'es-event-admin-thumb');
  $rows[]=['#'.(int)$event['id'],$poster,'<a href="'.e(url('events',['id'=>$event['id']])).'">'.e($event['title']).'</a>',e($event['venue_name']),e($event['first_session']??'Not scheduled'),(int)$event['session_count'],eventStatusControl($event).'<div data-ops-event="'.(int)$event['id'].'"><small class="ops-status" data-ops-status>Checking availability…</small></div>','<a class="btn btn-sm btn-outline-secondary" href="'.e(url('events',['id'=>$event['id']])).'">View details</a>'];
 }
 tbl(['Event ID','Poster','Event name','Assigned SICC venue','Event date','Sessions','Status','Actions'],$rows);
 echo '<div class="event-pagination"><span>'.($total?($offset+1).'–'.min($offset+$perPage,$total):'0').' of '.$total.' events</span><nav aria-label="Event list pages">';
 if($page>1)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url('events',['task'=>'list','search'=>$search,'status'=>$status,'list_page'=>$page-1])).'">Previous</a>';
 echo '<span>Page '.$page.' of '.$lastPage.'</span>';
 if($page<$lastPage)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e(url('events',['task'=>'list','search'=>$search,'status'=>$status,'list_page'=>$page+1])).'">Next</a>';
 echo '</nav></div>';
 endPanel();
}
function eventDetailsAdmin(array $event,array $sessions): void {
 $id=(int)$event['id'];
 $organisers=all('SELECT u.full_name,u.email FROM event_organisers o JOIN users u ON u.id=o.user_id WHERE o.event_id=? ORDER BY o.primary_contact DESC,u.full_name',[$id]);
 $sales=one("SELECT COUNT(DISTINCT o.id) booking_count,COUNT(DISTINCT CASE WHEN t.status IN ('valid','refund_pending') THEN t.id END) ticket_count,COALESCE(SUM(CASE WHEN t.status IN ('valid','refund_pending') THEN t.paid_amount+t.fee_paid ELSE 0 END),0) ticket_value FROM event_sessions s LEFT JOIN booking_orders o ON o.session_id=s.id AND o.status='paid' LEFT JOIN booking_items bi ON bi.order_id=o.id LEFT JOIN tickets t ON t.booking_item_id=bi.id WHERE s.event_id=?",[$id])??[];
 echo '<section class="event-detail-summary">'.eventImageMarkup($event,'es-event-admin-large').'<div class="event-detail-copy"><p class="small text-muted">Event #'.$id.' · '.e($event['venue_name']).'</p><h2>'.e($event['title']).'</h2><p>'.nl2br(e($event['description'])).'</p><dl><dt>Organiser</dt><dd>'.e(implode(', ',array_map(fn($row)=>$row['full_name'].' ('.$row['email'].')',$organisers))?:'Not assigned').'</dd><dt>Approved ticket capacity</dt><dd>'.number_format(array_sum(array_map(fn($row)=>(int)$row['capacity'],$sessions))).'</dd><dt>Sales summary</dt><dd>'.(int)($sales['booking_count']??0).' paid bookings · '.(int)($sales['ticket_count']??0).' tickets · '.money((float)($sales['ticket_value']??0)).' ticket value</dd></dl></div></section>';
}
function eventRescheduleControls(array $event,array $sessions): void {
 $active=array_values(array_filter($sessions,fn($session)=>in_array($session['status'],['scheduled','postponed'],true)));
 if(!$active||in_array($event['status'],['cancelled','completed','archived'],true))return;
 panel('Reschedule entire event');
 echo '<p>All scheduled or postponed sessions will shift by the same time difference, preserving each session duration and spacing. Current sessions: '.e(implode(' · ',array_map(fn($s)=>$s['label'].': '.$s['start_at'].'–'.$s['end_at'],$active))).'</p>';
 startForm('event_reschedule',['event_id'=>$event['id']]);field('start_at','New start for first session','datetime-local',datetimeInput($active[0]['start_at']));area('reason','Rescheduling reason');echo '<button class="btn btn-primary" type="submit">Review event reschedule</button></form>';endPanel();
}
function eventView(): void {
 $u=requireLogin();$admin=isAdmin();$organiser=hasRole('organiser');
 if(roleWorkspaceName($u)==='customer'){http_response_code(403);throw new DomainException('Only organisers can submit event applications.');}
 $id=oeInt($_GET['id']??null);$organiserSplit=!$admin&&$organiser&&roleWorkspaceName($u)==='organiser';$organiserView=$organiserSplit?roleOrganiserEventView():'';
 if(isset($_GET['performance'])){oePerformanceView($id);return;}
 if($id){$e=(!$admin&&$organiser)?oeAssignedEvent($id):one('SELECT e.*,v.name venue_name FROM events e JOIN venues v ON v.id=e.venue_id WHERE e.id=?',[$id]);must((bool)$e && eventAllowed($id),'Not authorised for this event.');
  $sessions=all('SELECT s.*,v.name AS venue_name FROM event_sessions s JOIN venues v ON v.id=s.venue_id WHERE s.event_id=? ORDER BY s.start_at,s.id',[$id]);
  echo '<section class="ops-calendar" data-ops-event="'.(int)$id.'"><strong>Live event availability</strong><p class="ops-status" data-ops-status>Checking availability…</p></section>';
  foreach(array_slice($sessions,0,50) as $session)echo '<p data-ops-session="'.(int)$session['id'].'" class="small">'.e($session['label']).' · <span data-ops-status>Checking availability…</span></p>';
  if(adminTaskIs('details')){
   if($organiserSplit){echo '<div class="oe-toolbar mb-3"><a class="btn btn-outline-primary" href="'.e(url('events',['organiser_view'=>'events'])).'">← '.e(oeText('Back to My events')).'</a>';if($e['status']==='completed'){echo '<div class="oe-actions"><a class="btn btn-outline-primary" href="'.e(url('events',['id'=>$id,'performance'=>1])).'">'.e(oeText('Event performance')).'</a>';echo '</div>'; }echo '</div>';}
   if($admin)eventDetailsAdmin($e,$sessions);
   if(!$admin&&$organiser&&!oeEditable($e,$sessions)){oeReadOnly($e);}else{
   panel('Edit event · '.($admin?'Admin controls':'Organiser details'));startForm('event_update',['id'=>$id]);field('title','Event title','text',$e['title']);area('description','Description',$e['description']);eventCategorySelect($e['category_tag']);
  if($admin){field('sales_start','Ticket sale begins','datetime-local',datetimeInput($e['sales_start']));field('sales_end','Ticket sale ends','datetime-local',datetimeInput($e['sales_end']));field('max_per_order','Max tickets per order','number',$e['max_per_order']);field('hold_minutes','Checkout hold (minutes)','number',$e['hold_minutes']);field('postpone_window_days','Special refund window after postponement (days)','number',$e['postpone_window_days']);field('fee_per_ticket','Fee per ticket (MYR)','number',$e['fee_per_ticket'],'min="0" step="0.01"');echo '<label class="mb-3"><input type="checkbox" name="transfers_enabled" '.($e['transfers_enabled']?'checked':'').'> Allow formal ticket transfer</label><br>';}
  endForm('Save changes');endPanel();}
 }
 
  if($admin&&adminTaskIs('status')){panel('Event lifecycle');echo '<p>Current status: '.b($e['status']).'. Approval is separate from publishing.</p>'.eventStatusControl($e);endPanel();
   panel('Event status history');
   $history=all("SELECT a.action,a.details,a.created_at,u.full_name FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_id WHERE (a.entity='events' AND a.entity_id=?) OR (a.entity='event_sessions' AND a.entity_id IN (SELECT id FROM event_sessions WHERE event_id=?)) ORDER BY a.created_at DESC,a.id DESC LIMIT 50",[$id,$id]);
   tbl(['Action','Details','Changed by','When'],array_map(fn($row)=>[e($row['action']),e($row['details']),e($row['full_name']??'System'),e($row['created_at'])],$history));endPanel();
  }
  if($admin&&adminTaskIs('translations')){panel('Approved event translations · original language fallback');startForm('event_translate',['id'=>$id]);choices('locale','Translation locale',['ms'=>'Bahasa Melayu','zh-CN'=>'简体中文','zh-TW'=>'繁體中文']);field('title','Approved translated title');area('description','Approved translated description');endForm('Save approved translation');endPanel();}
  if(adminTaskIs('sessions')){
  panel('Event sessions');
  $sessionRows=[];foreach($sessions as $session){
   $sessionView=array_merge($session,['event_title'=>$e['title'],'venue_name'=>isset($session['venue_name'])?(string)$session['venue_name']:'']);
   $status=$admin?sessionStatusControl($sessionView):sessionStatusBadge((string)$session['status']);
   $reschedule='—';
   if($admin&&in_array($session['status'],['scheduled','postponed'],true)){
    $reschedule='<form method="post" class="session-reschedule-form" data-session-reschedule>'.csrfInput().'<input type="hidden" name="action" value="session_reschedule"><input type="hidden" name="id" value="'.(int)$session['id'].'"><div class="small text-muted mb-1">Current: '.e($session['start_at']).'–'.e($session['end_at']).'</div><label class="form-label" for="sessionStart_'.(int)$session['id'].'">New start</label><input class="form-control form-control-sm mb-2" id="sessionStart_'.(int)$session['id'].'" name="start_at" type="datetime-local" value="'.e(datetimeInput($session['start_at'])).'" required><label class="form-label" for="sessionEnd_'.(int)$session['id'].'">New end</label><input class="form-control form-control-sm mb-2" id="sessionEnd_'.(int)$session['id'].'" name="end_at" type="datetime-local" value="'.e(datetimeInput($session['end_at'])).'" required><label class="form-label" for="rescheduleReason_'.(int)$session['id'].'">Reason</label><textarea class="form-control form-control-sm mb-2" id="rescheduleReason_'.(int)$session['id'].'" name="reason" minlength="5" maxlength="255" required></textarea><button class="btn btn-sm btn-outline-primary">Review reschedule</button></form>';
   }
   $sessionRows[]=[e($session['label']),e($session['start_at']),e($session['end_at']),e($session['capacity']),$status,$reschedule];
  }
  echo '<div class="event-session-details">';
  tbl(['Session','Date and start (MYT)','End (MYT)','Capacity','Session status','Reschedule session'],$sessionRows);
echo '</div>';
if($admin)echo sessionStatusModal();
if ($admin || !$organiser || oeEditable($e, $sessions)) {
    echo '<a href="'.e(url('session',['event_id'=>$id])).'">Open Session Management</a>';
}
endPanel();
  if($admin)eventRescheduleControls($e,$sessions);
  }
 if(adminTaskEnabled()||$organiserSplit)return;
 }
 if($organiserSplit&&$organiserView==='requests')echo '<div class="role-page-actions"><a class="btn btn-primary" href="'.e(url('events',['organiser_view'=>'create'])).'">+ '.e(tr('Create event request')).'</a></div>';
 if(adminTaskIs('requests')&&(!$organiserSplit||$organiserView==='requests')){panel($organiser&&!$admin?'My Event Requests':'Event applications');
 if($admin){
  $awaitingReview=($_GET['application_status']??'')==='awaiting_review';
  echo '<form method="get" class="row g-2 align-items-end mb-3"><input type="hidden" name="page" value="events"><input type="hidden" name="task" value="requests"><div class="col-sm-6"><label class="form-label" for="applicationStatus">'.e(tr('Status')).'</label><select class="form-select" id="applicationStatus" name="application_status"><option value=""'.(!$awaitingReview?' selected':'').'>'.e(tr('All statuses')).'</option><option value="awaiting_review"'.($awaitingReview?' selected':'').'>'.e(tr('Pending proposals')).'</option></select></div><div class="col-auto"><button class="btn btn-primary" type="submit">'.e(tr('Apply filters')).'</button></div></form>';
  $applications=all('SELECT a.*,u.full_name,v.name venue_name FROM event_applications a JOIN users u ON u.id=a.applicant_id JOIN venues v ON v.id=a.preferred_venue_id'.($awaitingReview?" WHERE a.status IN ('pending','under_review')":'').esSortOrder('requests').' LIMIT 100');
 }else $applications=all('SELECT a.*,u.full_name,v.name venue_name FROM event_applications a JOIN users u ON u.id=a.applicant_id JOIN venues v ON v.id=a.preferred_venue_id WHERE a.applicant_id=?'.esSortOrder('requests'),[$u['id']]);
 esSortBar('requests');
 $rows=[];foreach($applications as $a){$controls='';if($admin && in_array($a['status'],['pending','under_review','revision'],true))$controls=applicationReviewControl($a);
 elseif($a['status']==='under_review')$controls=postButton('withdraw_application','Withdraw request','btn btn-sm btn-outline-danger',['id'=>$a['id']]);
 elseif(in_array($a['status'],['pending','revision'],true))$controls='<a href="'.e(url('events',['application_id'=>$a['id']])).'">'.e(tr($organiser?'Edit request':'Edit')).'</a> '.postButton('withdraw_application',$organiser?'Withdraw request':'Withdraw','btn btn-sm btn-outline-danger',['id'=>$a['id']]);
 $proposal=e($a['title']);if($admin&&eventImageExists((int)$a['id']))$proposal.='<p><a href="'.e(url('event_image',['application_id'=>(int)$a['id']])).'"><img class="es-event-admin-thumb" src="'.e(url('event_image',['application_id'=>(int)$a['id']])).'" alt="'.e(eventImageCopy('Current event image')).'" loading="lazy"></a></p>';if($admin)$proposal.='<details><summary>Review proposal</summary><p>'.nl2br(e($a['description']??'')).'</p><p>Category: '.e($a['category_tag']??'').'<br>Contact: '.e($a['contact_phone']??'').'<br>Expected attendance: '.e($a['expected_attendance']??'').'<br>End: '.e($a['preferred_end']??'').'<br>Staffing: '.e($a['staffing_plan']??'').'<br>Remarks: '.e($a['remarks']??'').'</p></details>';
 $rows[]=$organiser&&!$admin?[e($a['title']),e($a['venue_name']),e($a['preferred_start']),b($a['status']),$controls]:[$proposal,e($a['full_name']),e($a['venue_name']),e($a['preferred_start']),b($a['status']),$controls];}
 tbl($organiser&&!$admin?['Event request','Preferred venue','Proposed start','Status','Actions']:['Proposal','Applicant','Venue','Preferred start','Status','Actions'],$rows);endPanel();}
 if($admin&&adminTaskIs('list')){eventAdminOverview();eventAdminList();}
 if((!$admin&&$organiser)&&adminTaskIs('list')&&(!$organiserSplit||$organiserView==='events')){oeDirectory($u);}
 if(!$admin && !isset($_GET['id']) && eventApplicantAllowed($u['roles'])&&(!$organiserSplit||$organiserView==='create')){
   if($organiserSplit)echo '<div class="role-page-actions"><a class="btn btn-outline-primary" href="'.e(url('events',['organiser_view'=>'requests'])).'">← '.e(tr('Event requests')).'</a></div>';
  $editing=isset($_GET['application_id'])?one('SELECT * FROM event_applications WHERE id=? AND applicant_id=?',[(int)$_GET['application_id'],$u['id']]):null;
   if(isset($_GET['application_id']))must((bool)$editing&&in_array($editing['status'],['pending','revision'],true),'This application cannot be edited.');
   $values=$editing??[];$draft=$_SESSION['event_application_draft']??null;
   unset($_SESSION['event_application_draft']);
   if($draft && $draft['uid']===(int)$u['id'] && $draft['id']===(int)($editing['id']??0))$values=array_replace($values,$draft['values']);
   if(!$editing&&$organiser&&!$admin&&isset($_GET['venue_request'])){
    try{
     $venueId=eventApplicationInt($_GET['venue_request'],'Choose a valid venue.');
     $start=eventApplicationParseDate($_GET['preferred_start']??null,'start')->format('Y-m-d H:i:s');
     $end=eventApplicationParseDate($_GET['preferred_end']??null,'end')->format('Y-m-d H:i:s');
     eventApplicationPeriod($start,$end);
     must(venueBookingAllowed($venueId),'This venue is not requestable.');
     // Prefill only; submission and approval still recheck capacity and conflicts under lock.
     $values=array_replace($values,['preferred_venue_id'=>$venueId,'preferred_start'=>$start,'preferred_end'=>$end]);
    }catch(DomainException $ex){echo '<p class="alert alert-warning">'.e($ex->getMessage()).'</p>';}
   }
   panel($organiser?($editing?'Revise event request':'Create event request'):($editing?'Revise event proposal':'Submit event application'));
   $vs=all("SELECT id,name,code,status,capacity,level_no,facilities,parent_id FROM venues WHERE status='active' AND capacity>0 ORDER BY level_no,name");
   echo '<form method="post" enctype="multipart/form-data" data-ops-application data-es-no-loader>'.csrfInput().'<input type="hidden" name="action" value="'.($editing?'edit_application':'apply_event').'">';
   if($editing)echo '<input type="hidden" name="id" value="'.(int)$editing['id'].'">';
   echo '<div id="applicationFeedback" class="alert alert-warning d-none" role="alert" tabindex="-1"></div>';
   field('title','Proposed event title','text',$values['title']??'','required maxlength="190"');
   echo '<div class="mb-3"><label for="f_description" class="form-label">Event description</label><textarea class="form-control" id="f_description" name="description" rows="3" required maxlength="5000">'.e($values['description']??'').'</textarea></div>';
   eventCategorySelect($values['category_tag']??null);
   eventImageForm((int)($editing['id']??0));
   echo '<p class="small text-muted">Contact email: <strong>'.e($u['email']).'</strong> (from your signed-in account). You do not need to enter it again.</p>';
   field('contact_phone','Contact phone','tel',$values['contact_phone']??$u['phone'],'required maxlength="40"');field('expected_attendance','Expected attendance','number',$values['expected_attendance']??'','required min="1" max="100000" step="1"');
   eventApplicationVenueSelector($vs, $values['preferred_venue_id']??null);
   $start=datetimeInput($values['preferred_start']??null);$end=datetimeInput($values['preferred_end']??null);
   echo '<input type="hidden" name="preferred_start" id="f_preferred_start" value="'.e($start).'"><input type="hidden" name="preferred_end" id="f_preferred_end" value="'.e($end).'">';
   esOpsCalendarMarkup((int)($values['preferred_venue_id']??0),$start,$end,(int)($editing['id']??0));
   echo '<p id="applicationDuration" class="small fw-semibold" aria-live="polite"></p>';
   eventApplicationStaffFields($values['staffing_plan']??'',$values['staff_types']??null,$values['staff_quantities']??[]);
   echo '<div class="mb-3"><label for="f_remarks" class="form-label">Remarks (optional)</label><textarea class="form-control" id="f_remarks" name="remarks" rows="3" maxlength="1000">'.e($values['remarks']??'').'</textarea></div>';
   echo '<div class="form-check mb-3"><input class="form-check-input" id="standard_configuration" type="checkbox" name="standard_configuration" value="1"><label class="form-check-label" for="standard_configuration">This request uses standard venue setup and has no exceptional safety, technical or operational requirements. Leave unchecked if special review is needed.</label></div><p class="small text-muted">A valid submitted request holds the venue while reviewed. The final allocation is confirmed on approval.</p>';
   echo '<button type="submit" id="applicationSubmit" class="btn btn-primary"'.(!$vs?' disabled':'').'>'.e(tr($organiser?($editing?'Save request':'Submit event request'):($editing?'Save revised proposal':'Submit proposal'))).'</button></form>';endPanel();
   echo '<script defer src="assets/event-application.js?v=1"></script>';
   eventApplicationModals();
 }
}

/** Application-only policy: do not change ticket sales or unrelated session rules. */
function eventApplicationParseDate(mixed $value,string $label): DateTimeImmutable {
 if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}(?:T\d{2}:\d{2}| \d{2}:\d{2}:\d{2})$/D',$value))throw new DomainException('Choose a valid '.$label.' date and time.');
 $zone=new DateTimeZone('Asia/Kuching');
 $format=str_contains($value,'T')?'Y-m-d\TH:i':'Y-m-d H:i:s';
 $dt=DateTimeImmutable::createFromFormat('!'.$format,$value,$zone);
 if(!$dt||$dt->format($format)!==$value||strlen($value)>19||$dt->format('Y')<'1000')throw new DomainException('Choose a valid '.$label.' date and time.');
 return $dt;
}
function eventApplicationPeriod(string $start,string $end,?DateTimeImmutable $now=null): void {
 $from=eventApplicationParseDate($start,'start');$to=eventApplicationParseDate($end,'end');
 $now??=new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching'));
 if($from<=$now)throw new DomainException('The proposed start must be in the future (Malaysia time).');
 if($to<=$from)throw new DomainException('The proposed end must be later than the start.');
 if($from->setTime(0,0)->diff($to->setTime(0,0))->days>61)throw new DomainException('Choose a period of up to 62 calendar days.');
 if($to->getTimestamp()-$from->getTimestamp()<7200)throw new DomainException('The minimum venue booking duration is 2 hours. Please choose a later end time.');
}
function eventApplicationText(array $post,string $key,string $label,int $max,bool $required=true): string {
 $raw=$post[$key]??'';if(!is_string($raw)||strlen($raw)>$max*4)throw new DomainException('Invalid '.$label.'.');
 $v=securityPlainText($raw);$len=function_exists('mb_strlen')?mb_strlen($v,'UTF-8'):preg_match_all('/./us',$v);
 if(($required&&$v==='')||$len===false||$len>$max)throw new DomainException('Enter a valid '.$label.' (maximum '.$max.' characters).');return $v;
}
function eventApplicationInt(mixed $raw,string $error,int $max=PHP_INT_MAX): int {
 $n=is_scalar($raw)?filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$max]]):false;
 if($n===false)throw new DomainException($error);return (int)$n;
}
function eventApplicationData(array $post,?DateTimeImmutable $now=null): array {
 $title=eventApplicationText($post,'title','event title',190);
 $desc=eventApplicationText($post,'description','event description',5000);
 $tag=isset($post['category_tag'])?eventApplicationText($post,'category_tag','event category',80):'';
 $contact=eventApplicationText($post,'contact_phone','contact phone',40);
 $digits=preg_replace('/[^0-9]/','',$contact);
 if(!preg_match('/^\+?[0-9][0-9 ()-]*$/D',$contact)||strlen($digits)<7||strlen($digits)>15)throw new DomainException('Enter a valid contact phone number with 7 to 15 digits.');
 $attendance=eventApplicationInt($post['expected_attendance']??null,'Expected attendance must be a whole number from 1 to 100,000.',100000);
 $venue=eventApplicationInt($post['preferred_venue_id']??null,'Select a preferred SICC venue before submitting. If none are listed, contact SICC Admin.');
 $start=eventApplicationParseDate($post['preferred_start']??null,'start')->format('Y-m-d H:i:s');
 $end=eventApplicationParseDate($post['preferred_end']??null,'end')->format('Y-m-d H:i:s');
 eventApplicationPeriod($start,$end,$now);
 return [$title,$desc,$tag,$contact,$attendance,$venue,$start,$end,eventStaffingPlan($post),eventApplicationText($post,'remarks','remarks',1000,false)];
}
function eventApplicationCheckVenue(int $venue,int $attendance,string $start,string $end,int $omitApplication=0): void {
 // Locking reads avoid using a stale transaction snapshot when an earlier approval commits.
 $v=one('SELECT id,name,code,capacity,status,parent_id FROM venues WHERE id=? FOR UPDATE',[$venue]);
 must((bool)$v&&$v['status']==='active','The selected venue is no longer available. Choose an active venue.');
 must(venueRequestable($v),venueBookingMessage());
 must($attendance>0&&$attendance<=(int)$v['capacity'],'Expected attendance exceeds the selected venue capacity. Choose a larger venue or reduce attendance.');
 $ids=[$venue];if($v['parent_id'])$ids[]=(int)$v['parent_id'];
 foreach(all('SELECT id FROM venues WHERE parent_id=? FOR UPDATE',[$venue]) as $child)$ids[]=(int)$child['id'];
 $marks=implode(',',array_fill(0,count($ids),'?'));$params=array_merge($ids,[$end,$start]);
 $blocked=one("SELECT id FROM venue_blocks WHERE venue_id IN ($marks) AND status='active' AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE",$params);
 $booked=one("SELECT id FROM event_sessions WHERE venue_id IN ($marks) AND status IN ('scheduled','postponed') AND DATE_SUB(start_at,INTERVAL setup_minutes MINUTE)<? AND DATE_ADD(end_at,INTERVAL teardown_minutes MINUTE)>? LIMIT 1 FOR UPDATE",$params);
 must(!$blocked&&!$booked&&!esHoldConflict($ids,$start,$end,$omitApplication),'The selected venue is already booked or blocked for this period, or another organiser holds it. Choose another venue or time.');
}
function eventApplicationDraft(array $post): array {
 $out=[];foreach(['title','description','category_tag','contact_phone','expected_attendance','preferred_venue_id','preferred_start','preferred_end','remarks'] as $key)$out[$key]=isset($post[$key])&&is_scalar($post[$key])?mbSafe((string)$post[$key],5000):'';
 $out['staff_types']=[];$out['staff_quantities']=[];
 foreach(eventStaffTypes() as $key=>$label){if(is_array($post['staff_types']??null)&&in_array($key,$post['staff_types'],true)){$out['staff_types'][]=$key;$raw=$post['staff_quantities'][$key]??'';$out['staff_quantities'][$key]=is_scalar($raw)?mbSafe((string)$raw,12):'';}}
 return $out;
}

/** Staff quantities are structured by category; the existing VARCHAR staffing_plan stays compatible. */
function eventStaffTypes(): array {return ['entrance'=>'Entrance Staff','booking'=>'Booking Staff','finance'=>'Finance Staff','management'=>'Event Management Staff'];}
function eventStaffingPlan(array $post): string {
 $selected=$post['staff_types']??[];$quantities=$post['staff_quantities']??[];
 if(!is_array($selected)||!is_array($quantities)||count($selected)>4)throw new DomainException('Invalid staffing selection.');
 foreach($selected as $key)if(!is_string($key))throw new DomainException('Invalid staff category.');
 $selected=array_values(array_unique($selected));
 if(array_diff($selected,array_keys(eventStaffTypes())))throw new DomainException('Invalid staff category.');
 $out=[];$total=0;
 foreach(eventStaffTypes() as $key=>$label){
  if(!in_array($key,$selected,true))continue;
  $raw=$quantities[$key]??null;
  if(!is_scalar($raw)||!preg_match('/^(?:[1-9][0-9]?|100)$/D',(string)$raw))throw new DomainException('Select a quantity from 1 to 100 for '.$label.'.');
  $qty=(int)$raw;$total+=$qty;$out[]=$label.': '.$qty;
 }
 if($total>200)throw new DomainException('Maximum 200 requested staff across categories.');
 return $out?implode('; ',$out):'No additional staff requested';
}
function eventApplicationStaffFields(string $previous,?array $draftTypes=null,array $draftQuantities=[]): void {
 $qty=[];foreach(eventStaffTypes() as $key=>$label){
  if(preg_match('/(?:^|;\s*)'.preg_quote($label,'/').':\s*(\d+)(?:;|$)/',$previous,$m))$qty[$key]=(int)$m[1];
 }
 if($draftTypes!==null){$qty=[];foreach(eventStaffTypes() as $key=>$label)if(in_array($key,$draftTypes,true))$qty[$key]=$draftQuantities[$key]??'1';}
 echo '<fieldset class="application-staff mb-4"><legend class="h6">'.e(tr('Staff assistance requested')).'</legend><p class="small text-muted">Select which SICC staff categories you need and enter a quantity. Leave all unchecked if no staff are needed.</p><div class="row g-2">';
 foreach(eventStaffTypes() as $key=>$label){$active=array_key_exists($key,$qty);
  echo '<div class="col-lg-6"><div class="application-staff-choice"><label for="staffType_'.e($key).'" class="form-check-label"><input class="form-check-input me-2" type="checkbox" id="staffType_'.e($key).'" name="staff_types[]" value="'.e($key).'" data-staff-choice="'.e($key).'"'.($active?' checked':'').'>'.e(tr($label)).'</label><div><label class="small" for="staffQty_'.e($key).'">'.e(tr('Quantity')).'</label><input class="form-control" type="number" min="1" max="100" name="staff_quantities['.e($key).']" id="staffQty_'.e($key).'" data-staff-qty="'.e($key).'" value="'.e($active?$qty[$key]:1).'"'.($active?' required':' disabled').'></div></div></div>';
 }
 echo '</div></fieldset>';
 if($previous!=='' && !$qty && $previous!=='No additional staff requested')echo '<p class="small text-muted">Previous free-text plan: '.e($previous).' — choose the staff categories above before saving.</p>';
}
function eventApplicationDateInput(string $field,string $label,?string $value): void {
 $date=datetimeInput($value);
 echo '<div class="application-date-input"><label class="form-label" for="dateButton_'.e($field).'">'.e(tr($label)).'</label><input type="hidden" id="f_'.e($field).'" name="'.e($field).'" value="'.e($date).'">';
 echo '<button class="btn btn-outline-secondary application-date-button w-100" type="button" id="dateButton_'.e($field).'" data-date-field="f_'.e($field).'" data-date-placeholder="'.e(tr('Choose date and time')).'" data-bs-toggle="modal" data-bs-target="#applicationDateModal"><span data-date-label>'.e($date!==''?str_replace('T',' at ',$date):tr('Choose date and time')).'</span><span aria-hidden="true">▦</span></button></div>';
}
/** Match the existing directory spelling and the corrected Kinabalu I name. */
function eventApplicationDirectoryKey(string $name,int $floor): string {
 $name=strtolower(trim($name));
 if($floor===5 && $name==='kianbalu i')$name='kinabalu i';
 return $name;
}
/** Render configured venue records alongside non-requestable directory spaces. */
function eventApplicationVenueSelector(array $venues,mixed $selected): void {
 echo '<fieldset class="mb-4 application-venues"><legend class="h6">'.e(tr('Preferred SICC venue')).'</legend><p class="small text-muted">Browse SICC spaces by floor and select one requestable venue. View details for images, facilities and configured capacity. A request does not confirm availability.</p>';
 $venues=venueEligibleChoices($venues);
 if(!$venues)echo '<div class="alert alert-warning">There are currently no requestable venues. Please contact SICC Admin.</div>';
 $directory=siccFloorDirectory();$byFloor=[];
 foreach($venues as $v)$byFloor[(int)$v['level_no']][]=$v;
 $levels=array_unique(array_merge(array_keys($directory),array_keys($byFloor)));sort($levels,SORT_NUMERIC);
 foreach($levels as $floor){
  $choices=$byFloor[$floor]??[];$activeNames=[];
  foreach($choices as $v)$activeNames[eventApplicationDirectoryKey((string)$v['name'],$floor)]=true;
  $unavailable=array_values(array_filter($directory[$floor]??[],fn($name)=>!isset($activeNames[eventApplicationDirectoryKey($name,$floor)])));
  echo '<section class="border rounded-3 p-3 mb-3" aria-labelledby="applicationVenueLevel'.e($floor).'"><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><h3 class="h6 mb-0" id="applicationVenueLevel'.e($floor).'">'.e(tr('Level')).' '.e($floor).'</h3><span class="small text-muted">'.count($choices).' requestable</span></div>';
  if($choices){echo '<div class="application-venue-grid">';foreach($choices as $v)eventApplicationVenueCard($v,$selected);echo '</div>';}
  if($unavailable){
   echo '<details class="small mt-3"><summary class="text-muted">'.count($unavailable).' directory spaces not available for requests</summary><ul class="list-group list-group-flush mt-2">';
   foreach($unavailable as $name)echo '<li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 px-0"><span>'.e($name).'</span><span class="text-muted">'.e(tr('Not requestable')).'</span></li>';
   echo '</ul></details>';
  }
  echo '</section>';
 }
 echo '</fieldset>';
}
function eventApplicationVenueCard(array $v,mixed $selected): void {
 $floor=(int)$v['level_no'];$name=(string)$v['name'];$directoryName=$name;
 foreach(siccFloorDirectory()[$floor]??[] as $candidate){if(eventApplicationDirectoryKey($candidate,$floor)===eventApplicationDirectoryKey($name,$floor)){$directoryName=$candidate;break;}}
 $info=siccVenueRecord($directoryName,$floor);
 $img=siccVenueImage($directoryName,$floor);if($img && !is_file(dirname(__DIR__).'/'.$img))$img=null;
  $checked=(string)$selected===(string)$v['id'];
  echo '<article class="application-venue-card"><div class="application-venue-photo">';
  if($img)echo '<img src="'.e($img).'" alt="" loading="lazy">';else echo '<div class="application-venue-placeholder">SICC · Level '.e($floor).'</div>';
  echo '</div><div class="application-venue-details"><label class="d-flex gap-2 align-items-start" for="venue_'.e($v['id']).'"><input class="form-check-input mt-1" type="radio" id="venue_'.e($v['id']).'" name="preferred_venue_id" required data-capacity="'.e($v['capacity']).'" value="'.e($v['id']).'"'.($checked?' checked':'').'><span><strong>'.e($name).'</strong><small class="d-block text-muted">Level '.e($floor).' · Capacity up to '.number_format((int)$v['capacity']).' (configuration)</small></span></label>';
  echo '<button type="button" class="btn btn-sm btn-outline-secondary mt-2" data-bs-toggle="modal" data-bs-target="#applicationVenueModal" data-venue-name="'.e($name).'" data-venue-floor="'.e($floor).'" data-venue-capacity="'.e($v['capacity']).'" data-venue-facilities="'.e((string)($v['facilities']??'Not specified')).'" data-venue-description="'.e((string)$info['description']).'" data-venue-uses="'.e((string)$info['uses']).'" data-venue-image="'.e($img??'').'">'.e(tr('View details')).'</button></div></article>';
}
function eventApplicationModals(): void {
 $html=<<<'HTML'
<div class="modal fade" id="applicationDateModal" tabindex="-1" aria-labelledby="applicationDateTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h2 class="modal-title fs-5" id="applicationDateTitle">Choose date and time</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
<div class="modal-body"><label for="applicationDateValue" class="form-label">Date</label><input type="date" class="form-control mb-3" id="applicationDateValue" required><label for="applicationTimeValue" class="form-label">Time</label><input type="time" class="form-control" id="applicationTimeValue" step="60" required><p class="small text-muted mt-3">Times use Malaysia time (Asia/Kuching).</p></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-secondary me-auto" data-date-clear>Clear</button><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="button" class="btn btn-primary" data-date-confirm>Confirm selection</button></div></div></div></div>
<div class="modal fade" id="applicationVenueModal" tabindex="-1" aria-labelledby="applicationVenueTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="applicationVenueTitle"></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body application-venue-modal-body"><div id="applicationVenueImage" class="application-venue-modal-image"></div><p id="applicationVenueDescription"></p><dl class="row"><dt class="col-sm-4">Location</dt><dd class="col-sm-8" id="applicationVenueFloor"></dd><dt class="col-sm-4">Configured capacity</dt><dd class="col-sm-8" id="applicationVenueCapacity"></dd><dt class="col-sm-4">Facilities</dt><dd class="col-sm-8" id="applicationVenueFacilities"></dd><dt class="col-sm-4">Typical uses</dt><dd class="col-sm-8" id="applicationVenueUses"></dd></dl><p class="small text-muted">Information is indicative. Venue and time availability are subject to Admin review.</p></div><div class="modal-footer"><button class="btn btn-primary" type="button" data-bs-dismiss="modal">Close details</button></div></div></div></div>
HTML;
 foreach(['Choose date and time','Date','Time','Clear','Cancel','Confirm selection','Location','Configured capacity','Facilities','Typical uses','Close details'] as $label){
  $html=str_replace('>'.$label.'<','>'.e(tr($label)).'<',$html);
 }
 echo str_replace('aria-label="Close"','aria-label="'.e(tr('Close')).'"',$html);
}
