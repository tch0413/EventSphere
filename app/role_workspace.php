<?php
declare(strict_types=1);
/** Presentation role only. Existing route/action authorisation remains authoritative. */
function roleWorkspaceName(?array $u): string {
 if(!$u)return 'guest';
 $roles=$u['roles']??[];$portal=$_SESSION['login_portal']??null;
 if(is_string($portal)&&in_array($portal,['admin','staff','organiser','customer'],true)&&in_array($portal,$roles,true))return $portal;
 foreach(['admin','staff','organiser','customer'] as $role)if(in_array($role,$roles,true))return $role;
 return 'guest';
}
function roleWorkspaceText(string $label): string {
 static $copy=[
 'Administrator workspace'=>['Ruang kerja pentadbir','管理员工作台','管理員工作台'],
 'Administrator'=>['Pentadbir','管理员','管理員'],
 'Organiser workspace'=>['Ruang kerja penganjur','主办方工作台','主辦方工作台'],
 'Staff workspace'=>['Ruang kerja kakitangan','员工工作台','員工工作台'],
 'Organiser'=>['Penganjur','主办方','主辦方'], 'Staff'=>['Kakitangan','员工','員工'],
 'Directory'=>['Direktori','目录','目錄'],
 'Operations'=>['Operasi','运营管理','營運管理'],
 'Main menu'=>['Menu utama','主菜单','主選單'],
 'My experience'=>['Pengalaman saya','我的体验','我的體驗'],
 'Account & help'=>['Akaun & bantuan','账户与帮助','帳戶與協助'],
 'Management'=>['Pengurusan','管理','管理'],
 'Services'=>['Perkhidmatan','服务','服務'],
 'Support'=>['Sokongan','支持','支援'],
 'Customer workspace'=>['Ruang kerja pelanggan','客户工作台','客戶工作台'],
 'Venue Directory'=>['Direktori tempat','场地目录','場地目錄'],
 'Floor Directory'=>['Direktori tingkat','楼层目录','樓層目錄'],
 'More tools'=>['Alat tambahan','更多工具','更多工具'],
 'Event performance'=>['Prestasi acara','活动表现','活動表現'],
 'My events'=>['Acara saya','我的活动','我的活動'],
 'Create event request'=>['Cipta permohonan acara','创建活动申请','建立活動申請'],
 'Pending requests'=>['Permohonan menunggu','待审申请','待審申請'],
 'Upcoming shifts'=>['Syif akan datang','即将到来的班次','即將到來的班次'],
 'My shifts'=>['Syif saya','我的班次','我的班次'],
 'My tasks'=>['Tugas saya','我的任务','我的任務'],
 'Next actions'=>['Tindakan seterusnya','下一步操作','下一步操作'],
 'Manage your SICC events and requests in one place.'=>['Urus acara dan permohonan SICC anda di satu tempat.','集中管理您的 SICC 活动和申请。','集中管理您的 SICC 活動和申請。'],
 'View your assigned shifts and tasks.'=>['Lihat syif dan tugas yang diberikan kepada anda.','查看分配给您的班次和任务。','查看分配給您的班次和任務。'],
 "Here's an overview of your upcoming shifts and assigned tasks."=>['Berikut ialah ringkasan syif akan datang dan tugas yang diberikan kepada anda.','这是您即将到来的班次和分配任务的概览。','這是您即將到來的班次和指派任務的概覽。'],
 'No upcoming shifts'=>['Tiada syif akan datang','暂无即将到来的班次','暫無即將到來的班次'],
 'No outstanding tasks'=>['Tiada tugas tertunggak','暂无待办任务','暫無待辦任務'],
 'Recommended events'=>['Acara disyorkan','推荐活动','推薦活動'],
 'No upcoming bookings yet'=>['Tiada tempahan akan datang','暂无即将开始的预订','暫無即將開始的預訂'],
 'View rewards'=>['Lihat ganjaran','查看奖励','查看獎勵'],
 'Event status overview'=>['Ringkasan status acara','活动状态概览','活動狀態概覽'],
 'My EventSphere'=>['EventSphere Saya','我的 EventSphere','我的 EventSphere'],
 ];
 $index=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);
 return $index!==false&&isset($copy[$label])?$copy[$label][$index]:tr($label);
}
function roleOperationsWorkspace(?array $u,string $page): string {
 if(!$u||customerWorkspaceActive($u,$page)||adminWorkspaceActive($u,$page))return '';
 $role=roleWorkspaceName($u);
 $common=['dashboard','support','notifications','account','mfa','home','floor','event_details','booking'];
 $extra=match($role){'organiser'=>['events','venue','session','category','report','rewards','schedule','customer_bookings','customer_tickets','customer_rewards','customer_favorites','customer_recommendations','customer_events'],'staff'=>['staff_tasks','schedule','checkin','event_category'],default=>[]};
 return in_array($role,['organiser','staff'],true)&&in_array($page,array_merge($common,$extra),true)?$role:'';
}
function roleOrganiserEventView(): string {
 if(isset($_GET['application_id'])||isset($_GET['venue_request'])||!empty($_SESSION['event_application_draft']))return 'create';
 $v=$_GET['organiser_view']??'requests';
 return is_string($v)&&in_array($v,['requests','events','create'],true)?$v:'requests';
}
function roleOperationsLinks(array $u,string $role): array {
 $links=[['dashboard','Dashboard','grid',[]]];
 if($role==='organiser'){
  array_push($links,['events','My events','calendar',['organiser_view'=>'events']],['events','Event requests','document',['organiser_view'=>'requests']],['venue','Venue Directory','map-pin',[]],['floor','Floor Directory','layers',[]],['session','Event sessions','clock',[]],['category','Ticket categories','ticket',[]],['rewards','Promotional campaigns','gift',[]],['schedule','Staff shifts','users',[]]);
 }else{
  array_push($links,['staff_tasks','My tasks','check',[]],['schedule','My shifts','calendar',[]]);
  if(in_array('checkin',staffPermissions($u),true))$links[]=['checkin','Admission control','ticket',[]];
  if(function_exists('eventCategoryAccess')&&eventCategoryAccess($u))$links[]=['event_category','Event categories','grid',[]];
 }
 $links[]=['support','Support','message',[]];if($role==='staff')$links[]=['floor','Floor Directory','layers',[]];
 return $links;
}
function roleOperationsSidebar(string $page,array $u,string $role): void {
 $label=$role==='organiser'?'Organiser workspace':'Staff workspace';
 echo '<div class="customer-mobile-menu"><button class="btn btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#operationsSidebar" aria-controls="operationsSidebar" aria-expanded="false">☰ '.e(roleWorkspaceText($label)).'</button></div><aside class="customer-sidebar collapse role-operations-sidebar" id="operationsSidebar" aria-label="'.e(roleWorkspaceText($label)).'"><div class="customer-side-logo"><span class="customer-side-emblem" aria-hidden="true"><img src="assets/brand/eventsphere-mark.svg" alt="" width="38" height="38"></span><span>'.e(APP_NAME).'<small>'.e(roleWorkspaceText($label)).'</small></span></div>';
 $link=function(array $entry)use($page):void{[$route,$text,$icon,$params]=$entry;$active=$route===$page;
  if($active&&$route==='events')$active=($params['organiser_view']===(isset($_GET['id'])?'events':(roleOrganiserEventView()==='events'?'events':'requests')));
  echo '<a class="customer-side-link'.($active?' active':'').'" href="'.e(url($route,$params)).'"'.($active?' aria-current="page"':'').'>'.esUiIcon($icon).'<span>'.e(roleWorkspaceText($text)).'</span></a>';
 };
 $entries=roleOperationsLinks($u,$role);
 if($role==='organiser'){
  $groups=['Directory'=>['venue','floor'],'Operations'=>['session','category','rewards','schedule']];
  foreach($entries as $entry)if(in_array($entry[0],['dashboard','events'],true))$link($entry);
  foreach($groups as $heading=>$routes){
   echo '<div class="role-sidebar-section" role="group" aria-label="'.e(roleWorkspaceText($heading)).'"><div class="role-sidebar-heading">'.e(roleWorkspaceText($heading)).'</div>';
   foreach($entries as $entry)if(in_array($entry[0],$routes,true))$link($entry);
   echo '</div>';
  }
  foreach($entries as $entry)if($entry[0]==='support')$link($entry);
 }else{
  foreach($entries as $entry)if($entry[0]==='dashboard')$link($entry);
  foreach(['Operations'=>['staff_tasks','schedule','checkin','event_category'],'Directory'=>['floor'],'Support'=>['support']] as $heading=>$routes){
   echo '<div class="role-sidebar-section" role="group" aria-label="'.e(roleWorkspaceText($heading)).'"><div class="role-sidebar-heading">'.e(roleWorkspaceText($heading)).'</div>';
   foreach($entries as $entry)if(in_array($entry[0],$routes,true))$link($entry);
   echo '</div>';
  }
 }
 echo '</aside>';
}
function roleDashboardHero(array $u,string $role,string $desc,array $actions): void {
 $first=trim(explode(' ',trim((string)$u['full_name']))[0]??'');
 echo '<section class="role-hero role-hero-'.e($role).'"><div class="role-hero-content"><p class="role-kicker">'.e(roleWorkspaceText(ucfirst($role).' workspace')).'</p><h1>'.e(tr('Welcome back')).($first!==''?', '.e($first):'').'<span>.</span></h1><p>'.e(roleWorkspaceText($desc)).'</p>';
 if($actions){echo '<div class="role-page-actions">';foreach($actions as $i=>[$page,$label,$params])echo '<a class="btn '.($i===0?'btn-primary':'btn-light').'" href="'.e(url($page,$params)).'">'.e(roleWorkspaceText($label)).' →</a>';echo '</div>';}
 echo '</div></section>';
}
function roleDashboardMetrics(array $metrics): void {
 echo '<div class="role-metrics">';foreach($metrics as [$label,$value,$icon,$page,$params])echo '<a class="role-metric" href="'.e(url($page,$params)).'"><span class="role-metric-icon">'.esUiIcon($icon).'</span><span><small>'.e(roleWorkspaceText($label)).'</small><strong>'.e(number_format((int)$value)).'</strong></span><span class="role-arrow" aria-hidden="true">→</span></a>';echo '</div>';
}
function roleOrganiserDashboard(array $u): void {
 $uid=(int)$u['id'];
 $events=all('SELECT e.id,e.title,e.status,v.name venue_name,(SELECT MIN(s.start_at) FROM event_sessions s WHERE s.event_id=e.id AND s.status=\'scheduled\' AND s.start_at>=NOW()) next_start FROM events e JOIN venues v ON v.id=e.venue_id WHERE EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=e.id AND eo.user_id=?) ORDER BY (next_start IS NULL),next_start,e.id DESC LIMIT 5',[$uid]);
 $published=(int)scalar("SELECT COUNT(*) FROM events e WHERE e.status='published' AND EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=e.id AND eo.user_id=?)",[$uid]);
 $issued=(int)scalar('SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=s.event_id AND eo.user_id=?)',[$uid]);
 $pending=(int)scalar("SELECT COUNT(*) FROM event_applications WHERE applicant_id=? AND status IN ('pending','under_review','revision')",[$uid]);
 $sessions=(int)scalar("SELECT COUNT(*) FROM event_sessions s JOIN events e ON e.id=s.event_id WHERE s.status='scheduled' AND e.status IN ('published','ongoing') AND s.start_at>=NOW() AND EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=s.event_id AND eo.user_id=?)",[$uid]);
 roleDashboardHero($u,'organiser','Manage your SICC events and requests in one place.',[['events','Create event request',['organiser_view'=>'create']],['events','My events',['organiser_view'=>'events']]]);
 roleDashboardMetrics([['Published events',$published,'calendar','events',['organiser_view'=>'events']],['Issued tickets',$issued,'ticket','events',['organiser_view'=>'events']],['Pending requests',$pending,'document','events',['organiser_view'=>'requests']],['Upcoming sessions',$sessions,'clock','session',[]]]);
 echo '<div class="role-dashboard-grid"><section class="card role-panel role-panel-full"><div class="role-panel-heading"><h2>'.e(roleWorkspaceText('My events')).'</h2><a href="'.e(url('events',['organiser_view'=>'events'])).'">'.e(esUiText('View all')).' →</a></div>';
 if(!$events)echo '<div class="role-empty">'.esUiIcon('calendar').'<p>'.e(esUiText('No assigned events yet')).'</p><a class="btn btn-outline-primary" href="'.e(url('events',['organiser_view'=>'create'])).'">'.e(roleWorkspaceText('Create event request')).'</a></div>';
 else tbl(['Event','Venue','Next session','Status','Action'],array_map(fn($ev)=>[e($ev['title']),e($ev['venue_name']),e($ev['next_start']??'—'),b($ev['status']),'<a class="btn btn-sm btn-outline-primary" href="'.e(url('events',['id'=>$ev['id']])).'">'.e(tr('Event details')).'</a>'],$events));
 echo '</section></div>';
}
function roleStaffDashboard(array $u): void {
 $uid=(int)$u['id'];
 $shifts=all("SELECT s.start_at,s.end_at,e.title event_title FROM staff_shifts s JOIN events e ON e.id=s.event_id WHERE s.staff_user_id=? AND s.status='scheduled' AND s.end_at>=NOW() ORDER BY s.start_at LIMIT 5",[$uid]);
 $tasks=all("SELECT t.title,t.status,t.due_at,e.title event_title FROM staff_tasks t JOIN events e ON e.id=t.event_id WHERE t.staff_user_id=? AND t.status IN ('pending','accepted','in_progress') ORDER BY (t.due_at IS NULL),t.due_at,t.id DESC LIMIT 5",[$uid]);
 $shiftCount=(int)scalar("SELECT COUNT(*) FROM staff_shifts WHERE staff_user_id=? AND status='scheduled' AND end_at>=NOW()",[$uid]);
 $taskCount=(int)scalar("SELECT COUNT(*) FROM staff_tasks WHERE staff_user_id=? AND status IN ('pending','accepted','in_progress')",[$uid]);
 roleDashboardHero($u,'staff',"Here's an overview of your upcoming shifts and assigned tasks.",[]);
 roleDashboardMetrics([['Upcoming shifts',$shiftCount,'calendar','schedule',[]],['My tasks',$taskCount,'check','staff_tasks',[]]]);
 echo '<div class="role-dashboard-grid role-staff-grid"><section class="card role-panel"><div class="role-panel-heading"><h2>'.e(roleWorkspaceText('Upcoming shifts')).'</h2><a href="'.e(url('schedule')).'">'.e(esUiText('View all')).' →</a></div>';
 if($shifts)roleStaffCompactTable(['Event','Date','Time (MYT)'],array_map(fn($s)=>[e($s['event_title']),e(roleStaffFormatShiftDateRange($s['start_at']??null,$s['end_at']??null)),e(roleStaffFormatTimeRange($s['start_at']??null,$s['end_at']??null))],$shifts),'dashboard-shifts');else echo '<div class="role-empty">'.e(roleWorkspaceText('No upcoming shifts')).'</div>';
 echo '</section><section class="card role-panel"><div class="role-panel-heading"><h2>'.e(tr('My staff tasks')).'</h2><a href="'.e(url('staff_tasks')).'">'.e(esUiText('View all')).' →</a></div>';
 if($tasks)roleStaffCompactTable(['Task / Event','Due Date','Status'],array_map(fn($t)=>['<strong class="role-staff-task-title'.(strtolower(trim((string)$t['status']))==='pending'?' role-staff-task-title--pending':'').'">'.e($t['title']).'</strong><small class="role-staff-task-event">'.e($t['event_title']).'</small>',roleStaffFormatDueDate($t['due_at']??null),roleStaffTaskStatusBadge((string)$t['status'])],$tasks),'dashboard-tasks');else echo '<div class="role-empty">'.e(roleWorkspaceText('No outstanding tasks')).'</div>';
 echo '</section></div>';
}
function roleStaffDateTime(?string $value): ?DateTimeImmutable {
 if($value===null||trim($value)==='')return null;
 return new DateTimeImmutable($value,new DateTimeZone(APP_TZ));
}
function roleStaffFormatShiftDateRange(?string $start,?string $end): string {
 $startAt=roleStaffDateTime($start);$endAt=roleStaffDateTime($end);
 if(!$startAt)return '—';
 $startDate=$startAt->format('d M Y');
 return $endAt&&$endAt->format('Y-m-d')!==$startAt->format('Y-m-d')?$startDate.' – '.$endAt->format('d M Y'):$startDate;
}
function roleStaffFormatTimeRange(?string $start,?string $end): string {
 $startAt=roleStaffDateTime($start);$endAt=roleStaffDateTime($end);
 return $startAt&&$endAt?$startAt->format('g:i A').' – '.$endAt->format('g:i A'):'—';
}
function roleStaffFormatDueDate(?string $value): string {
 $dueAt=roleStaffDateTime($value);
 return $dueAt?'<span>'.e($dueAt->format('d M Y')).'</span><small class="role-staff-task-due-time">'.e($dueAt->format('g:i A')).' MYT</small>':'—';
}
function roleStaffCompactTable(array $headers,array $rows,string $variant=''): void {
 $modifier=$variant!==''?' role-staff-responsive-table--'.e($variant):'';
 echo '<div class="role-staff-table-wrap"><table class="table table-hover align-middle role-staff-responsive-table'.$modifier.'"><thead class="role-staff-responsive-table-head"><tr>';
 foreach($headers as $header)echo '<th scope="col">'.e(tr($header)).'</th>';
 echo '</tr></thead><tbody>';
 if(!$rows)echo '<tr><td class="role-staff-table-empty" colspan="'.count($headers).'">'.e(tr('No records yet.')).'</td></tr>';
 else foreach($rows as $row){echo '<tr>';foreach($headers as $index=>$header)echo '<td data-label="'.e(tr($header)).'">'.($row[$index]??'').'</td>';echo '</tr>';}
 echo '</tbody></table></div>';
}
function roleStaffTaskStatusBadge(string $status): string {
 $key=strtolower(trim($status));
 [$class,$label]=match($key){
  'pending'=>['pending','Pending'],
  'accepted'=>['accepted','Accepted'],
  'in progress','in_progress'=>['in-progress','In progress'],
  'completed'=>['completed','Completed'],
  'rejected'=>['rejected','Rejected'],
  'cancelled'=>['cancelled','Cancelled'],
  default=>['neutral',$key===''?'Unknown':ucwords(str_replace(['_','-'],' ',$key))]
 };
 return '<span class="role-staff-task-status role-staff-task-status--'.e($class).'">'.e(tr($label)).'</span>';
}

/** Compact read-only previews, detailed analytics remain on their existing routes. */
function roleAdminPreview(): void {
 $period=analyticsPeriod(['range'=>'30d']);$bookings=analyticsSeries('bookings',$period);
 $statuses=all('SELECT status,COUNT(*) total FROM events GROUP BY status ORDER BY status');
 $total=array_sum(array_map(fn($r)=>(int)$r['total'],$statuses));
 echo '<div class="role-admin-preview"><section class="card role-panel"><div class="role-panel-heading"><h2>'.e(tr('Paid bookings')).'</h2><a href="'.e(url('dashboard',['tab'=>'analytics','range'=>'30d'])).'">'.e(tr('Last 30 days')).' →</a></div>'.analyticsSvg($bookings,'count').'</section><section class="card role-panel"><div class="role-panel-heading"><h2>'.e(roleWorkspaceText('Event status overview')).'</h2><a href="'.e(url('dashboard',['tab'=>'events'])).'">'.e(esUiText('View all')).' →</a></div>';
 if(!$statuses)echo '<div class="role-empty">'.e(tr('No records yet.')).'</div>';
 else foreach($statuses as $r){$count=(int)$r['total'];$percent=$total?round(100*$count/$total,2):0;echo '<div class="role-status-row"><span>'.e(tr(ucfirst((string)$r['status']))).'</span><span>'.e(number_format($count)).'</span><span class="role-status-track" aria-hidden="true"><span style="width:'.e($percent).'%"></span></span></div>';}
 echo '</section></div>';
}
