<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['login_portal'=>'admin','locale'=>'en'];
$fixture=['id'=>1,'full_name'=>'Test Admin','roles'=>['admin']];
$uamTargetRoles=['customer'];
$ticketFixtureEnabled=false;
function user():?array {global $fixture;return $fixture;}
function requireLogin():array {return user()??throw new DomainException('Login required');}
function hasRole(string $r):bool{return in_array($r,user()['roles']??[],true);}
function isAdmin():bool{return hasRole('admin');}
function requireRole(string ...$roles):array{foreach($roles as $r)if(hasRole($r))return requireLogin();throw new DomainException('Forbidden');}
function eventAllowed(int $eventId,string $permission='view'):bool{return $eventId===3&&in_array($permission,['view','operate'],true);}
function all(string $s,array $p=[]):array{
 global $uamTargetRoles,$ticketFixtureEnabled;
 if(str_contains($s,'FROM staff_categories WHERE active=1'))return [['id'=>1,'name'=>'Test staff category','permissions_json'=>'[]','active'=>1]];
 if(str_contains($s,'SELECT role FROM user_roles WHERE user_id=? ORDER BY role'))return array_map(fn($role)=>['role'=>$role],$uamTargetRoles);
 if($ticketFixtureEnabled&&str_contains($s,'FROM event_sessions WHERE event_id=?'))return [['id'=>12,'label'=>'Fixture session','start_at'=>'2026-12-01 10:00:00','status'=>'scheduled']];
 if($ticketFixtureEnabled&&str_contains($s,"c.type='complimentary' AND c.status='active'"))return [['id'=>23,'name'=>'Fixture guest category','eligibility'=>'Guest list','quota'=>20,'session_id'=>12]];
 if($ticketFixtureEnabled&&str_contains($s,"r.role='customer' WHERE u.status='active'"))return [['id'=>5,'full_name'=>'Eligible customer']];
 return [];
}
function one(string $s,array $p=[]):?array{
 global $ticketFixtureEnabled;
 if($ticketFixtureEnabled&&str_contains($s,'SELECT s.venue_id,e.venue_id assigned_venue_id'))return ['venue_id'=>1,'assigned_venue_id'=>1];
 if($ticketFixtureEnabled&&str_contains($s,'SELECT id,name,code,status,capacity,parent_id FROM venues WHERE id=?'))return ['id'=>1,'name'=>'Fixture Hall','code'=>'FH','status'=>'active','capacity'=>100,'parent_id'=>null];
 if(str_contains($s,'SELECT * FROM users WHERE id=?'))return ['id'=>2,'full_name'=>'Test account','email'=>'test@example.invalid','phone'=>'','status'=>'active','password_hash'=>'fixture','staff_id'=>'S-2','force_password_change'=>0];
 if(str_contains($s,'SELECT * FROM events WHERE id=?')||str_contains($s,'FROM events e WHERE e.id=?'))return ['id'=>3,'title'=>'Test event','description'=>'','status'=>'draft'];
 if(str_contains($s,'SELECT user_id FROM event_organisers WHERE event_id=? AND user_id=?'))return ['user_id'=>2];
 return null;
}
function scalar(string $s,array $p=[]):mixed{
 if(str_contains($s,'information_schema.COLUMNS'))return 10;
 if(str_contains($s,'information_schema.TABLES'))return 1;
 return 0;
}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $p,array $a=[]):string{return '?'.http_build_query(['page'=>$p]+$a);}
function mbSafe(string $s,int $n):string{return substr($s,0,$n);}
function loginPortalForPage(string $page):?string{return null;}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
function datetimeInput(?string $s):string{return $s??'';}
function must(bool $ok,string $msg='Invalid'):void{if(!$ok)throw new DomainException($msg);}
function money(mixed $v):string{return 'RM '.number_format((float)$v,2);}
function inventory(int $sessionId,?int $categoryId=null):array{return ['available'=>4,'issued'=>0,'held'=>0,'capacity'=>100];}
function postButton(string $action,string $label,string $css='btn btn-primary',array $extra=[]):string{
 $out='<form class="d-inline" method="post">'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'">';
 foreach($extra as $key=>$value)$out.='<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
 return $out.'<button class="'.e($css).'" type="submit">'.e(tr($label)).'</button></form>';
}
require_once dirname(__DIR__).'/app/i18n.php';require_once dirname(__DIR__).'/app/layout.php';
foreach(['modules/Venue.php','modules/Session.php','modules/Category.php','modules/Scheduling.php','modules/StaffTask.php','modules/UserAccount.php','modules/Booking.php','modules/Support.php','modules/Event.php','features/RefundPolicy.php','features/Rewards.php','shared/Checkin.php'] as $file)require_once dirname(__DIR__).'/'.$file;
function verify(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
function renderTask(string $page,string $task,array $params=[]):string{$_GET=['page'=>$page,'task'=>$task]+$params;ob_start();layoutTop('Admin');match($page){'venue'=>venueView(),'session'=>sessionView(),'category'=>categoryView(),'schedule'=>scheduleView(),'staff_tasks'=>staffTaskView(),'uam'=>uamView('uam'),'booking'=>bookingView(),'support'=>supportView(),'events'=>eventView(),'policy'=>policyView(),'rewards'=>rewardsView(),'checkin'=>checkinView()};layoutBottom();return (string)ob_get_clean();}
function featureContent(string $html):string{
 if(!preg_match('~<div class="customer-workspace-content">(.*?)</div></div></div></main>~s',$html,$match))throw new RuntimeException('Admin workspace content was not rendered.');
 return $match[1];
}
$spec=[
 'venue'=>['list'=>[],'create'=>['create_venue'],'layouts'=>[],'layout_form'=>['create_layout'],'blocks'=>[],'block_form'=>['block']],
 'session'=>['list'=>[],'create'=>['session_create']], 'category'=>['list'=>[],'create'=>['category_create']], 'schedule'=>['list'=>[],'create'=>['shift_create']], 'staff_tasks'=>['list'=>[],'create'=>['staff_task_create']],
 'uam'=>['list'=>[],'create'=>['staff_create'],'permissions'=>['category_staff'],'reset'=>['staff_reset'],'roles'=>['role_add'],'assign'=>['assign_organiser'],'revoke'=>['revoke_organiser']],
 'booking'=>['list'=>[],'tickets'=>[],'payments'=>[],'complimentary'=>[]], 'events'=>['requests'=>[],'list'=>[]],
 'support'=>['list'=>[],'refunds'=>[],'create'=>['case_create']], 'policy'=>['list'=>[],'template'=>['policy_template'],'publish'=>['policy_publish']],
 'rewards'=>['loyalty'=>['reward_program'],'promotions'=>[],'promo_create'=>['promo_create'],'bundles'=>[],'bundle_create'=>['bundle_create']],
 'checkin'=>['scan'=>['checkin_scan'],'manual'=>['checkin_manual'],'history'=>[]]
];
foreach($spec as $page=>$tasks)foreach($tasks as $task=>$expected){
 $params=[];$uamTargetRoles=['customer'];
 if($page==='uam'){
  if($task==='permissions')$params=['create_category'=>'1'];
  elseif($task==='reset'){$params=['selected_user'=>'2'];$uamTargetRoles=['staff'];}
  elseif($task==='roles')$params=['selected_user'=>'2','selected_role'=>'organiser'];
  elseif($task==='assign')$params=['selected_user'=>'2','selected_event'=>'3'];
  elseif($task==='revoke'){$params=['selected_user'=>'2','selected_event'=>'3'];$uamTargetRoles=['organiser'];}
 }
 $html=renderTask($page,$task,$params);preg_match_all('/name="action" value="([^\"]+)"/',featureContent($html),$m);verify($m[1]===$expected,"$page/$task renders only its intended form(s)");verify(str_contains($html,'id="adminSidebar"')&&str_contains($html,'admin-workspace.css'),"$page/$task has administrator shell");
}
$loyalty=featureContent(renderTask('rewards','loyalty'));
verify(str_contains($loyalty,'Expiry controls and expiry-aware history require approval')&&!str_contains($loyalty,'name="points_expiry_days"'),'Loyalty expiry controls remain gated until schema approval');
$_GET=['page'=>'venue','edit'=>3];verify(adminTaskCurrent('venue')==='create','Legacy venue editing link');$_GET=['page'=>'venue','edit_layout'=>3];verify(adminTaskCurrent('venue')==='layout_form','Legacy layout editing link');$_GET=['page'=>'venue','prefill'=>'Mabul','floor'=>2];verify(adminTaskCurrent('venue')==='create','Floor directory add-venue link');$_GET=['page'=>'booking','task'=>['invalid']];verify(adminTaskCurrent('booking')==='list','Malformed task falls back');
$booking=featureContent(renderTask('booking','list'));
verify(str_contains($booking,'>Bookings</a>')&&str_contains($booking,'>Payment transactions</a>'),'Booking management uses internal tabs');
$payments=featureContent(renderTask('booking','payments'));
verify(str_contains($payments,'>Bookings</a>')&&str_contains($payments,'>Payment transactions</a>'),'Payment transaction direct link preserves Booking management tabs');
$eventTickets=featureContent(renderTask('booking','tickets'));
verify(str_contains($eventTickets,'>Issued tickets</a>')&&str_contains($eventTickets,'>Ticket types</a>')&&str_contains($eventTickets,'>Complimentary tickets</a>'),'Event tickets uses internal tabs');
$category=featureContent(renderTask('category','list'));
verify(str_contains($category,'>Issued tickets</a>')&&str_contains($category,'>Ticket types</a>')&&str_contains($category,'>Complimentary tickets</a>'),'Ticket types preserves Event tickets tabs');
verify(str_contains($category,'name="page" value="category"'),'Ticket type event selection stays on the Ticket types tab');
$selectedTickets=renderTask('booking','tickets',['event_id'=>'3']);
verify(str_contains($selectedTickets,'event_id=3')&&str_contains($selectedTickets,'No ticket records'),'Selected event renders its issued-ticket view and retains event context');
$selectedTypes=featureContent(renderTask('category','list',['event_id'=>'3']));
verify(str_contains($selectedTypes,'name="ticket_type_search"')&&str_contains($selectedTypes,'name="ticket_type_session"')&&str_contains($selectedTypes,'name="ticket_type_kind"'),'Ticket types provide scoped search and filters');
$ticketFixtureEnabled=true;
$selectedComplimentary=renderTask('booking','complimentary',['event_id'=>'3','comp_session'=>'12']);
$ticketFixtureEnabled=false;
verify(str_contains($selectedComplimentary,'option value="23"')&&str_contains($selectedComplimentary,'Fixture guest category')&&str_contains($selectedComplimentary,'Eligible customer'),'Complimentary options load after dependent session selection');
$admission=featureContent(renderTask('checkin','scan'));
verify(str_contains($admission,'>Scan tickets</a>')&&str_contains($admission,'>Manual check-in</a>'),'Admission control uses internal tabs');
$fixture=['id'=>7,'full_name'=>'Customer','roles'=>['customer']];$_SESSION['login_portal']='customer';$_GET=['page'=>'booking','task'=>'payments'];verify(!adminTaskEnabled(),'Customer does not enter admin workspace');try{adminTaskRecordList('payments');throw new RuntimeException('Customer access was allowed');}catch(DomainException){verify(true,'Payment record view rejects customer');}
