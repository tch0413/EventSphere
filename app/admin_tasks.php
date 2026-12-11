<?php
declare(strict_types=1);
/** Presentation routing only: existing view/POST authorization remains authoritative. */
function adminTaskGroups(): array {
 return [
 'Overview'=>[['dashboard','decisions','Decision centre'],['dashboard','automation','Automation centre'],['dashboard','analytics','Sales & analytics'],['report','','Reports']],
 'Events'=>[['events','requests','Event applications'],['events','list','Event directory'],['event_category','list','Event categories'],['session','list','Event sessions']],
 'Venue directory'=>[['venue','list','Venue directory']],
 'Booking Management'=>[['booking','list','Bookings'],['checkin','scan','Admission control']],
 'User account'=>[['uam','list','Staff'],['uam','list','Organizer'],['uam','list','Customer']],
 'Customer care'=>[['support','list','Support cases'],['support','refunds','Refund requests'],['policy','list','Refund policies']],
 'Rewards & offers'=>[['rewards','loyalty','Loyalty settings'],['rewards','promotions','Promotional campaigns'],['rewards','bundles','Ticket bundles']]
 ];
}
/** Account workspace context is presentation-only; existing handlers enforce access. */
function adminAccountScope(string $page): ?string {
 if(in_array($page,['staff_tasks','schedule'],true))return 'staff';
 if($page!=='uam')return null;
 $task=adminTaskCurrent('uam');
 if(in_array($task,['create','permissions'],true))return 'staff';
 if(in_array($task,['organize','assign','revoke'],true))return 'organiser';
 $scope=$_GET['account_type']??null;
 if(is_string($scope)&&in_array($scope,['staff','organiser','customer','all'],true))return $scope;
 return 'all';
}
function adminAccountTabs(string $scope): array {
 return match($scope){
 'staff'=>[['uam','list','Staff account','users'],['uam','permissions','Staff permission','check'],['staff_tasks','list','Staff tasks','check'],['schedule','list','Staff shifts','calendar']],
 'organiser'=>[['uam','list','Organizer account','users'],['uam','organize','Organize event','calendar'],['uam','revoke','Organizer permission','shield']],
 'customer'=>[['uam','list','Customer account','users']],
 default=>[['uam','list','User accounts','users'],['uam','roles','Assign account roles','check']]};
}
function adminAccountLabel(string $label): string {
 $labels=[
 'User account'=>['Akaun pengguna','用户账户','使用者帳戶'],
 'Staff overview'=>['Gambaran kakitangan','员工概览','員工概覽'],
 'Organizer overview'=>['Gambaran penganjur','主办方概览','主辦方概覽'],
 'Customer overview'=>['Gambaran pelanggan','客户概览','客戶概覽'],
 'Organizer'=>['Penganjur','主办方','主辦方'],
 'Staff account'=>['Akaun kakitangan','员工账户','員工帳戶'],
 'Staff permission'=>['Kebenaran kakitangan','员工权限','員工權限'],
 'Organizer account'=>['Akaun penganjur','主办方账户','主辦方帳戶'],
 'Organize event'=>['Urus acara','组织活动','組織活動'],
 'Organizer permission'=>['Kebenaran penganjur','主办方权限','主辦方權限'],
 'All accounts'=>['Semua akaun','所有账户','所有帳戶'],
 'All staff categories'=>['Semua kategori kakitangan','所有员工类别','所有員工類別'],
 'Staff category'=>['Kategori kakitangan','员工类别','員工類別'],
 'Assign event access'=>['Beri akses acara','分配活动访问权限','分配活動存取權限'],
 'Permission'=>['Kebenaran','权限','權限'],
 'Search organizer or event'=>['Cari penganjur atau acara','搜索主办方或活动','搜尋主辦方或活動'],
 'All events'=>['Semua acara','所有活动','所有活動'],
 'Assigned events'=>['Acara ditugaskan','已分配活动','已分配活動'],
 'No assigned events'=>['Tiada acara ditugaskan','无已分配活动','無已分配活動'],
 'Event permission'=>['Kebenaran acara','活动权限','活動權限'],
 'Revoke access'=>['Tarik balik akses','撤销访问权限','撤銷存取權限'],
 'No event selected'=>['Tiada acara dipilih','未选择活动','未選擇活動'],
 'Account status'=>['Status akaun','账户状态','帳戶狀態'],
 'Granted'=>['Diberikan','已授权','已授權'],
 'Search by name, email or ID'=>['Cari nama, e-mel atau ID','搜索姓名、邮箱或编号','搜尋姓名、電郵或編號'],
 ];
 $i=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);
 return $i!==false&&isset($labels[$label])?$labels[$label][$i]:tr($label);
}
function adminAccountToolbar(string $page): void {
 $scope=adminAccountScope($page);if($scope===null)return;
 $task=adminTaskCurrent($page);
 $title=match($scope){'staff'=>'Staff overview','organiser'=>'Organizer overview','customer'=>'Customer overview',default=>'User accounts'};
 echo '<div class="es-account-heading"><h1>'.e(adminAccountLabel($title)).'</h1><div class="es-account-heading-actions">';
 $primary=null;
 if($scope==='staff'&&$page==='uam'&&$task==='list'&&!isset($_GET['selected_user']))$primary=['uam','create','Create staff account',[]];
 if($scope==='staff'&&$page==='uam'&&$task==='permissions'&&!isset($_GET['edit_category'])&&!isset($_GET['create_category']))$primary=['uam','permissions','Create staff category',['create_category'=>'1']];
 if($scope==='staff'&&in_array($page,['schedule','staff_tasks'],true)&&$task==='list')$primary=[$page,'create',$page==='schedule'?'Create shift':'Create task',[]];
 if($scope==='organiser'&&$task==='revoke'&&!isset($_GET['selected_user']))$primary=['uam','assign','Assign event access',[]];
 if($primary)echo '<a class="es-account-create btn" href="'.e(adminTaskLink($primary[0],$primary[1],$primary[3])).'">+ '.e(adminAccountLabel($primary[2])).'</a>';
 echo '</div></div><nav class="es-account-tabs es-account-tabs-'.e($scope).'" aria-label="'.e(adminAccountLabel('User account')).'">';
 foreach(adminAccountTabs($scope) as [$route,$key,$label,$icon]){
  $active=$page===$route&&($task===$key||($route!=='uam'&&$task==='create')||($scope==='staff'&&$key==='list'&&$task==='create')||($scope==='organiser'&&$key==='revoke'&&$task==='assign'));
  $params=$route==='uam'&&$key==='list'?['account_type'=>$scope]:[];
  echo '<a class="es-account-tab'.($active?' active':'').'" href="'.e(adminTaskLink($route,$key,$params)).'"'.($active?' aria-current="page"':'').'>'.esUiIcon($icon).'<span>'.e(adminAccountLabel($label)).'</span></a>';
 }
 echo '</nav>';
 // Keep administrator accounts and legacy role assignment discoverable, without adding sidebar entries.
 if($scope==='all')echo '<div class="es-account-secondary"><a href="'.e(adminTaskLink('uam','list',['account_type'=>'staff'])).'">'.e(tr('Staff')).'</a></div>';
 if($scope==='organiser'&&$task==='assign')echo '<div class="es-account-secondary"><a href="'.e(adminTaskLink('uam','revoke')).'">← '.e(adminAccountLabel('Organizer permission')).'</a></div>';
 if($scope==='staff'&&in_array($page,['schedule','staff_tasks'],true)&&$task==='create')echo '<div class="es-account-secondary"><a href="'.e(adminTaskLink($page,'list')).'">← '.e(tr('Back to records')).'</a></div>';
 if($page==='uam'&&($task==='create'||$task==='permissions'&&(isset($_GET['edit_category'])||isset($_GET['create_category']))))echo '<div class="es-account-secondary"><a href="'.e(adminTaskLink('uam',$task==='create'?'list':'permissions',['account_type'=>'staff'])).'">← '.e(tr('Back to records')).'</a></div>';
 if($page==='uam'&&isset($_GET['selected_user']))echo '<div class="es-account-secondary"><a href="'.e(adminTaskLink('uam',$task,['account_type'=>$scope])).'">← '.e(tr('Back to records')).'</a></div>';
}
function adminTaskOptions(string $page): array {
 return match($page){
 'events'=>isset($_GET['id'])?['details'=>'Event details','status'=>'Event status','translations'=>'Event translations','sessions'=>'Event sessions']:['requests'=>'Event applications','list'=>'Event directory'],
 'event_category'=>['list'=>'Event categories'],
 'venue'=>['list'=>'Venue directory','create'=>'Add venue','layouts'=>'Venue layouts','layout_form'=>'Add layout','blocks'=>'Venue availability','block_form'=>'Block venue'],
 'session'=>['list'=>'Event sessions','create'=>'Create session'], 'category'=>['list'=>'Ticket types','create'=>'Create ticket type'],
 'uam'=>['list'=>'User accounts','create'=>'Create staff account','permissions'=>'Staff permissions','roles'=>'Assign account roles','organize'=>'Organize event','assign'=>'Assign event organisers','revoke'=>'Revoke event access'],
 'schedule'=>['list'=>'Staff shifts','create'=>'Create shift'],
 'staff_tasks'=>['list'=>'Staff tasks','create'=>'Create task'],
 'booking'=>isset($_GET['order_id'])?['detail'=>'Booking details','order_tickets'=>'Order tickets','order_payments'=>'Order payments']:['list'=>'Bookings','tickets'=>'Issued tickets','payments'=>'Payment transactions','complimentary'=>'Complimentary tickets'],
 'support'=>isset($_GET['id'])?['detail'=>'Case conversation','manage'=>'Update case','decision'=>'Refund decision']: (isset($_GET['ticket_id'])?['ticket_refund'=>'Request refund']:['list'=>'Support cases','refunds'=>'Refund requests','create'=>'Create support case']),
 'policy'=>['list'=>'Refund policies','template'=>'Create policy template','publish'=>'Publish policy'],
 'rewards'=>['loyalty'=>'Loyalty settings','promotions'=>'Promotional campaigns','promo_create'=>'Create campaign','promo_edit'=>'Edit campaign','bundles'=>'Ticket bundles','bundle_create'=>'Create bundle'],
 'checkin'=>['scan'=>'Admission control','history'=>'Admission history','detail'=>'Admission record'],default=>[]};
}
function adminTaskCurrent(string $page): string {
 $options=adminTaskOptions($page); if(!$options)return '';
 if($page==='venue'&&isset($_GET['edit_layout']))return 'layout_form';
 if(($page==='venue'&&(isset($_GET['prefill'])||isset($_GET['edit'])))||(in_array($page,['session','category','schedule','staff_tasks'],true)&&isset($_GET['edit'])))return 'create';
 $task=$_GET['task']??'';return is_string($task)&&isset($options[$task])?$task:array_key_first($options);
}
function adminTaskEnabled(): bool {return adminWorkspaceActive(user(),(string)($_GET['page']??'home'));}
function adminTaskIs(string $task): bool {return !adminTaskEnabled()||adminTaskCurrent((string)($_GET['page']??'home'))===$task;}
function adminTaskLink(string $page,string $task,array $params=[]): string {
 if($page==='dashboard')return url($page,$task==='overview'?[]:['tab'=>$task]);
 return url($page,$params+($task!==''?['task'=>$task]:[]));
}
function adminTaskTitle(string $page,string $fallback): string {
 $task=adminTaskCurrent($page);$options=adminTaskOptions($page);
 if(isset($_GET['edit'])&&$task==='create')return match($page){'venue'=>'Edit venue','session'=>'Edit session','category'=>'Edit ticket type','schedule'=>'Edit shift','staff_tasks'=>'Edit staff task',default=>$options[$task]??$fallback};
 if(isset($_GET['edit_layout'])&&$task==='layout_form')return 'Edit venue layout';
 if(in_array($page,['booking','category'],true)&&function_exists('bookingManagementText')){
  if($page==='booking'&&!isset($_GET['order_id'])||$page==='category'&&$task==='list')return bookingManagementText('Booking Management');
  if($page==='booking'&&isset($_GET['order_id']))return bookingManagementText(match($task){'order_tickets'=>'Order tickets','order_payments'=>'Order payments',default=>'Booking details'});
 }
 $title=$options[$task]??$fallback;
 return in_array($page,['booking','category'],true)&&function_exists('bookingManagementText')?bookingManagementText($title):$title;
}
function adminTaskToolbar(string $page): void {
 if(($page==='booking'&&isset($_GET['event_id'])&&!isset($_GET['order_id']))||($page==='category'&&adminTaskCurrent($page)==='list'))return;
 if($page==='support' && function_exists('careReady') && careReady() && !isset($_GET['ticket_id'])){
  $id=careQueryInt('id');$refund=$id?scalar('SELECT type FROM support_cases WHERE id=?',[$id])==='refund':(careQueryText('task')==='refunds'||careQueryText('care')==='refunds');
  if(!$refund)return;
 }
 $task=adminTaskCurrent($page);$options=adminTaskOptions($page);if(!$options)return;
 $crossLinks=null;
 if($page==='booking'&&!isset($_GET['order_id'])&&isset($_GET['event_id'])&&in_array($task,['list','payments'],true)){
  $crossLinks=[['booking','list','Bookings'],['booking','payments','Payment transactions']];
 }elseif($page==='booking'&&!isset($_GET['order_id'])&&isset($_GET['event_id'])&&in_array($task,['tickets','complimentary'],true)){
  $crossLinks=[['booking','tickets','Issued tickets'],['category','list','Ticket types'],['booking','complimentary','Complimentary tickets']];
 }elseif($page==='category'&&isset($_GET['event_id'])&&$task==='list'){
  $crossLinks=[['booking','tickets','Issued tickets'],['category','list','Ticket types'],['booking','complimentary','Complimentary tickets']];
 }elseif($page==='checkin'&&in_array($task,['scan','history','detail'],true)){
  $crossLinks=[['checkin','scan','Admission control'],['checkin','history','Admission history']];
 }
 $links=$crossLinks===null?match($page){
 'events'=>isset($_GET['id'])?['details','status','translations','sessions']:['requests','list'],
 'venue'=>match($task){'list','create'=>['list','create'],'layouts','layout_form'=>['layouts','layout_form'],default=>['blocks','block_form']},
 'uam'=>in_array($task,['list','create'],true)?['list','create']:[], 'booking'=>isset($_GET['order_id'])?['detail','order_tickets','order_payments']:[],
 'support'=>isset($_GET['id'])?['detail','manage','decision']:(isset($_GET['ticket_id'])?[]:['list','refunds','create']),
 'rewards'=>match($task){'promotions','promo_create','promo_edit'=>['promotions','promo_create'],'bundles','bundle_create'=>['bundles','bundle_create'],default=>[]},
 'policy'=>['list','template','publish'], 'checkin'=>[],default=>array_keys($options)}:null;
 $params=[];foreach(['id','order_id','event_id'] as $k)if(isset($_GET[$k])&&is_scalar($_GET[$k]))$params[$k]=(string)$_GET[$k];
 if(isset($_GET['id'])||isset($_GET['order_id']))echo '<a class="admin-back" href="'.e(adminTaskLink($page,$page==='support'&&!empty($refund)?'refunds':'list')).'">← '.e(tr('Back to records')).'</a>';
 if($crossLinks!==null){
  if(count($crossLinks)<2)return;
  $crossParams=[];
  if(in_array($page,['booking','category'],true)&&isset($_GET['event_id'])&&is_scalar($_GET['event_id'])){
   $crossParams['event_id']=(string)$_GET['event_id'];
   foreach(['event_search','event_status','event_from','event_to','event_page'] as $key)if(isset($_GET[$key])&&is_scalar($_GET[$key]))$crossParams[$key]=(string)$_GET[$key];
  }
  echo '<nav class="admin-task-nav" aria-label="'.e(tr('Related actions')).'">';
  foreach($crossLinks as [$route,$key,$label]){
   $selected=$page===$route&&($task===$key||$page==='checkin'&&$task==='detail'&&$key==='history');
   if($page==='category'&&$key==='list'&&in_array($task,['list','create'],true))$selected=true;
   $label=function_exists('bookingManagementText')?bookingManagementText($label):tr($label);
   echo '<a class="admin-task-link'.($selected?' active':'').'" href="'.e(adminTaskLink($route,$key,$crossParams)).'"'.($selected?' aria-current="page"':'').'>'.e($label).'</a>';
  }
  echo '</nav>';return;
 }
 if(count($links??[])<2)return;
 echo '<nav class="admin-task-nav" aria-label="'.e(tr('Related actions')).'">';
 foreach($links as $k){if(!isset($options[$k]))continue;$selected=$task===$k;echo '<a class="admin-task-link'.($selected?' active':'').'" href="'.e(adminTaskLink($page,$k,$params)).'"'.($selected?' aria-current="page"':'').'>'.e(tr($options[$k])).'</a>';}
 echo '</nav>';
}
function adminTaskRecordList(string $kind): void {
 requireRole('admin');
 if($kind==='tickets'){
 $rows=all('SELECT t.ticket_code,t.status,t.checked_in_at,c.name category_name,o.id order_id,o.booking_ref,e.title FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id ORDER BY t.id DESC LIMIT 100');
 echo '<p class="text-muted">Latest 100 issued tickets. Open the linked booking for details.</p>';
 tbl(['Ticket reference','Event','Ticket type','Status','Checked in','Booking'],array_map(fn($r)=>[e($r['ticket_code']),e($r['title']),e($r['category_name']),b($r['status']),e($r['checked_in_at']??'—'),'<a href="'.e(url('booking',['order_id'=>$r['order_id'],'task'=>'order_tickets'])).'">'.e($r['booking_ref']).'</a>'],$rows));
 }else{
 $rows=all('SELECT p.method,p.status,p.amount,p.created_at,o.id order_id,o.booking_ref FROM payment_transactions p JOIN booking_orders o ON o.id=p.order_id ORDER BY p.id DESC LIMIT 100');
 echo '<p class="text-muted">Latest 100 simulated payment attempts. Refunds are reviewed under Customer care.</p>';
 tbl(['Booking','Method','Status','Amount (MYR)','Recorded at'],array_map(fn($r)=>['<a href="'.e(url('booking',['order_id'=>$r['order_id'],'task'=>'order_payments'])).'">'.e($r['booking_ref']).'</a>',e($r['method']),b($r['status']),money($r['amount']),e($r['created_at'])],$rows));
 }
}
