<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit('CLI only.');
/** Database-free customer portal renderer and role/scope smoke tests. */
if(!defined('APP_NAME'))define('APP_NAME','EventSphere');
$testUser=['id'=>17,'full_name'=>'Alex Tan','email'=>'alex@example.test','roles'=>['customer']];
$queries=[];
function requireRole(string ...$roles): array {global $testUser;if(!in_array('customer',$roles,true)||!in_array('customer',$testUser['roles'],true))throw new DomainException('Access denied');return $testUser;}
function e(mixed $x): string {return htmlspecialchars((string)($x??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $x): string {return $x;}
function mbSafe(string $v,int $n): string {return substr($v,0,$n);}
function url(string $page,array $params=[]): string {return '?'.http_build_query(['page'=>$page]+$params);}
function b(string $v): string {return e($v);}
function secret():string{return 'offline-fixture-key-only';}
function startForm(string $action,array $hidden=[]):void{echo '<form data-action="'.e($action).'">';}
function field(string $key,string $label,string $type='text',mixed $value='',string $extra=''):void{echo '<input name="'.e($key).'">';}
function endForm(string $label='Save'):void{echo '</form>';}
function cents(mixed $v): int {return (int)round((float)$v*100);}
function money(mixed $v): string {return 'RM '.number_format((float)$v,2);}
function eventText(int $id,string $title,string $desc): array {return [$title,$desc];}
function postButton(string $action,string $label,string $css='',array $extra=[]): string {return '<button class="'.e($css).'" data-action="'.e($action).'">'.e($label).'</button>';}
function panel(string $title): void {echo '<section><h2>'.e($title).'</h2>';}
function endPanel(): void {echo '</section>';}
function tbl(array $headers,array $rows): void {echo '<table><thead>'.implode('',array_map(fn($h)=>'<th>'.e($h).'</th>',$headers)).'</thead>';foreach($rows as $row)echo '<tr>'.implode('',array_map(fn($cell)=>'<td>'.$cell.'</td>',$row)).'</tr>';echo '</table>';}
function scalar(string $sql,array $params=[]): mixed {global $queries;$queries[]=[$sql,$params];return str_contains($sql,'SUM(points_delta)')?55:2;}
function one(string $sql,array $params=[]):?array {
 global $queries;$queries[]=[$sql,$params];
 if(str_contains($sql,"p.status='success'")&&$params===[14,17])return ['id'=>14,'booking_ref'=>'T4Y-0001','payment_id'=>88,'method'=>'fpx','provider'=>'maybank','amount'=>'30.00','subtotal'=>'32.00','discount_total'=>'2.00','fee_total'=>'0.00','payment_at'=>'2026-12-10 10:00:00','title'=>'Demo Showcase','start_at'=>date('Y-m-d H:i:s',time()+86400),'venue_name'=>'Demo Hall'];
 if(str_contains($sql,'FROM venues WHERE id=?'))return ['id'=>$params[0],'name'=>'Demo Hall','code'=>'DEMO','status'=>'active','capacity'=>100,'parent_id'=>null];
 return null;
}
function all(string $sql,array $params=[]): array {
 global $queries;$queries[]=[$sql,$params];
 if(str_contains($sql,'SELECT e.id,e.title,e.description'))return [[
  'id'=>4,'title'=>'Demo Sabah Technology Showcase (fictional)','description'=>'Student technology exhibits',
  'category_tag'=>'Technology','event_category_id'=>7,'event_category_icon'=>'education','event_category_image'=>'image/png','venue_id'=>3,'venue_name'=>'Demo Hall','next_session'=>date('Y-m-d H:i:s',time()+21*86400),'starting_price'=>'15.00','highest_price'=>'30.00','category_names'=>'Student, Standard', 'venue_level'=>2
 ]];
 if(str_contains($sql,'SELECT event_id FROM favorites'))return [['event_id'=>4]];
 if(str_contains($sql,'SELECT o.id,o.booking_ref'))return [[
  'id'=>14,'booking_ref'=>'T4Y-0001','status'=>'paid','grand_total'=>'30.00','start_at'=>'2026-12-16 10:00:00','title'=>'Demo Sabah Technology Showcase (fictional)'
 ]];
 if(str_contains($sql,'SELECT DISTINCT o.id AS order_id'))return [['order_id'=>14]];
 if(str_contains($sql,'SELECT t.*,c.name AS category_name'))return [ticketFixture(1),ticketFixture(2)];
 if(str_contains($sql,'SELECT points_delta'))return [['points_delta'=>55,'entry_type'=>'earn','created_at'=>'2026-11-23 10:00:00']];
 return [];
}
function ticketFixture(int $id):array{return ['id'=>$id,'ticket_code'=>'TK-TEST-0'.$id,'token_nonce'=>str_repeat(dechex($id),32),'holder_email'=>'alex@example.test','status'=>'valid','checked_in_at'=>null,'order_status'=>'paid','order_id'=>14,'booking_ref'=>'T4Y-0001','category_name'=>'Standard','event_status'=>'published','session_status'=>'scheduled','session_label'=>'Morning','start_at'=>date('Y-m-d H:i:s',time()+86400),'end_at'=>date('Y-m-d H:i:s',time()+90000),'title'=>'Demo Sabah Technology Showcase (fictional)','venue_name'=>'Demo Hall','paid_amount'=>'15.00'];}
function recommendationView(array $u): void {echo '<p>Recommendation settings for '.e($u['id']).'</p>';}
require_once dirname(__DIR__).'/app/domain.php';
require_once dirname(__DIR__).'/modules/Booking.php';
require_once dirname(__DIR__).'/shared/CustomerPortal.php';
require_once dirname(__DIR__).'/modules/EventCategory.php';
function check(bool $condition,string $message): void {if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);}echo "PASS: $message\n";}
ob_start();customerPortalView('dashboard');$html=ob_get_clean();
check(str_contains($html,'Demo Sabah Technology Showcase'), 'A customer dashboard displays published SICC events first');
check(str_contains($html,'customer-searchbox') && str_contains($html,'customer-event-grid'),'Event search and responsive cards are rendered');
check(str_contains($html,'Upcoming bookings') && str_contains($html,'Valid tickets'),'Booking/ticket quick stats render');
check(str_contains($html,'Book now') && str_contains($html,'View details') && str_contains($html,'RM 15.00') && str_contains($html,'RM 30.00') && str_contains($html,'Student, Standard'),'Enhanced card shows prices, categories and working navigation links');
check(str_contains($html,'page=event_category_image&amp;id=7'),'Event category visual rendered without changing ticket categories');
$queries=[];ob_start();customerPortalView('customer_tickets');$tickets=ob_get_clean();
check(str_contains($tickets,'TK-TEST-01')&&str_contains($tickets,'TK-TEST-02'),'Ticket wallet renders two separate ticket records');
check(substr_count($tickets,'data-admission-qr=')===1&&str_contains($tickets,e(bookingAdmissionPayload(14,'T4Y-0001')))&&!str_contains($tickets,e(ticketPayload(ticketFixture(1)))),'One signed booking QR, no individual QR payload');
check(str_contains($tickets,'<details class="es-booking-ticket-details" data-booking-tickets>')&&str_contains($tickets,'document=admission&amp;order_id=14'),'Booking QR is collapsed by default and printable by order');
check(substr_count($tickets,'RCP-88')===1&&str_contains($tickets,'RM 30.00')&&str_contains($tickets,'document=receipt'),'One original payment receipt per booking');
check(customerTicketReceipt($testUser,99)===null,'Receipt is restricted to the purchaser and successful payment');
foreach([['status'=>'refunded'],['status'=>'refund_pending'],['status'=>'void'],['checked_in_at'=>'2026-12-10 10:00:00'],['event_status'=>'cancelled'],['session_status'=>'postponed'],['end_at'=>'2000-01-01 00:00:00']] as $change){$t=array_replace(ticketFixture(1),$change);ob_start();customerBookingTicketCard([$t],$testUser,true);$invalid=ob_get_clean();check(!str_contains($invalid,'data-admission-qr=')&&str_contains($invalid,'Admission is unavailable'),'Unavailable ticket does not render an admission QR: '.json_encode($change));}
check(count(array_filter($queries,fn($r)=>str_contains($r[0],'o.user_id=?')&&str_contains($r[0],'LOWER(t.holder_email)=LOWER(?)')&&$r[1]===[17,'alex@example.test',14,0]))===1,'Ticket list enforces purchaser and current holder scopes');
$queries=[];ob_start();customerPortalView('customer_bookings');$bookings=ob_get_clean();
check(str_contains($bookings,'T4Y-0001') && count(array_filter($queries,fn($r)=>str_contains($r[0],'o.user_id=?')&&$r[1]===[17]))===1,'Booking history is restricted to current customer');
$_GET=['booking_search'=>'T4Y-0001','booking_status'=>'paid'];$queries=[];ob_start();customerPortalView('customer_bookings');$filtered=ob_get_clean();
check(str_contains($filtered,'booking_search')&&str_contains($filtered,'booking_status')&&count(array_filter($queries,fn($r)=>str_contains($r[0],'o.user_id=?')&&$r[1]===[17,'T4Y-0001','T4Y-0001','paid']))===1,'Booking filters are parameterized and retain customer scope');
$_GET=[];
ob_start();customerPortalView('customer_rewards');$rewards=ob_get_clean();
check(str_contains($rewards,'55'),'Rewards balance and ledger render');
check(str_contains($rewards,'10% of eligible ticket subtotal')&&str_contains($rewards,'loyalty schema proposal'),'Rewards balance explains redemption limits and pending expiry support');
check(str_contains($rewards,'customer-points-change is-positive')&&str_contains($rewards,'+55'),'Points activity distinguishes positive earned points');
$testUser['roles']=['staff'];
try{customerPortalView('customer_bookings');check(false,'Staff must not view customer portal');}catch(DomainException){check(true,'Role checks block non-customer portal access');}

check(str_contains($tickets,'page=support&amp;ticket_id=1')&&str_contains($tickets,'page=support&amp;ticket_id=2'),'Each wallet ticket links to its own refund preview');

$testUser['roles']=['customer'];
$pending=array_replace(ticketFixture(1),['status'=>'refund_pending']);
ob_start();customerBookingTicketCard([$pending,ticketFixture(2)],$testUser);$mixed=ob_get_clean();
check(substr_count($mixed,'data-admission-qr=')===1&&str_contains($mixed,'<dt>Remaining admissions</dt><dd>1</dd>'),'A pending refund leaves the sibling ticket eligible under the shared QR');
check(str_contains($mixed,'ticket_id=1">View refund status')&&str_contains($mixed,'ticket_id=2">Request refund'),'Pending and valid tickets have separate refund actions');
$refunded=array_replace(ticketFixture(2),['status'=>'refunded']);
ob_start();customerBookingTicketCard([$pending,$refunded],$testUser);$none=ob_get_clean();
check(!str_contains($none,'data-admission-qr=')&&substr_count($none,'View refund status')===2,'All unavailable tickets remove the shared QR while retaining refund status links');
