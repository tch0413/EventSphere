<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
define('APP_TZ','Asia/Kuching');
$_SESSION=['login_portal'=>'staff'];
$_GET=['page'=>'staff_tasks'];
$fixture=['id'=>42,'full_name'=>'Assigned Staff','roles'=>['staff']];
$ownedTask=['id'=>1,'title'=>'Owned task','description'=>'Test description','staff_note'=>'Accepted','event_title'=>'Test event','session_label'=>null,'due_at'=>'2026-12-14 17:00:00','status'=>'pending','staff_name'=>'Assigned Staff','creator_name'=>'Admin'];
$otherTask=['id'=>2,'title'=>'Other staff task','description'=>'Should stay private','staff_note'=>null,'event_title'=>'Other event','session_label'=>null,'due_at'=>null,'status'=>'pending','staff_name'=>'Other Staff','creator_name'=>'Admin'];
$taskQuery='';$shiftRows=[
 ['id'=>10,'event_title'=>'Day Event','start_at'=>'2026-12-16 08:30:00','end_at'=>'2026-12-16 12:30:00','status'=>'scheduled'],
 ['id'=>11,'event_title'=>'Overnight Event','start_at'=>'2026-12-16 23:30:00','end_at'=>'2026-12-17 01:30:00','status'=>'scheduled']
];
function user():?array {global $fixture;return $fixture;}
function requireRole(string ...$roles):array {global $fixture;foreach($roles as $role)if(in_array($role,$fixture['roles'],true))return $fixture;throw new DomainException('Forbidden');}
function isAdmin():bool{return false;}
function hasRole(string $role):bool{return in_array($role,user()['roles']??[],true);}
function all(string $sql,array $params=[]):array {
 global $taskQuery,$ownedTask,$otherTask,$shiftRows;
 if(str_contains($sql,'FROM staff_shifts s'))return $shiftRows;
 if(str_contains($sql,'FROM staff_tasks t')){
  $taskQuery=$sql;
  return str_contains($sql,'t.staff_user_id=?')&&$params===[42]?[$ownedTask]:[$ownedTask,$otherTask];
 }
 return [];
}
function one(string $sql,array $params=[]):?array{return null;}
function scalar(string $sql,array $params=[]):mixed{return 0;}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $v):string{return $v;}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function csrfInput():string{return '<input type="hidden" name="csrf" value="test">';}
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function verify(bool $ok,string $message):void{if(!$ok)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
require_once dirname(__DIR__).'/app/layout.php';
require_once dirname(__DIR__).'/modules/StaffTask.php';
require_once dirname(__DIR__).'/modules/Scheduling.php';
verify(staffTaskTransitionAllowed('pending','accepted'),'Pending task can be accepted');
verify(staffTaskTransitionAllowed('pending','in_progress'),'Pending task can be started directly');
verify(staffTaskTransitionAllowed('accepted','in_progress'),'Accepted task can be started');
verify(staffTaskTransitionAllowed('in_progress','completed'),'In-progress task can be completed');
verify(!staffTaskTransitionAllowed('accepted','completed'),'Accepted task must enter progress before completion');
verify(!staffTaskTransitionAllowed('completed','in_progress')&&!staffTaskTransitionAllowed('cancelled','accepted'),'Terminal task states cannot be reopened');
ob_start();staffTaskView();$html=(string)ob_get_clean();
verify(str_contains($taskQuery,'t.staff_user_id=?')&&str_contains($html,'Owned task')&&!str_contains($html,'Other staff task'),'Staff task list is scoped to the signed-in user');
verify(str_contains($html,'option value="accepted"')&&str_contains($html,'option value="in_progress"'),'Staff can choose valid next statuses');
verify(str_contains($html,'Task / Event</th>')&&str_contains($html,'Due Date</th>')&&str_contains($html,'Status</th>')&&str_contains($html,'Update</th>'),'Staff task table combines task and event columns while retaining update actions');
verify(str_contains($html,'Test event')&&str_contains($html,'14 Dec 2026')&&str_contains($html,'5:00 PM MYT')&&str_contains($html,'role-staff-task-status--pending')&&!str_contains($html,'2026-12-14 17:00:00'),'Staff task table formats event, due date, time and status');
$staffCss=(string)file_get_contents(dirname(__DIR__).'/assets/role-workspace.css');
verify(str_contains($staffCss,'@media(max-width:767px)')&&str_contains($staffCss,'.es-role-staff .role-staff-responsive-table td:before{content:attr(data-label);'),'Staff task rows receive responsive stacked-card labels');
$_GET=['page'=>'schedule','task'=>'list'];ob_start();scheduleView();$shiftHtml=(string)ob_get_clean();
verify(str_contains($shiftHtml,'Event</th>')&&str_contains($shiftHtml,'Date</th>')&&str_contains($shiftHtml,'Time (MYT)</th>')&&str_contains($shiftHtml,'Status</th>'),'Staff shifts use compact Event, Date, Time and Status columns');
verify(str_contains($shiftHtml,'16 Dec 2026')&&str_contains($shiftHtml,'8:30 AM – 12:30 PM')&&str_contains($shiftHtml,'16 Dec 2026 – 17 Dec 2026')&&str_contains($shiftHtml,'11:30 PM – 1:30 AM'),'Staff shifts display readable MYT dates and overnight ranges');
$migration=(string)file_get_contents(dirname(__DIR__).'/database/migrations/0004_staff_tasks.sql');
verify(str_contains($migration,'event_id BIGINT UNSIGNED')&&str_contains($migration,'REFERENCES events(id)'),'Task event foreign key matches schema type');
verify(str_contains($migration,'session_id BIGINT UNSIGNED NULL')&&str_contains($migration,'REFERENCES event_sessions(id)'),'Task session foreign key uses event_sessions and matching type');
verify(str_contains($migration,'staff_user_id BIGINT UNSIGNED')&&str_contains($migration,'created_by BIGINT UNSIGNED')&&str_contains($migration,'REFERENCES users(id)'),'Task user foreign keys match schema type');
