<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/search.php';
require_once dirname(__DIR__).'/app/venue_booking_policy.php';
function notifySessionChange(int $eventId,array $sessionIds,string $subject,string $body): void {
 $ids=array_values(array_unique(array_filter(array_map('intval',$sessionIds),fn($id)=>$id>0)));
 if(!$ids)return;
 $marks=implode(',',array_fill(0,count($ids),'?'));
 foreach(all("SELECT DISTINCT user_id FROM booking_orders WHERE session_id IN ($marks)",$ids) as $row)notify((int)$row['user_id'],$subject,$body);
 foreach(all('SELECT user_id FROM event_organisers WHERE event_id=?',[$eventId]) as $row)notify((int)$row['user_id'],$subject,$body);
 foreach(all("SELECT DISTINCT staff_user_id FROM staff_shifts WHERE event_id=? AND status='scheduled' AND (session_id IS NULL OR session_id IN ($marks))",array_merge([$eventId],$ids)) as $row)notify((int)$row['staff_user_id'],$subject,$body);
 $holders=all("SELECT DISTINCT t.holder_email,u.id user_id FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id LEFT JOIN users u ON u.email=t.holder_email WHERE o.session_id IN ($marks) AND t.holder_email<>(SELECT email FROM users WHERE id=o.user_id)",$ids);
 foreach($holders as $holder){
  if($holder['user_id'])notify((int)$holder['user_id'],$subject,$body);
  else externalMail($holder['holder_email'],$subject,$body);
 }
}
function venueAvailableExcludingEvent(int $venueId,string $start,string $end,int $setup,int $teardown,int $eventId): bool {
 $occupiedStart=date('Y-m-d H:i:s',strtotime($start)-$setup*60);
 $occupiedEnd=date('Y-m-d H:i:s',strtotime($end)+$teardown*60);
 return venueFree($venueId,$occupiedStart,$occupiedEnd,null,$eventId);
}
function sessionCanonicalVenue(array $event,int $venueId): void {
 must((int)$event['venue_id']===$venueId,'Use the venue assigned to this event. Reload the form or contact the event administrator to resolve the mismatch.');
}
/** Venue -> event -> session. Venue mutex prevents a session being moved/deleted by another allocation writer. */
function sessionEventId(int $id): int {
 $link=one('SELECT event_id FROM event_sessions WHERE id=?',[$id]);must((bool)$link,'Unknown session. Reload the session list.');
 return (int)$link['event_id'];
}
function sessionLockContext(int $id,int $eventId): array {
 venueAllocationLock();
 $event=one('SELECT * FROM events WHERE id=? FOR UPDATE',[$eventId]);must((bool)$event,'Unknown event. Reload the session list.');
 $session=one('SELECT * FROM event_sessions WHERE id=? FOR UPDATE',[$id]);must($session&&(int)$session['event_id']===(int)$event['id'],'Session changed. Reload the session list.');
 return [$event,$session];
}
function sessionValidateAllocation(array $event,array $session): void {
 sessionCanonicalVenue($event,(int)$session['venue_id']);
 venueAllocationLimits((int)$session['venue_id'],(int)$session['capacity'],(int)($session['layout_id']??0));
}
function sessionStatusBadge(string $status): string {
 $normalized=strtolower(trim($status));$label=ucfirst(str_replace('_',' ',$normalized));
 return '<span class="session-status-badge" data-status="'.e($normalized).'"><span class="session-status-dot" aria-hidden="true"></span><span>'.e(tr($label)).'</span></span>';
}
/** Session already locked; use current rows for capacity checks even if a prior snapshot exists. */
function sessionCommittedUnits(int $id): int {
 $issued=all("SELECT t.id FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id WHERE o.session_id=? AND t.status IN ('valid','refund_pending') FOR UPDATE",[$id]);
 $held=all("SELECT bi.qty FROM booking_items bi JOIN booking_orders o ON o.id=bi.order_id WHERE o.session_id=? AND o.status IN ('pending','failed') AND o.hold_expires_at>NOW() FOR UPDATE",[$id]);
 return count($issued)+array_sum(array_column($held,'qty'));
}
function sessionHandle(): void {
 $a=(string)($_POST['action']??'');if(!in_array($a,['session_create','session_update','session_delete','session_state','session_reschedule','event_reschedule'],true))return;
 requireRole('admin');
 if($a==='session_state'){
  $id=positive('id');
  $new=is_string($_POST['status']??null)?trim((string)$_POST['status']):'';
  if(!in_array($new,['scheduled','postponed','cancelled','archived'],true))throw new DomainException('Choose a valid session status.');
  $rawReason=$_POST['reason']??'';
  if(!is_string($rawReason))throw new DomainException('Please provide a reason for changing the session status.');
  $eventId=sessionEventId($id);
  tx(function()use($id,$new,$rawReason,$eventId){
   [$event,$session]=sessionLockContext($id,$eventId);
   must($new!==$session['status'],'Please select a different session status.');
   must(in_array($new,['scheduled','postponed','cancelled','archived'],true)&&in_array($new,sessionStatusTransitions()[$session['status']]??[],true),'Invalid session status transition.');
   $reason=securityPlainText($rawReason);
   if($reason==='')throw new DomainException('Please provide a reason for changing the session status.');
   if(strlen($reason)>255)throw new DomainException('The status change reason must be 255 characters or fewer.');
   $eventId=(int)$session['event_id'];
   $eventState=$event['status'];must(!in_array($eventState,['cancelled','completed','archived'],true)||$new==='archived','Completed or archived events cannot change session status.');
   if($new==='scheduled'){
    sessionValidateAllocation($event,$session);
    must(strtotime($session['start_at'])>time(),'Reschedule to a future start before reinstating this session.');
    $start=date('Y-m-d H:i:s',strtotime($session['start_at'])-(int)$session['setup_minutes']*60);
    $end=date('Y-m-d H:i:s',strtotime($session['end_at'])+(int)$session['teardown_minutes']*60);
    lockVenue((int)$session['venue_id']);must(venueFree((int)$session['venue_id'],$start,$end,$id),'Session venue is no longer available.');
   }
   if($new==='archived'){
    $used=(int)scalar('SELECT COUNT(*) FROM booking_orders WHERE session_id=?',[$id]);
    must($used===0||$session['status']==='cancelled','Cancel the session before archiving it if it has bookings.');
   }
   if($new==='postponed')q('UPDATE event_sessions SET status=?,postponed_at=NOW() WHERE id=?',[$new,$id]);
   else q('UPDATE event_sessions SET status=?,postponed_at=NULL WHERE id=?',[$new,$id]);
   if($new==='cancelled')cancellationRefundRequests($eventId,[$id],$reason,'Session cancelled');
   $body='Session "'.$session['label'].'" for "'.($event['title']??'Event').'" changed from '.$session['status'].' to '.$new.'. Reason: '.$reason;
   notifySessionChange($eventId,[$id],'Event session '.ucfirst($new),$body);
   audit('session_state','event_sessions',$id,$session['status'].' → '.$new.'; '.$reason);
  });
  message('Session status updated; affected organisers and ticket holders were notified.');go('events',['id'=>(int)scalar('SELECT event_id FROM event_sessions WHERE id=?',[$id]),'task'=>'sessions']);
 }
 if($a==='session_reschedule'){
  $id=positive('id');$start=at('start_at');$end=at('end_at');validatePeriod($start,$end);must(strtotime($start)>time(),'Choose a future session start.');$reason=safeText(req('reason',255),5,255);
  $eventId=sessionEventId($id);
  tx(function()use($id,$start,$end,$reason,$eventId){
   [$event,$session]=sessionLockContext($id,$eventId);
   must(in_array($session['status'],['scheduled','postponed'],true),'Only scheduled or postponed sessions can be rescheduled.');
   must(!in_array($event['status'],['cancelled','completed','archived'],true),'This event cannot be rescheduled.');
   sessionValidateAllocation($event,$session);
   must($session['start_at']!==$start||$session['end_at']!==$end,'Choose a different schedule.');
   $eventId=(int)$session['event_id'];$occupiedStart=date('Y-m-d H:i:s',strtotime($start)-(int)$session['setup_minutes']*60);$occupiedEnd=date('Y-m-d H:i:s',strtotime($end)+(int)$session['teardown_minutes']*60);
   lockVenue((int)$session['venue_id']);must(venueFree((int)$session['venue_id'],$occupiedStart,$occupiedEnd,$id),'Session conflicts with maintenance or another SICC allocation.');
   q("UPDATE event_sessions SET start_at=?,end_at=?,status='scheduled' WHERE id=?",[$start,$end,$id]);
   q('INSERT INTO session_history(session_id,old_start,new_start,reason,changed_by) VALUES(?,?,?,?,?)',[$id,$session['start_at'],$start,$reason,$_SESSION['uid']]);
   audit('session_reschedule','event_sessions',$id,$session['status'].' → scheduled; '.$session['start_at'].' → '.$start.'; end '.$session['end_at'].' → '.$end.'; '.$reason);
   notifySessionChange($eventId,[$id],'Event session rescheduled','Session "'.$session['label'].'" for "'.($event['title']??'Event').'" is now '.$start.' to '.$end.'. Reason: '.$reason.'. Existing bookings and ticket records remain linked to this session.');
  });
  message('Session rescheduled after venue conflict checks. Existing bookings and tickets remain linked to the session.');go('events',['id'=>$eventId,'task'=>'sessions']);
 }
 if($a==='event_reschedule'){
  $eventId=positive('event_id');$firstStart=at('start_at');must(strtotime($firstStart)>time(),'Choose a future event start.');$reason=safeText(req('reason',255),5,255);
  tx(function()use($eventId,$firstStart,$reason){
   venueAllocationLock();
   $event=one('SELECT * FROM events WHERE id=? FOR UPDATE',[$eventId]);must((bool)$event,'Unknown event.');
   must(!in_array($event['status'],['cancelled','completed','archived'],true),'This event cannot be rescheduled.');
   $sessions=all("SELECT * FROM event_sessions WHERE event_id=? AND status IN ('scheduled','postponed') ORDER BY start_at,id FOR UPDATE",[$eventId]);
   must((bool)$sessions,'There are no active sessions to reschedule.');
   $delta=strtotime($firstStart)-strtotime($sessions[0]['start_at']);must($delta!==0,'Choose a different event start time.');
   foreach($sessions as $session)sessionValidateAllocation($event,$session);
   $moves=[];
   foreach($sessions as $session){
    $newStart=date('Y-m-d H:i:s',strtotime($session['start_at'])+$delta);
    $newEnd=date('Y-m-d H:i:s',strtotime($session['end_at'])+$delta);
    must(venueAvailableExcludingEvent((int)$session['venue_id'],$newStart,$newEnd,(int)$session['setup_minutes'],(int)$session['teardown_minutes'],$eventId),'The new schedule conflicts with maintenance or another SICC event.');
    $moves[]=['row'=>$session,'start'=>$newStart,'end'=>$newEnd];
   }
   for($i=0;$i<count($moves);$i++)for($j=$i+1;$j<count($moves);$j++){
    $left=$moves[$i];$right=$moves[$j]; // All active sessions have the same canonical venue.
    $leftStart=strtotime($left['start'])-(int)$left['row']['setup_minutes']*60;$leftEnd=strtotime($left['end'])+(int)$left['row']['teardown_minutes']*60;
    $rightStart=strtotime($right['start'])-(int)$right['row']['setup_minutes']*60;$rightEnd=strtotime($right['end'])+(int)$right['row']['teardown_minutes']*60;
    must($leftStart>=$rightEnd||$rightStart>=$leftEnd,'The event sessions conflict with each other after rescheduling.');
   }
   foreach($moves as $move){
    $session=$move['row'];
    q("UPDATE event_sessions SET start_at=?,end_at=?,status='scheduled' WHERE id=?",[$move['start'],$move['end'],$session['id']]);
    q('INSERT INTO session_history(session_id,old_start,new_start,reason,changed_by) VALUES(?,?,?,?,?)',[$session['id'],$session['start_at'],$move['start'],$reason,$_SESSION['uid']]);
    audit('session_reschedule','event_sessions',(int)$session['id'],$session['status'].' → scheduled; '.$session['start_at'].' to '.$session['end_at'].' → '.$move['start'].' to '.$move['end'].'; '.$reason);
   }
   $sessionIds=array_map(fn($move)=>(int)$move['row']['id'],$moves);
   notifySessionChange($eventId,$sessionIds,'Event rescheduled','The schedule for "'.$event['title'].'" has changed. Check your booking dashboard for the updated session times. Reason: '.$reason.'. Existing bookings and tickets remain linked to their original session records.');
   audit('event_reschedule','events',$eventId,'All active sessions shifted by '.$delta.' seconds; '.$reason);
  });
  message('All active event sessions were rescheduled after venue conflict checks.');go('events',['id'=>$eventId,'task'=>'sessions']);
 }
 if($a==='session_delete'){
  $id=positive('id');
  $eventId=sessionEventId($id);
  tx(function()use($id,$eventId){
   [$event,$session]=sessionLockContext($id,$eventId);
   $used=count(all('SELECT id FROM booking_orders WHERE session_id=? FOR UPDATE',[$id]));
   $other=(int)scalar('SELECT COUNT(*) FROM ticket_categories WHERE session_id=?',[$id])+(int)scalar('SELECT COUNT(*) FROM staff_shifts WHERE session_id=?',[$id])+(int)scalar('SELECT COUNT(*) FROM session_history WHERE session_id=?',[$id])+(int)scalar('SELECT COUNT(*) FROM bundle_offers WHERE session_id=?',[$id])+(int)scalar('SELECT COUNT(*) FROM staff_tasks WHERE session_id=?',[$id])+(int)scalar("SELECT COUNT(*) FROM audit_logs WHERE entity='event_sessions' AND entity_id=?",[$id]);
   must(!$used||in_array($session['status'],['cancelled','archived'],true),'Cancel the session with a recorded reason before archiving sessions with bookings.');
   if(!$used&&!$other){q('DELETE FROM event_sessions WHERE id=?',[$id]);audit('session_delete_or_archive','event_sessions',$id,'Unreferenced session deleted.');}
   else{q("UPDATE event_sessions SET status='archived' WHERE id=?",[$id]);audit('session_delete_or_archive','event_sessions',$id,$session['status'].' → archived');}
  });
  message('Session safely removed or archived.');go('session');
 }
 $event=positive('event_id');$venue=positive('venue_id');$label=req('label',130);
 $start=at('start_at');$end=at('end_at');validatePeriod($start,$end);
 $capacity=positive('capacity',100000);$setup=nonnegative('setup_minutes',2880);$teardown=nonnegative('teardown_minutes',2880);
 $layout=(int)($_POST['layout_id']??0);
 $aStart=date('Y-m-d H:i:s',strtotime($start)-$setup*60);$aEnd=date('Y-m-d H:i:s',strtotime($end)+$teardown*60);
 $id=$a==='session_update'?positive('id'):0;$reason=optional('reason',255);
 tx(function()use($a,$id,$event,$venue,$layout,$label,$start,$end,$capacity,$setup,$teardown,$aStart,$aEnd,$reason){
  venueAllocationLock();
  $ev=one('SELECT * FROM events WHERE id=? FOR UPDATE',[$event]);
  must($ev&&!in_array($ev['status'],['cancelled','completed','archived'],true),'Inactive event. Reload the form and choose an active event.');
  sessionCanonicalVenue($ev,$venue);
  $old=null;
  if($id){
   $old=one('SELECT * FROM event_sessions WHERE id=? FOR UPDATE',[$id]);must((bool)$old&&(int)$old['event_id']===$event,'Session/event mismatch');
   must(in_array($old['status'],['scheduled','postponed'],true),'Cancelled or archived sessions cannot be edited.');
   sessionCanonicalVenue($ev,(int)$old['venue_id']);
  }
  venueAllocationLimits($venue,$capacity,$layout);must(venueFree($venue,$aStart,$aEnd,$id?:null),'Session conflicts with maintenance or another hall/partition allocation.');
  if($id){
   $committed=sessionCommittedUnits($id);must($capacity >= $committed,'Capacity below issued tickets and active holds.');
   $maxCat=array_sum(array_column(all("SELECT quota FROM ticket_categories WHERE session_id=? AND status='active' FOR UPDATE",[$id]),'quota'));must($capacity >= $maxCat,'Capacity below configured category allocations.');
   $changed=$old['start_at']!==$start||$old['end_at']!==$end;
   q('UPDATE event_sessions SET venue_id=?,layout_id=?,label=?,start_at=?,end_at=?,capacity=?,setup_minutes=?,teardown_minutes=?,status=?,postponed_at=IF(?,NOW(),postponed_at) WHERE id=?',[$venue,$layout?:null,$label,$start,$end,$capacity,$setup,$teardown,$changed?'scheduled':$old['status'],$changed?1:0,$id]);
   if($changed){
    must(strlen($reason)>=5,'A rescheduling reason of at least 5 characters is required.');
    q('INSERT INTO session_history(session_id,old_start,new_start,reason,changed_by) VALUES(?,?,?,?,?)',[$id,$old['start_at'],$start,$reason,$_SESSION['uid']]);
    audit('session_reschedule','event_sessions',$id,$old['status'].' → scheduled; '.$old['start_at'].' to '.$old['end_at'].' → '.$start.' to '.$end.'; '.$reason);
    notifySessionChange($event,[$id],'Event session rescheduled','Your session "'.$label.'" now runs '.$start.' to '.$end.'. Reason: '.$reason.'. Existing bookings and tickets remain linked to this session.');
   }
  }else{
   q('INSERT INTO event_sessions(event_id,venue_id,layout_id,label,start_at,end_at,capacity,setup_minutes,teardown_minutes) VALUES(?,?,?,?,?,?,?,?,?)',[$event,$venue,$layout?:null,$label,$start,$end,$capacity,$setup,$teardown]);
   $id=(int)db()->lastInsertId();
  }
  audit($a,'event_sessions',$id);
 });message('Session saved and venue availability checked.');go('session',['event_id'=>$event]);
}
function sessionView(): void {
 $u=requireRole('admin','organiser');$eventId=(int)($_GET['event_id']??0);
 if($eventId)must(eventAllowed($eventId),'Event access denied.');
 if(adminTaskIs('list')){
  if(isAdmin())$events=all('SELECT id,title FROM events ORDER BY title,id');
  elseif($eventId)$events=all('SELECT id,title FROM events WHERE id=?',[$eventId]);
  else $events=all('SELECT e.id,e.title FROM events e JOIN event_organisers eo ON eo.event_id=e.id WHERE eo.user_id=? ORDER BY e.title,e.id',[(int)$u['id']]);
  $eventFilter=$eventId;
  $requestedEvent=is_string($_GET['session_event']??null)?trim($_GET['session_event']):'';
  if(!$eventId&&$requestedEvent!==''){
   must(ctype_digit($requestedEvent)&&(int)$requestedEvent>0,'Choose a valid event filter.');
   $eventFilter=(int)$requestedEvent;
   must(eventAllowed($eventFilter),'Event access denied.');
  }
  $sessionName=is_string($_GET['session_name']??null)?substr(trim($_GET['session_name']),0,100):'';
  $status=is_string($_GET['session_status']??null)?trim($_GET['session_status']):'';
  $statuses=['scheduled','postponed','cancelled','archived'];
  must($status===''||in_array($status,$statuses,true),'Choose a valid session status.');
  $from=is_string($_GET['session_from']??null)?trim($_GET['session_from']):'';
  $to=is_string($_GET['session_to']??null)?trim($_GET['session_to']):'';
  foreach(['From'=>$from,'To'=>$to] as $label=>$date){
   must($date===''||preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)===1&&checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4)),'Enter a valid '.$label.' date.');
  }
  must($from===''||$to===''||$from<=$to,'The start date must be on or before the end date.');
  $where=[];$params=[];
  if($eventId){$where[]='e.id=?';$params[]=$eventId;}
  elseif(!isAdmin()){$where[]='e.id IN (SELECT event_id FROM event_organisers WHERE user_id=?)';$params[]=(int)$u['id'];}
  if($eventFilter){$where[]='e.id=?';$params[]=$eventFilter;}
  if($sessionName!=='')$where[]=esSearchSql(['s.label','s.id','e.title','e.id','s.status'],$sessionName,$params);
  if($status!==''){$where[]='s.status=?';$params[]=$status;}
  if($from!==''){$where[]='s.start_at>=?';$params[]=$from.' 00:00:00';}
  if($to!==''){$toDate=new DateTimeImmutable($to,new DateTimeZone(APP_TZ));$where[]='s.start_at<?';$params[]=$toDate->modify('+1 day')->format('Y-m-d').' 00:00:00';}
  $clause=$where?' WHERE '.implode(' AND ',$where):'';
  $list=all('SELECT s.*,e.title event_title,e.venue_id assigned_venue_id,v.name venue_name FROM event_sessions s JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id'.$clause.esSortOrder('sessions').' LIMIT 150',$params);
 esSortBar('sessions');
  echo '<div class="event-sessions-page">';
  echo '<form method="get" class="event-session-filters"><input type="hidden" name="page" value="session"><input type="hidden" name="task" value="list">';
  if($eventId)echo '<input type="hidden" name="event_id" value="'.(int)$eventId.'">';
  echo '<label for="session-event-filter"><span>'.e(tr('Event')).'</span><select class="form-select" id="session-event-filter" name="session_event"><option value="">'.e(tr('All events')).'</option>';
  foreach($events as $event)echo '<option value="'.(int)$event['id'].'"'.($eventFilter===(int)$event['id']?' selected':'').'>'.e($event['title']).'</option>';
  echo '</select></label><label for="session-name-filter"><span>'.e(tr('Session name')).'</span><input class="form-control" id="session-name-filter" type="search" name="session_name" maxlength="100" value="'.e($sessionName).'" placeholder="'.e(tr('Search session names')).'"></label><label for="session-status-filter"><span>'.e(tr('Status')).'</span><select class="form-select" id="session-status-filter" name="session_status"><option value="">'.e(tr('All statuses')).'</option>';
  foreach($statuses as $option)echo '<option value="'.e($option).'"'.($status===$option?' selected':'').'>'.e(tr(ucfirst($option))).'</option>';
  echo '</select></label><label for="session-from-filter"><span>'.e(tr('From date')).'</span><input class="form-control" id="session-from-filter" type="date" name="session_from" value="'.e($from).'"></label><label for="session-to-filter"><span>'.e(tr('To date')).'</span><input class="form-control" id="session-to-filter" type="date" name="session_to" value="'.e($to).'"></label><div class="event-session-filter-actions"><button class="btn btn-primary" type="submit">'.e(tr('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(url('session',$eventId?['task'=>'list','event_id'=>$eventId]:['task'=>'list'])).'">'.e(tr('Clear')).'</a></div></form>';
  echo '<div class="table-responsive"><table class="table table-hover align-middle event-sessions-table"><caption class="visually-hidden">'.e(tr('Event sessions')).'</caption><thead><tr>';
  foreach(['Event Name','Session Name','Date','Time','Venue','Capacity','Status','Actions'] as $heading)echo '<th scope="col">'.e(tr($heading)).'</th>';
  echo '</tr></thead><tbody>';
  $timezone=new DateTimeZone(APP_TZ);
  foreach($list as $row){
   $id=(int)$row['id'];$start=new DateTimeImmutable((string)$row['start_at'],$timezone);$end=new DateTimeImmutable((string)$row['end_at'],$timezone);
   $venue=e($row['venue_name']).((int)$row['venue_id']!==(int)$row['assigned_venue_id']?'<span class="event-session-venue-warning">'.e(tr('Venue mismatch — contact the event administrator.')).'</span>':'');
   $actions='—';
   if(isAdmin()){
    $actions='<details class="session-actions-menu"><summary aria-label="'.e(tr('Actions for session')).' #'.$id.'"><span aria-hidden="true">⋮</span></summary><div class="session-actions-menu-items"><a href="'.e(url('session',['task'=>'create','edit'=>$id])).'">'.e(tr('Edit')).'</a><form method="post" data-confirm="'.e(tr('Delete this session? If it has bookings or records, it will be archived instead.')).'">'.csrfInput().'<input type="hidden" name="action" value="session_delete"><input type="hidden" name="id" value="'.$id.'"><button type="submit">'.e(tr('Delete/Archive')).'</button></form></div></details>';
   }
   $status=isAdmin()?sessionStatusControl($row):sessionStatusBadge((string)$row['status']);
   echo '<tr><td><span class="event-session-label event-session-event">'.e($row['event_title']).'</span><small class="event-session-id">'.e(tr('Event ID')).': '.(int)$row['event_id'].'</small></td><td><span class="event-session-label">'.e($row['label']).'</span><small class="event-session-id">'.e(tr('Session ID')).': '.$id.'</small></td><td>'.e($start->format('D, j M Y')).'</td><td class="event-session-time">'.e($start->format('g:i A')).' – '.e($end->format('g:i A')).'</td><td>'.$venue.'</td><td>'.e(number_format((int)$row['capacity'])).'</td><td>'.$status.'</td><td>'.$actions.'</td></tr>';
  }
  if(!$list)echo '<tr><td colspan="8" class="text-muted py-4">'.e(tr('No records match these filters.')).'</td></tr>';
  echo '</tbody></table></div></div>';
  if(isAdmin())echo sessionStatusModal();
 }
 
 if(!isAdmin()||!adminTaskIs('create'))return;
 $edit=isset($_GET['edit'])?one('SELECT * FROM event_sessions WHERE id=?',[(int)$_GET['edit']]):null;
 if(isset($_GET['edit'])&&!$edit){echo '<p role="alert">'.e(tr('Session not found. Return to the session list.')).'</p>';return;}
 $ev=all("SELECT id,title,venue_id FROM events WHERE status NOT IN ('cancelled','completed','archived') ORDER BY id DESC");$venues=all("SELECT id,name,code,status,capacity,parent_id FROM venues WHERE status='active' ORDER BY name");$venues=venueEligibleChoices($venues);$ev=array_values(array_filter($ev,fn($e)=>in_array((int)$e['venue_id'],array_map('intval',array_column($venues,'id')),true)));
 $layouts=all("SELECT id,venue_id,CONCAT(name,' (venue ',venue_id,')') AS display FROM venue_layouts WHERE status='active'");
 panel($edit?'Edit session':'Create session');startForm($edit?'session_update':'session_create',$edit?['id'=>$edit['id']]:[]);
 if($edit&&!in_array((int)$edit['event_id'],array_map('intval',array_column($ev,'id')),true)){echo '<p role="alert">'.e(tr('This event is inactive. Return to the session list.')).'</p></form>';endPanel();return;}
 if($edit&&(int)(array_column($ev,'venue_id','id')[$edit['event_id']]??0)!==(int)$edit['venue_id']){echo '<p role="alert">'.e(tr('Venue mismatch — contact the event administrator.')).'</p></form>';endPanel();return;}
 echo '<div data-session-venue-map="'.e(json_encode(array_column($ev,'venue_id','id'),JSON_FORCE_OBJECT|JSON_THROW_ON_ERROR)).'" data-session-layout-map="'.e(json_encode(array_column($layouts,'venue_id','id'),JSON_FORCE_OBJECT|JSON_THROW_ON_ERROR)).'">';
 choices('event_id','Event',array_column($ev,'title','id'),$edit['event_id']??$eventId);
 choices('venue_id','Assigned SICC space',array_column($venues,'name','id'),$edit['venue_id']??null);
 choices('layout_id','Optional saved layout',['0'=>'No layout']+array_column($layouts,'display','id'),$edit['layout_id']??0);
 echo '<p class="form-text">'.e(tr('Use the venue assigned to the event. Contact the event administrator if it needs to change.')).'</p></div><script src="assets/session-venue.js" defer></script>';
 field('label','Session label','text',$edit['label']??'New session');field('start_at','Start (MYT)','datetime-local',datetimeInput($edit['start_at']??null));field('end_at','End (MYT)','datetime-local',datetimeInput($edit['end_at']??null));field('capacity','Approved ticket allocation','number',$edit['capacity']??100);field('setup_minutes','Setup minutes','number',$edit['setup_minutes']??30);field('teardown_minutes','Teardown minutes','number',$edit['teardown_minutes']??30);if($edit)area('reason','Reason for schedule changes');
 $cancelEventId=(int)($edit['event_id']??$eventId);$cancelParams=['task'=>'list'];if($cancelEventId)$cancelParams['event_id']=$cancelEventId;
 echo '<div class="event-session-form-actions"><button class="btn btn-primary" type="submit">'.e(tr($edit?'Update session':'Create session')).'</button><a class="btn btn-outline-secondary" href="'.e(url('session',$cancelParams)).'">'.e(tr('Cancel')).'</a></div></form>';endPanel();
}
