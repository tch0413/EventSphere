<?php
declare(strict_types=1);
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
 $related=venueRelated($venueId);$marks=implode(',',array_fill(0,count($related),'?'));
 $occupiedStart=date('Y-m-d H:i:s',strtotime($start)-$setup*60);
 $occupiedEnd=date('Y-m-d H:i:s',strtotime($end)+$teardown*60);
 $blocked=(int)scalar("SELECT COUNT(*) FROM venue_blocks WHERE venue_id IN ($marks) AND status='active' AND start_at<? AND end_at>?",array_merge($related,[$occupiedEnd,$occupiedStart]));
 if($blocked)return false;
 $sql="SELECT COUNT(*) FROM event_sessions WHERE venue_id IN ($marks) AND event_id<>? AND status IN ('scheduled','postponed') AND DATE_SUB(start_at,INTERVAL setup_minutes MINUTE)<? AND DATE_ADD(end_at,INTERVAL teardown_minutes MINUTE)>?";
 return (int)scalar($sql,array_merge($related,[$eventId,$occupiedEnd,$occupiedStart]))===0;
}
function sessionHandle(): void {
 $a=(string)($_POST['action']??'');if(!in_array($a,['session_create','session_update','session_delete','session_state','session_reschedule','event_reschedule'],true))return;
 requireRole('admin');
 if($a==='session_state'){
  $id=positive('id');$new=req('status');$reason=safeText(req('reason',255),5,255);
  tx(function()use($id,$new,$reason){
   $session=one('SELECT * FROM event_sessions WHERE id=? FOR UPDATE',[$id]);must((bool)$session,'Unknown session.');
   must(in_array($new,sessionStatusTransitions()[$session['status']]??[],true),'Invalid session status transition.');
   $eventId=(int)$session['event_id'];
   $eventState=(string)scalar('SELECT status FROM events WHERE id=?',[$eventId]);must(!in_array($eventState,['cancelled','completed','archived'],true)||$new==='archived','Completed or archived events cannot change session status.');
   if($new==='scheduled'){
    must(strtotime($session['start_at'])>time(),'Reschedule to a future start before reinstating this session.');
    $start=date('Y-m-d H:i:s',strtotime($session['start_at'])-(int)$session['setup_minutes']*60);
    $end=date('Y-m-d H:i:s',strtotime($session['end_at'])+(int)$session['teardown_minutes']*60);
    lockVenue((int)$session['venue_id']);must(venueFree((int)$session['venue_id'],$start,$end,$id),'Session venue is no longer available.');
   }
   if($new==='postponed')q('UPDATE event_sessions SET status=?,postponed_at=NOW() WHERE id=?',[$new,$id]);
   else q('UPDATE event_sessions SET status=? WHERE id=?',[$new,$id]);
   if($new==='cancelled')cancellationRefundRequests($eventId,[$id],$reason,'Session cancelled');
   $event=one('SELECT title FROM events WHERE id=?',[$eventId]);
   $body='Session "'.$session['label'].'" for "'.($event['title']??'Event').'" changed from '.$session['status'].' to '.$new.'. Reason: '.$reason;
   notifySessionChange($eventId,[$id],'Event session '.ucfirst($new),$body);
   audit('session_state','event_sessions',$id,$session['status'].' → '.$new.'; '.$reason);
  });
  message('Session status updated; affected organisers and ticket holders were notified.');go('events',['id'=>(int)scalar('SELECT event_id FROM event_sessions WHERE id=?',[$id]),'task'=>'sessions']);
 }
 if($a==='session_reschedule'){
  $id=positive('id');$start=at('start_at');$end=at('end_at');validatePeriod($start,$end);must(strtotime($start)>time(),'Choose a future session start.');$reason=safeText(req('reason',255),5,255);
  $eventId=0;
  tx(function()use($id,$start,$end,$reason,&$eventId){
   $session=one('SELECT * FROM event_sessions WHERE id=? FOR UPDATE',[$id]);must((bool)$session,'Unknown session.');
   must(in_array($session['status'],['scheduled','postponed'],true),'Only scheduled or postponed sessions can be rescheduled.');
   $event=one('SELECT title,status FROM events WHERE id=?',[$session['event_id']]);must((bool)$event&&!in_array($event['status'],['cancelled','completed','archived'],true),'This event cannot be rescheduled.');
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
   $event=one('SELECT * FROM events WHERE id=? FOR UPDATE',[$eventId]);must((bool)$event,'Unknown event.');
   must(!in_array($event['status'],['cancelled','completed','archived'],true),'This event cannot be rescheduled.');
   $sessions=all("SELECT * FROM event_sessions WHERE event_id=? AND status IN ('scheduled','postponed') ORDER BY start_at,id FOR UPDATE",[$eventId]);
   must((bool)$sessions,'There are no active sessions to reschedule.');
   $delta=strtotime($firstStart)-strtotime($sessions[0]['start_at']);must($delta!==0,'Choose a different event start time.');
   $mutexes=[];
   foreach($sessions as $session){
    $venue=one('SELECT id,parent_id FROM venues WHERE id=?',[$session['venue_id']]);must((bool)$venue,'Unknown SICC venue.');
    $mutexes[]=(int)($venue['parent_id']?:$venue['id']);
   }
   $mutexes=array_values(array_unique($mutexes));sort($mutexes,SORT_NUMERIC);
   foreach($mutexes as $mutex)one('SELECT id FROM venues WHERE id=? FOR UPDATE',[$mutex]);
   $moves=[];
   foreach($sessions as $session){
    $newStart=date('Y-m-d H:i:s',strtotime($session['start_at'])+$delta);
    $newEnd=date('Y-m-d H:i:s',strtotime($session['end_at'])+$delta);
    must(venueAvailableExcludingEvent((int)$session['venue_id'],$newStart,$newEnd,(int)$session['setup_minutes'],(int)$session['teardown_minutes'],$eventId),'The new schedule conflicts with maintenance or another SICC event.');
    $moves[]=['row'=>$session,'start'=>$newStart,'end'=>$newEnd];
   }
   for($i=0;$i<count($moves);$i++)for($j=$i+1;$j<count($moves);$j++){
    $left=$moves[$i];$right=$moves[$j];$leftVenues=venueRelated((int)$left['row']['venue_id']);$rightVenues=venueRelated((int)$right['row']['venue_id']);
    if(!array_intersect($leftVenues,$rightVenues))continue;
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
  tx(function()use($id){
   $session=one('SELECT id,status FROM event_sessions WHERE id=? FOR UPDATE',[$id]);must((bool)$session,'Unknown session.');
   $used=(int)scalar('SELECT COUNT(*) FROM booking_orders WHERE session_id=?',[$id]);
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
 $ev=one('SELECT * FROM events WHERE id=?',[$event]);must((bool)$ev&&!in_array($ev['status'],['cancelled','completed','archived'],true),'Inactive event.');
 $v=one("SELECT * FROM venues WHERE id=? AND status='active'",[$venue]);must((bool)$v&&$capacity<=(int)$v['capacity'],'Capacity exceeds SICC physical space.');
 if($layout){$l=one("SELECT * FROM venue_layouts WHERE id=? AND venue_id=? AND status='active'",[$layout,$venue]);must((bool)$l&&$capacity<=(int)$l['capacity'],'Invalid layout or exceeded layout capacity.');}
 $aStart=date('Y-m-d H:i:s',strtotime($start)-$setup*60);$aEnd=date('Y-m-d H:i:s',strtotime($end)+$teardown*60);
 $id=$a==='session_update'?positive('id'):0;$reason=optional('reason',255);
 tx(function()use($a,$id,$event,$venue,$layout,$label,$start,$end,$capacity,$setup,$teardown,$aStart,$aEnd,$reason){
  $old=null;
  if($id){
   $old=one('SELECT * FROM event_sessions WHERE id=? FOR UPDATE',[$id]);must((bool)$old&&(int)$old['event_id']===$event,'Session/event mismatch');
   must(in_array($old['status'],['scheduled','postponed'],true),'Cancelled or archived sessions cannot be edited.');
  }
  lockVenue($venue);must(venueFree($venue,$aStart,$aEnd,$id?:null),'Session conflicts with maintenance or another hall/partition allocation.');
  if($id){
   $committed=inventory($id);must($capacity >= $committed['issued']+$committed['held'],'Capacity below issued tickets and active holds.');
   $maxCat=(int)scalar("SELECT COALESCE(SUM(quota),0) FROM ticket_categories WHERE session_id=? AND status='active'",[$id]);must($capacity >= $maxCat,'Capacity below configured category allocations.');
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
 $list=all('SELECT s.*,e.title event_title,v.name venue_name FROM event_sessions s JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id'.$where.' ORDER BY s.start_at DESC LIMIT 150');
 if(adminTaskIs('list')){
 tbl(['Event / Session','Date (MYT)','Venue','Allocation','Status','Actions'],array_map(fn($r)=>[e($r['event_title']).'<br>'.e($r['label']),e($r['start_at']).'<br>→ '.e($r['end_at']),e($r['venue_name']),e($r['capacity']),b($r['status']),isAdmin()?'<a href="'.e(url('session',['edit'=>$r['id']])).'">Edit</a> '.postButton('session_delete','Delete/archive','btn btn-sm btn-outline-danger',['id'=>$r['id']]):'—'],$list));
 }
 
 if(!isAdmin()||!adminTaskIs('create'))return;
 $edit=isset($_GET['edit'])?one('SELECT * FROM event_sessions WHERE id=?',[(int)$_GET['edit']]):null;
 $ev=all("SELECT id,title FROM events WHERE status NOT IN ('cancelled','archived') ORDER BY id DESC");$venues=all("SELECT id,name FROM venues WHERE status='active' ORDER BY name");
 $layouts=all("SELECT id,CONCAT(name,' (venue ',venue_id,')') AS display FROM venue_layouts WHERE status='active'");
 panel($edit?'Edit session':'Create session');startForm($edit?'session_update':'session_create',$edit?['id'=>$edit['id']]:[]);
 choices('event_id','Event',array_column($ev,'title','id'),$edit['event_id']??$eventId);choices('venue_id','Assigned SICC space',array_column($venues,'name','id'),$edit['venue_id']??null);choices('layout_id','Optional saved layout',['0'=>'No layout']+array_column($layouts,'display','id'),$edit['layout_id']??0);
 field('label','Session label','text',$edit['label']??'New session');field('start_at','Start (MYT)','datetime-local',datetimeInput($edit['start_at']??null));field('end_at','End (MYT)','datetime-local',datetimeInput($edit['end_at']??null));field('capacity','Approved ticket allocation','number',$edit['capacity']??100);field('setup_minutes','Setup minutes','number',$edit['setup_minutes']??30);field('teardown_minutes','Teardown minutes','number',$edit['teardown_minutes']??30);if($edit)area('reason','Reason for schedule changes');endForm($edit?'Update session':'Create session');endPanel();
}
