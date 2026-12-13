<?php
declare(strict_types=1);
require_once __DIR__.'/admin_tasks.php';
require_once __DIR__.'/uam_forms.php';
require_once __DIR__.'/experience_ui.php';
require_once __DIR__.'/role_workspace.php';
require_once __DIR__.'/global_background.php';

/** Escape a top-nav link and mark its current page for accessibility. */
function topNavLink(string $key, string $label, string $page, string $classes='nav-link'): string {
 if($key==='logout')return postButton('logout',$label,$classes);
 return '<a class="'.e($classes).($page===$key?' active':'').'" href="'.e(url($key)).'"'.($page===$key?' aria-current="page"':'').'>'.e(tr($label)).'</a>';
}
function navDropdown(string $name, array $links, string $page, string $id): string {
 $inside='';$active=false;
 foreach($links as $key=>$label){$active=$active||$page===$key;$inside.='<li>'.topNavLink($key,$label,$page,'dropdown-item').'</li>';}
 return '<div class="nav-item dropdown"><button class="nav-link dropdown-toggle'.($active?' active':'').'" type="button" id="'.e($id).'" data-bs-toggle="dropdown" aria-expanded="false">'.e(tr($name)).'</button><ul class="dropdown-menu dropdown-menu-end" aria-labelledby="'.e($id).'">'.$inside.'</ul></div>';
}
/** Customer shell is shown only to a customer signed in via the customer portal. */
function customerWorkspaceActive(?array $u,string $page): bool {
 if(!$u || !in_array('customer',$u['roles'],true))return false;
 if(($_SESSION['login_portal']??'customer')!=='customer')return false;
 return in_array($page,['dashboard','customer_events','customer_bookings','customer_tickets',
  'customer_favorites','customer_rewards','customer_recommendations','rewards','booking','support',
  'notifications','account','mfa','events','floor','home','event_details'],true);
}
/** Distinct customer sidebar destinations, grouped for navigation. */
function customerSidebarSections(): array {
 return [
  'MAIN MENU'=>[['dashboard','Overview','grid'],['customer_events','Explore events','calendar'],['customer_bookings','My bookings','document'],['customer_tickets','My tickets','ticket'],['floor','Floor directory','map-pin']],
  'MY EXPERIENCE'=>[['customer_favorites','Saved events','heart'],['customer_rewards','Rewards','gift'],['customer_recommendations','Recommendations','chart']],
  'ACCOUNT & HELP'=>[['support','Help & refunds','message']]
 ];
}
/** Personal destinations are exposed once, in the customer account menu. */
function customerAccountLinks(): array {
 return [
  ['account','My Account'],['logout','Sign out']
 ];
}
function customerSidebar(string $page,array $u): void {
 $name=trim((string)$u['full_name']);$initial=function_exists('mb_substr')?mb_substr($name,0,1):substr($name,0,1);
 echo '<div class="customer-mobile-menu"><button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#customerSidebar" aria-controls="customerSidebar" aria-expanded="false">☰ '.e(tr('Customer menu')).'</button></div>';
 echo '<aside class="customer-sidebar collapse" id="customerSidebar" aria-label="'.e(tr('Customer navigation')).'"><div class="customer-side-logo"><span class="customer-side-emblem" aria-hidden="true"><img src="assets/brand/eventsphere-mark.svg" alt="" width="38" height="38"></span><span>'.e(APP_NAME).'<small>'.e(roleWorkspaceText('Customer workspace')).'</small></span></div>';
 foreach(customerSidebarSections() as $group=>$links){echo '<div class="customer-nav-group"><span class="customer-group-title">'.e(roleWorkspaceText(match($group){'MAIN MENU'=>'Main menu','MY EXPERIENCE'=>'My experience','ACCOUNT & HELP'=>'Account & help',default=>$group})).'</span>';
  foreach($links as [$key,$label,$icon]){
   $active=$page===$key || (in_array($page,['booking','event_details'],true)&&$key==='customer_events') || ($page==='home'&&$key==='customer_events');
   echo '<a class="customer-side-link'.($active?' active':'').'" href="'.e(url($key)).'"'.($active?' aria-current="page"':'').'><span class="customer-nav-symbol" aria-hidden="true">'.esUiIcon($icon).'</span><span>'.e(tr($label)).'</span>'.($active?'<span class="customer-active-marker" aria-hidden="true"></span>':'').'</a>';
  }
  echo '</div>';
 }
 echo '<div class="customer-side-user"><span class="customer-side-avatar">'.e(strtoupper($initial)).'</span><div><strong>'.e(mbSafe($name,27)).'</strong><span>'.e(tr('Customer account')).'</span></div></div>';
 echo '</aside>';
}
/** Admin workspace navigation; authorisation remains in each existing page handler. */
function adminDashboardTab(): string {
 $tab=$_GET['tab']??'overview';
 if(!isset($_GET['tab']) && (isset($_GET['range'])||isset($_GET['chart'])))$tab='analytics';
 if(in_array($tab,['finance','events'],true))return 'analytics';
 return is_string($tab)&&in_array($tab,['overview','analytics','decisions','automation'],true)?$tab:'overview';
}
function adminWorkspaceActive(?array $u,string $page): bool {
 return $u && in_array('admin',$u['roles'],true) && !customerWorkspaceActive($u,$page) && in_array($page,['dashboard','analytics','report','events','venue','session','category','event_category','uam','schedule','staff_tasks','policy','booking','support','rewards','checkin','notifications','account','mfa'],true);
}
function adminSidebar(string $page): void {
 $sections=adminTaskGroups();
 $current=$page==='dashboard'?adminDashboardTab():adminTaskCurrent($page);
 $parents=['create'=>'list','layout_form'=>'layouts','block_form'=>'blocks','details'=>'list','status'=>'list','translations'=>'list','sessions'=>'list','detail'=>'list','order_tickets'=>'tickets','order_payments'=>'payments','complimentary'=>'tickets','manual'=>'scan','manage'=>'list','decision'=>'refunds','template'=>'list','publish'=>'list','promo_create'=>'promotions','promo_edit'=>'promotions','bundle_create'=>'bundles','ticket_refund'=>'refunds'];
 // 'create' is a first-class staff task, so don't map it to list on that route.
 $activeTask=($page==='uam'&&$current==='create')?'create':($parents[$current]??$current);
 $bookingDestination='';
 if(in_array($page,['booking','category'],true))$bookingDestination='Bookings';
 elseif($page==='checkin'&&in_array($current,['scan','history','detail'],true))$bookingDestination='Admission control';
 if($page==='support'&&function_exists('careQueryInt')){if(careQueryText('care')==='refunds'||(careQueryInt('id')&&scalar('SELECT type FROM support_cases WHERE id=?',[careQueryInt('id')])==='refund'))$activeTask='refunds';}
 echo '<div class="customer-mobile-menu"><button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#adminSidebar" aria-controls="adminSidebar" aria-expanded="false">☰ '.e(tr('Admin navigation')).'</button></div>';
 echo '<aside class="customer-sidebar collapse admin-sidebar" id="adminSidebar" aria-label="'.e(tr('Administrator navigation')).'"><div class="customer-side-logo"><span class="customer-side-emblem" aria-hidden="true"><img src="assets/brand/eventsphere-mark.svg" alt="" width="38" height="38"></span><span>'.e(APP_NAME).'<small>'.e(tr('Administrator')).' · '.e(tr('Workspace')).'</small></span></div>';
 echo '<div class="es-nav-search" data-nav-search hidden><label for="es-nav-query" class="visually-hidden">'.e(esUiText('Find a section')).'</label><input id="es-nav-query" type="search" class="form-control" placeholder="'.e(esUiText('Find a section')).'" autocomplete="off"><p class="es-nav-empty" role="status" hidden>'.e(esUiText('No matching sections')).'</p></div>';
 foreach($sections as $group=>$links){
  $heading=match($group){'Overview'=>'Main menu','Events'=>'Management','Customer care'=>'Services',default=>null};
  if($heading!==null)echo '<div class="role-sidebar-heading admin-sidebar-heading">'.e(roleWorkspaceText($heading)).'</div>';
  // Venue management remains on its existing routes; only its sidebar entry is consolidated.
  if($group==='Venue directory'){
   [$route,$task,$label]=$links[0];$active=$page===$route;
   $currentAttr=$active?($current==='list'&&!isset($_GET['venue_id'])?' aria-current="page"':' aria-current="location"'):'';
   echo '<a class="customer-side-link admin-nav-direct'.($active?' active':'').'" href="'.e(adminTaskLink($route,$task)).'"'.$currentAttr.'><span class="es-nav-group-label">'.esUiIcon('map-pin').e(tr($label)).'</span></a>';
   continue;
  }
  if($group==='Overview'){
   // Keep the dashboard link outside the native disclosure to avoid competing click actions.
   $overviewActive=$page==='dashboard'&&$current==='overview';
   $open=$page==='dashboard'||$page==='analytics'||$page==='report';
   echo '<div class="admin-overview-shell'.($overviewActive?' admin-overview-active':'').'"><a class="admin-overview-link es-nav-group-label" href="'.e(adminTaskLink('dashboard','overview')).'"'.($overviewActive?' aria-current="page"':'').'>'.esUiIcon('grid').e(tr('Overview')).'</a><details class="admin-nav-group admin-overview-group"'.($open?' open':'').'><summary'.($overviewActive?' class="admin-overview-current"':'').'><span class="visually-hidden">'.e(tr('Overview')).'</span><span class="admin-overview-chevron" aria-hidden="true"></span></summary><div class="admin-nav-links">';
   foreach($links as [$route,$task,$label]){$active=($route===$page&&$task===$activeTask)||($page==='analytics'&&$route==='dashboard'&&$task==='analytics');echo '<a class="customer-side-link'.($active?' active':'').'" href="'.e(adminTaskLink($route,$task)).'"'.($active?' aria-current="page"':'').'>'.e(tr($label)).'</a>';}
   echo '</div></details></div>';continue;
  }
  if($group==='User account'){
   $scope=adminAccountScope($page);
   echo '<details class="admin-nav-group es-account-nav"'.($scope!==null?' open':'').'><summary><span class="es-nav-group-label">'.esUiIcon('users').e(adminAccountLabel('User account')).'</span></summary><div class="admin-nav-links">';
   foreach(['staff'=>'Staff','organiser'=>'Organizer','customer'=>'Customer'] as $key=>$label){$active=$scope===$key;echo '<a class="customer-side-link'.($active?' active':'').'" href="'.e(adminTaskLink('uam','list',['account_type'=>$key])).'"'.($active?' aria-current="location"':'').'>'.e(adminAccountLabel($label)).'</a>';}
   echo '</div></details>';continue;
  }
   $open=false;
   foreach($links as [$route,$task,$label]){
    if($group==='Booking Management'){
     if($bookingDestination!==''&&$label===$bookingDestination)$open=true;
    }elseif(($route===$page&&$task=== $activeTask)||($page==='analytics'&&$route==='dashboard'&&$task==='analytics'))$open=true;
   }
  echo '<details class="admin-nav-group'.($group==='Events'?' admin-nav-events':'').'"'.($open?' open':'').'><summary><span class="es-nav-group-label">'.($group==='Customer care'&&function_exists('careDashIcon')?str_replace('class="care-icon"','class="es-icon"',careDashIcon('headset')):esUiIcon(match($group){'Events'=>'calendar','Booking Management'=>'ticket','People & staffing'=>'users','Customer care'=>'message',default=>'gift'})).e(tr($group)).'</span></summary><div class="admin-nav-links">';
  foreach($links as [$route,$task,$label]){
   $active=$group==='Booking Management'
    ?($bookingDestination!==''&&$label===$bookingDestination)
    :(($route===$page&&$task=== $activeTask)||($page==='analytics'&&$route==='dashboard'&&$task==='analytics'));
   echo '<a class="customer-side-link'.($active?' active':'').'" href="'.e(adminTaskLink($route,$task)).'"'.($active?' aria-current="page"':'').'>'.e(tr($label)).'</a>';
  }
  echo '</div></details>';
 }echo '</aside>';
}
function layoutTop(string $title,?array $resolvedUser=null,bool $userResolved=false): void {
 $u=$userResolved?$resolvedUser:user();$page=(string)($_GET['page']??'home');$globalBackgroundEnabled=globalBackgroundRouteEnabled($page);$locale=localeCode();$customerShell=customerWorkspaceActive($u,$page);$adminShell=adminWorkspaceActive($u,$page);$operationsShell=roleOperationsWorkspace($u,$page);$bookingManagementUi=in_array($page,['booking','category'],true)&&($adminShell||$operationsShell==='organiser');$workspaceRole=$adminShell?'admin':($customerShell?'customer':roleWorkspaceName($u));
 $mfaChallenge=!$u&&$page==='mfa'&&!empty($_SESSION['pending_uid']);
 $glassPortal=$customerShell;
 if($operationsShell==='organiser'&&$page==='events'&&!in_array($title,['Unable to complete request','Application error'],true))$title=isset($_GET['id'])?(isset($_GET['performance'])?'Event performance':'Event details'):match(roleOrganiserEventView()){'events'=>'My events','create'=>'Create event request',default=>'Event Requests'};
 if($page==='dashboard'&&!in_array($title,['Unable to complete request','Application error'],true)){if($operationsShell)$title=$operationsShell==='organiser'?'Organiser workspace':'Staff workspace';elseif($customerShell)$title='My EventSphere';}
 // Navigation follows the signed-in role, not whether this page uses a sidebar.
 $adminNavigation=$u && in_array('admin',$u['roles'],true) && !$customerShell;
 if($adminShell&&$page==='dashboard'&&$title==='Administrator Dashboard')$title=match(adminDashboardTab()){'analytics'=>'Sales & analytics',default=>$title};
 if($adminShell&&!in_array($title,['Unable to complete request','Application error'],true))$title=adminTaskTitle($page,$title);
 if(!$adminShell&&$operationsShell==='organiser'&&(($page==='booking'&&!isset($_GET['order_id']))||($page==='category'&&adminTaskCurrent('category')==='list'))&&function_exists('bookingManagementText')&&!in_array($title,['Unable to complete request','Application error'],true))$title=bookingManagementText('Booking Management');
 $role=$u?roleWorkspaceText($workspaceRole==='admin'?'Administrator':ucfirst($workspaceRole)):tr('SICC events only');
 echo '<!doctype html><html lang="'.e($locale).'" dir="'.e(esLocaleDirection($locale)).'" data-bs-theme="light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
 echo '<meta name="theme-color" content="#101d2f"><meta name="description" content="'.e(APP_NAME.' — '.APP_PROJECT_TITLE.' · '.APP_CLIENT_NAME).'">';
 echo '<title>'.e(tr($title)).' · '.e(APP_NAME).'</title>';
 echo '<link rel="icon" type="image/svg+xml" href="assets/brand/eventsphere-mark.svg"><link rel="stylesheet" href="assets/brand-home.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/brand-home.css')).'">';
 echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
 echo '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">';
 if(in_array($page,['support','policy'],true))echo '<link rel="stylesheet" href="assets/support-care.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/support-care.css')).'">';
 if(in_array($page,['venue','floor'],true))echo '<link href="assets/venue-directory.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/venue-directory.css')).'" rel="stylesheet">';
 if($page==='customer_rewards')echo '<link href="assets/customer-rewards.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/customer-rewards.css')).'" rel="stylesheet">';
 echo esLoadingStyles();
 echo '<link rel="stylesheet" href="assets/international-language.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/international-language.css')).'">';
 $cssPath = dirname(__DIR__) . '/assets/style.css';
 $cssVersion = is_file($cssPath) ? (string)filemtime($cssPath) : '1';
 echo '<link href="assets/bootstrap.min.css" rel="stylesheet"><link href="assets/style.css?v='.e($cssVersion).'" rel="stylesheet">'.($page==='event_category'?'<link href="assets/event-category.css" rel="stylesheet">':'');if($adminShell||$bookingManagementUi)echo '<link href="assets/admin-workspace.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/admin-workspace.css')).'" rel="stylesheet">';echo '<link rel="stylesheet" href="assets/uam-auth.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/uam-auth.css')).'"><link rel="stylesheet" href="assets/experience.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/experience.css')).'"><link rel="stylesheet" href="assets/glass-ui.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/glass-ui.css')).'"><link rel="stylesheet" href="assets/role-workspace.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/role-workspace.css')).'">'.($adminShell&&in_array($page,['dashboard','analytics','report'],true)?'<link rel="stylesheet" href="assets/analytics-overview.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/analytics-overview.css')).'"><script defer src="assets/analytics-overview.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/analytics-overview.js')).'"></script>':'').($globalBackgroundEnabled?'<link rel="stylesheet" href="assets/global-background.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/global-background.css')).'">':'').'<link rel="stylesheet" href="assets/account-ui.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/account-ui.css')).'"><link rel="stylesheet" href="assets/ops-typography.css?v=1"><link rel="stylesheet" href="assets/ops-availability.css?v=4"><script defer src="assets/ops-availability.js?v=4"></script><link rel="stylesheet" href="assets/professional-ui.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/professional-ui.css')).'"></head><body class="'.(!$u&&(in_array($page,['login','forgot','reset'],true)||$mfaChallenge)?'compact-login-page es-glass-login':('es-experience'.($adminShell?' es-admin'.(adminAccountScope($page)!==null?' es-admin-accounts':''):'').($bookingManagementUi?' es-booking-management':'').($mfaChallenge?' es-glass-mfa':'').($glassPortal?' es-glass-portal':'').($u?' es-role-'.e($workspaceRole):'').($operationsShell?' es-operations-workspace':'').(!$u&&in_array($page,['home','event_details','floor'],true)?' es-glass-public':''))).($globalBackgroundEnabled?' es-global-background-enabled':'').'">';
 if($globalBackgroundEnabled)renderGlobalBackground();
 echo '<a class="skip-link" href="#main-content">Skip to main content</a>';
 esLoadingMarkup();
 echo '<header class="site-header"><nav class="navbar '.($glassPortal&&!$customerShell?'navbar-expand-xxl':'navbar-expand-xl').' navbar-dark"><div class="container-xl nav-shell">';
 echo '<a class="navbar-brand brand-lockup" href="'.e(url(roleWorkspaceName($u)==='organiser'?'dashboard':'home')).'" aria-label="'.e(tr('{app} homepage')).'"><img class="es-brand-mark" src="assets/brand/eventsphere-mark.svg" alt="" width="76" height="42"><span class="brand-monogram">'.e(APP_NAME).'<span class="brand-dot" aria-hidden="true">.</span></span></a>';
 echo '<div class="d-flex align-items-center gap-2 order-xl-3 header-actions">';
 // The bar only shows the current language; other options appear after opening the menu.
 echo '<div class="dropdown language-menu"><button class="language-trigger dropdown-toggle" type="button" id="languageSelector" data-bs-toggle="dropdown" aria-expanded="false" aria-label="'.e(tr('Language')).': '.e(localeName()).'"><span class="language-globe" aria-hidden="true">◎</span><span class="language-active">'.e(localeName()).'</span></button><ul class="dropdown-menu dropdown-menu-end" aria-labelledby="languageSelector">';
 $keep=[];foreach(['page','id','record_id','event_id','session_id','staff_id','history_page','date_from','date_to','edit','application_id','edit_layout','prefill','floor','chart','range','from','to','category','search','order_id','tab','task','ticket_id','role','status','section','booking_search','booking_status','application_status','selected_user','selected_event','selected_role','edit_category','user_page','event_page','event_search','category_id','level','venue_id','venue_page','room','availability_venue','calendar_status','calendar_day','calendar_view','cancel_block','period_start','period_end','vd_start','vd_end','vd_month','vd_check','venue_request','preferred_start','preferred_end','organiser_view','report_kind','config_format','report_summary'] as $key)if(isset($_GET[$key])&&is_scalar($_GET[$key]))$keep[$key]=(string)$_GET[$key];
 if(($_GET['history']??null)==='1')$keep['history']='1';
 if($page==='report'&&($_GET['report_preview']??null)==='1'&&isset($_GET['report_kind'])&&is_string($_GET['report_format']??null)){$keep['report_preview']='1';$keep['report_format']=$_GET['report_format'];$keep['report_scope']='filtered';}
 $keep['page']=$page;
 foreach(array_keys(esLocaleNames()) as $code){
  $params=$keep;$params['lang']=$code;
  echo '<li><a dir="ltr" class="dropdown-item language-option'.($locale===$code?' active':'').'" href="?'.e(http_build_query($params)).'" lang="'.e($code).'"'.($locale===$code?' aria-current="true"':'').'><bdi dir="auto" class="language-option-label">'.e(localeName($code)).'</bdi>'.($locale===$code?' <span class="language-option-check" aria-hidden="true">✓</span>':'').'</a></li>';
 }
 if(esIsInternationalLocale($locale))echo '<li class="es-language-note">'.e(tr('Some content may remain in English.')).'</li>';
 echo '</ul></div>';
 if($u)echo '<a class="es-notice-link" href="'.e(url('notifications')).'" aria-label="'.e(tr('Notifications')).'" data-es-tooltip="'.e(tr('Notifications')).'">'.esUiIcon('bell').'</a>';
 if($u){$name=trim((string)$u['full_name']);$initial=function_exists('mb_substr')?mb_substr($name,0,1):substr($name,0,1);
  echo '<div class="dropdown user-menu" data-hover-account-menu><button class="user-trigger dropdown-toggle" type="button" id="userMenu" aria-label="'.e(tr('My Account')).'" data-es-no-tooltip data-bs-toggle="dropdown" aria-expanded="false"><span class="user-avatar">'.e(strtoupper($initial)).'</span><span class="user-name d-none d-lg-inline">'.e(mbSafe($name,20)).'<small class="role-profile-label">'.e($role).'</small></span></button><ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userMenu"><li class="dropdown-header">'.e($name).'<span class="d-block small text-muted">'.e($role).'</span></li>';
  foreach(customerAccountLinks() as [$key,$label]){
   if($key==='logout')echo '<li><hr class="dropdown-divider"></li>';
   echo '<li>'.topNavLink($key,$label,$page==='mfa'?'account':$page,'dropdown-item').'</li>';
  }
  echo '</ul></div>';
 }else echo '<a class="btn btn-brand-outline d-none d-sm-inline-flex" href="'.e(url('login')).'">'.e(tr('Sign in')).'</a>';
 if(!$customerShell&&!$operationsShell)echo '<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNavigation" aria-controls="mainNavigation" aria-expanded="false" aria-label="'.e(tr('Toggle navigation')).'"><span class="navbar-toggler-icon"></span></button>';
 echo '</div>';
 echo '<div class="collapse navbar-collapse order-xl-2"'.($operationsShell?' hidden':'').' id="mainNavigation"><div class="navbar-nav ms-xl-auto align-items-xl-center gap-xl-2">';
 // Customer workspace destinations already have one home in the sidebar or account menu.
 if($adminNavigation){
  echo topNavLink('dashboard','Dashboard',$page);
  echo topNavLink('home','Explore events',$page);
  echo topNavLink('floor','Floor directory',$page);
 }elseif(!$operationsShell){
  if(!$customerShell){echo topNavLink('home','Explore events',$page);echo topNavLink('floor','Floor directory',$page);}
  if($u){
   if(!$customerShell){
    echo topNavLink('dashboard','Dashboard',$page);
    $spaceLinks=['booking'=>'Bookings','support'=>'Support','rewards'=>'Rewards'];
    if(hasRole('organiser'))unset($spaceLinks['rewards']);
    echo navDropdown('My space',$spaceLinks,$page,'spaceNavigation');
   }
   if(!$customerShell&&hasRole('organiser'))echo navDropdown('Management',['events'=>'Event requests','venue'=>'Venues','session'=>'Sessions','category'=>'Categories','rewards'=>'Promotional campaigns'],$page,'managementNavigation');
   if(!$customerShell&&hasRole('staff'))echo topNavLink('staff_tasks','My tasks',$page).topNavLink('checkin','Admission control',$page);
   if(function_exists('eventCategoryAccess')&&eventCategoryAccess($u))echo topNavLink('event_category','Event categories',$page);
  }else echo '<a class="nav-link d-sm-none" href="'.e(url('login')).'">'.e(tr('Sign in')).'</a><a class="nav-link" href="'.e(url('register')).'">'.e(tr('Get started')).'</a>';
 }
 echo '</div></div></div></nav></header>';
 echo '<main class="main-content" id="main-content" tabindex="-1"><div class="container-xl main-shell'.(($customerShell||$adminShell||$operationsShell)?' main-shell-customer':'').($adminShell?' admin-workspace':'').($page==='home'&&!$customerShell&&!$adminShell?' main-shell-home':'').'">';
 if($customerShell||$adminShell||$operationsShell){echo '<div class="customer-workspace">';if($customerShell)customerSidebar($page,$u);elseif($adminShell)adminSidebar($page);else roleOperationsSidebar($page,$u,$operationsShell);echo '<div class="customer-workspace-content">';}
 $reportOwnHeading=$adminShell&&$page==='report'&&!in_array($title,['Unable to complete request','Application error'],true);
 $careOwnHeading=$adminShell&&!in_array($title,['Unable to complete request','Application error'],true)&&function_exists('careDashboardOwnHeading')&&careDashboardOwnHeading($page);
 $venueOwnHeading=$page==='venue'&&$u&&array_intersect($u['roles'],['admin','organiser'])&&!in_array($title,['Unable to complete request','Application error'],true)&&(isset($_GET['venue_id'])||adminTaskCurrent('venue')==='list');
 $accountOwnHeading=$adminShell&&adminAccountScope($page)!==null&&!in_array($title,['Unable to complete request','Application error','Account assistance','Review permission changes'],true);
 if($accountOwnHeading)adminAccountToolbar($page);
 if($page!=='home'&&!(!$u&&in_array($page,['login','forgot','reset'],true))&&!$mfaChallenge&&!$venueOwnHeading&&!$accountOwnHeading&&!$careOwnHeading&&!$reportOwnHeading&&!($page==='dashboard'&&($customerShell||$operationsShell)&&!in_array($title,['Unable to complete request','Application error'],true))){
  if($adminShell){
   $sessionPage=$page==='session';
   $sessionCreateButton='';
   if($sessionPage&&isAdmin()&&adminTaskIs('list')&&!in_array($title,['Unable to complete request','Application error'],true)){
    $sessionParams=[];
    if(isset($_GET['event_id'])&&is_scalar($_GET['event_id']))$sessionParams['event_id']=(string)$_GET['event_id'];
    $sessionCreateButton='<a class="btn btn-gold event-session-create-button" href="'.e(adminTaskLink('session','create',$sessionParams)).'"><span aria-hidden="true">+</span> '.e(tr('Create session')).'</a>';
   }
   echo '<div class="page-heading admin-page-heading'.($sessionPage?' admin-session-page-heading':'').'"><div>'.($page==='dashboard'&&adminDashboardTab()==='overview'?'<span class="role-admin-kicker">'.e(roleWorkspaceText('Administrator workspace')).'</span>':'').'<h1>'.e(tr($title)).'</h1></div>'.$sessionCreateButton.'</div>';
   if(!in_array($title,['Unable to complete request','Application error'],true)&&!$sessionPage)adminTaskToolbar($page);
  }
  else echo '<div class="page-heading"><div><div class="eyebrow"><span class="eyebrow-line"></span>'.e(tr('SICC EXCLUSIVELY')).'</div><h1>'.e(roleWorkspaceText($title)).'</h1></div><div class="page-heading-meta">MYR <span class="meta-dot"></span> Asia/Kuching</div></div>';
 }
 if(isset($_SESSION['flash'])){$f=$_SESSION['flash'];unset($_SESSION['flash']);$type=in_array($f['type'],['success','warning','danger','info','primary'],true)?$f['type']:'info';echo '<div class="alert alert-'.e($type).'" role="'.($type==='danger'?'alert':'status').'">'.e(tr((string)$f['message'])).'</div>';}
}
function layoutBottom(?array $resolvedUser=null,bool $userResolved=false): void {
 $u=$userResolved?$resolvedUser:user();$page=(string)($_GET['page']??'home');
 if(customerWorkspaceActive($u,$page)||adminWorkspaceActive($u,$page)||roleOperationsWorkspace($u,$page))echo '</div></div>';
 echo '</div></main><footer class="site-footer"><div class="container-xl footer-inner"><div><img class="footer-brand-mark" src="assets/brand/eventsphere-mark-dark.svg" alt="" width="58" height="30"><strong>'.e(APP_NAME).'<span class="brand-dot" aria-hidden="true">.</span></strong><span class="footer-line">'.e(APP_PROJECT_TITLE).'</span><small class="footer-client">'.e(APP_CLIENT_NAME).'</small>';
 require_once __DIR__.'/public_sicc_pages.php';
 siccPublicFooter();
 echo '</div><div class="footer-note">'.e(tr('Academic prototype · Simulated payments · Not an official SICC service')).'</div></div></footer>';
 if(in_array($page,['support','policy'],true))echo '<script src="assets/care-dashboard.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/care-dashboard.js')).'" defer></script>';
 if($page==='checkin')echo '<script src="assets/jsqr.min.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/jsqr.min.js')).'" defer></script><script src="assets/admission-control.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/admission-control.js')).'" defer></script>';
 uamClientAssets();
 echo '<link rel="stylesheet" href="assets/live-search.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/live-search.css')).'"><script defer src="assets/live-search.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/live-search.js')).'"></script>';
 echo '<link rel="stylesheet" href="assets/list-sort.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/list-sort.css')).'"><script defer src="assets/list-sort.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/list-sort.js')).'"></script>';
 echo '<script defer src="assets/account-ui.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/account-ui.js')).'"></script>';
 if($page==='customer_bookings')echo '<script src="assets/booking-history.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/booking-history.js')).'" defer></script>';
 if((adminWorkspaceActive($u,$page)||roleOperationsWorkspace($u,$page)==='organiser')&&in_array($page,['booking','category'],true))echo '<script defer src="assets/ticket-operations.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/ticket-operations.js')).'"></script>';
 echo '<script src="assets/bootstrap.bundle.min.js"></script><script src="assets/app.js?v='.e((string)(is_file(dirname(__DIR__).'/assets/app.js')?filemtime(dirname(__DIR__).'/assets/app.js'):'1')).'"></script><script src="assets/experience.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/experience.js')).'"></script></body></html>';
}
function panel(string $heading): void {echo '<section class="card shadow-sm mb-4"><div class="card-header fw-semibold">'.e(tr($heading)).'</div><div class="card-body">';}
function endPanel(): void {echo '</div></section>';}
function field(string $key,string $label,string $type='text',mixed $value='',string $extra=''): void {
 echo '<div class="mb-3"><label class="form-label" for="f_'.e($key).'">'.e(tr($label)).(preg_match('/\brequired(?:\s|=|$)/i',$extra)?' <span class="es-required-marker" aria-hidden="true">*</span>':'').'</label><input class="form-control" id="f_'.e($key).'" name="'.e($key).'" type="'.e($type).'" value="'.e($value).'" '.$extra.'></div>';
}
function area(string $key,string $label,string $value=''): void {echo '<div class="mb-3"><label class="form-label" for="f_'.e($key).'">'.e(tr($label)).'</label><textarea class="form-control" id="f_'.e($key).'" rows="3" name="'.e($key).'">'.e($value).'</textarea></div>';}
function choices(string $key,string $label,array $options,mixed $current=null): void {
 echo '<div class="mb-3"><label class="form-label" for="f_'.e($key).'">'.e(tr($label)).'</label><select class="form-select" id="f_'.e($key).'" name="'.e($key).'">';
 foreach($options as $id=>$name)echo '<option value="'.e($id).'" '.((string)$current===(string)$id?'selected':'').'>'.e(tr((string)$name)).'</option>'; echo '</select></div>';
}
function startForm(string $action,array $hidden=[]): void {$compact=adminTaskEnabled()&&in_array($action,['create_venue','update_venue','create_layout','update_layout','block','session_create','session_update','category_create','category_update','shift_create','shift_update','staff_create','staff_task_create','staff_task_update','promo_create','promo_update','policy_publish','event_update'],true);echo '<form method="post"'.($compact?' class="admin-compact-form"':'').'>'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'">';foreach($hidden as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';}
function endForm(string $label='Save'): void {echo '<button class="btn btn-primary">'.e(tr($label)).'</button></form>';}
function tbl(array $headers,array $rows): void {
 // Keep the native table structure and data; label each cell for the mobile card view.
 $responsive=count($headers)>0;
 foreach($rows as $r)if(count($r)!==count($headers)){$responsive=false;break;}
 echo '<div class="table-responsive'.($responsive?' es-routine-table-wrap':'').'"><table class="table table-hover align-middle'.($responsive?' es-routine-table':'').'" role="table"><thead role="rowgroup"><tr role="row">';
 foreach($headers as $h)echo '<th scope="col" role="columnheader">'.e(tr($h)).'</th>';echo '</tr></thead><tbody role="rowgroup">';
 foreach($rows as $r){echo '<tr role="row">';$i=0;foreach($r as $cell){echo '<td role="cell"'.($responsive?' data-label="'.e(tr($headers[$i])).'"':'').'>'.$cell.'</td>';$i++;}echo '</tr>';}
 if(!$rows)echo '<tr role="row"><td role="cell" colspan="'.count($headers).'" class="text-muted py-4 es-table-empty"><strong>'.e(tr('No records yet.')).'</strong><small>'.e(esUiText('If filters are applied, try changing them.')).'</small></td></tr>';
 echo '</tbody></table></div>';
}
function b(string $text,string $class='secondary'): string {return '<span class="badge text-bg-'.e($class).'">'.e(tr($text)).'</span>';}
