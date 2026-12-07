<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['locale'=>'en','login_portal'=>'admin'];
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/layout.php';
require_once dirname(__DIR__).'/app/uam_phase02_views.php';
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function scalar(string $sql,array $params=[]):int{$GLOBALS['countParams']=$params;$GLOBALS['countSql']=$sql;return 51;}
function all(string $sql,array $params=[]):array{$GLOBALS['listSql']=$sql;if(str_contains($sql,'LEFT JOIN event_organisers')||str_contains($sql,'FROM event_organisers eo JOIN')){$GLOBALS['listParams']=$params;return [['user_id'=>5,'full_name'=>'Organizer <test>','email'=>'org@example.invalid','event_id'=>7,'title'=>'Event <test>','event_status'=>'published'],... (str_contains($sql,'LEFT JOIN event_organisers')?[['user_id'=>6,'full_name'=>'Unassigned','email'=>'unassigned@example.invalid','event_id'=>null,'title'=>null,'event_status'=>null]]:[])];}if(str_contains($sql,'SELECT role FROM user_roles'))return [['role'=>$GLOBALS['testRole']??'organiser']];if(str_contains($sql,'FROM staff_tasks t'))return [];if(str_contains($sql,'FROM staff_categories'))return [['id'=>1,'name'=>'Event Operations']];$GLOBALS['listParams']=$params;return [['id'=>5,'full_name'=>'Example <test>','email'=>'example@example.invalid','staff_id'=>'S-5','status'=>'active','staff_category'=>'Event Operations','roles'=>'staff']];}
function capture(callable $fn):string{ob_start();$fn();return (string)ob_get_clean();}
foreach(['staff'=>'Staff','organiser'=>'Organizer','customer'=>'Customer'] as $scope=>$name){
 $_GET=['page'=>'uam','task'=>'list','account_type'=>$scope];
 ck(adminAccountScope('uam')===$scope,'Scope '.$scope);
 $side=capture(fn()=>adminSidebar('uam'));ck(str_contains($side,'es-account-nav" open')&&str_contains($side,'account_type='.$scope.'&amp;task=list" aria-current="location"'),'Active sidebar '.$scope);
 $bar=capture(fn()=>adminAccountToolbar('uam'));ck(str_contains($bar,$name.' overview')&&!str_contains($bar,'Manage staff accounts'),'Compact heading '.$scope);
 ck(substr_count($bar,'class="es-account-tab')-1===count(adminAccountTabs($scope)),'Correct tabs '.$scope);
 ck(str_contains($bar,'Create staff account')===($scope==='staff'),'Staff creation only in staff workspace '.$scope);
 $_GET['role']='admin';$html=capture(fn()=>uamP02UserResults());ck($GLOBALS['countParams']===[$scope]&&$GLOBALS['listParams']===[$scope],'Account list forced to selected scope '.$scope);
 ck(str_contains($html,'account_type='.$scope)&&str_contains($html,'user_page=2'),'Pagination retains scope '.$scope);
 ck(str_contains($html,'Example &lt;test&gt;')&&!str_contains($html,'Example <test>'),'HTML escaped '.$scope);
}
$_GET=['page'=>'uam','task'=>'list','account_type'=>'staff','category_id'=>'1','search'=>'5'];$html=capture(fn()=>uamP02UserResults());ck($GLOBALS['countParams']===['%5%','%5%','%5%','5','staff',1],'Staff search and category filters parameterized');ck(str_contains($html,'All accounts'),'All account access preserved');
$_GET=['page'=>'uam','task'=>'list'];ck(adminAccountScope('uam')==='all','Legacy all-account route retained');
foreach(['create','permissions','reset','organize','assign','revoke','roles'] as $task){$_GET=['page'=>'uam','task'=>$task];ck(adminTaskCurrent('uam')===$task,'Legacy handler retained: '.$task);}
foreach(['staff_tasks','schedule'] as $route){$_GET=['page'=>$route,'task'=>'create'];ck(adminAccountScope($route)==='staff'&&str_contains(capture(fn()=>adminAccountToolbar($route)),'aria-current="page"'),'Staff operation navigation: '.$route);}
$_GET=['page'=>'uam','task'=>'revoke'];$bar=capture(fn()=>adminAccountToolbar('uam'));ck(str_contains($bar,'Assign event access')&&!str_contains($bar,'es-account-secondary')&&str_contains($bar,'task=assign'),'Central permission grant action retained without duplicate links');
$_GET=['page'=>'uam','task'=>'list','account_type'=>['staff']];ck(adminAccountScope('uam')==='all','Invalid scope does not crash');
ck(!adminWorkspaceActive(['roles'=>['staff']],'uam')&&!adminWorkspaceActive(['roles'=>['customer']],'uam'),'Nonadmins do not receive admin workspace');
foreach ([['uam','permissions','Create staff category'],['staff_tasks','list','Create task'],['schedule','list','Create shift']] as [$route,$task,$button]) {
 $_GET=['page'=>$route,'task'=>$task];$bar=capture(fn()=>adminAccountToolbar($route));
 ck(str_contains($bar,$button)&&!str_contains($bar,'Create staff account'),'Context-specific primary action '.$route);
 ck(!str_contains($bar,'admin-task-tabs'),'No duplicate operation tabs '.$route);
}
$_GET=['page'=>'uam','task'=>'reset'];$bar=capture(fn()=>adminAccountToolbar('uam'));ck(!str_contains($bar,'Create staff account'),'No unrelated create action on password reset');
$_GET=['page'=>'uam','task'=>'list','account_type'=>'staff'];$html=capture(fn()=>uamP02UserResults());ck(str_contains($html,'S-5')&&str_contains($html,'Staff ID'),'Staff identifier shown directly');
// Verify the small UX refinements without a live database.
ck(strpos($html,'es-account-all-link')>strpos($html,'es-account-table-footer')&&str_contains($html,'account_type=all')&&!str_contains($html,'es-account-secondary'),'All accounts moved to table footer');
$_GET=['page'=>'uam','task'=>'reset'];$bar=capture(fn()=>adminAccountToolbar('uam'));
ck(str_contains($bar,esUiIcon('key'))&&esUiIcon('key')!==esUiIcon('grid')&&!str_contains($bar,esUiIcon('clock')),'Password reset uses a key icon');
function user():array{return ['id'=>1,'roles'=>['admin']];}
function requireRole(string ...$roles):array{return user();}
function isAdmin():bool{return true;}
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
require_once dirname(__DIR__).'/modules/StaffTask.php';
$_GET=['page'=>'staff_tasks','task'=>'list'];$bar=capture(fn()=>adminAccountToolbar('staff_tasks'));$empty=capture(fn()=>staffTaskView());
ck(str_contains($empty,'No records yet.')&&substr_count($bar.$empty,'Create task')===1,'Empty task list retains only header create action');
$css=(string)file_get_contents(dirname(__DIR__).'/assets/experience.css');
ck(str_contains($css,'.es-admin-accounts .es-account-table .table td{padding:7px 12px;')&&str_contains($css,'min-height:32px;display:inline-flex'),'Scoped compact table rows retain action targets');
// Organizer routes use their own data and the existing review handlers.
$_GET=['page'=>'uam','task'=>'list','account_type'=>'organiser'];$html=capture(fn()=>uamP02UserResults());ck(!str_contains($html,'scope="col">Roles')&&str_contains($html,'View details'),'Organizer list removes redundant Roles column');
$_GET=['page'=>'uam','task'=>'organize','search'=>'<test>','assignment'=>'assigned','role'=>'staff'];$bar=capture(fn()=>adminAccountToolbar('uam'));$html=capture(fn()=>uamP02OrganizerEvents());
ck(str_contains($GLOBALS['countSql'],"f.role='organiser'")&&str_contains($GLOBALS['countSql'],'eo.event_id IS NOT NULL'),'Event overview enforces organiser role and assignment filter');
ck($GLOBALS['countParams']===['%<test>%','%<test>%','<test>','%<test>%'],'Organizer event search parameterized');
ck(str_contains($html,'Event &lt;test&gt;')&&str_contains($html,'task=organize&amp;selected_user=5&amp;selected_event=7')&&str_contains($html,'>Permission</a>'),'Event row opens scoped permission and escapes title');
ck(!str_contains($html,'All roles')&&!str_contains($bar,'Assign event access')&&!str_contains($bar,'Create staff account'),'Organize event has no unrelated actions');
ck(str_contains($html,'assignment=assigned')&&str_contains($html,'user_page=2'),'Event pagination preserves filters');
$_GET=['page'=>'uam','task'=>'organize','assignment'=>'unassigned'];$html=capture(fn()=>uamP02OrganizerEvents());ck(str_contains($GLOBALS['countSql'],'eo.event_id IS NULL')&&str_contains($html,'No assigned events'),'Unassigned organisers supported');
$_GET=['page'=>'uam','task'=>'assign','role'=>'staff','status'=>'inactive'];$bar=capture(fn()=>adminAccountToolbar('uam'));$html=capture(fn()=>uamP02UserResults('assign'));ck($GLOBALS['countParams']===['organiser']&&str_contains($GLOBALS['countSql'],"u.status='active'")&&!str_contains($html,'All roles'),'Grant picker restricted to active organisers');
ck(str_contains($bar,'es-account-tab active')&&str_contains($bar,'task=revoke" aria-current="page"'),'Grant form stays in central permissions tab');
$_GET=['page'=>'uam','task'=>'revoke','search'=>'abc'];$html=capture(fn()=>uamP02Assignments());ck(str_contains($html,'task=revoke&amp;selected_user=5&amp;selected_event=7')&&str_contains($html,'Revoke access')&&!str_contains($html,'method="post"'),'Central revocation opens existing review route only');
ck($GLOBALS['countParams']===['%abc%','%abc%','%abc%']&&str_contains($html,'user_page=2'),'Permission search and pagination');
require_once dirname(__DIR__).'/app/uam_phase02.php';
function one(string $sql,array $params=[]):?array{if(str_contains($sql,'FROM users WHERE'))return ['id'=>$params[0],'full_name'=>'Organizer <test>','email'=>'org@example.invalid','status'=>$GLOBALS['testStatus']??'active'];if(str_contains($sql,'FROM event_organisers eo JOIN'))return $params===[5,7]?['id'=>7,'title'=>'Event <test>','status'=>'published']:null;return null;}
$_GET=['page'=>'uam','task'=>'organize','selected_user'=>'5','selected_event'=>'7'];$html=capture(fn()=>uamP02OrganizerEventPermission(5));ck(str_contains($html,'Granted')&&str_contains($html,'Event &lt;test&gt;')&&str_contains($html,'task=revoke&amp;selected_user=5&amp;selected_event=7')&&!str_contains($html,'method="post"'),'Permission detail uses existing review route, no direct mutation');
$GLOBALS['testStatus']='inactive';$html=capture(fn()=>uamP02OrganizerEventPermission(5));ck(!str_contains($html,'Assign event access')&&str_contains($html,'Inactive'),'Inactive organizer cannot initiate grant from event panel');unset($GLOBALS['testStatus']);
$_GET['selected_event']='99';ob_start();try{uamP02OrganizerEventPermission(5);$failed=false;}catch(DomainException){$failed=true;}ob_end_clean();ck($failed,'Stale assignment rejected');
$GLOBALS['testRole']='staff';$_GET['selected_event']='7';ob_start();try{uamP02OrganizerEventPermission(5);$failed=false;}catch(DomainException){$failed=true;}ob_end_clean();ck($failed,'Non-organiser rejected from permission detail');unset($GLOBALS['testRole']);
echo "Offline account workspace tests complete.\n";
