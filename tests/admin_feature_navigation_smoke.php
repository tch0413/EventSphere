<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['login_portal'=>'admin','locale'=>'en'];
$fixture=['id'=>1,'full_name'=>'Test Admin','roles'=>['admin']];
$uamTargetRoles=['customer'];
$ticketFixtureEnabled=false;
$eventSelectionFixtureEnabled=false;
$eventSelectionSql='';
$sessionListingFixtureEnabled=false;
$sessionListingQuery='';
$sessionListingParams=[];
function user():?array {global $fixture;return $fixture;}
function requireLogin():array {return user()??throw new DomainException('Login required');}
function hasRole(string $r):bool{return in_array($r,user()['roles']??[],true);}
function isAdmin():bool{return hasRole('admin');}
function requireRole(string ...$roles):array{foreach($roles as $r)if(hasRole($r))return requireLogin();throw new DomainException('Forbidden');}
function eventAllowed(int $eventId,string $permission='view'):bool{return $eventId===3&&in_array($permission,['view','operate'],true);}
function all(string $s,array $p=[]):array{
 global $uamTargetRoles,$ticketFixtureEnabled,$eventSelectionFixtureEnabled,$eventSelectionSql,$sessionListingFixtureEnabled,$sessionListingQuery,$sessionListingParams;
 if($sessionListingFixtureEnabled&&str_contains($s,'FROM events'))return [['id'=>3,'title'=>'Sample Event Title']];
 if($sessionListingFixtureEnabled&&str_contains($s,'FROM event_sessions s JOIN events e')){
  $sessionListingQuery=$s;$sessionListingParams=$p;
  return [['id'=>19,'event_id'=>3,'venue_id'=>7,'assigned_venue_id'=>7,'label'=>'Morning session','start_at'=>'2027-02-01 09:00:00','end_at'=>'2027-02-01 12:00:00','capacity'=>120,'status'=>'scheduled','event_title'=>'Sample Event Title','venue_name'=>'Main Hall']];
 }
 if($eventSelectionFixtureEnabled&&str_contains($s,'COALESCE(ds.next_event_date')){
  $eventSelectionSql=$s;
  return [[
   'id'=>3,'title'=>'Fixture event','status'=>'published','venue_name'=>'Fixture Hall','event_date'=>'2026-12-10 10:00:00',
   'booking_count'=>8,'success_count'=>7,'revenue'=>'420.00','issued_count'=>9,'ticket_type_count'=>3,'complimentary_count'=>2
  ]];
 }
 if(str_contains($s,'FROM staff_categories WHERE active=1'))return [['id'=>1,'name'=>'Test staff category','permissions_json'=>'[]','active'=>1]];
 if(str_contains($s,'SELECT role FROM user_roles WHERE user_id=? ORDER BY role'))return array_map(fn($role)=>['role'=>$role],$uamTargetRoles);
 if($ticketFixtureEnabled&&str_contains($s,'FROM event_sessions WHERE event_id=?'))return [['id'=>12,'label'=>'Fixture session','start_at'=>'2026-12-01 10:00:00','end_at'=>'2026-12-01 12:00:00','status'=>'scheduled']];
 if($ticketFixtureEnabled&&str_contains($s,"c.type='complimentary' AND c.status='active'"))return [['id'=>23,'name'=>'Fixture guest category','eligibility'=>'Guest list','quota'=>20,'issued_count'=>0,'session_id'=>12]];
 if(str_contains($s,'SELECT c.*,s.id session_id,s.label session_label,s.start_at,s.end_at FROM ticket_categories'))return [['id'=>23,'name'=>'Fixture Standard','eligibility'=>'','type'=>'paid','price'=>'45.00','quota'=>30,'status'=>'active','session_id'=>12,'session_label'=>'Fixture session','start_at'=>'2026-12-01 10:00:00','end_at'=>'2026-12-01 12:00:00']];
 if($ticketFixtureEnabled&&str_contains($s,"r.role='customer' WHERE u.status='active'"))return [['id'=>5,'full_name'=>'Eligible customer']];
 return [];
}
function one(string $s,array $p=[]):?array{
 global $ticketFixtureEnabled;
 if($ticketFixtureEnabled&&str_contains($s,'SELECT s.venue_id,e.venue_id assigned_venue_id'))return ['venue_id'=>1,'assigned_venue_id'=>1];
 if($ticketFixtureEnabled&&str_contains($s,'SELECT id,name,code,status,capacity,parent_id FROM venues WHERE id=?'))return ['id'=>1,'name'=>'Fixture Hall','code'=>'FH','status'=>'active','capacity'=>100,'parent_id'=>null];
 if(str_contains($s,'SELECT * FROM users WHERE id=?'))return ['id'=>2,'full_name'=>'Test account','email'=>'test@example.invalid','phone'=>'','status'=>'active','password_hash'=>'fixture','staff_id'=>'S-2','force_password_change'=>0];
 if(str_contains($s,'FROM events e JOIN venues v'))return ['id'=>3,'title'=>'Test event','description'=>'','status'=>'draft','venue_name'=>'Fixture Hall','event_date'=>'2026-12-10 10:00:00'];
 if(str_contains($s,'SELECT * FROM events WHERE id=?')||str_contains($s,'FROM events e WHERE e.id=?'))return ['id'=>3,'title'=>'Test event','description'=>'','status'=>'draft'];
 if(str_contains($s,'SELECT user_id FROM event_organisers WHERE event_id=? AND user_id=?'))return ['user_id'=>2];
 return null;
}
function scalar(string $s,array $p=[]):mixed{
 global $eventSelectionFixtureEnabled;
 if($eventSelectionFixtureEnabled&&str_contains($s,'SELECT COUNT(*) FROM events e'))return 1;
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
require_once dirname(__DIR__).'/app/list_sort.php';
foreach(['modules/Venue.php','modules/Session.php','modules/Category.php','modules/Scheduling.php','modules/StaffTask.php','modules/UserAccount.php','modules/Booking.php','modules/Support.php','modules/Event.php','features/RefundPolicy.php','features/Rewards.php','shared/Checkin.php'] as $file)require_once dirname(__DIR__).'/'.$file;
function verify(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
function renderTask(string $page,string $task,array $params=[]):string{$_GET=['page'=>$page,'task'=>$task]+$params;ob_start();layoutTop('Admin');match($page){'venue'=>venueView(),'session'=>sessionView(),'category'=>categoryView(),'schedule'=>scheduleView(),'staff_tasks'=>staffTaskView(),'uam'=>uamView('uam'),'booking'=>bookingView(),'support'=>supportView(),'events'=>eventView(),'policy'=>policyView(),'rewards'=>rewardsView(),'checkin'=>checkinView()};layoutBottom();return (string)ob_get_clean();}
function featureContent(string $html):string{
 if(!preg_match('~<div class="customer-workspace-content">(.*?)</div></div></div></main>~s',$html,$match))throw new RuntimeException('Admin workspace content was not rendered.');
 return $match[1];
}
$spec=[
 'venue'=>['list'=>[],'create'=>['create_venue'],'layouts'=>[],'layout_form'=>['create_layout'],'blocks'=>[],'block_form'=>['block']],
 'session'=>['list'=>['session_state'],'create'=>['session_create']], 'category'=>['list'=>[],'create'=>['category_create']], 'schedule'=>['list'=>[],'create'=>['shift_create']], 'staff_tasks'=>['list'=>[],'create'=>['staff_task_create']],
 'uam'=>['list'=>[],'create'=>['staff_create'],'permissions'=>['category_staff'],'roles'=>['role_add'],'assign'=>['assign_organiser'],'revoke'=>['revoke_organiser']],
 'booking'=>['list'=>[],'tickets'=>[],'payments'=>[],'complimentary'=>[]], 'events'=>['requests'=>[],'list'=>[]],
 'support'=>['list'=>[],'refunds'=>[],'create'=>['case_create']], 'policy'=>['list'=>[],'template'=>['policy_template'],'publish'=>['policy_publish']],
 'rewards'=>['loyalty'=>['reward_program'],'promotions'=>[],'promo_create'=>['promo_create'],'bundles'=>[],'bundle_create'=>['bundle_create']],
 'checkin'=>['scan'=>['checkin_scan','checkin_scan','checkin_manual'],'manual'=>['checkin_scan','checkin_scan','checkin_manual'],'history'=>[]]
];
foreach($spec as $page=>$tasks)foreach($tasks as $task=>$expected){
 $params=[];$uamTargetRoles=['customer'];
 if($page==='uam'){
  if($task==='permissions')$params=['create_category'=>'1'];
  elseif($task==='roles')$params=['selected_user'=>'2','selected_role'=>'organiser'];
  elseif($task==='assign')$params=['selected_user'=>'2','selected_event'=>'3'];
  elseif($task==='revoke'){$params=['selected_user'=>'2','selected_event'=>'3'];$uamTargetRoles=['organiser'];}
 }
 $html=renderTask($page,$task,$params);preg_match_all('/name="action" value="([^\"]+)"/',featureContent($html),$m);verify($m[1]===$expected,"$page/$task renders only its intended form(s)");verify(str_contains($html,'id="adminSidebar"')&&str_contains($html,'admin-workspace.css'),"$page/$task has administrator shell");
}
$sessionListingFixtureEnabled=true;
$sessionList=featureContent(renderTask('session','list',['session_event'=>'3','session_name'=>'Morning','session_status'=>'scheduled','session_from'=>'2027-02-01','session_to'=>'2027-02-01']));
verify(str_contains($sessionList,'Event Name</th>')&&str_contains($sessionList,'Session Name</th>')&&str_contains($sessionList,'Date</th>')&&str_contains($sessionList,'Time</th>')&&str_contains($sessionList,'Venue</th>')&&str_contains($sessionList,'Capacity</th>')&&str_contains($sessionList,'Status</th>')&&str_contains($sessionList,'Actions</th>'),'Session listing renders the eight separate columns');
verify(str_contains($sessionList,'name="session_event"')&&str_contains($sessionList,'name="session_name"')&&str_contains($sessionList,'name="session_status"')&&str_contains($sessionList,'name="session_from"')&&str_contains($sessionList,'name="session_to"'),'Session listing exposes all requested filters');
verify(str_contains($sessionList,'Update Status')&&str_contains($sessionList,'id="sessionStatusModal"')&&str_contains($sessionList,'name="status"')&&str_contains($sessionList,'name="reason"'),'Session listing exposes the status update modal');
verify(str_contains($sessionListingQuery,'e.id=?')&&str_contains($sessionListingQuery,'CAST(s.label AS CHAR)')&&str_contains($sessionListingQuery,'s.status=?')&&str_contains($sessionListingQuery,'s.start_at>=?')&&str_contains($sessionListingQuery,'s.start_at<?')&&$sessionListingParams===array_merge([3],array_fill(0,5,'Morning'),['scheduled','2027-02-01 00:00:00','2027-02-02 00:00:00']),'Session filters constrain the parameterized listing query');
verify(str_contains($sessionList,'class="event-session-label event-session-event">Sample Event Title</span><small class="event-session-id">Event ID: 3</small>')&&str_contains($sessionList,'Session ID: 19</small>')&&str_contains($sessionList,'Mon, 1 Feb 2027')&&str_contains($sessionList,'9:00 AM – 12:00 PM'),'Session rows display both record IDs and the formatted MYT schedule');
$sessionStatusCss=file_get_contents(dirname(__DIR__).'/assets/style.css');
foreach(['scheduled'=>['#DCFCE7','#166534','#86EFAC'],'cancelled'=>['#FEE2E2','#991B1B','#FCA5A5'],'postponed'=>['#FEF3C7','#92400E','#FCD34D'],'archived'=>['#E5E7EB','#374151','#D1D5DB']] as $statusName=>$colors){
 $badge=sessionStatusBadge(strtoupper($statusName));
 verify(str_contains($badge,'data-status="'.$statusName.'"')&&str_contains($badge,'class="session-status-dot"')&&str_contains($sessionStatusCss,'.session-status-badge[data-status="'.$statusName.'"]')&&str_contains($sessionStatusCss,'background:'.$colors[0].';color:'.$colors[1].';border-color:'.$colors[2]),'Session '.$statusName.' status has its case-insensitive color badge');
}
$unknownSessionStatus=sessionStatusBadge('in_review');
verify(str_contains($unknownSessionStatus,'data-status="in_review"')&&str_contains($sessionStatusCss,'session-status-badge{display:inline-flex')&&str_contains($sessionStatusCss,'border:1px solid #D1D5DB;border-radius:999px;background:#F3F4F6;color:#374151'),'Unknown session statuses use a readable neutral fallback');
verify(str_contains(sessionStatusControl(['id'=>19,'label'=>'Morning session','status'=>'scheduled']),sessionStatusBadge('scheduled')),'Event session detail controls display the matching status badge');
verify(str_contains($sessionList,'?page=session&amp;task=create&amp;edit=19')&&str_contains($sessionList,'name="action" value="session_delete"')&&str_contains($sessionList,'name="csrf"')&&str_contains($sessionList,'data-confirm='),'Session action menu preserves the Edit route, CSRF, and delete confirmation');
$sessionListPage=renderTask('session','list');
verify(str_contains($sessionListPage,'<h1>Event sessions</h1>')&&str_contains($sessionListPage,'class="btn btn-gold event-session-create-button" href="?page=session&amp;task=create"')&&!str_contains($sessionListPage,'class="admin-task-nav"'),'Session listing keeps its title and uses one gold create button instead of tabs');
$fixture['roles']=['organiser'];
$organiserSessions=renderTask('session','list',['event_id'=>'3']);
verify(!str_contains($organiserSessions,'session_delete')&&!str_contains($organiserSessions,'session-actions-menu'),'Organisers do not receive administrator session actions');
$fixture['roles']=['admin'];
$sessionListingFixtureEnabled=false;
$sessionCreatePage=renderTask('session','create');
verify(str_contains($sessionCreatePage,'<h1>Create session</h1>')&&str_contains($sessionCreatePage,'name="action" value="session_create"')&&str_contains($sessionCreatePage,'href="?page=session&amp;task=list"')&&str_contains($sessionCreatePage,'Cancel')&&!str_contains($sessionCreatePage,'class="admin-task-nav"'),'Create button destination keeps the existing form and provides a cancel route to the listing');
$_GET=['page'=>'session','event_id'=>'3'];verify(adminTaskCurrent('session')==='list','Session save redirect without a task resolves to the listing by default');
$loyalty=featureContent(renderTask('rewards','loyalty'));
verify(str_contains($loyalty,'Expiry controls and expiry-aware history require approval')&&!str_contains($loyalty,'name="points_expiry_days"'),'Loyalty expiry controls remain gated until schema approval');
$_GET=['page'=>'venue','edit'=>3];verify(adminTaskCurrent('venue')==='create','Legacy venue editing link');$_GET=['page'=>'venue','edit_layout'=>3];verify(adminTaskCurrent('venue')==='layout_form','Legacy layout editing link');$_GET=['page'=>'venue','prefill'=>'Mabul','floor'=>2];verify(adminTaskCurrent('venue')==='create','Floor directory add-venue link');$_GET=['page'=>'booking','task'=>['invalid']];verify(adminTaskCurrent('booking')==='list','Malformed task falls back');
$booking=featureContent(renderTask('booking','list',['event_id'=>'3']));
verify(substr_count($booking,'class="booking-management-tabs"')===1&&str_contains($booking,'>Bookings</a>')&&str_contains($booking,'>Payment transactions</a>')&&str_contains($booking,'>Issued tickets</a>')&&str_contains($booking,'>Ticket types</a>')&&str_contains($booking,'>Complimentary tickets</a>'),'Event details use one five-tab Booking Management navigation');
verify(!str_contains($booking,'admin-task-nav'),'Event details suppress duplicated global task tabs');
verify(str_contains($booking,'Event ID: #3')&&str_contains($booking,'Test event')&&str_contains($booking,'Fixture Hall')&&str_contains($booking,'10 Dec 2026'),'Shared event header displays event identity, date and venue');
verify(substr_count($booking,'Test event')===1&&str_contains($booking,'name="search"')&&str_contains($booking,'name="from"')&&str_contains($booking,'name="to"'),'Bookings tab avoids repeated event headings and retains search/date filters');
verify(str_contains($booking,'Session date')&&str_contains($booking,'Session time')&&str_contains($booking,'Booking status')&&str_contains($booking,'Payment date')&&str_contains($booking,'booking-management-table--bookings'),'Booking table separates session date/time and keeps compact table markup');
verify(str_contains(bookingManagementIdentity('Fixture booking','Booking ID',42),'Booking ID: #42')&&str_contains(bookingManagementIdentity('Fixture session','Session ID',19),'Session ID: #19'),'Record identity displays the supplied database ID under its reference');
$eventSelectionFixtureEnabled=true;
$bookingEventSelection=renderTask('booking','list',['event_search'=>'Fixture','event_status'=>'published','event_from'=>'2026-12-10','event_to'=>'2026-12-11','event_page'=>'1']);
verify(str_contains($bookingEventSelection,'<h1>Booking Management</h1>')&&str_contains($bookingEventSelection,'admin-event-grid')&&!str_contains(featureContent($bookingEventSelection),'>Payment transactions</a>'),'Unified event selection renders under the Booking Management heading without premature tabs');
verify(str_contains($bookingEventSelection,'es-booking-management')&&str_contains($bookingEventSelection,'assets/ticket-operations.js')&&!str_contains(featureContent($bookingEventSelection),'admin-task-nav'),'Booking Management styles and loading state are page-scoped without duplicate navigation');
verify(str_contains($bookingEventSelection,'Fixture event')&&str_contains($bookingEventSelection,'Event ID: #3')&&str_contains($bookingEventSelection,'Fixture Hall')&&str_contains($bookingEventSelection,'Successful payments')&&str_contains($bookingEventSelection,'Issued tickets')&&str_contains($bookingEventSelection,'Revenue recorded')&&str_contains($bookingEventSelection,'More details'),'Event cards display event identity and all requested booking/payment/ticket/revenue metrics');
verify(str_contains($bookingEventSelection,'<dd>8</dd>')&&str_contains($bookingEventSelection,'<dd>7</dd>')&&str_contains($bookingEventSelection,'<dd>9</dd>')&&str_contains($bookingEventSelection,'RM 420.00'),'Event card statistics use the existing aggregate query values');
verify(str_contains($bookingEventSelection,'href="?page=booking&amp;task=list&amp;event_id=3'),'More details opens the default Bookings tab');
verify(str_contains($eventSelectionSql,'LIMIT 9 OFFSET 0')&&str_contains($bookingEventSelection,'name="event_search"')&&str_contains($bookingEventSelection,'name="event_status"')&&str_contains($bookingEventSelection,'name="event_from"')&&str_contains($bookingEventSelection,'name="event_to"'),'Event selection keeps search and date/status filters with nine-item server pagination');
verify(str_contains($eventSelectionSql,"ORDER BY CASE WHEN e.status='published' AND ds.next_event_date IS NOT NULL THEN 0 ELSE 1 END"),'Upcoming published events are prioritized without excluding historical or unpublished events');
verify(str_contains($eventSelectionSql,"pay.status='success'")&&str_contains($eventSelectionSql,"rf.status='completed'")&&str_contains($eventSelectionSql,'p.gross_revenue,0)-COALESCE(r.refunded_amount,0)')&&!str_contains($eventSelectionSql,'refund_pending'),'Event revenue includes verified payments less completed refunds without counting pending refunds');
verify(str_contains($bookingEventSelection,'event_search=Fixture&amp;event_status=published&amp;event_from=2026-12-10&amp;event_to=2026-12-11&amp;event_page=1'),'More details preserves event-selection filters for return navigation');
$ticketEventSelection=renderTask('booking','tickets');
verify(str_contains($ticketEventSelection,'<h1>Booking Management</h1>')&&str_contains($ticketEventSelection,'Total bookings')&&str_contains($ticketEventSelection,'Successful payments')&&str_contains($ticketEventSelection,'Issued tickets')&&str_contains($ticketEventSelection,'Revenue recorded')&&!str_contains(featureContent($ticketEventSelection),'>Ticket types</a>'),'Legacy ticket selection route uses the unified event cards');
$eventSelectionFixtureEnabled=false;
$payments=featureContent(renderTask('booking','payments',['event_id'=>'3']));
verify(substr_count($payments,'class="booking-management-tabs"')===1&&str_contains($payments,'>Bookings</a>')&&str_contains($payments,'>Payment transactions</a>'),'Payment transaction direct link preserves the unified tabs');
verify(str_contains($payments,'Transaction reference')&&str_contains($payments,'Booking reference')&&str_contains($payments,'Payment method')&&str_contains($payments,'Payment status')&&str_contains($payments,'Transaction date'),'Payment Transactions tab keeps its required transaction data columns');
$eventTickets=featureContent(renderTask('booking','tickets',['event_id'=>'3']));
verify(substr_count($eventTickets,'class="booking-management-tabs"')===1&&str_contains($eventTickets,'>Issued tickets</a>')&&str_contains($eventTickets,'>Ticket types</a>')&&str_contains($eventTickets,'>Complimentary tickets</a>'),'Issued tickets route uses the unified tabs');
verify(str_contains($eventTickets,'Ticket ID')&&str_contains($eventTickets,'Ticket reference')&&str_contains($eventTickets,'Booking reference')&&str_contains($eventTickets,'Ticket status')&&str_contains($eventTickets,'value="refunded"')&&str_contains($eventTickets,'Session date')&&str_contains($eventTickets,'Session time'),'Issued Tickets preserves independent statuses and distinct session date/time');
$category=featureContent(renderTask('category','list',['event_id'=>'3']));
verify(substr_count($category,'class="booking-management-tabs"')===1&&str_contains($category,'>Issued tickets</a>')&&str_contains($category,'>Ticket types</a>')&&str_contains($category,'>Complimentary tickets</a>'),'Ticket types route uses the unified tabs');
verify(str_contains($category,'name="page" value="category"')&&str_contains($category,'name="ticket_type_session"')&&str_contains($category,'name="ticket_type_from"')&&str_contains($category,'name="ticket_type_to"')&&str_contains($category,'Session date')&&str_contains($category,'Session time')&&str_contains($category,'Category ID: #23')&&str_contains($category,'Session ID: #12'),'Ticket type filters and actual category/session IDs stay in the Ticket types tab');
verify(str_contains($category,'booking-management-actions-menu')&&str_contains($category,'task=create&amp;event_id=3&amp;edit=23')&&str_contains($category,'name="action" value="category_delete"'),'Administrators retain compact Edit and Delete/archive ticket type actions');
$fixture['roles']=['organiser'];
$organiserCategory=featureContent(renderTask('category','list',['event_id'=>'3']));
verify(!str_contains($organiserCategory,'booking-management-actions-menu')&&!str_contains($organiserCategory,'category_delete'),'Organisers do not receive administrator ticket type actions');
$fixture['roles']=['admin'];
$selectedTickets=renderTask('booking','tickets',['event_id'=>'3','event_search'=>'Fixture','event_status'=>'published','event_from'=>'2026-12-10','event_to'=>'2026-12-11','event_page'=>'1']);
verify(str_contains($selectedTickets,'event_id=3')&&str_contains($selectedTickets,'No ticket records')&&str_contains($selectedTickets,'Back to events')&&str_contains($selectedTickets,'event_search=Fixture&amp;event_status=published'),'Selected event renders scoped tickets and returns to the filtered event list');
$selectedTypes=featureContent(renderTask('category','list',['event_id'=>'3']));
verify(str_contains($selectedTypes,'name="ticket_type_search"')&&str_contains($selectedTypes,'name="ticket_type_session"')&&str_contains($selectedTypes,'name="ticket_type_kind"'),'Ticket types provide scoped search and filters');
$ticketFixtureEnabled=true;
$selectedComplimentary=renderTask('booking','complimentary',['event_id'=>'3','comp_session'=>'12']);
$ticketFixtureEnabled=false;
verify(str_contains($selectedComplimentary,'option value="23"')&&str_contains($selectedComplimentary,'Fixture guest category')&&str_contains($selectedComplimentary,'Eligible customer'),'Complimentary options load after dependent session selection');
verify(str_contains($selectedComplimentary,'Reserved capacity')&&str_contains($selectedComplimentary,'Issued complimentary tickets')&&str_contains($selectedComplimentary,'Available to issue')&&str_contains($selectedComplimentary,'>20</td>')&&str_contains($selectedComplimentary,'>0</td>')&&str_contains($selectedComplimentary,'>4</td>'),'Complimentary allocation distinguishes reserved, issued and currently available capacity');
$admission=featureContent(renderTask('checkin','scan'));
verify(str_contains($admission,'>Admission control</a>')&&str_contains($admission,'>Admission history</a>'),'Admission history remains an internal Admission control tab');
$admissionHistory=renderTask('checkin','history');
verify(str_contains(featureContent($admissionHistory),'>Admission history</a>')&&str_contains($admissionHistory,'>Admission control</a>')&&!str_contains($admissionHistory,'href="?page=checkin&amp;task=history">Admission history</a>'),'Admission history remains an internal tab while Admission control is the sidebar destination');
foreach(['en','ms','zh-CN','zh-TW'] as $locale){
 $_SESSION['locale']=$locale;
 foreach(['Booking Management','Bookings','Issued tickets','Revenue recorded','More details','Back to events'] as $label)verify(bookingManagementText($label)!==$label||$locale==='en','Booking Management copy remains available in '.$locale.': '.$label);
}
$_SESSION['locale']='en';
$fixture=['id'=>7,'full_name'=>'Customer','roles'=>['customer']];$_SESSION['login_portal']='customer';$_GET=['page'=>'booking','task'=>'payments'];verify(!adminTaskEnabled(),'Customer does not enter admin workspace');try{adminTaskRecordList('payments');throw new RuntimeException('Customer access was allowed');}catch(DomainException){verify(true,'Payment record view rejects customer');}
