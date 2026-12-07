<?php
declare(strict_types=1);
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
 // Refresh uses poll=1 so automatic requests do not reset the inactivity counter.
 if(!isAdmin())echo '<meta http-equiv="refresh" content="30;url=?page=dashboard&amp;poll=1">';
 if(isAdmin()){
  $tab=adminDashboardTab();
  if($tab==='analytics'){
   adminAnalyticsOverview();return;
  }
  if($tab==='finance'){
  $metrics=[
   'Historical paid tickets'=>(int)scalar("SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id WHERE o.status='paid' AND c.type='paid'"),
   'Net paid tickets'=>(int)scalar("SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id WHERE t.status IN ('valid','refund_pending') AND c.type='paid'"),
   'Free & complimentary tickets'=>(int)scalar("SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id WHERE c.type IN ('free','complimentary')"),
   'First check-ins'=>(int)scalar('SELECT COUNT(*) FROM checkins'),
  ];
  $gross=scalar("SELECT COALESCE(SUM(grand_total),0) FROM booking_orders WHERE status='paid'");$refunded=scalar("SELECT COALESCE(SUM(amount),0) FROM refund_transactions WHERE status='completed'");
  adminMetricCards(['Gross charged (includes customer fees)'=>money($gross),'Completed simulated refunds'=>money($refunded),'Net revenue'=>money(myr(cents($gross)-cents($refunded)))]);panel('Ticket and attendance totals');adminMetricCards($metrics);echo '<a href="'.e(url('report')).'">'.e(tr('View event reporting and PDF export')).'</a>';endPanel();
   return;
  }
  if($tab==='events'){
  $metrics=[
   'Events'=>(int)scalar('SELECT COUNT(*) FROM events'),
   'Published events'=>(int)scalar("SELECT COUNT(*) FROM events WHERE status='published'"),
  ];
  adminMetricCards($metrics);
  $events=all("SELECT e.title,e.status,COUNT(DISTINCT s.id) sessions,COUNT(DISTINCT o.id) orders FROM events e LEFT JOIN event_sessions s ON s.event_id=e.id LEFT JOIN booking_orders o ON o.session_id=s.id GROUP BY e.id ORDER BY e.id DESC LIMIT 20");
  panel('Event overview');tbl(['Event','Status','Sessions','Orders'],array_map(fn($r)=>[e($r['title']),b($r['status']),e($r['sessions']),e($r['orders'])],$events));endPanel();
   return;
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
  return;
 }
 if(hasRole('organiser')){
  $events=all('SELECT e.id,e.title,e.status FROM events e JOIN event_organisers o ON o.event_id=e.id WHERE o.user_id=? ORDER BY e.id DESC',[$u['id']]);
  $rows=[];$issued=0;foreach($events as $ev){$count=(int)scalar('SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=?',[$ev['id']]);
   $issued+=$count;$rows[]=[e($ev['title']),b($ev['status']),e($count),'<a class="btn btn-sm btn-outline-primary" href="'.e(url('events',['id'=>$ev['id']])).'">'.e(tr('Manage event')).' →</a>'];}
  echo '<section class="customer-welcome es-organiser-welcome"><div><div class="customer-welcome-kicker">'.e(tr('Organiser')).' · SICC</div><h2>'.e(tr('Welcome back')).', '.e(explode(' ',trim((string)$u['full_name']))[0]).'<span class="customer-welcome-dot">.</span></h2><a class="btn btn-light" href="'.e(url('events')).'">'.e(tr('Event requests')).' ↗</a></div><div class="customer-welcome-decoration" aria-hidden="true">SICC</div></section>';
  echo '<div class="customer-stats es-organiser-metrics">';
  foreach([['Events',count($events),'calendar'],['Published events',count(array_filter($events,fn($ev)=>$ev['status']==='published')),'check'],['Issued tickets',$issued,'ticket']] as [$label,$number,$icon])echo '<div class="customer-stat"><span>'.esUiIcon($icon).' '.e(tr($label)).'</span><strong>'.e($number).'</strong></div>';
  echo '</div>';panel('My authorised organiser events');
  if(!$rows)echo '<p class="text-muted">'.e(esUiText('No assigned events yet')).'</p><a class="btn btn-outline-primary" href="'.e(url('events')).'">'.e(tr('Event requests')).' →</a>';
  else tbl(['Event','Status','Issued tickets','Action'],$rows);endPanel();
 }
 if(hasRole('staff')){
  $shifts=all("SELECT s.*,e.title event_title FROM staff_shifts s JOIN events e ON e.id=s.event_id WHERE s.staff_user_id=? AND s.status='scheduled' ORDER BY s.start_at DESC LIMIT 20",[$u['id']]);
  panel('My staff schedule and authorised event scope');tbl(['Event','Shift begins','Shift ends','Status'],array_map(fn($s)=>[e($s['event_title']),e($s['start_at']),e($s['end_at']),b($s['status'])],$shifts));
  $tasks=all("SELECT t.title,t.status,t.due_at,e.title event_title FROM staff_tasks t JOIN events e ON e.id=t.event_id WHERE t.staff_user_id=? AND t.status IN ('pending','accepted','in_progress') ORDER BY (t.due_at IS NULL),t.due_at,t.id DESC LIMIT 10",[$u['id']]);
  panel('My staff tasks');tbl(['Task','Event','Due','Status'],array_map(fn($t)=>[e($t['title']),e($t['event_title']),e($t['due_at']??'—'),b(ucfirst(str_replace('_',' ',(string)$t['status'])))],$tasks));echo '<a href="'.e(url('staff_tasks')).'">'.e(tr('View all my tasks')).'</a>';endPanel();
  if(in_array('checkin',staffPermissions($u),true))echo '<a href="'.e(url('checkin')).'">Open live ticket check-in</a>';endPanel();
 }
 if(in_array('customer',$u['roles'],true)){
  $orders=all('SELECT o.*,s.start_at,e.title event_title FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.user_id=? ORDER BY o.id DESC LIMIT 8',[$u['id']]);
  panel('My tickets and orders');tbl(['Event','Session','Status','Total','Access'],array_map(fn($o)=>[e($o['event_title']),e($o['start_at']),b($o['status']),money($o['grand_total']),'<a href="'.e(url('booking',['order_id'=>$o['id']])).'">Open</a>'],$orders));endPanel();
  if(function_exists('customerRewardsView'))customerRewardsView($u);
  else{$balance=rewardsBalance((int)$u['id']);$ledger=all('SELECT points_delta,entry_type,created_at FROM reward_ledger WHERE user_id=? ORDER BY id DESC LIMIT 8',[$u['id']]);panel('Customer Rewards');echo '<p>Ledger-derived points balance: <strong>'.e($balance).'</strong></p>';tbl(['Points change','Type','At'],array_map(fn($r)=>[e($r['points_delta']),e($r['entry_type']),e($r['created_at'])],$ledger));endPanel();}
  recommendationView($u);
  $fav=all('SELECT e.id,e.title FROM favorites f JOIN events e ON e.id=f.event_id WHERE f.user_id=? ORDER BY e.title',[$u['id']]);if($fav){panel('Saved events');foreach($fav as $ev)echo '<p><a href="'.e(url('booking',['event_id'=>$ev['id']])).'">'.e($ev['title']).'</a></p>';endPanel();}
 }
}
function reportView(): void {
 $u=requireRole('admin','organiser');$scope=(int)($_GET['event_id']??0);
 if(!isAdmin()&&$scope)must(eventAllowed($scope),'Outside assigned event scope.');
 $events=isAdmin()?all('SELECT id,title FROM events'):all('SELECT e.id,e.title FROM events e JOIN event_organisers eo ON eo.event_id=e.id WHERE eo.user_id=?',[$u['id']]);
 panel('Event reporting · PDF export');echo '<form method="get"><input type="hidden" name="page" value="report"><label class="form-label">'.e(tr('Event')).'</label><select class="form-select mb-3" name="event_id"><option value="0">'.e(tr(isAdmin()?'All authorised events':'Select assigned event')).'</option>';
 foreach($events as $e)echo '<option value="'.e($e['id']).'" '.($scope===$e['id']?'selected':'').'>'.e($e['title']).'</option>';
 echo '</select><button class="btn btn-outline-primary" name="pdf" value="1">'.e(tr('Export PDF report')).'</button></form>';endPanel();
 $where=isAdmin()?($scope?'WHERE e.id='.(int)$scope:''):'WHERE e.id IN(SELECT event_id FROM event_organisers WHERE user_id='.(int)$u['id'].')'.($scope?' AND e.id='.(int)$scope:'');
 $rows=all('SELECT e.id,e.title,e.status,COUNT(DISTINCT o.id) booking_orders,COUNT(DISTINCT t.id) tickets_issued FROM events e LEFT JOIN event_sessions s ON s.event_id=e.id LEFT JOIN booking_orders o ON o.session_id=s.id LEFT JOIN booking_items bi ON bi.order_id=o.id LEFT JOIN tickets t ON t.booking_item_id=bi.id '.$where.' GROUP BY e.id ORDER BY e.title');
 tbl(['Event','Status','Bookings','Tickets issued'],array_map(fn($r)=>[e($r['title']),b($r['status']),e($r['booking_orders']),e($r['tickets_issued'])],$rows));
}
