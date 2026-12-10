<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
/** Offline rendering and scoping tests. Never connects to the local database. */
$_SESSION=['login_portal'=>'organiser','locale'=>'en'];
$fixture=['id'=>42,'full_name'=>'Test Organiser','roles'=>['organiser','customer'],'permissions'=>[],'email'=>'test@example.test'];
$queries=[];
function user(): ?array {global $fixture;return $fixture;}
function requireLogin(): array {return user()??throw new DomainException('Login required');}
function hasRole(string $r): bool {return in_array($r,user()['roles']??[],true);}
function isAdmin(): bool {return hasRole('admin');}
function requireRole(string ...$roles): array {foreach($roles as $role)if(hasRole($role))return requireLogin();throw new DomainException('Forbidden');}
function scalar(string $sql,array $params=[]): mixed {global $queries;$queries[]=[$sql,$params];return 0;}
function all(string $sql,array $params=[]): array {global $queries;$queries[]=[$sql,$params];return [];}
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
$fixture=['id'=>43,'full_name'=>'Test Staff','roles'=>['staff','customer'],'permissions'=>['checkin'],'email'=>'staff@example.test'];$_SESSION['login_portal']='staff';$queries=[];$staff=renderRole();checkRole(str_contains($staff,'role-hero-staff')&&str_contains($staff,'My staff tasks')&&!str_contains($staff,'role-customer-overview'),'Staff workspace focuses on assigned shifts and tasks');
checkRole(hasAllScope($queries,43),'All staff dashboard queries are scoped to current staff member');
checkRole(str_contains($staff,'href="?page=checkin"'),'Check-in visible to permitted staff');$fixture['permissions']=[];$staffNoCheck=renderRole();checkRole(!str_contains($staffNoCheck,'href="?page=checkin"'),'Unauthorised staff do not receive a check-in shortcut');
$fixture=['id'=>44,'full_name'=>'Test Customer','roles'=>['customer'],'email'=>'customer@example.test'];$_SESSION['login_portal']='customer';$customer=renderRole();checkRole(str_contains($customer,'role-customer-overview')&&str_contains($customer,'id="customerSidebar"')&&!str_contains($customer,'id="operationsSidebar"'),'Customer workspace has its own booking/reward preview');
$fixture=['id'=>45,'full_name'=>'Test Admin','roles'=>['admin']];$_SESSION['login_portal']='admin';$admin=renderRole();checkRole(str_contains($admin,'es-role-admin')&&str_contains($admin,'role-admin-preview')&&str_contains($admin,'id="adminSidebar"'),'Admin overview retains operations sidebar and real analytics previews');
foreach(['organiser'=>$org,'staff'=>$staff,'customer'=>$customer,'admin'=>$admin] as $role=>$html){checkRole(substr_count($html,'href="?page=account"')===1&&substr_count($html,'href="?page=notifications"')===1&&!str_contains($html,'href="?page=mfa"')&&str_contains($html,'data-es-tooltip="Notifications"')&&str_contains($html,'>My Account</a>'),"Unified account and notification navigation for $role");}
$fixture=null;$guest=renderRole('home',[],false);foreach([$org,$staff,$customer,$admin,$guest] as $html)checkRole(str_contains($html,'assets/role-workspace.css?v='),'Global caret stylesheet included in rendered role/guest shell');
$css=file_get_contents(dirname(__DIR__).'/assets/role-workspace.css');checkRole(str_contains($css,'caret-color: transparent !important')&&str_contains($css,'caret-color: auto !important'),'Static text caret suppressed while editable fields retain caret');
checkRole(!str_contains($org,'http-equiv="refresh"')&&!str_contains($staff,'http-equiv="refresh"'),'Dashboard does not refresh while user interacts');
// Optional fixture HTML for browser layout checks (no real records or secrets).
if(($out=getenv('ES_ROLE_FIXTURE_DIR'))!==false&&is_dir($out))foreach(['organiser'=>$org,'staff'=>$staff,'customer'=>$customer,'admin'=>$admin,'guest'=>$guest] as $key=>$html)file_put_contents($out.'/'.$key.'.html',$html);
echo "Role workspace offline checks completed.\n";
