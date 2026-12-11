<?php
declare(strict_types=1);
function esOpsDefaults(): array {return ['auto_approve'=>true,'lifecycle'=>true,'category_ids'=>[],'hold_hours'=>24,'lead_hours'=>48,'max_hours'=>8,'max_attendance'=>200,'selling_fast'=>10];}
function esOpsPolicy(bool $lock=false): array {
 $r=one("SELECT settings_json FROM automation_policies WHERE policy_key='operations'".($lock?' FOR UPDATE':''));
 if(!$r)return esOpsDefaults();$settings=json_decode($r['settings_json'],true,512,JSON_THROW_ON_ERROR);if(!is_array($settings))throw new RuntimeException('Invalid automation configuration.');return array_replace(esOpsDefaults(),$settings);
}
function esOpsLog(string $operation,int $id,string $outcome,string $detail): void {
 q('INSERT INTO automation_executions(operation,entity_id,outcome,detail) VALUES(?,?,?,?)',[$operation,$id?:null,$outcome,mbSafe($detail,490)]);
}
/** A deliberately narrow standard approval policy. An empty allowlist never auto-approves. */
function esOpsApprovalReasons(array $a,array $p,int $categoryId,bool $active,bool $declared,?int $now=null): array {
 $now??=time();$start=strtotime($a['preferred_start']);$end=strtotime($a['preferred_end']);$reasons=[];
 if(!$p['auto_approve'])$reasons[]='Automatic approval disabled';
 if(!$active||!in_array($categoryId,array_map('intval',$p['category_ids']),true))$reasons[]='Category not approved for automatic handling';
 if(!$declared)$reasons[]='Standard configuration not confirmed';
 if($start-$now<(int)$p['lead_hours']*3600)$reasons[]='Insufficient lead time';
 if($end-$start>(int)$p['max_hours']*3600)$reasons[]='Extended event duration';
 if((int)$a['expected_attendance']>(int)$p['max_attendance'])$reasons[]='Attendance exceeds automatic approval threshold';
 if(substr($a['preferred_start'],0,10)!==substr($a['preferred_end'],0,10)||substr($a['preferred_start'],11,5)<'08:00'||substr($a['preferred_end'],11,5)>'18:00')$reasons[]='Outside standard operating hours (08:00–18:00 MYT)';
 if(trim((string)$a['staffing_plan'])!=='No additional staff requested')$reasons[]='Staff assistance requires review';
 if(trim((string)($a['remarks']??''))!=='')$reasons[]='Additional remarks or requirements';
 return $reasons;
}
/** Called inside the same venue allocation transaction for automatic AND manual approval. */
function esOpsApproveApplication(array $app): int {
 $id=(int)$app['id'];$venue=(int)$app['preferred_venue_id'];
 eventApplicationPeriod($app['preferred_start'],$app['preferred_end']);venueAllocationLimits($venue,(int)$app['expected_attendance']);
 eventApplicationCheckVenue($venue,(int)$app['expected_attendance'],$app['preferred_start'],$app['preferred_end'],$id);
 $applicant=one('SELECT status FROM users WHERE id=? FOR UPDATE',[$app['applicant_id']]);
 must($applicant&&$applicant['status']==='active'&&(bool)one("SELECT user_id FROM user_roles WHERE user_id=? AND role='organiser' FOR UPDATE",[$app['applicant_id']]),'An active organiser account is required.');
 $tag=eventCategoryApprovalTag($app['category_tag']);
 q('INSERT INTO events(application_id,organiser_id,venue_id,title,description,category_tag) VALUES(?,?,?,?,?,?)',[$id,$app['applicant_id'],$venue,$app['title'],$app['description'],$tag]);$eid=(int)db()->lastInsertId();
 q('INSERT INTO event_organisers(event_id,user_id,primary_contact) VALUES(?,?,1)',[$eid,$app['applicant_id']]);
 q('INSERT INTO event_sessions(event_id,venue_id,label,start_at,end_at,capacity) VALUES(?,?,?,?,?,?)',[$eid,$venue,'Initial session',$app['preferred_start'],$app['preferred_end'],$app['expected_attendance']]);
 audit('event_approved_create','events',$eid);return $eid;
}
function esOpsTryApprove(int $id,bool $declared): bool {
 $p=esOpsPolicy(true);$app=one('SELECT * FROM event_applications WHERE id=? FOR UPDATE',[$id]);must((bool)$app,'Application not found.');
 $cat=eventCategoryReady()?eventCategoryByName($app['category_tag'],true):null;
 $reasons=esOpsApprovalReasons($app,$p,(int)($cat['id']??0),(bool)($cat['active']??false),$declared);
 if($reasons){esOpsLog('venue_application',$id,'review',implode('; ',$reasons));return false;}
 esOpsApproveApplication($app);q("UPDATE event_applications SET status='approved' WHERE id=?",[$id]);esHoldRelease($id);
 audit('application_auto_approved','event_applications',$id,'Configured standard-approval policy passed.');
 esOpsLog('venue_application',$id,'success','Standard application approved; draft event and initial session created.');
 notify((int)$app['applicant_id'],'Venue reservation confirmed','Application #'.$id.' was automatically approved. Complete the draft event before requesting publication.');return true;
}
function esOpsPolicyInt(mixed $value,int $min,int $max): int {
 $v=is_scalar($value)?filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]):false;must($v!==false,'Enter a policy value between '.$min.' and '.$max.'.');return (int)$v;
}
function esOpsSavePolicy(): void {
 $u=requireRole('admin');$ids=$_POST['category_ids']??[];must(is_array($ids)&&count($ids)<=100,'Invalid category selection.');$ids=array_values(array_unique(array_map(fn($v)=>esOpsPolicyInt($v,1,PHP_INT_MAX),$ids)));
 $p=['auto_approve'=>($_POST['auto_approve']??'')==='1','lifecycle'=>($_POST['lifecycle']??'')==='1','category_ids'=>$ids,'hold_hours'=>esOpsPolicyInt($_POST['hold_hours']??null,1,72),'lead_hours'=>esOpsPolicyInt($_POST['lead_hours']??null,24,720),'max_hours'=>esOpsPolicyInt($_POST['max_hours']??null,2,10),'max_attendance'=>esOpsPolicyInt($_POST['max_attendance']??null,1,500),'selling_fast'=>esOpsPolicyInt($_POST['selling_fast']??null,1,50)];
 tx(function()use($u,$p){venueAllocationLock();foreach($p['category_ids'] as $id)must((bool)one('SELECT id FROM event_categories WHERE id=? AND active=1 FOR UPDATE',[$id]),'Choose active categories only.');q("INSERT INTO automation_policies(policy_key,settings_json,updated_by) VALUES('operations',?,?) ON DUPLICATE KEY UPDATE settings_json=VALUES(settings_json),updated_by=VALUES(updated_by)",[json_encode($p,JSON_THROW_ON_ERROR),$u['id']]);audit('automation_policy_update','automation_policies',0,json_encode($p));});message('Automation policies saved. Existing reservations are unchanged.');go('dashboard',['tab'=>'automation']);
}
/** Return null for ambiguous/manual-only lifecycle states. Never close sales for later sessions. */
function esOpsLifecycleTarget(string $status,array $sessions,int $now): ?string {
 if(!in_array($status,['published','ongoing'],true)||!$sessions)return null;
 if(array_filter($sessions,fn($s)=>$s['status']==='postponed'))return null;
 $active=array_values(array_filter($sessions,fn($s)=>$s['status']==='scheduled'));if(!$active)return null;
 foreach($active as $s)if(strtotime($s['start_at'])>$now)return null;
 if(!array_filter($active,fn($s)=>strtotime($s['end_at'])>$now))return 'completed';
 return $status==='published'?'ongoing':null;
}
function esOpsLifecycle(): int {
 if(!esOpsPolicy()['lifecycle'])return 0;$count=0;
 $candidates=all("SELECT e.id FROM events e WHERE e.status IN ('published','ongoing') AND EXISTS(SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at<=NOW()) AND NOT EXISTS(SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND (s.status='postponed' OR (s.status='scheduled' AND s.start_at>NOW()))) AND (e.status='published' OR NOT EXISTS(SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.end_at>NOW())) ORDER BY e.id LIMIT 100");
 foreach($candidates as $r)$count+=tx(function()use($r){venueAllocationLock();if(!esOpsPolicy(true)['lifecycle'])return 0;$id=(int)$r['id'];$e=one('SELECT id,status FROM events WHERE id=? FOR UPDATE',[$id]);if(!$e)return 0;$sessions=all('SELECT status,start_at,end_at FROM event_sessions WHERE event_id=? ORDER BY id FOR UPDATE',[$id]);$target=esOpsLifecycleTarget($e['status'],$sessions,time());if(!$target)return 0;
 q('UPDATE events SET status=? WHERE id=?',[$target,$id]);audit('event_lifecycle_automatic','events',$id,$e['status'].' → '.$target);esOpsLog('event_lifecycle',$id,'success',$e['status'].' → '.$target);foreach(all('SELECT user_id FROM event_organisers WHERE event_id=?',[$id]) as $o)notify((int)$o['user_id'],'Event status updated','Event #'.$id.' is now '.$target.'.');return 1;});return $count;
}
function esOpsWorkerFailure(): void {
 try{esOpsLog('worker',0,'failed','Background processing failed. Review server logs.');$subject='EventSphere automation worker failed';foreach(all("SELECT DISTINCT u.id FROM users u JOIN user_roles r ON r.user_id=u.id WHERE u.status='active' AND r.role='admin'") as $r){if(!scalar('SELECT COUNT(*) FROM notifications WHERE user_id=? AND subject=? AND created_at>=DATE_SUB(NOW(),INTERVAL 1 DAY)',[$r['id'],$subject]))notify((int)$r['id'],$subject,'Review the Automation Centre and private worker logs.');}}catch(Throwable){/* The scheduler exit code and private logs remain authoritative if DB is down. */}
}
