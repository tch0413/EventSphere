<?php
declare(strict_types=1);
/** Offline check: customer links have one consistent navigation home. */
$_SESSION=['login_portal'=>'customer','locale'=>'en'];
$fixtureUser=['id'=>7,'full_name'=>'Test Customer','roles'=>['customer']];
function user(): ?array {global $fixtureUser;return $fixtureUser;}
function hasRole(string $role): bool {global $fixtureUser;return $fixtureUser!==null && in_array($role,$fixtureUser['roles'],true);}
function isAdmin(): bool {return hasRole('admin');}
require_once dirname(__DIR__).'/app/core.php';
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/layout.php';
require_once dirname(__DIR__).'/modules/EventCategory.php';
function staffPermissions(?array $u=null): array {return $u['permissions']??[];}
function navAssert(bool $ok,string $label): void {
 if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}
 echo "PASS $label\n";
}
function countNavigationLink(string $html,string $page): int {
 return substr_count($html,'href="?page='.$page.'"');
}
$expectedSidebar=['dashboard','customer_events','customer_bookings','customer_tickets','floor','customer_favorites','customer_rewards','customer_recommendations','support'];
$expectedAccount=['account','logout'];
$sidebarKeys=[];foreach(customerSidebarSections() as $entries)foreach($entries as $entry)$sidebarKeys[]=$entry[0];
$accountKeys=array_column(customerAccountLinks(),0);
navAssert($sidebarKeys===$expectedSidebar,'Sidebar contains the nine intended customer destinations');
navAssert($accountKeys===$expectedAccount,'Profile dropdown contains the two intended personal destinations');
navAssert(count(array_unique(array_merge($sidebarKeys,$accountKeys)))===11,'Sidebar and profile dropdown have no overlapping destinations');
foreach(['dashboard','customer_events','account','floor'] as $page){
 $_GET=['page'=>$page];
 ob_start();layoutTop('Customer test');layoutBottom();$html=(string)ob_get_clean();
 navAssert(substr_count($html,'class="site-header"')===1 && substr_count($html,'id="userMenu"')===1,'Exactly one site header and profile menu on '.$page);
 navAssert(!str_contains($html,'class="dropdown-item" href="?page=floor"'),'Floor directory is absent from account menu on '.$page);
 navAssert(str_contains($html,'data-es-tooltip="Notifications"')&&!str_contains($html,'href="?page=mfa"'),'Notification bell only; MFA moved to security tab on '.$page);
 navAssert(str_contains($html,'data-hover-account-menu'),'Existing hover/click account dropdown retained on '.$page);
 navAssert(str_contains($html,'data-es-no-tooltip')&&!str_contains($html,'data-es-tooltip="My Account"'),'Profile tooltip suppressed on '.$page);
 navAssert(!str_contains($html,'href="?page=events"'),'Customer cannot navigate to event applications on '.$page);
 foreach(array_merge($expectedSidebar,$expectedAccount,['notifications']) as $key){
  if($key==='logout')navAssert(substr_count($html,'name="action" value="logout"')===1&&!str_contains($html,'href="?page=logout"'),'Exactly one POST logout action on '.$page);
  else navAssert(countNavigationLink($html,$key)===1,'Exactly one navigation link to '.$key.' on '.$page);
 }
 navAssert(!str_contains($html,'id="spaceNavigation"'), 'No redundant My space dropdown on '.$page);
 navAssert(!str_contains($html,'class="navbar-toggler"'),'No empty mobile navbar toggle on '.$page);
}
foreach(['en','ms','zh-CN','zh-TW'] as $locale){
 $_SESSION['locale']=$locale;$_GET=['page'=>'dashboard'];
 ob_start();layoutTop('Customer test');layoutBottom();$translated=(string)ob_get_clean();
 $label=e(tr('My Account'));
 navAssert(str_contains($translated,'>'.$label.'</a>'),'Account menu translated for '.$locale);
 navAssert(countNavigationLink($translated,'floor')===1,'Floor directory link remains unique for '.$locale);
}
$_SESSION['locale']='en';
$fixtureUser=null;$_GET=['page'=>'home'];
ob_start();layoutTop('Home');layoutBottom();$guest=(string)ob_get_clean();
navAssert(countNavigationLink($guest,'floor')===1,'Floor directory remains publicly reachable');
navAssert(countNavigationLink($guest,'home')===2,'Guest brand and Explore events links retained');
$fixtureUser=['id'=>1,'full_name'=>'Test Admin','roles'=>['admin']];$_SESSION['login_portal']='admin';$_GET=['page'=>'uam'];
ob_start();layoutTop('Users');layoutBottom();$admin=(string)ob_get_clean();
navAssert(str_contains($admin,'id="adminSidebar"') && str_contains($admin,'href="?page=uam&amp;account_type=staff&amp;task=list"'),'Admin management navigation moved to the sidebar');
navAssert(countNavigationLink($admin,'floor')===1,'Non-customer floor directory navigation preserved');
navAssert(substr_count($admin,'href="?page=event_category&amp;task=list"')===1,'Admin sees event categories once');
navAssert(substr_count($admin,'href="?page=booking&amp;task=list"')===1&&str_contains($admin,'Booking Management')&&str_contains($admin,'>Bookings</a>')&&!str_contains($admin,'Event tickets'),'Booking Management exposes one Bookings destination');
navAssert(substr_count($admin,'href="?page=booking&amp;task=tickets"')===0&&substr_count($admin,'href="?page=category&amp;task=list"')===0,'Ticket type and issued-ticket routes are not duplicated in the sidebar');
$fixtureUser=['id'=>2,'full_name'=>'Operations','roles'=>['staff'],'permissions'=>['operate']];$_SESSION['login_portal']='staff';$_GET=['page'=>'dashboard'];
ob_start();layoutTop('Staff');layoutBottom();$staff=(string)ob_get_clean();
navAssert(countNavigationLink($staff,'event_category')===1,'Operations staff see event categories');
$fixtureUser['permissions']=['checkin'];ob_start();layoutTop('Staff');layoutBottom();$staff=(string)ob_get_clean();
navAssert(countNavigationLink($staff,'event_category')===0,'Other staff do not see event categories');
echo "PASS Customer navigation cleanup smoke test complete.\n";
