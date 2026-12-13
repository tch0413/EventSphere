<?php
declare(strict_types=1);
// Never display stack traces or arguments in web responses.
ini_set('display_errors','0');
ini_set('log_errors','1');
ini_set('zend.exception_ignore_args','1');
require_once __DIR__.'/app/core.php';
// An explicitly opted-in demonstration database must not be served remotely.
if(demoEmailMarker()&&!demoEmailMode()){http_response_code(403);header('Content-Type: text/plain; charset=UTF-8');echo 'Private local demonstration only.';exit;}
require_once __DIR__.'/app/auth.php';
require_once __DIR__.'/app/domain.php';
require_once __DIR__.'/app/i18n.php';
require_once __DIR__.'/app/layout.php';
require_once __DIR__.'/app/login_ui.php';
require_once __DIR__.'/app/uam_phase2.php';
require_once __DIR__.'/modules/UserAccount.php';
require_once __DIR__.'/modules/Venue.php';
require_once __DIR__.'/shared/FloorDirectory.php';
require_once __DIR__.'/modules/Event.php';
require_once __DIR__.'/app/ops_availability.php';
require_once __DIR__.'/modules/Session.php';
require_once __DIR__.'/modules/Category.php';
require_once __DIR__.'/modules/EventCategory.php';
require_once __DIR__.'/modules/Booking.php';
require_once __DIR__.'/modules/Support.php';
require_once __DIR__.'/modules/Scheduling.php';
require_once __DIR__.'/modules/StaffTask.php';
require_once __DIR__.'/features/RefundPolicy.php';
require_once __DIR__.'/features/Rewards.php';
require_once __DIR__.'/features/MFA.php';
require_once __DIR__.'/features/Recommendations.php';
require_once __DIR__.'/shared/Checkin.php';
require_once __DIR__.'/shared/Notifications.php';
require_once __DIR__.'/shared/Dashboard.php';
require_once __DIR__.'/shared/AdminAnalytics.php';
require_once __DIR__.'/shared/CustomerPortal.php';
require_once __DIR__.'/shared/EventDetails.php';
require_once __DIR__.'/shared/Export.php';

securityHeaders();
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
$page=is_string($_GET['page']??'home')?($_GET['page']??'home'):'';
// Buffer the page shell so an exception cannot leave a second HTML document inside it.
$viewBufferLevel=null;
try {
 sessionInit();localeCode();uamCheckEnvelope($page);
 if(!empty($_SESSION['uam_session_expired'])){
  unset($_SESSION['uam_session_expired']);
  if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&!in_array($page,['home','login','register','forgot','reset','verify','floor','event_details'],true))go('login');
 }
 // Dedicated read-only registration preflight; no mutation handlers or form consumption.
 if($page==='register'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['action']??'')==='registration_email_check')uamRegistrationEmailResponse();
 authAssertRequestAllowed(user(),(string)($_SERVER['REQUEST_METHOD']??'GET'),$page,(string)($_POST['action']??''));
 workspaceRoute(user(),$page,(string)($_SERVER['REQUEST_METHOD']??'GET'),$_POST['action']??'');
 // Admin-only staff email preflight; the final creation token remains unused.
 if($page==='uam'&&($_GET['task']??'')==='create'&&($_SERVER['REQUEST_METHOD']??'GET')==='POST'&&($_POST['action']??'')==='staff_email_check')uamRegistrationEmailResponse(true);
 if(($_SERVER['REQUEST_METHOD']??'GET')==='GET' && in_array($page,['home','event_details','customer_events'],true) && roleWorkspaceName(user())==='organiser')go('dashboard');
 if($_SERVER['REQUEST_METHOD']==='GET' && in_array($page,['home','event_details'],true))unset($_SESSION['booking_return']);
 // Preserve old portal bookmarks, but use one shared form for every role.
 if(in_array($page,['login_customer','login_organiser','login_staff','login_admin'],true) && $_SERVER['REQUEST_METHOD']==='GET')go('login');
 if($page==='booking' && $_SERVER['REQUEST_METHOD']==='GET' && !user()){
  $eventId=filter_var($_GET['event_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  if($eventId){
   $public=one("SELECT id FROM events WHERE id=? AND status='published' AND (visible_before_sales=1 OR sales_start<=NOW())",[$eventId]);
   must((bool)$public,'Event not open to public.');
   $_SESSION['booking_return']=['event_id'=>(int)$eventId,'expires'=>time()+1800];
   go('booking_signin');
  }
  go('login');
 }
 if($page==='event_category_image')eventCategoryImage();
 if($page==='event_image')eventImageResponse();
 if($page==='analytics_data')adminAnalyticsData();
 if($page==='ops_data')esOpsAvailabilityResponse(user());
 // Possession-based verification remains separate; logout is POST + CSRF only.
 if($page==='reset' && $_SERVER['REQUEST_METHOD']==='GET')go('forgot');
 if($page==='uam' && $_SERVER['REQUEST_METHOD']==='GET' && ($_GET['task']??'')==='reset'){requireRole('admin');go('uam',['task'=>'list','account_type'=>'staff']);}
 if($page==='verify' && $_SERVER['REQUEST_METHOD']==='GET')uamHandle();
 if($page==='transfer')bookingHandle();
 if($_SERVER['REQUEST_METHOD']==='POST'){
  verifyCsrf();
  $action=(string)($_POST['action']??'');must($action!=='','Form action required.');
  if($action==='ops_save_policy')esOpsSavePolicy();
  esRecoveryHandle();customerPortalHandle();uamHandle();venueHandle();eventCategoryHandle();eventHandle();sessionHandle();categoryHandle();bookingHandle();supportHandle();scheduleHandle();staffTaskHandle();
  policyHandle();rewardsHandle();mfaHandle();recommendationHandle();checkinHandle();notificationHandle();
  throw new DomainException('Unknown or unsupported form action.');
 }
 if(esReportRequested() && in_array($page,['support','policy','report','ticket_pdf'],true)){
  if($page==='support'){
   $u=requireLogin();$id=careQueryInt('id');$task=careQueryText('task');$view=careQueryText('care');
   if($id){esReportRefundSummary($u,$id);}
   must(!isset($_GET['id'])&&!isset($_GET['ticket_id']),'Invalid report request.');requireRole('admin');
   if($task==='refunds'||$view==='refunds')careAdminRefundQueue();
   must(in_array($view,['','disputes','appeals'],true)&&in_array($task,['','list'],true),'Invalid support report.');must(careReady(),'Customer Care database upgrade required.');careAdminQueue($u,$view);
  }
  if($page==='policy'){requireRole('admin');must(in_array(careQueryText('task'),['','list'],true),'Invalid policy report.');careAdminPolicyHistory(careQueryText('policy_view')==='previous'?'previous':'published');}
  exportHandle($page);
 }
 if($page==='ticket_pdf'||($page==='report'&&isset($_GET['pdf'])))exportHandle($page);
 $pages=[
  'home'=>'Upcoming SICC Events','floor'=>'SICC Floor Directory','register'=>'Register Account',
  'previous_events'=>'Previous Events at SICC','public_venues'=>'Venue Directory','about_us'=>'About us','contact_us'=>'Contact us','refund_policy_info'=>'Refund Policy',
  'login'=>'Sign in','booking_signin'=>'Sign in to book','login_customer'=>'Customer sign in','login_organiser'=>'Organiser sign in',
  'login_staff'=>'Staff sign in','login_admin'=>'Administrator sign in','forgot'=>'Forgot password','reset'=>'Password recovery',
  'account'=>'My Account','logout'=>'Sign out','uam'=>'User Account Management','venue'=>'Venue Management',
  'events'=>'Event Management','session'=>'Session Management','category'=>'Ticket Category Management','event_category'=>'Event Category Management',
  'booking'=>'Event booking','support'=>'Customer Support & Disputes',
  'schedule'=>'Staff Scheduling','staff_tasks'=>'Staff Task Management','policy'=>'Refund Policy Interface','rewards'=>'Customer Rewards',
  'mfa'=>'Multi-Factor Authentication','checkin'=>'Admission control',
  'notifications'=>'Notifications','dashboard'=>'My Dashboard','report'=>'Reports','analytics'=>'Analytics details',
  'customer_events'=>'Discover events','customer_bookings'=>'My bookings','customer_tickets'=>'My tickets',
  'customer_favorites'=>'Saved events','customer_rewards'=>'Customer Rewards',
  'customer_recommendations'=>'Event recommendations','event_details'=>'Event details',
  'guest'=>'Guest Ticket Access','staffhelp'=>'Staff Contact Admin'
 ];
 if(!isset($pages[$page])){http_response_code(404);throw new DomainException('Page not found.');}
 $viewBufferLevel=ob_get_level();
 ob_start();
 layoutTop($page==='dashboard' && customerWorkspaceActive(user(),'dashboard') ? 'Upcoming SICC Events' : ($page==='dashboard' && isAdmin() ? 'Administrator Dashboard' : $pages[$page]));
 switch($page){
  case 'home': publicEventsView();break;
  case 'previous_events': require_once __DIR__.'/app/public_sicc_pages.php';siccPublicGallery();break;
  case 'public_venues': require_once __DIR__.'/app/public_sicc_pages.php';siccPublicVenues();break;
  case 'about_us':case 'contact_us':case 'refund_policy_info': require_once __DIR__.'/app/public_sicc_pages.php';siccPublicInfo($page);break;
  case 'event_details':eventDetailsView();break;
  case 'floor': floorDirectoryView();break;
  case 'booking_signin':case 'register':case 'login':case 'login_customer':case 'login_organiser':case 'login_staff':case 'login_admin':
  case 'forgot':case 'reset':case 'account':case 'uam':case 'logout': uamView($page);break;
  case 'venue':venueView();break;
  case 'events':eventView();break;
  case 'session':sessionView();break;
  case 'category':categoryView();break;
  case 'event_category':eventCategoryView();break;
  case 'booking':bookingView();break;
  case 'support':supportView();break;
  case 'schedule':scheduleView();break;
  case 'staff_tasks':staffTaskView();break;
  case 'policy':policyView();break;
  case 'rewards':rewardsView();break;
  case 'mfa':mfaView();break;
  case 'checkin':checkinView();break;
  case 'notifications':notificationView();break;
  case 'dashboard':dashboardView();break;
  case 'customer_events':case 'customer_bookings':case 'customer_tickets':
  case 'customer_favorites':case 'customer_rewards':case 'customer_recommendations':
   customerPortalView($page);break;
  case 'report':reportView();break;
  case 'analytics':adminAnalyticsDetails();break;
  case 'guest':guestTicketView();break;
  case 'staffhelp':staffHelpView();break;
 }
 layoutBottom();
 $completePage=(string)ob_get_clean();
 $viewBufferLevel=null;
 echo $completePage;
} catch(DomainException $e){
 if(($_SERVER['HTTP_X_ES_INLINE']??'')==='1' && in_array($_POST['action']??'',['apply_event','edit_application'],true))esOpsJson(['error'=>$e->getMessage()],422);
 // Remove the incomplete layout before generating a single clean error page.
 if($viewBufferLevel!==null){
  while(ob_get_level()>$viewBufferLevel)ob_end_clean();
  $viewBufferLevel=null;
 }
 if($e instanceof LoginThrottled){http_response_code(429);header('Retry-After: '.$e->seconds);}
 else http_response_code(http_response_code()>=400?http_response_code():422);
 if(in_array($page,['forgot','reset'],true)&&!user()){
  $_GET['page']='forgot';$GLOBALS['es_otp_error']=$e->getMessage();layoutTop('Password recovery');esRecoveryView();layoutBottom();return;
 }
 if($page==='mfa'){
  $account=user();if($account && (int)($account['force_password_change']??0)===1)go('account',['tab'=>'security']);
  $GLOBALS['es_otp_error']=$e->getMessage();layoutTop('Multi-Factor Authentication');
  if(!empty($_SESSION['pending_uid'])&&!user())mfaChallengeView(true,$e instanceof LoginThrottled?$e->seconds:0);
  elseif(user())mfaView();else echo '<a href="'.e(url('login')).'">'.e(tr('Back to sign in')).'</a>';layoutBottom();return;
 }
 if($page==='report'&&isAdmin()&&is_string($_GET['report_kind']??null)&&isset(esReportCentreTypes()[$_GET['report_kind']])){
  layoutTop('Reports');esReportCentreView($e->getMessage());layoutBottom();return;
 }
 if(uamScopedRequest($page)){
  try{uamRecover($page,$e);}catch(Throwable $renderError){uamUnexpected($page,$renderError);}
  return;
 }
 // Keep the selected sign-in page visible on wrong-role or wrong-password errors.
 // Credentials are never repeated back into HTML or stored in a flash message.
 if(in_array($page,['login','forgot'],true)){
  $heading=$pages[$page]??'Sign in';
  layoutTop($heading);
  echo '<div class="alert alert-warning" role="alert">'.e($e->getMessage()).'</div>';
  loginScreensView($page);layoutBottom();
 }else{
  layoutTop('Unable to complete request');echo '<div class="alert alert-warning">'.e($e->getMessage()).'</div><p><a href="?page=home">Return to events</a></p>';layoutBottom();
 }
} catch(Throwable $e){
 if($viewBufferLevel!==null){
  while(ob_get_level()>$viewBufferLevel)ob_end_clean();
  $viewBufferLevel=null;
 }
 if(uamScopedRequest($page)){uamUnexpected($page,$e);return;}
 error_log('[T4Y] Unhandled application error; details suppressed to protect private authentication payloads.');
 http_response_code(500);layoutTop('Application error');
 echo '<div class="alert alert-danger">A server or database error occurred. Check the PHP error log and the installation instructions.</div>';
 layoutBottom();
}
