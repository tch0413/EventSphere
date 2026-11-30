<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['login_portal'=>'admin','locale'=>'en'];
$fixture=['id'=>1,'full_name'=>'Test Admin','roles'=>['admin']];
function user():?array {global $fixture;return $fixture;}
function requireLogin():array {return user()??throw new DomainException('Login required');}
function hasRole(string $r):bool{return in_array($r,user()['roles']??[],true);}
function isAdmin():bool{return hasRole('admin');}
function requireRole(string ...$roles):array{foreach($roles as $r)if(hasRole($r))return requireLogin();throw new DomainException('Forbidden');}
function all(string $s,array $p=[]):array{return [];}
function one(string $s,array $p=[]):?array{return null;}
function scalar(string $s,array $p=[]):mixed{return 0;}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $p,array $a=[]):string{return '?'.http_build_query(['page'=>$p]+$a);}
function mbSafe(string $s,int $n):string{return substr($s,0,$n);}
function loginPortalForPage(string $page):?string{return null;}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
function datetimeInput(?string $s):string{return $s??'';}
function must(bool $ok,string $msg='Invalid'):void{if(!$ok)throw new DomainException($msg);}
function money(mixed $v):string{return 'RM '.number_format((float)$v,2);}
define('APP_TZ','Asia/Kuching');
require_once dirname(__DIR__).'/app/i18n.php';require_once dirname(__DIR__).'/app/layout.php';
foreach(['modules/Venue.php','modules/Session.php','modules/Category.php','modules/Scheduling.php','modules/StaffTask.php','modules/UserAccount.php','modules/Booking.php','modules/Support.php','modules/Event.php','features/RefundPolicy.php','features/Rewards.php','shared/Checkin.php'] as $file)require_once dirname(__DIR__).'/'.$file;
function verify(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
function renderTask(string $page,string $task):string{$_GET=['page'=>$page,'task'=>$task];ob_start();layoutTop('Admin');match($page){'venue'=>venueView(),'session'=>sessionView(),'category'=>categoryView(),'schedule'=>scheduleView(),'staff_tasks'=>staffTaskView(),'uam'=>uamView('uam'),'booking'=>bookingView(),'support'=>supportView(),'events'=>eventView(),'policy'=>policyView(),'rewards'=>rewardsView(),'checkin'=>checkinView()};layoutBottom();return (string)ob_get_clean();}
$spec=[
 'venue'=>['list'=>[],'create'=>['create_venue'],'layouts'=>[],'layout_form'=>['create_layout'],'blocks'=>[],'block_form'=>['block']],
 'session'=>['list'=>[],'create'=>['session_create']], 'category'=>['list'=>[],'create'=>['category_create']], 'schedule'=>['list'=>[],'create'=>['shift_create']], 'staff_tasks'=>['list'=>[],'create'=>['staff_task_create']],
 'uam'=>['list'=>[],'create'=>['staff_create'],'permissions'=>['category_staff'],'reset'=>['staff_reset'],'roles'=>['role_add'],'assign'=>['assign_organiser'],'revoke'=>['revoke_organiser']],
 'booking'=>['list'=>[],'tickets'=>[],'payments'=>[],'complimentary'=>['comp_issue']], 'events'=>['requests'=>[],'list'=>[]],
 'support'=>['list'=>[],'refunds'=>[],'create'=>['case_create']], 'policy'=>['list'=>[],'template'=>['policy_template'],'publish'=>['policy_publish']],
 'rewards'=>['loyalty'=>['reward_program'],'promotions'=>[],'promo_create'=>['promo_create'],'bundles'=>[],'bundle_create'=>['bundle_create']],
 'checkin'=>['scan'=>['checkin_scan'],'manual'=>['checkin_manual'],'history'=>[]]
];
foreach($spec as $page=>$tasks)foreach($tasks as $task=>$expected){$html=renderTask($page,$task);preg_match_all('/name="action" value="([^\"]+)"/',$html,$m);verify($m[1]===$expected,"$page/$task renders only its intended form(s)");verify(str_contains($html,'id="adminSidebar"')&&str_contains($html,'admin-workspace.css'),"$page/$task has administrator shell");}
$_GET=['page'=>'venue','edit'=>3];verify(adminTaskCurrent('venue')==='create','Legacy venue editing link');$_GET=['page'=>'venue','edit_layout'=>3];verify(adminTaskCurrent('venue')==='layout_form','Legacy layout editing link');$_GET=['page'=>'venue','prefill'=>'Mabul','floor'=>2];verify(adminTaskCurrent('venue')==='create','Floor directory add-venue link');$_GET=['page'=>'booking','task'=>['invalid']];verify(adminTaskCurrent('booking')==='list','Malformed task falls back');
$fixture=['id'=>7,'full_name'=>'Customer','roles'=>['customer']];$_SESSION['login_portal']='customer';$_GET=['page'=>'booking','task'=>'payments'];verify(!adminTaskEnabled(),'Customer does not enter admin workspace');try{adminTaskRecordList('payments');throw new RuntimeException('Customer access was allowed');}catch(DomainException){verify(true,'Payment record view rejects customer');}
