<?php
declare(strict_types=1);
require_once __DIR__.'/AdminAnalytics.php';
require_once __DIR__.'/ReportCentre.php';
require_once dirname(__DIR__).'/app/role_workspace.php';
require_once dirname(__DIR__).'/features/RewardLedger.php';
function adminMetricCards(array $metrics,array $destinations=[]): void {
 echo '<div class="row g-3 mb-4">';
 foreach($metrics as $name=>$value){
  $destination=$destinations[$name]??null;
  echo '<div class="col-6 col-xl-3">';
  if($destination)echo '<a class="card h-100 admin-metric-link" href="'.e($destination).'">';else echo '<div class="card h-100">';
  echo '<div class="card-body"><div class="es-metric-icon">'.esUiIcon(match($name){'Events','Published events'=>'calendar','Pending proposals'=>'clock','Bookings'=>'ticket','Active users'=>'users',default=>'chart'}).'</div><div class="admin-metric-heading"><span class="small text-muted">'.e(tr($name)).'</span>'.($destination?'<span class="admin-metric-arrow" aria-hidden="true">→</span>':'').'</div><div class="stat">'.e($value).'</div></div>';
  echo ($destination?'</a>':'</div>').'</div>';
 }
 echo '</div>';
}
function dashboardView(): void {
 $u=requireLogin();
 // The customer portal is a discovery-first workspace, not a table of empty orders.
 if(customerWorkspaceActive($u,'dashboard')){customerPortalView('dashboard');return;}
 // Avoid disruptive automatic reloads while users read or use dashboard controls.
 if(isAdmin()){
  $tab=adminDashboardTab();
  if($tab==='analytics'){
   adminAnalyticsOverview();return;
  }
  $metrics=[
   'Events'=>(int)scalar('SELECT COUNT(*) FROM events'),
   'Pending proposals'=>(int)scalar("SELECT COUNT(*) FROM event_applications WHERE status IN ('pending','under_review')"),
   'Bookings'=>(int)scalar('SELECT COUNT(*) FROM booking_orders'),
   'Active users'=>(int)scalar("SELECT COUNT(*) FROM users WHERE status='active'"),
  ];
  echo '<div class="es-overview-intro"><div><p>'.e(esUiText('Your SICC operations at a glance.')).'</p></div><span class="es-date">'.esUiIcon('calendar').e((new DateTimeImmutable('now',new DateTimeZone(APP_TZ)))->format('Y-m-d')).' · MYT</span></div>';
  adminMetricCards($metrics,[
   'Events'=>adminTaskLink('events','list'),
   'Pending proposals'=>adminTaskLink('events','requests',['application_status'=>'awaiting_review']),
   'Bookings'=>adminTaskLink('booking','list'),
   'Active users'=>adminTaskLink('uam','list',['status'=>'active']),
  ]);
  // Read-only agenda: published/ongoing events and future scheduled sessions only.
  $agenda=all("SELECT s.id,e.id event_id,e.title,v.name venue_name,s.start_at FROM event_sessions s JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id WHERE s.status='scheduled' AND e.status IN ('published','ongoing') AND s.start_at>=? ORDER BY s.start_at,s.id LIMIT 5",[(new DateTimeImmutable('now',new DateTimeZone(APP_TZ)))->format('Y-m-d H:i:s')]);
  echo '<div class="es-overview-grid"><section class="card es-agenda"><div class="es-panel-head"><h2>'.esUiIcon('calendar').e(esUiText('Upcoming sessions')).'</h2><a href="'.e(adminTaskLink('session','list')).'">'.e(esUiText('View all')).' →</a></div><p class="es-panel-note">'.e(esUiText('Next five scheduled sessions · MYT')).'</p>';
  if(!$agenda)echo '<div class="es-agenda-empty">'.esUiIcon('calendar').'<strong>'.e(esUiText('No upcoming sessions')).'</strong><a href="'.e(adminTaskLink('session','list')).'">'.e(tr('Event sessions')).' →</a></div>';
  else {echo '<ul class="es-agenda-list">';foreach($agenda as $r){echo '<li><span class="es-agenda-date"><strong>'.e(substr((string)$r['start_at'],8,2)).'</strong><small>'.e(substr((string)$r['start_at'],0,7)).'</small></span><span class="es-agenda-info"><strong>'.e($r['title']).'</strong><small>'.e($r['venue_name']).'</small></span><time datetime="'.e(str_replace(' ','T',(string)$r['start_at'])).'+08:00">'.e(substr((string)$r['start_at'],11,5)).'</time><a class="es-agenda-link" href="'.e(adminTaskLink('events','details',['id'=>$r['event_id']])).'" aria-label="'.e(tr('Event details').' · '.$r['title']).'">→</a></li>';}echo '</ul>';}
  echo '</section><div class="es-overview-side"><section class="es-next-session"><span class="es-next-kicker">'.esUiIcon('clock').e(esUiText('Next session')).'</span>';
  if($agenda){$next=$agenda[0];echo '<strong class="es-next-time">'.e(substr((string)$next['start_at'],11,5)).'</strong><p>'.e(substr((string)$next['start_at'],0,10)).' · '.e($next['title']).'</p><small>'.e($next['venue_name']).'</small>';}
  else echo '<strong class="es-next-time">—</strong><p>'.e(esUiText('No upcoming sessions')).'</p>';
  echo '<a href="'.e(adminTaskLink('session','list')).'">'.e(tr('Event sessions')).' →</a></section>';
  panel('Quick actions');
  echo '<div class="es-quick-grid">';
  foreach([['events','requests','Review event applications','calendar'],['uam','list','Find user accounts','users'],['venue','list','View venues','building'],['staff_tasks','list','View staff tasks','check'],['schedule','list','View staff shifts','clock']] as [$route,$task,$label,$icon]){
   echo '<a class="btn btn-outline-primary admin-quick-action" href="'.e(adminTaskLink($route,$task)).'">'.esUiIcon($icon).'<span>'.e(tr($label)).'</span></a>';
  }
  echo '</div>';endPanel();echo '</div></div>';
  roleAdminPreview();
  return;
 }
 if(roleWorkspaceName($u)==='organiser'){roleOrganiserDashboard($u);return;}
 if(roleWorkspaceName($u)==='staff'){roleStaffDashboard($u);return;}
 // Personal customer data belongs only to the customer workspace.
 if(in_array('customer',$u['roles'],true)){customerPortalView('dashboard');return;}
}
function reportView(): void {
 $u=requireRole('admin','organiser');if(isAdmin()){esReportCentreView();return;}$scope=(int)($_GET['event_id']??0);
 if(!isAdmin()&&$scope)must(eventAllowed($scope),'Outside assigned event scope.');
 $events=isAdmin()?all('SELECT id,title FROM events'):all('SELECT e.id,e.title FROM events e JOIN event_organisers eo ON eo.event_id=e.id WHERE eo.user_id=?',[$u['id']]);
 panel('Event reporting and export');echo '<form method="get"><input type="hidden" name="page" value="report"><label class="form-label">'.e(tr('Event')).'</label><select class="form-select mb-3" name="event_id"><option value="0">'.e(tr(isAdmin()?'All authorised events':'Select assigned event')).'</option>';
 foreach($events as $e)echo '<option value="'.e($e['id']).'" '.($scope===$e['id']?'selected':'').'>'.e($e['title']).'</option>';
 echo '</select><label class="form-label" for="report-format">'.e(tr('File format')).'</label><select class="form-select mb-3" id="report-format" name="report_format"><option value="xlsx">Excel workbook (.xlsx)</option><option value="pdf">PDF / print</option><option value="csv">CSV</option></select><input type="hidden" name="report_scope" value="filtered"><button class="btn btn-outline-primary" type="submit">'.e(tr('Export report')).'</button></form>';endPanel();
 $where=isAdmin()?($scope?'WHERE e.id='.(int)$scope:''):'WHERE e.id IN(SELECT event_id FROM event_organisers WHERE user_id='.(int)$u['id'].')'.($scope?' AND e.id='.(int)$scope:'');
 $rows=all('SELECT e.id,e.title,e.status,COUNT(DISTINCT o.id) booking_orders,COUNT(DISTINCT t.id) tickets_issued FROM events e LEFT JOIN event_sessions s ON s.event_id=e.id LEFT JOIN booking_orders o ON o.session_id=s.id LEFT JOIN booking_items bi ON bi.order_id=o.id LEFT JOIN tickets t ON t.booking_item_id=bi.id '.$where.' GROUP BY e.id ORDER BY e.title');
 tbl(['Event','Status','Bookings','Tickets issued'],array_map(fn($r)=>[e($r['title']),b($r['status']),e($r['booking_orders']),e($r['tickets_issued'])],$rows));
}
