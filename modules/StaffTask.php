<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/security_hardening.php';

function staffTaskTransitions(string $status): array {
 return match($status){
  'pending'=>['accepted','in_progress'],
  'accepted'=>['in_progress'],
  'in_progress'=>['completed'],
  default=>[]
 };
}
function staffTaskTransitionAllowed(string $current,string $next): bool {
 return in_array($next,staffTaskTransitions($current),true);
}
function staffTaskPostText(string $field,int $max,bool $required=false): string {
 $raw=$_POST[$field]??'';
 must(is_string($raw)&&strlen($raw)<=$max,'Invalid task '.$field.'.');
 $value=securityPlainText($raw);
 must((!$required||$value!=='')&&strlen($value)<=$max,'Enter a valid task '.$field.' (maximum '.$max.' characters).');
 return $value;
}
function staffTaskDueAt(): ?string {
 $raw=$_POST['due_at']??'';
 must(is_string($raw),'Invalid task due date.');
 $raw=trim($raw);
 if($raw==='')return null;
 $zone=new DateTimeZone(APP_TZ);
 $due=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$raw,$zone);
 must((bool)$due&&$due->format('Y-m-d\TH:i')===$raw,'Enter a valid task due date and time.');
 return $due->format('Y-m-d H:i:s');
}
function staffTaskNote(): ?string {
 $note=staffTaskPostText('notes',2000);
 return $note===''?null:$note;
}
function staffTaskValidateReferences(int $staffId,int $eventId,int $sessionId): void {
 must((bool)one("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='staff' WHERE u.id=? AND u.status='active' FOR UPDATE",[$staffId]),'Select an active Staff account.');
 must((bool)one("SELECT id FROM events WHERE id=? AND status NOT IN ('cancelled','archived') FOR UPDATE",[$eventId]),'Select an active event.');
 if($sessionId)must((bool)one("SELECT id FROM event_sessions WHERE id=? AND event_id=? AND status='scheduled' FOR UPDATE",[$sessionId,$eventId]),'Select a scheduled session belonging to this event.');
}
function staffTaskHandle(): void {
 $action=(string)($_POST['action']??'');
 if(!in_array($action,['staff_task_create','staff_task_update','staff_task_cancel','staff_task_status'],true))return;

 if($action==='staff_task_status'){
  $u=requireRole('staff');$id=positive('id',PHP_INT_MAX);$next=req('status',32);$note=staffTaskNote();
  tx(function()use($u,$id,$next,$note){
   $task=one('SELECT id,staff_user_id,status FROM staff_tasks WHERE id=? FOR UPDATE',[$id]);
   must((bool)$task&&(int)$task['staff_user_id']===(int)$u['id'],'Staff task not found.');
   must(staffTaskTransitionAllowed((string)$task['status'],$next),'This staff task status change is not allowed.');
   q("UPDATE staff_tasks SET status=?,staff_note=COALESCE(?,staff_note),completed_at=IF(?='completed',NOW(),completed_at),updated_at=NOW() WHERE id=?",[$next,$note,$next,$id]);
   audit('staff_task_status','staff_tasks',$id,$next);
  });
  message('Task status updated.');go('staff_tasks');
 }

 requireRole('admin');
 if($action==='staff_task_cancel'){
  $id=positive('id',PHP_INT_MAX);
  tx(function()use($id){
   $task=one('SELECT id,staff_user_id,status,title FROM staff_tasks WHERE id=? FOR UPDATE',[$id]);
   must((bool)$task&&!in_array($task['status'],['completed','cancelled'],true),'This task can no longer be cancelled.');
   q("UPDATE staff_tasks SET status='cancelled',updated_at=NOW() WHERE id=?",[$id]);
   notify((int)$task['staff_user_id'],'Staff task cancelled','The task "'.$task['title'].'" has been cancelled by an administrator.');
   audit('staff_task_cancel','staff_tasks',$id);
  });
  message('Staff task cancelled.');go('staff_tasks');
 }

 $updating=$action==='staff_task_update';
 $id=$updating?positive('id',PHP_INT_MAX):0;
 $staffId=positive('staff_user_id',PHP_INT_MAX);$eventId=positive('event_id',PHP_INT_MAX);
 $sessionId=nonnegative('session_id',PHP_INT_MAX);
 $title=staffTaskPostText('title',190,true);$description=staffTaskPostText('description',5000);
 $dueAt=staffTaskDueAt();
 tx(function()use($updating,$id,$staffId,$eventId,$sessionId,$title,$description,$dueAt){
  $old=null;$reassigned=false;$nextStatus='pending';$staffNote=null;
  if($updating){
   $old=one('SELECT id,staff_user_id,status,staff_note FROM staff_tasks WHERE id=? FOR UPDATE',[$id]);
   must((bool)$old&&!in_array($old['status'],['completed','cancelled'],true),'This task can no longer be edited.');
   $reassigned=(int)$old['staff_user_id']!==$staffId;
   $nextStatus=$reassigned?'pending':(string)$old['status'];
   $staffNote=$reassigned?null:$old['staff_note'];
  }
  staffTaskValidateReferences($staffId,$eventId,$sessionId);
  if($updating){
   q('UPDATE staff_tasks SET event_id=?,session_id=?,staff_user_id=?,title=?,description=?,due_at=?,status=?,staff_note=?,updated_at=NOW() WHERE id=?',[$eventId,$sessionId?:null,$staffId,$title,$description?:null,$dueAt,$nextStatus,$staffNote,$id]);
   if($reassigned)notify($staffId,'Staff task assigned','A task has been assigned to you: '.$title);
   audit('staff_task_update','staff_tasks',$id);
  }else{
   q('INSERT INTO staff_tasks(event_id,session_id,staff_user_id,created_by,title,description,due_at) VALUES(?,?,?,?,?,?,?)',[$eventId,$sessionId?:null,$staffId,$_SESSION['uid'],$title,$description?:null,$dueAt]);
   $newId=(int)db()->lastInsertId();
   notify($staffId,'Staff task assigned','A task has been assigned to you: '.$title);
   audit('staff_task_create','staff_tasks',$newId);
  }
 });
 message($updating?'Staff task updated.':'Staff task created and assigned.');go('staff_tasks');
}
function staffTaskView(): void {
 $u=requireRole('admin','staff');$admin=isAdmin();
 $statuses=['pending','accepted','in_progress','completed','cancelled'];
 $filter=$_GET['status']??'';
 must(is_string($filter)&&($filter===''||in_array($filter,$statuses,true)),'Invalid task status filter.');

 $edit=null;
 if($admin&&isset($_GET['edit'])){
  $editId=filter_var($_GET['edit'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  must($editId!==false,'Invalid task id.');
  $edit=one('SELECT * FROM staff_tasks WHERE id=?',[(int)$editId]);
  must((bool)$edit&&!in_array($edit['status'],['completed','cancelled'],true),'This task can no longer be edited.');
 }

 if(!$admin||adminTaskIs('list')){
 $conditions=[];$params=[];
 if(!$admin){$conditions[]='t.staff_user_id=?';$params[]=(int)$u['id'];}
 if($filter!==''){$conditions[]='t.status=?';$params[]=$filter;}
 $where=$conditions?' WHERE '.implode(' AND ',$conditions):'';
 $tasks=all('SELECT t.*,e.title event_title,s.label session_label,u.full_name staff_name FROM staff_tasks t JOIN events e ON e.id=t.event_id LEFT JOIN event_sessions s ON s.id=t.session_id JOIN users u ON u.id=t.staff_user_id'.$where.esSortOrder('staff_tasks').' LIMIT 250',$params);
 esSortBar('staff_tasks');

 echo '<form method="get" class="row g-2 align-items-end mb-3"><input type="hidden" name="page" value="staff_tasks">';
 if($admin)echo '<input type="hidden" name="task" value="list">';
 echo '<div class="col-sm-6"><label class="form-label" for="staffTaskStatus">'.e(tr('Task status')).'</label><select class="form-select" id="staffTaskStatus" name="status"><option value="">'.e(tr('All statuses')).'</option>';
 foreach($statuses as $status)echo '<option value="'.e($status).'"'.($filter===$status?' selected':'').'>'.e(tr(ucfirst(str_replace('_',' ',$status)))).'</option>';
 echo '</select></div><div class="col-auto"><button class="btn btn-outline-primary" type="submit">'.e(tr('Filter')).'</button></div></form>';

 $rows=[];
 foreach($tasks as $task){
  $details='<strong>'.e($task['title']).'</strong>'.($task['description']?'<br>'.e($task['description']):'');
  if($task['staff_note'])$details.='<br><span class="small text-muted">'.e(tr('Staff note')).': '.e($task['staff_note']).'</span>';
  $event=e($task['event_title']).($task['session_label']?'<br>'.e($task['session_label']):'');
  $due=$admin?e($task['due_at']?date('d M Y, H:i',strtotime($task['due_at'])):'—'):roleStaffFormatDueDate($task['due_at']??null);
  $actions='—';
  if($admin){
   if(!in_array($task['status'],['completed','cancelled'],true))$actions='<a href="'.e(url('staff_tasks',['task'=>'create','edit'=>$task['id']])).'">'.e(tr('Edit')).'</a> '.postButton('staff_task_cancel','Cancel task','btn btn-sm btn-outline-danger',['id'=>$task['id']]);
   $rows[]=[$details,$event,e($task['staff_name']),$due,b(ucfirst(str_replace('_',' ',(string)$task['status']))),$actions];
  }else{
   $taskEvent='<strong class="role-staff-task-title'.(strtolower(trim((string)$task['status']))==='pending'?' role-staff-task-title--pending':'').'">'.e($task['title']).'</strong><span class="role-staff-task-event">'.e($task['event_title']).'</span>';
   if($task['session_label'])$taskEvent.='<small class="role-staff-task-details">'.e(tr('Session')).': '.e($task['session_label']).'</small>';
   if($task['description'])$taskEvent.='<small class="role-staff-task-details">'.e($task['description']).'</small>';
   if($task['staff_note'])$taskEvent.='<small class="role-staff-task-details">'.e(tr('Staff note')).': '.e($task['staff_note']).'</small>';
   $transitions=staffTaskTransitions((string)$task['status']);
   if($transitions){
    ob_start();startForm('staff_task_status',['id'=>$task['id']]);choices('status','Update status',array_combine($transitions,array_map(fn($status)=>ucfirst(str_replace('_',' ',$status)),$transitions)));area('notes','Update note (optional)',$task['staff_note']??'');endForm('Save update');$actions=(string)ob_get_clean();
   }
   $rows[]=[$taskEvent,$due,roleStaffTaskStatusBadge((string)$task['status']),$actions];
  }
 }
 if($admin)echo '<section class="es-account-table es-staff-operations">';else panel('My Assigned Tasks');
 if($admin&&!$rows)echo '<div class="es-staff-empty"><h2>'.e(tr('No records yet.')).'</h2></div>';elseif($admin)tbl(['Task','Event / Session','Assigned staff','Due','Status','Actions'],$rows);else roleStaffCompactTable(['Task / Event','Due Date','Status','Update'],$rows,'tasks');
 if($admin)echo '</section>';else endPanel();
 }

 if(!$admin||!adminTaskIs('create'))return;
 $staff=all("SELECT u.id,u.full_name FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='staff' WHERE u.status='active' ORDER BY u.full_name");
 $events=all("SELECT id,title FROM events WHERE status NOT IN ('cancelled','archived') ORDER BY title");
 $sessions=all("SELECT s.id,CONCAT(s.label,' (event ',s.event_id,')') AS display FROM event_sessions s JOIN events e ON e.id=s.event_id WHERE s.status='scheduled' AND e.status NOT IN ('cancelled','archived') ORDER BY s.start_at");
 panel($edit?'Edit Staff Task':'Create Staff Task');
 startForm($edit?'staff_task_update':'staff_task_create',$edit?['id'=>$edit['id']]:[]);
 choices('staff_user_id','Active staff member',array_column($staff,'full_name','id'),$edit['staff_user_id']??null);
 choices('event_id','Event',array_column($events,'title','id'),$edit['event_id']??null);
 choices('session_id','Optional session',['0'=>'Entire event']+array_column($sessions,'display','id'),$edit['session_id']??0);
 field('title','Task title','text',$edit['title']??'','required maxlength="190"');
 area('description','Task description',$edit['description']??'');
 field('due_at','Due date and time (optional)','datetime-local',datetimeInput($edit['due_at']??null));
 endForm($edit?'Save task changes':'Create and assign task');
 endPanel();
}
