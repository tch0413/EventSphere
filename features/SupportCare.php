<?php
declare(strict_types=1);
/** Customer Care extension. Existing refund actions remain in modules/Support.php. */
function careTables(): array {return ['care_cases','care_activity','care_reads','care_attachments','care_settings','care_decisions','care_appeals','care_feedback','care_faq'];}
function careReady(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 $tables=careTables();return $ready=(int)scalar('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($tables),'?')).')',$tables)===count($tables);
}
function careRole(array $u,string $role): bool {return in_array($role,$u['roles']??[],true);}
function careOwner(array $u,array $c): bool {return (int)$u['id']===(int)$c['user_id'];}
function careStaffEligible(array $u,string $category): bool {
 if(!careRole($u,'staff')||($u['status']??'')!=='active')return false;
 $p=staffPermissions($u);
 return in_array('support',$p,true)||match($category){'payment'=>in_array('finance',$p,true),'booking','ticket'=>in_array('booking',$p,true),default=>in_array('operate',$p,true)||in_array('booking',$p,true)};
}
function careManager(array $u,array $c): bool {
 if(careOwner($u,$c))return false;
 if(careRole($u,'admin'))return !careEventParty($u,$c);
 return $c['type']!=='dispute'&&$c['type']!=='staff'&&$c['priority']!=='urgent'&&($c['workflow']??'')!=='escalated'&&(int)($c['assigned_to']??0)===(int)$u['id']&&careStaffEligible($u,careCategory($c));
}
function careEventParty(array $u,array $c): bool {
 return !empty($c['event_id'])&&(bool)scalar('SELECT COUNT(*) FROM event_organisers WHERE event_id=? AND user_id=?',[$c['event_id'],$u['id']]);
}
function careOrganiser(array $u,array $c): bool {return $c['type']==='dispute'&&careRole($u,'organiser')&&(int)($c['organiser_id']??0)===(int)$u['id']&&careEventParty($u,$c)&&!empty($c['organiser_requested_at']);}
function careFullAccess(array $u,array $c): bool {return careOwner($u,$c)||careManager($u,$c);}
function careReadAccess(array $u,array $c): bool {return careFullAccess($u,$c)||careOrganiser($u,$c);}
function careCategories(): array {return ['general'=>'General enquiry','technical'=>'Technical problem','booking'=>'Booking issue','ticket'=>'Ticket validity','payment'=>'Payment issue','event_change'=>'Event cancellation / rescheduling','dispute'=>'Formal dispute','organiser_dispute'=>'Organiser dispute','refund_dispute'=>'Refund dispute'];}
function careCategory(array $c): string {return $c['category']??$c['type'];}
function careStates(): array {return ['open'=>'Open','assigned'=>'Assigned','in_progress'=>'In progress','waiting_user'=>'Waiting for user','escalated'=>'Escalated','resolved'=>'Resolved','closed'=>'Closed','reopened'=>'Reopened','archived'=>'Archived'];}
function carePriorities(): array {return ['low'=>'Low','normal'=>'Normal','high'=>'High','urgent'=>'Urgent'];}
function careOutcomes(): array {return ['approved'=>'Approved','partial'=>'Partially approved','rejected'=>'Rejected','no_action'=>'No action required','more_info'=>'More information required','alternative'=>'Alternative resolution'];}
function careSetting(string $key): int {
 $defaults=['sla_low'=>48,'sla_normal'=>24,'sla_high'=>8,'sla_urgent'=>4,'close_days'=>7,'appeal_days'=>14];
 must(isset($defaults[$key]),'Unknown setting.');$n=scalar('SELECT setting_value FROM care_settings WHERE setting_key=?',[$key]);return $n===false||$n===null?$defaults[$key]:(int)$n;
}
function careInt(string $key,bool $required=true): int {
 $raw=$_POST[$key]??'';if(!$required&&$raw==='')return 0;
 $id=filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);must($id!==false,'Invalid '.$key.'.');return $id;
}
function careQueryInt(string $key): int {$n=filter_var($_GET[$key]??0,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);return $n===false?0:$n;}
function careQueryText(string $key,int $max=120): string {$v=$_GET[$key]??'';return is_string($v)&&strlen($v)<=$max&&preg_match('//u',$v)?trim($v):'';}
function careLink(array $params=[]): string {return url('support',$params);}
function careGo(int $id=0,array $params=[]): never {go('support',$id?['id'=>$id]+$params:$params);}
function careSelect(): string {return 'SELECT c.*,m.category,m.assigned_to,m.booking_id,m.payment_id,m.workflow,m.response_due_at,m.first_response_at,m.resolved_at,m.closed_at,m.organiser_id,m.organiser_requested_at,m.organiser_prompt,m.organiser_response,m.organiser_responded_at FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id';}
function careCase(int $id,bool $lock=false): array {
 // Always lock the parent row first; all writers use this ordering.
 if($lock)must((bool)one('SELECT id FROM support_cases WHERE id=? FOR UPDATE',[$id]),'Case not accessible.');
 $c=one(careSelect()." WHERE c.id=? AND c.type<>'refund'",[$id]);must((bool)$c,'Case not accessible.');return $c;
}
function careState(array $c): string {return $c['workflow']??match($c['status']){'in_review'=>'in_progress',default=>$c['status']};}
function careLegacyState(string $s): string {return match($s){'open','reopened','assigned'=>'open','resolved'=>'resolved','closed'=>'closed','archived'=>'archived',default=>'in_review'};}
function careActivity(int $id,string $kind,string $detail='',?int $actor=null): void {
 q('INSERT INTO care_activity(case_id,actor_id,event_type,detail) VALUES(?,?,?,?)',[$id,$actor,$kind,mbSafe($detail,490)]);
 audit('care_'.$kind,'support_cases',$id,mbSafe($detail,490));
}
function careNotify(int $uid,int $id,string $label): void {notify($uid,'Customer Care · #'.$id,$label.' (case #'.$id.').');}
function careCandidates(string $category,bool $admin,int $owner,int $event=0): array {
 $role=$admin?'admin':'staff';
 $rows=all("SELECT u.id,u.full_name,u.status,u.staff_category_id,(SELECT COUNT(*) FROM care_cases m WHERE m.assigned_to=u.id AND m.workflow NOT IN ('resolved','closed','archived')) workload FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role=? WHERE u.status='active' AND u.id<>? ORDER BY workload,u.id",[$role,$owner]);
 return array_values(array_filter($rows,function($u)use($category,$admin,$event,$role){
  $u['roles']=[$role];
  if($admin)return !$event||!(bool)scalar('SELECT COUNT(*) FROM event_organisers WHERE event_id=? AND user_id=?',[$event,$u['id']]);
  return careStaffEligible($u,$category);
 }));
}
function careNeedsAdmin(array $c): bool {return in_array($c['type'],['dispute','staff'],true)||careState($c)==='escalated'||$c['priority']==='urgent';}
function careChooseAssignee(array $c): ?int {$rows=careCandidates(careCategory($c),careNeedsAdmin($c),(int)$c['user_id'],(int)($c['event_id']??0));if(!$rows&&!careNeedsAdmin($c))$rows=careCandidates(careCategory($c),true,(int)$c['user_id'],(int)($c['event_id']??0));return isset($rows[0])?(int)$rows[0]['id']:null;}
function careEnsureMeta(array $c): array {
 if(($c['workflow']??null)!==null)return $c;
 $state=careState($c);$due=in_array($state,['resolved','closed','archived'],true)?null:careSetting('sla_'.$c['priority']);
 q('INSERT INTO care_cases(case_id,category,workflow,response_due_at) VALUES(?,?,?,IF(? IS NULL,NULL,DATE_ADD(NOW(),INTERVAL ? HOUR)))',[$c['id'],$c['type'],$state,$due,$due]);
 return careCase((int)$c['id']);
}
function careSetState(array $c,string $state): void {
 must(isset(careStates()[$state]),'Invalid case status.');$id=(int)$c['id'];$old=careState($c);
 q('UPDATE care_cases SET workflow=?,resolved_at=CASE WHEN ?=\'resolved\' THEN NOW() WHEN ? IN (\'closed\',\'archived\') THEN resolved_at ELSE NULL END,closed_at=CASE WHEN ? IN (\'closed\',\'archived\') THEN NOW() ELSE NULL END WHERE case_id=?',[$state,$state,$state,$state,$id]);
 q('UPDATE support_cases SET status=? WHERE id=?',[careLegacyState($state),$id]);
 if($old!==$state)careActivity($id,'status',$old.' → '.$state,(int)(user()['id']??0)?:null);
}
function careTransition(string $from,string $to,bool $admin,bool $owner): bool {
 if($owner)return ($from==='resolved'&&in_array($to,['closed','reopened'],true))||($from==='waiting_user'&&$to==='reopened');
 if($from==='archived'||$from==='closed')return false;
 if($from==='resolved')return false;
 if($to==='escalated')return true;
 if(!$admin&&$from==='escalated')return false;
 return in_array($to,['in_progress','waiting_user','resolved'],true);
}
function careUpload(): ?array {
 $f=$_FILES['evidence']??null;if(!$f)return null;
 must(is_array($f)&&isset($f['error'])&&is_int($f['error']),'Invalid evidence upload.');
 if($f['error']===UPLOAD_ERR_NO_FILE)return null;
 must($f['error']===UPLOAD_ERR_OK&&is_string($f['tmp_name']??null)&&is_uploaded_file($f['tmp_name']),'Evidence upload failed.');
 $bytes=filesize($f['tmp_name']);must($bytes!==false&&$bytes>0&&$bytes<=2*1024*1024,'Evidence must be at most 2 MB.');
 must(class_exists('finfo'),'File validation is unavailable.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
 $extensions=['image/jpeg'=>'jpg','image/png'=>'png','application/pdf'=>'pdf'];must(isset($extensions[$mime]),'Only JPEG, PNG and PDF evidence is accepted.');
 $name=pathinfo(basename(str_replace('\\','/',(string)($f['name']??'evidence'))),PATHINFO_FILENAME);$name=preg_replace('/[^a-zA-Z0-9_.-]/','_',$name)?:'evidence';
 $content=file_get_contents($f['tmp_name']);must(is_string($content)&&strlen($content)===$bytes,'Unable to read evidence.');
 return ['filename'=>substr($name,0,100).'.'.$extensions[$mime],'mime'=>$mime,'bytes'=>$bytes,'content'=>$content];
}
function careSaveUpload(int $id,int $uid,string $audience,?array $f): void {
 if(!$f)return;must((int)scalar('SELECT COUNT(*) FROM care_attachments WHERE case_id=?',[$id])<15,'Case evidence limit reached.');
 q('INSERT INTO care_attachments(case_id,uploader_id,audience,filename,mime,byte_count,content) VALUES(?,?,?,?,?,?,?)',[$id,$uid,$audience,$f['filename'],$f['mime'],$f['bytes'],$f['content']]);
 careActivity($id,'evidence','Evidence attached',$uid);
}
function careDownload(int $id,array $u): never {
 $a=one('SELECT id,case_id,audience,uploader_id,filename,byte_count FROM care_attachments WHERE id=?',[$id]);must((bool)$a,'Evidence not accessible.');$c=careCase((int)$a['case_id']);
 must(($a['audience']==='case'&&careFullAccess($u,$c))||($a['audience']==='organiser'&&(careManager($u,$c)||(careOrganiser($u,$c)&&(int)$a['uploader_id']===(int)$u['id']))),'Evidence not accessible.');
 $data=scalar('SELECT content FROM care_attachments WHERE id=?',[$id]);must(is_string($data),'Evidence not accessible.');
 while(ob_get_level()>0)ob_end_clean();header('Content-Type: application/octet-stream');header('Content-Disposition: attachment; filename="'.preg_replace('/[^a-zA-Z0-9_.-]/','_',$a['filename']).'"');header('Content-Length: '.strlen($data));header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');echo $data;exit;
}
function careLinkedRecords(array $u,int $booking,int $event,int $payment,int $ticket): array {
 if($ticket){$t=one('SELECT bi.order_id,o.user_id FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id WHERE t.id=?',[$ticket]);must((bool)$t&&(int)$t['user_id']===(int)$u['id'],'Ticket must belong to your booking.');must(!$booking||$booking===(int)$t['order_id'],'Ticket and booking do not match.');$booking=(int)$t['order_id'];}
 if($booking){$b=one('SELECT o.user_id,s.event_id FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE o.id=?',[$booking]);must((bool)$b&&(int)$b['user_id']===(int)$u['id'],'Booking must belong to you.');must(!$event||$event===(int)$b['event_id'],'Booking and event do not match.');$event=(int)$b['event_id'];}
 elseif($event){$valid=one("SELECT id FROM events WHERE id=? AND status IN ('published','ongoing','completed','cancelled','postponed')",[$event]);must((bool)$valid||(careRole($u,'organiser')&&(bool)scalar('SELECT COUNT(*) FROM event_organisers WHERE event_id=? AND user_id=?',[$event,$u['id']])),'Event not accessible.');}
 if($payment)must($booking>0&&(bool)one('SELECT id FROM payment_transactions WHERE id=? AND order_id=?',[$payment,$booking]),'Payment must belong to your selected booking.');
 return [$booking?:null,$event?:null,$payment?:null,$ticket?:null];
}
function carePriority(string $category,string $urgency): string {return $urgency==='urgent'?'urgent':(in_array($category,['dispute','organiser_dispute','refund_dispute','payment','event_change'],true)||$urgency==='high'?'high':($category==='general'?'low':'normal'));}
function careCreate(array $u): never {
 must(careRole($u,'customer')||careRole($u,'organiser')||careRole($u,'staff')||careRole($u,'admin'),'Not permitted.');
 $category=req('category',32);must(isset(careCategories()[$category]),'Invalid category.');$urgency=req('urgency',16);must(in_array($urgency,['normal','high','urgent'],true),'Invalid urgency.');
 $subject=req('subject',160);$description=req('description',5000);$file=careUpload();
 $id=tx(function()use($u,$category,$urgency,$subject,$description,$file){
  authLockAccount((int)$u['id'],$u);
  must((int)scalar('SELECT COUNT(*) FROM support_cases WHERE user_id=? AND submitted_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE)',[$u['id']])<5,'Too many requests. Please try again later.');
  [$booking,$event,$payment,$ticket]=careLinkedRecords($u,careInt('booking_id',false),careInt('event_id',false),careInt('payment_id',false),careInt('ticket_id',false));
  $type=match($category){'technical','event_change'=>'general','organiser_dispute','refund_dispute'=>'dispute',default=>$category};$priority=carePriority($category,$urgency);
  q('INSERT INTO support_cases(user_id,event_id,ticket_id,type,subject,description,priority) VALUES(?,?,?,?,?,?,?)',[$u['id'],$event,$ticket,$type,$subject,$description,$priority]);$id=(int)db()->lastInsertId();
  $c=['id'=>$id,'user_id'=>$u['id'],'type'=>$type,'category'=>$category,'priority'=>$priority,'event_id'=>$event,'status'=>'open'];$assigned=careChooseAssignee($c);$state=$assigned?'assigned':'open';
  q('INSERT INTO care_cases(case_id,category,assigned_to,booking_id,payment_id,workflow,response_due_at) VALUES(?,?,?,?,?,?,DATE_ADD(NOW(),INTERVAL ? HOUR))',[$id,$category,$assigned,$booking,$payment,$state,careSetting('sla_'.$priority)]);
  careActivity($id,'created','Request submitted',(int)$u['id']);if($assigned){careActivity($id,'assigned','Automatic routing to #'.$assigned,(int)$u['id']);careNotify($assigned,$id,'New assigned support case');}
  careSaveUpload($id,(int)$u['id'],'case',$file);return $id;
 });message('Support request submitted.');careGo($id);
}
function careDecisionLink(array $c,int $id): ?int {
 if(!$id)return null;
 $r=one("SELECT r.id,r.user_id,r.event_id,r.approval_status,r.ticket_id,bi.order_id FROM support_cases r LEFT JOIN tickets t ON t.id=r.ticket_id LEFT JOIN booking_items bi ON bi.id=t.booking_item_id WHERE r.id=? AND r.type='refund'",[$id]);
 must((bool)$r&&(int)$r['user_id']===(int)$c['user_id']&&!empty($c['event_id'])&&(int)$r['event_id']===(int)$c['event_id']&&(!empty($c['booking_id'])?(int)$r['order_id']===(int)$c['booking_id']:(!empty($c['ticket_id'])&&(int)$r['ticket_id']===(int)$c['ticket_id']))&&in_array($r['approval_status'],['pending','approved'],true),'Select an eligible existing refund request for the linked booking or ticket.');return $id;
}
function careLastDecision(int $id): ?array {return one("SELECT * FROM care_decisions WHERE case_id=? AND state='final' AND outcome<>'more_info' ORDER BY round_no DESC,id DESC LIMIT 1",[$id]);}
function carePendingDecision(int $id): ?array {return one("SELECT * FROM care_decisions WHERE case_id=? AND state='pending_review' ORDER BY id DESC LIMIT 1",[$id]);}
function careIndependent(array $u,array $d): bool {return (int)$d['proposed_by']!==(int)$u['id']&&(int)($d['reviewed_by']??0)!==(int)$u['id'];}
function careRound(array $c): int {return one('SELECT case_id FROM care_appeals WHERE case_id=?',[$c['id']])?2:1;}
function careFinalize(array $c,array $d,int $uid): void {
 if($d['linked_refund_id'])careDecisionLink($c,(int)$d['linked_refund_id']);
 q("UPDATE care_decisions SET state='final',finalized_at=NOW() WHERE id=?",[$d['id']]);
 careActivity((int)$c['id'],'decision_final',$d['outcome'],$uid);careSetState($c,$d['outcome']==='more_info'?'waiting_user':'resolved');careNotify((int)$c['user_id'],(int)$c['id'],'Dispute decision updated');
}
function careSweep(int $limit=200): int {
 $limit=max(1,min(500,$limit));$adopted=0;
 // Adopt historical active cases without altering the original status, messages or dates.
 $legacy=all("SELECT c.id FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id WHERE c.type<>'refund' AND m.case_id IS NULL AND c.status IN ('open','in_review') ORDER BY c.id LIMIT ".$limit);
 foreach($legacy as $row)$adopted+=tx(function()use($row){$c=careCase((int)$row['id'],true);if($c['workflow']!==null||!in_array($c['status'],['open','in_review'],true))return 0;$c=careEnsureMeta($c);$assignee=careChooseAssignee($c);q('UPDATE care_cases SET assigned_to=?,workflow=IF(workflow=\'open\' AND ? IS NOT NULL,\'assigned\',workflow) WHERE case_id=?',[$assignee,$assignee,$c['id']]);careActivity((int)$c['id'],'adopted','Existing case adopted; SLA starts at adoption');if($assignee)careNotify($assignee,(int)$c['id'],'Existing support case assigned');return 1;});
 $rows=all("SELECT c.id FROM support_cases c JOIN care_cases m ON m.case_id=c.id WHERE c.type<>'refund' AND ((m.response_due_at<NOW() AND m.first_response_at IS NULL AND m.workflow IN ('open','assigned','in_progress','reopened')) OR (m.workflow='resolved' AND m.resolved_at<=DATE_SUB(NOW(),INTERVAL ? DAY))) ORDER BY c.id LIMIT ".max(1,min(500,$limit)),[careSetting('close_days')]);$count=$adopted;
 foreach($rows as $r)$count+=tx(function()use($r){$c=careCase((int)$r['id'],true);$state=careState($c);$id=(int)$c['id'];
  if(in_array($state,['open','assigned','in_progress','reopened'],true)&&!$c['first_response_at']&&$c['response_due_at']&&(bool)scalar('SELECT ?<NOW()',[$c['response_due_at']])){
   careSetState($c,'escalated');$c['workflow']='escalated';$assignee=careChooseAssignee($c);q('UPDATE care_cases SET assigned_to=? WHERE case_id=?',[$assignee,$id]);if($assignee)careNotify($assignee,$id,'Overdue case escalated');careActivity($id,'overdue','First response deadline exceeded');return 1;
  }
  if($state==='resolved'&&$c['resolved_at']&&(bool)scalar('SELECT ?<=DATE_SUB(NOW(),INTERVAL ? DAY)',[$c['resolved_at'],careSetting('close_days')])){careSetState($c,'closed');careNotify((int)$c['user_id'],$id,'Resolved case automatically closed');return 1;}return 0;
 });return $count;
}
function careHandle(): void {
 $a=$_POST['action']??'';if(!is_string($a)||!str_starts_with($a,'care_'))return;
 $u=requireLogin();must(careReady(),'Customer Care upgrade is not installed. Ask your administrator.');$uid=(int)$u['id'];$admin=careRole($u,'admin');
 if($a==='care_create')careCreate($u);
 if($a==='care_sweep'){must($admin,'Administrator required.');$n=careSweep();message('Maintenance completed: '.$n.' cases updated.');careGo(0,['care'=>'settings']);}
 if($a==='care_settings'){
  must($admin,'Administrator required.');$values=[];foreach(['sla_low','sla_normal','sla_high','sla_urgent','close_days','appeal_days'] as $key){$n=careInt($key);must($n<= (str_starts_with($key,'sla_')?720:90),'Setting out of range.');$values[$key]=$n;}
  must($values['sla_low']>=$values['sla_normal']&&$values['sla_normal']>=$values['sla_high']&&$values['sla_high']>=$values['sla_urgent'],'Higher priorities must not have longer response targets.');
  tx(function()use($values){foreach($values as $key=>$n)q('INSERT INTO care_settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)',[$key,$n]);audit('care_settings','care_settings',0);});message('Settings saved. New deadlines use the updated targets.');careGo(0,['care'=>'settings']);
 }
 if($a==='care_faq_save'){
  must($admin,'Administrator required.');$id=careInt('faq_id',false);$category=req('category',32);$locale=req('locale',8);$title=req('title',190);$body=req('body',10000);$published=($_POST['published']??'0')==='1'?1:0;
  must(isset(careCategories()[$category])&&in_array($locale,['en','ms','zh-CN','zh-TW'],true),'Invalid article category or language.');
  tx(function()use($id,$category,$locale,$title,$body,$published,$uid){if($id){must((bool)one('SELECT id FROM care_faq WHERE id=? FOR UPDATE',[$id]),'Article not found.');q('UPDATE care_faq SET category=?,locale=?,title=?,body=?,published=?,updated_by=? WHERE id=?',[$category,$locale,$title,$body,$published,$uid,$id]);}else{q('INSERT INTO care_faq(category,locale,title,body,published,updated_by) VALUES(?,?,?,?,?,?)',[$category,$locale,$title,$body,$published,$uid]);$id=(int)db()->lastInsertId();}audit('care_faq_saved','care_faq',$id);});message('Article saved.');careGo(0,['care'=>'faq_admin']);
 }
 $id=careInt('id');$file=in_array($a,['care_reply','care_organiser_response'],true)?careUpload():null;
 tx(function()use($a,$u,$uid,$admin,$id,$file){
  authLockAccount($uid,$u);$c=careCase($id,true);must(careReadAccess($u,$c),'Case action denied.');$owner=careOwner($u,$c);$manager=careManager($u,$c);$organiser=careOrganiser($u,$c);$c=careEnsureMeta($c);$state=careState($c);$active=!in_array($state,['resolved','closed','archived'],true);$formal=$c['type']==='dispute';
  if($a==='care_reply'){
   must(($owner||$manager)&&$active,'Replies are not available for this case.');$body=req('body',3000);
   q('INSERT INTO case_messages(case_id,user_id,body) VALUES(?,?,?)',[$id,$uid,$body]);careSaveUpload($id,$uid,'case',$file);careActivity($id,'reply','Message posted',$uid);
   if($manager){q('UPDATE care_cases SET first_response_at=COALESCE(first_response_at,NOW()) WHERE case_id=?',[$id]);if(in_array($state,['open','assigned','reopened'],true))careSetState($c,'in_progress');careNotify((int)$c['user_id'],$id,'New support reply');}
   elseif($owner){if($state==='waiting_user')careSetState($c,'reopened');if($c['assigned_to'])careNotify((int)$c['assigned_to'],$id,'New user reply');}
   return;
  }
  if($a==='care_read'){
   must($owner||$manager,'Conversation not accessible.');$last=careInt('last_message_id',false);if($last)must((bool)one('SELECT id FROM case_messages WHERE case_id=? AND id=?',[$id,$last]),'Invalid message.');q('INSERT INTO care_reads(case_id,user_id,last_message_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE last_message_id=GREATEST(last_message_id,VALUES(last_message_id))',[$id,$uid,$last]);return;
  }
  if($a==='care_assign'){
   must($admin&&$manager&&$active,'Administrator required.');$assignee=careInt('assigned_to',false);$priority=req('priority',12);must(isset(carePriorities()[$priority]),'Invalid priority.');$c['priority']=$priority;
   $eligibleRows=careCandidates(careCategory($c),true,(int)$c['user_id'],(int)($c['event_id']??0));if(!careNeedsAdmin($c))$eligibleRows=array_merge($eligibleRows,careCandidates(careCategory($c),false,(int)$c['user_id'],(int)($c['event_id']??0)));$eligible=array_column($eligibleRows,'id');
   must(!$assignee||in_array($assignee,array_map('intval',$eligible),true),'Select an eligible assignee for this priority.');
   $assignee=$assignee?:careChooseAssignee($c);q('UPDATE support_cases SET priority=? WHERE id=?',[$priority,$id]);q('UPDATE care_cases SET assigned_to=?,response_due_at=CASE WHEN first_response_at IS NULL AND response_due_at IS NOT NULL THEN LEAST(response_due_at,DATE_ADD(NOW(),INTERVAL ? HOUR)) WHEN first_response_at IS NULL THEN DATE_ADD(NOW(),INTERVAL ? HOUR) ELSE response_due_at END WHERE case_id=?',[$assignee,careSetting('sla_'.$priority),careSetting('sla_'.$priority),$id]);
   if(in_array($state,['open','assigned'],true))careSetState($c,$assignee?'assigned':'open');careActivity($id,'assigned','Assignment / priority updated',$uid);if($assignee)careNotify($assignee,$id,'Support assignment updated');return;
  }
  if($a==='care_state'){
   $next=req('workflow',24);must(($owner||$manager)&&careTransition($state,$next,$admin,$owner),'Invalid status transition.');
   must(!($formal&&($next==='resolved'||($state==='resolved'&&$next==='reopened'))),'Formal disputes require a decision or an eligible appeal.');if($next==='resolved')must((bool)$c['first_response_at'],'Post a response before resolving the case.');
   careSetState($c,$next);if($next==='escalated'){$c['workflow']='escalated';$assigned=careChooseAssignee($c);q('UPDATE care_cases SET assigned_to=? WHERE case_id=?',[$assigned,$id]);if($assigned)careNotify($assigned,$id,'Case escalated');}
   if($next==='reopened'&&$state==='resolved')q('UPDATE care_cases SET first_response_at=NULL,response_due_at=DATE_ADD(NOW(),INTERVAL ? HOUR) WHERE case_id=?',[careSetting('sla_'.$c['priority']),$id]);
   if($manager)careNotify((int)$c['user_id'],$id,'Case status updated');elseif($c['assigned_to'])careNotify((int)$c['assigned_to'],$id,'User updated case status');return;
  }
  if($a==='care_request_organiser'){
   must($formal&&$admin&&$manager&&$active&&!carePendingDecision($id),'Administrator dispute review required.');$person=careInt('organiser_id');$prompt=req('body',3000);must($person!==(int)$c['user_id']&&$person!==$uid&&!empty($c['event_id'])&&(bool)one("SELECT eo.user_id FROM event_organisers eo JOIN users u ON u.id=eo.user_id JOIN user_roles r ON r.user_id=u.id AND r.role='organiser' WHERE eo.event_id=? AND eo.user_id=? AND u.status='active'",[$c['event_id'],$person]),'Select an organiser for this event.');
   must(!$c['organiser_requested_at'],'An organiser response has already been requested.');q('UPDATE care_cases SET organiser_id=?,organiser_requested_at=NOW(),organiser_prompt=? WHERE case_id=?',[$person,$prompt,$id]);careActivity($id,'organiser_requested','Organiser response requested',$uid);careNotify($person,$id,'Evidence or response requested');return;
  }
  if($a==='care_organiser_response'){
   must($organiser&&$active&&!$c['organiser_responded_at']&&!carePendingDecision($id),'Organiser response not available.');$body=req('body',3000);
   q('UPDATE care_cases SET organiser_response=?,organiser_responded_at=NOW() WHERE case_id=?',[$body,$id]);careSaveUpload($id,$uid,'organiser',$file);careActivity($id,'organiser_responded','Organiser response received',$uid);if($c['assigned_to'])careNotify((int)$c['assigned_to'],$id,'Organiser response received');return;
  }
  if($a==='care_decision'){
   must($formal&&$admin&&$manager&&$active&&!carePendingDecision($id),'Administrator dispute review required.');$round=careRound($c);$last=careLastDecision($id);
   must(!$last||(int)$last['round_no']<$round,'A final decision already exists.');if($round===2)must($last&&careIndependent($u,$last),'A different administrator must handle this appeal.');
   $outcome=req('outcome',32);must(isset(careOutcomes()[$outcome]),'Invalid decision.');$explanation=req('body',5000);$refund=careInt('linked_refund_id',false);
   if($refund){must(in_array($outcome,['approved','partial'],true),'Only approved outcomes may link a refund.');$refund=careDecisionLink($c,$refund);}
   // Refund disputes must reference the existing authorised request, never create payouts here.
   if(careCategory($c)==='refund_dispute'&&in_array($outcome,['approved','partial'],true))must((bool)$refund,'Link the existing refund request before approval.');
   $sensitive=in_array($outcome,['approved','partial','alternative'],true);
   q('INSERT INTO care_decisions(case_id,round_no,outcome,explanation,proposed_by,state,linked_refund_id) VALUES(?,?,?,?,?,?,?)',[$id,$round,$outcome,$explanation,$uid,$sensitive?'pending_review':'final',$refund?:null]);$decision=(int)db()->lastInsertId();
   careActivity($id,'decision_proposed',$outcome,$uid);q('UPDATE care_cases SET first_response_at=COALESCE(first_response_at,NOW()) WHERE case_id=?',[$id]);
   if(!$sensitive)careFinalize($c,['id'=>$decision,'outcome'=>$outcome,'linked_refund_id'=>$refund],$uid);else{
    careSetState($c,'in_progress');foreach(careCandidates(careCategory($c),true,(int)$c['user_id'],(int)($c['event_id']??0)) as $candidate){if((int)$candidate['id']===$uid||($round===2&&$last&&!careIndependent($candidate,$last)))continue;careNotify((int)$candidate['id'],$id,'Independent decision review required');}
   }return;
  }
  if($a==='care_review'){
   must($formal&&$admin&&$manager&&$active,'Administrator dispute review required.');$d=carePendingDecision($id);must((bool)$d&&careIndependent($u,$d),'A different administrator must review this decision.');$last=careLastDecision($id);if((int)$d['round_no']===2)must($last&&careIndependent($u,$last),'Appeal reviewer must be independent of the original decision.');
   $review=req('review',12);must(in_array($review,['confirm','decline'],true),'Invalid review.');$reason=req('body',3000);q('UPDATE care_decisions SET reviewed_by=? WHERE id=?',[$uid,$d['id']]);careActivity($id,'decision_review',$review.': '.$reason,$uid);
   if($review==='confirm')careFinalize($c,$d,$uid);else q("UPDATE care_decisions SET state='declined' WHERE id=?",[$d['id']]);return;
  }
  if($a==='care_appeal'){
   must($owner&&$formal&&in_array($state,['resolved','closed'],true),'Appeal not available.');$d=careLastDecision($id);must((bool)$d&&(int)$d['round_no']===1&&!one('SELECT case_id FROM care_appeals WHERE case_id=?',[$id])&&(bool)scalar('SELECT NOW()<=DATE_ADD(?,INTERVAL ? DAY)',[$d['finalized_at'],careSetting('appeal_days')]),'Appeal window closed or already used.');
   $reason=req('body',5000);q('INSERT INTO care_appeals(case_id,decision_id,submitted_by,reason) VALUES(?,?,?,?)',[$id,$d['id'],$uid,$reason]);careSetState($c,'reopened');$c['workflow']='reopened';$candidates=careCandidates(careCategory($c),true,(int)$c['user_id'],(int)($c['event_id']??0));$assignee=null;foreach($candidates as $candidate){if(careIndependent($candidate,$d)){$assignee=(int)$candidate['id'];break;}}q('UPDATE care_cases SET assigned_to=?,first_response_at=NULL,response_due_at=DATE_ADD(NOW(),INTERVAL ? HOUR) WHERE case_id=?',[$assignee,careSetting('sla_'.$c['priority']),$id]);careActivity($id,'appeal','Appeal submitted',$uid);if($assignee)careNotify($assignee,$id,'Independent appeal assigned');return;
  }
  if($a==='care_feedback'){
   must($owner&&in_array($state,['resolved','closed'],true),'Only a resolved case may be rated.');$rating=careInt('rating');must($rating<=5&&!one('SELECT case_id FROM care_feedback WHERE case_id=?',[$id]),'Invalid rating or feedback already submitted.');q('INSERT INTO care_feedback(case_id,user_id,rating,comment) VALUES(?,?,?,?)',[$id,$uid,$rating,optional('body',2000)]);careActivity($id,'feedback','Service rating submitted',$uid);return;
  }
  throw new DomainException('Unknown Customer Care action.');
 });message('Customer Care case updated.');careGo($id);
}
