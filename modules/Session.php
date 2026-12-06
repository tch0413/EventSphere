<?php
declare(strict_types=1);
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
  $id=positive('id');$new=req('status');$reason=safeText(req('reason',255),5,255);
  $eventId=sessionEventId($id);
  tx(function()use($id,$new,$reason,$eventId){
   [$event,$session]=sessionLockContext($id,$eventId);
   must(in_array($new,sessionStatusTransitions()[$session['status']]??[],true),'Invalid session status transition.');
   $eventId=(int)$session['event_id'];
   $eventState=$event['status'];must(!in_array($eventState,['cancelled','completed','archived'],true)||$new==='archived','Completed or archived events cannot change session status.');
   if($new==='scheduled'){
    sessionValidateAllocation($event,$session);
    must(strtotime($session['start_at'])>time(),'Reschedule to a future start before reinstating this session.');
    $start=date('Y-m-d H:i:s',strtotime($session['start_at'])-(int)$session['setup_minutes']*60);
    $end=date('Y-m-d H:i:s',strtotime($session['end_at'])+(int)$session['teardown_minutes']*60);
    lockVenue((int)$session['venue_id']);must(venueFree((int)$session['venue_id'],$start,$end,$id),'Session venue is no longer available.');
   }
   if($new==='postponed')q('UPDATE event_sessions SET status=?,postponed_at=NOW() WHERE id=?',[$new,$id]);
   else q('UPDATE event_sessions SET status=? WHERE id=?',[$new,$id]);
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
 $params=[];$where='';if(!$eventId&&!isAdmin())$where=' WHERE e.id IN (SELECT event_id FROM event_organisers WHERE user_id='.(int)$u['id'].')';
 elseif($eventId){must(eventAllowed($eventId),'Event access denied.');$where=' WHERE e.id='.(int)$eventId;}
 $list=all('SELECT s.*,e.title event_title,e.venue_id assigned_venue_id,v.name venue_name FROM event_sessions s JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id'.$where.' ORDER BY s.start_at DESC LIMIT 150');
 if(adminTaskIs('list')){
 tbl(['Event / Session','Date (MYT)','Venue','Allocation','Status','Actions'],array_map(fn($r)=>[e($r['event_title']).'<br>'.e($r['label']),e($r['start_at']).'<br>→ '.e($r['end_at']),e($r['venue_name']).((int)$r['venue_id']!==(int)$r['assigned_venue_id']?'<br><span class="text-danger">'.e(tr('Venue mismatch — contact the event administrator.')).'</span>':''),e($r['capacity']),b($r['status']),isAdmin()?'<a href="'.e(url('session',['edit'=>$r['id']])).'">Edit</a> '.postButton('session_delete','Delete/archive','btn btn-sm btn-outline-danger',['id'=>$r['id']]):'—'],$list));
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
 field('label','Session label','text',$edit['label']??'New session');field('start_at','Start (MYT)','datetime-local',datetimeInput($edit['start_at']??null));field('end_at','End (MYT)','datetime-local',datetimeInput($edit['end_at']??null));field('capacity','Approved ticket allocation','number',$edit['capacity']??100);field('setup_minutes','Setup minutes','number',$edit['setup_minutes']??30);field('teardown_minutes','Teardown minutes','number',$edit['teardown_minutes']??30);if($edit)area('reason','Reason for schedule changes');endForm($edit?'Update session':'Create session');endPanel();
}
