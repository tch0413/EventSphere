<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
/** Offline rendering and scoping tests. Never connects to the local database. */
$_SESSION=['login_portal'=>'organiser','locale'=>'en'];
$fixture=['id'=>42,'full_name'=>'Test Organiser','roles'=>['organiser','customer'],'permissions'=>[],'email'=>'test@example.test'];
$queries=[];$staffDashboardRows=['shifts'=>[],'tasks'=>[]];
function user(): ?array {global $fixture;return $fixture;}
function requireLogin(): array {return user()??throw new DomainException('Login required');}
function hasRole(string $r): bool {return in_array($r,user()['roles']??[],true);}
function isAdmin(): bool {return hasRole('admin');}
function requireRole(string ...$roles): array {foreach($roles as $role)if(hasRole($role))return requireLogin();throw new DomainException('Forbidden');}
function scalar(string $sql,array $params=[]): mixed {global $queries;$queries[]=[$sql,$params];return 0;}
function all(string $sql,array $params=[]): array {global $queries,$staffDashboardRows;$queries[]=[$sql,$params];if(str_contains($sql,'FROM staff_shifts'))return $staffDashboardRows['shifts'];if(str_contains($sql,'FROM staff_tasks'))return $staffDashboardRows['tasks'];return [];}
function one(string $sql,array $params=[]): ?array {global $queries;$queries[]=[$sql,$params];return null;}
function e(mixed $v): string {return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $p,array $params=[]): string {return '?'.http_build_query(['page'=>$p]+$params);}
function mbSafe(string $s,int $n): string {return substr($s,0,$n);}
function money(mixed $v): string {return 'RM '.number_format((float)$v,2);}
function cents(mixed $v): int {return (int)round((float)$v*100);}
function myr(int $v): string {return number_format($v/100,2,'.','');}
function staffPermissions(?array $u=null): array {return ($u??user())['permissions']??[];}
function csrfInput(): string {return '<input type="hidden" name="csrf" value="fixture">';}
function postButton(string $action,string $label,string $css='btn btn-primary',array $extra=[]): string {return '<form method="post">'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'"><button class="'.e($css).'">'.e($label).'</button></form>';}
function must(bool $ok,string $message='Invalid'): void {if(!$ok)throw new DomainException($message);}
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/layout.php';
require_once dirname(__DIR__).'/shared/Dashboard.php';
require_once dirname(__DIR__).'/shared/CustomerPortal.php';
require_once dirname(__DIR__).'/modules/EventCategory.php';
require_once dirname(__DIR__).'/modules/Event.php';
require_once dirname(__DIR__).'/features/Recommendations.php';
function checkRole(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);echo "PASS $message\n";}
function renderRole(string $page='dashboard',array $params=[],bool $body=true): string {$_GET=['page'=>$page]+$params;ob_start();layoutTop('Dashboard');if($body){if($page==='dashboard')dashboardView();if($page==='events')eventView();}layoutBottom();return (string)ob_get_clean();}
function hasAllScope(array $queries,int $id): bool {foreach($queries as [$sql,$params])if($params!==[$id]||(!str_contains($sql,'user_id=?')&&!str_contains($sql,'applicant_id=?')))return false;return count($queries)>0;}
$org=renderRole();checkRole(str_contains($org,'role-hero-organiser')&&str_contains($org,'id="operationsSidebar"'),'Organiser dashboard and sidebar are distinct');
checkRole(!str_contains($org,'role-customer-overview')&&!str_contains($org,'My tickets and orders')&&!str_contains($org,'My recommendation settings'),'Mixed organiser/customer account does not append customer dashboard');
checkRole(hasAllScope($queries,42),'All organiser dashboard queries use assigned event or applicant scope');
checkRole(str_contains($org,'organiser_view=create')&&str_contains($org,'organiser_view=events')&&str_contains($org,'organiser_view=requests'),'Separate create, event directory and request queue links');
checkRole(!str_contains($org,'Next actions')&&str_contains($org,'role-panel-full')&&!str_contains($org,'href="?page=report"'),'Organiser dashboard full width and no Reports shortcut');
checkRole(str_contains($org,'aria-label="Directory"')&&str_contains($org,'aria-label="Operations"')&&!str_contains($org,'More tools')&&!str_contains($org,'Explore events'),'Organiser sidebar grouped and excludes public exploration');
$queries=[];$requests=renderRole('events',['organiser_view'=>'requests']);checkRole(str_contains($requests,'My Event Requests')&&!str_contains($requests,'name="action" value="apply_event"')&&!str_contains($requests,'Event directory</div>'),'Requests page does not render create form or event directory');
checkRole(hasAllScope($queries,42),'Organiser request query is applicant scoped');
$queries=[];$directory=renderRole('events',['organiser_view'=>'events']);checkRole(str_contains($directory,'Manage your events')&&!str_contains($directory,'My Event Requests')&&!str_contains($directory,'name="action" value="apply_event"'),'My events page does not render requests or creation form');
checkRole(hasAllScope($queries,42),'Organiser event directory is assignment scoped');
$_GET=['organiser_view'=>['invalid']];checkRole(roleOrganiserEventView()==='requests','Invalid organiser view falls back safely');
$_GET=['venue_request'=>3];checkRole(roleOrganiserEventView()==='create','Venue prefill keeps create form route');
$_GET=[];$_SESSION['event_application_draft']=['uid'=>42,'id'=>0,'values'=>[]];checkRole(roleOrganiserEventView()==='create','Validation draft reopens editor');unset($_SESSION['event_application_draft']);
$fixture=['id'=>43,'full_name'=>'Test Staff','roles'=>['staff','customer'],'permissions'=>['checkin'],'email'=>'staff@example.test'];$_SESSION['login_portal']='staff';$staffDashboardRows=[
 'shifts'=>[
  ['start_at'=>'2026-12-16 08:30:00','end_at'=>'2026-12-16 12:30:00','event_title'=>'Winter Forum','status'=>'scheduled'],
  ['start_at'=>'2026-12-16 23:30:00','end_at'=>'2026-12-17 01:30:00','event_title'=>'Overnight Forum','status'=>'scheduled']
 ],
 'tasks'=>[['id'=>12,'title'=>'Prepare registration desk','description'=>'Check the welcome desk','staff_note'=>'Bring badges','status'=>'pending','due_at'=>'2026-12-14 17:00:00','event_title'=>'Winter Forum','session_label'=>'Opening session','staff_name'=>'Test Staff']]
];$queries=[];$staff=renderRole();checkRole(str_contains($staff,'role-hero-staff')&&str_contains($staff,'My staff tasks')&&!str_contains($staff,'role-customer-overview'),'Staff workspace focuses on assigned shifts and tasks');
checkRole(hasAllScope($queries,43),'All staff dashboard queries are scoped to current staff member');
preg_match('/<section class="role-hero role-hero-staff".*?<\/section>/s',$staff,$staffHero);
checkRole(isset($staffHero[0])&&str_contains(html_entity_decode($staffHero[0],ENT_QUOTES),"Here's an overview of your upcoming shifts and assigned tasks.")&&!str_contains($staffHero[0],'role-page-actions'),'Staff welcome banner has the requested description without shortcut buttons');
checkRole(str_contains($staff,'<th scope="col">Date</th>')&&str_contains($staff,'Winter Forum')&&str_contains($staff,'16 Dec 2026')&&str_contains($staff,'8:30 AM – 12:30 PM')&&!str_contains($staff,'2026-12-16 08:30:00'),'Staff shifts display separated event, MYT date and time in readable format');
checkRole(str_contains($staff,'Overnight Forum')&&str_contains($staff,'16 Dec 2026 – 17 Dec 2026')&&str_contains($staff,'11:30 PM – 1:30 AM'),'Dashboard shift dates correctly span overnight shifts');
checkRole(str_contains($staff,'<th scope="col">Task / Event</th>')&&str_contains($staff,'Prepare registration desk')&&str_contains($staff,'Winter Forum')&&str_contains($staff,'14 Dec 2026')&&str_contains($staff,'5:00 PM MYT')&&!str_contains($staff,'2026-12-14 17:00:00')&&str_contains($staff,'role-staff-task-status--pending'),'Staff tasks show compact task/event details, readable due date and status');
checkRole(str_contains($staff,'href="?page=schedule"')&&str_contains($staff,'href="?page=staff_tasks"'),'Staff dashboard View all links remain functional');
foreach([
 ['Pending','pending','Pending'],['pEnDiNg','pending','Pending'],['Accepted','accepted','Accepted'],
 ['IN_PROGRESS','in-progress','In progress'],['Completed','completed','Completed'],
 ['Rejected','rejected','Rejected'],['Cancelled','cancelled','Cancelled'],
 ['unrecognised_state','neutral','Unrecognised State']
] as [$rawStatus,$statusClass,$statusLabel]){
 $badge=roleStaffTaskStatusBadge($rawStatus);
 checkRole(str_contains($badge,'role-staff-task-status--'.$statusClass)&&str_contains($badge,'>'.$statusLabel.'</span>'),'Staff task badge handles '.$rawStatus.' status');
}
checkRole(str_contains($staff,'href="?page=checkin"'),'Check-in visible to permitted staff');$fixture['permissions']=[];$staffNoCheck=renderRole();checkRole(!str_contains($staffNoCheck,'href="?page=checkin"'),'Unauthorised staff do not receive a check-in shortcut');
$staffSidebarStart=strpos($staff,'<aside class="customer-sidebar collapse role-operations-sidebar"');$staffSidebarEnd=$staffSidebarStart===false?false:strpos($staff,'</aside>',$staffSidebarStart);$staffSidebar=$staffSidebarStart!==false&&$staffSidebarEnd!==false?substr($staff,$staffSidebarStart,$staffSidebarEnd-$staffSidebarStart):'';
checkRole($staffSidebar!==''&&!str_contains($staffSidebar,'href="?page=home"')&&!str_contains($staffSidebar,'Explore events'),'Staff sidebar omits Explore Events');
checkRole(str_contains($staffSidebar,'aria-label="Directory"')&&str_contains($staffSidebar,'href="?page=floor"'),'Staff retains Floor Directory under Directory');
$fixture=['id'=>44,'full_name'=>'Test Customer','roles'=>['customer'],'email'=>'customer@example.test'];$_SESSION['login_portal']='customer';$customer=renderRole();checkRole(str_contains($customer,'role-customer-overview')&&str_contains($customer,'id="customerSidebar"')&&!str_contains($customer,'id="operationsSidebar"'),'Customer workspace has its own booking/reward preview');
$fixture=['id'=>45,'full_name'=>'Test Admin','roles'=>['admin']];$_SESSION['login_portal']='admin';$admin=renderRole();checkRole(str_contains($admin,'es-role-admin')&&str_contains($admin,'role-admin-preview')&&str_contains($admin,'id="adminSidebar"'),'Admin overview retains operations sidebar and real analytics previews');
foreach(['organiser'=>$org,'staff'=>$staff,'customer'=>$customer,'admin'=>$admin] as $role=>$html){checkRole(substr_count($html,'href="?page=account"')===1&&substr_count($html,'href="?page=notifications"')===1&&!str_contains($html,'href="?page=mfa"')&&str_contains($html,'data-es-tooltip="Notifications"')&&str_contains($html,'>My Account</a>'),"Unified account and notification navigation for $role");}
$fixture=null;$guest=renderRole('home',[],false);foreach([$org,$staff,$customer,$admin,$guest] as $html)checkRole(str_contains($html,'assets/role-workspace.css?v='),'Global caret stylesheet included in rendered role/guest shell');
$css=file_get_contents(dirname(__DIR__).'/assets/role-workspace.css');checkRole(str_contains($css,'caret-color: transparent !important')&&str_contains($css,'caret-color: auto !important'),'Static text caret suppressed while editable fields retain caret');
checkRole(str_contains($css,'.es-role-staff .role-staff-task-status--pending{background:#FEF3C7;color:#92400E')&&str_contains($css,'.es-role-staff .role-staff-task-status--accepted{background:#DCFCE7;color:#166534')&&str_contains($css,'.es-role-staff .role-staff-task-status--in-progress{background:#DBEAFE;color:#1D4ED8')&&str_contains($css,'.es-role-staff .role-staff-task-status--completed{background:#D1FAE5;color:#166534')&&str_contains($css,'.es-role-staff .role-staff-task-status--rejected{background:#FEE2E2;color:#991B1B')&&str_contains($css,'.es-role-staff .role-staff-task-status--cancelled,.es-role-staff .role-staff-task-status--neutral{background:#E5E7EB;color:#374151'),'Staff task badges use the requested status palette with a neutral fallback');
checkRole(str_contains($css,'.es-role-staff .role-staff-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}')&&str_contains($css,'@media(max-width:991px){.es-role-staff .role-staff-grid{grid-template-columns:1fr}}'),'Staff dashboard cards sit side by side on desktop and stack on smaller screens');
checkRole(!str_contains($org,'http-equiv="refresh"')&&!str_contains($staff,'http-equiv="refresh"'),'Dashboard does not refresh while user interacts');
// Optional fixture HTML for browser layout checks (no real records or secrets).
if(($out=getenv('ES_ROLE_FIXTURE_DIR'))!==false&&is_dir($out))foreach(['organiser'=>$org,'staff'=>$staff,'customer'=>$customer,'admin'=>$admin,'guest'=>$guest] as $key=>$html)file_put_contents($out.'/'.$key.'.html',$html);
echo "Role workspace offline checks completed.\n";
