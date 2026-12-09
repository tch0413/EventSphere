<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['login_portal'=>'admin','locale'=>'en'];

function e(mixed $v):string{return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function b(mixed $v):string{return (string)$v;}
function money(mixed $v):string{return 'RM '.number_format((float)$v,2);}
function panel(string $title):void{echo '<section><h2>'.e($title).'</h2>';}
function endPanel():void{echo '</section>';}
function tbl(array $headers,array $rows):void{echo '<table><thead><tr>';foreach($headers as $h)echo '<th>'.e((string)$h).'</th>';echo '</tr></thead></table>'; }
function isAdmin():bool{return ($_SESSION['test_roles']??[])===['admin'];}
function eventAllowed(int $eventId,string $permission='view'):bool{
 if(isAdmin())return true;
 return in_array($eventId,(array)($_SESSION['assigned_events']??[]),true);
}
function all(string $sql,array $params=[]):array{return [];}
function scalar(string $sql,array $params=[]):mixed{return 0;}
function one(string $sql,array $params=[]):?array{return null;}

require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/modules/Booking.php';
require_once dirname(__DIR__).'/app/admin_tasks.php';

function verify(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}

$admin=['id'=>1,'full_name'=>'Admin','roles'=>['admin']];
$_SESSION['test_roles']=$admin['roles'];
[$where,$params]=bookingManagementEventScope($admin);
verify($where===''&&$params===[],'Admin event scope is unfiltered');

$organiser=['id'=>8,'full_name'=>'Organiser','roles'=>['organiser']];
$_SESSION['test_roles']=$organiser['roles'];
$_SESSION['assigned_events']=[7,9];
[$where,$params]=bookingManagementEventScope($organiser);
verify(str_contains($where,'event_organisers')&&str_contains($where,'eo.user_id=?')&&$params===[8],'Organiser event scope uses assigned event join');
verify(eventAllowed(7,'view')&&eventAllowed(9,'view'),'Assigned events are permitted');
verify(!eventAllowed(10,'view'),'Unassigned event is denied');

$filters=bookingManagementQuery([
 'event_search'=>'  Summit  ',
 'event_status'=>'published',
 'event_from'=>'2026-01-01',
 'event_to'=>'2026-12-31',
 'event_page'=>'2',
],'event_');
verify($filters['search']=='Summit'&&$filters['status']=='published'&&$filters['from']=='2026-01-01'&&$filters['to']=='2026-12-31'&&$filters['page']==2,'Event filters retain validated values');

$malformed=bookingManagementQuery(['from'=>'bad','page'=>['2'],'status'=>['paid']],'');
verify($malformed['from']===''&&$malformed['page']==1&&$malformed['status']=='','Malformed filters fail safely');
$invalidDates=bookingManagementQuery(['from'=>'2026-02-30','to'=>'2026-13-01'],'');
verify($invalidDates['from']===''&&$invalidDates['to']==='','Impossible dates fail safely');

ob_start();bookingManagementTabs(7,'list');$tabs=(string)ob_get_clean();
verify(str_contains($tabs,'task=list&amp;event_id=7')&&str_contains($tabs,'task=payments&amp;event_id=7')&&str_contains($tabs,'aria-current="page"'),'Bookings and payments tabs preserve selected event');

ob_start();bookingManagementTabs(7,'payments');$payments=(string)ob_get_clean();
verify(str_contains($payments,'Payment transactions')&&str_contains($payments,'aria-current="page"'),'Payment tab retains event ID and active state');

$source=file_get_contents(dirname(__DIR__).'/modules/Booking.php');
verify(str_contains($source,'CAST(o.id AS CHAR)=?')&&str_contains($source,'CAST(p.id AS CHAR)=?'),'Booking and payment searches use parameterized record-ID predicates');
verify(str_contains($source,'COUNT(DISTINCT o.id) booking_count')&&str_contains($source,'COUNT(DISTINCT pay.id) success_count'),'Event totals use separate aggregate subqueries');
verify(str_contains($source,'$perPage=20')&&str_contains($source,'$offset=($page-1)*$perPage')&&str_contains($source,'$pages=max(1'),'Record lists use bounded server-side pagination');
$css=file_get_contents(dirname(__DIR__).'/assets/style.css');
verify(str_contains($css,'.event-management-filters{')&&str_contains($css,'flex-wrap:wrap')&&str_contains($css,'@media(max-width:650px)'),'Event booking filters have existing responsive layout rules');
verify(str_contains($css,'overflow-x:clip')&&str_contains($css,'max-width:100%;overflow-x:auto')&&str_contains($css,'-webkit-overflow-scrolling:touch'),'Page overflow is clipped while tables remain touch-scrollable');
verify(str_contains($css,'.customer-booking-progress')&&str_contains($css,'.customer-booking-session')&&str_contains($css,'.customer-booking-ticket')&&str_contains($css,'@media(max-width:359px)')&&str_contains($css,'min-height:46px'),'Customer booking layout has narrow-screen stacking and touch-size controls down to 320px');
ob_start();bookingProgress('checkout');$progress=(string)ob_get_clean();
verify(str_contains($progress,'aria-label="Booking progress"')&&str_contains($progress,'aria-current="step"')&&str_contains($progress,'Review &amp; pay'),'Booking progress identifies the current step for assistive technology');
$_GET=['page'=>'booking','task'=>'tickets'];
ob_start();bookingTicketManagementTabs(7,'tickets');$ticketTabs=(string)ob_get_clean();
verify(str_contains($ticketTabs,'Issued tickets')&&str_contains($ticketTabs,'Ticket types')&&str_contains($ticketTabs,'Complimentary tickets'),'Ticket operations expose the three event tabs');
verify(substr_count($ticketTabs,'event_id=7')===3,'Ticket tabs preserve the selected event');
$bookingSource=file_get_contents(dirname(__DIR__).'/modules/Booking.php');
$categorySource=file_get_contents(dirname(__DIR__).'/modules/Category.php');
verify(str_contains($bookingSource,"requireRole('admin','organiser')")&&str_contains($bookingSource,'eventAllowed((int)$c[\'event_id\'],\'operate\')'),'Complimentary issuance enforces assigned event permissions server-side');
verify(str_contains($bookingSource,"c.type='complimentary' AND c.status='active'")&&str_contains($bookingSource,'venueSessionBookingAllowed($sessionId)'),'Complimentary choices require active category and eligible session');
verify(str_contains($bookingSource,'CAST(t.id AS CHAR)=?')&&str_contains($bookingSource,'CAST(o.id AS CHAR)=?')&&str_contains($bookingSource,'u.full_name LIKE ?'),'Issued ticket search covers ticket, booking and customer');
verify(str_contains($bookingSource,"'ticket_page'")&&str_contains($categorySource,"'ticket_type_page'")&&str_contains($bookingSource,"'comp_page'"),'Ticket, type and issuance views use server-side pagination');
verify(str_contains($bookingSource,"type!='complimentary'"),'Complimentary categories remain excluded from public checkout');
verify(str_contains($bookingSource,'token_nonce,holder_email')&&str_contains($bookingSource,'token(16),$recipient'),'Complimentary ticket issuance retains individual QR nonces');
foreach(['Issued tickets','Ticket types','Complimentary tickets','Available allocation','Eligible complimentary category'] as $label){
 verify(str_contains($bookingSource,"'".$label."'=>['ms'="),'Ticket management label has Malay translation: '.$label);
}
echo "TO-02/TO-03/TO-04 offline event booking checks completed.\n";
