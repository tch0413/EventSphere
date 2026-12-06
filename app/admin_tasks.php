<?php
declare(strict_types=1);
/** Presentation routing only: existing view/POST authorization remains authoritative. */
function adminTaskGroups(): array {
 return [
 'Insights'=>[['dashboard','overview','Overview'],['dashboard','analytics','Sales & analytics'],['dashboard','finance','Revenue summary'],['dashboard','events','Event performance'],['report','','Reports']],
 'Events & venues'=>[['events','requests','Event applications'],['events','list','Event directory'],['event_category','list','Event categories'],['venue','list','Venue directory'],['venue','layouts','Venue layouts'],['venue','blocks','Venue availability'],['session','list','Event sessions']],
 'Ticket operations'=>[['booking','list','Bookings'],['booking','tickets','Issued tickets'],['booking','payments','Payment transactions'],['booking','complimentary','Complimentary tickets'],['category','list','Ticket types'],['checkin','scan','Scan tickets'],['checkin','manual','Manual check-in'],['checkin','history','Admission history']],
 'People & staffing'=>[['uam','list','User accounts'],['uam','create','Create staff account'],['uam','permissions','Staff permissions'],['uam','reset','Staff password reset'],['uam','roles','Assign account roles'],['uam','assign','Assign event organisers'],['uam','revoke','Revoke event access'],['staff_tasks','list','Staff tasks'],['schedule','list','Staff shifts']],
 'Customer care'=>[['support','list','Support cases'],['support','refunds','Refund requests'],['policy','list','Refund policies']],
 'Rewards & offers'=>[['rewards','loyalty','Loyalty settings'],['rewards','promotions','Promotional campaigns'],['rewards','bundles','Ticket bundles']]
 ];
}
function adminTaskOptions(string $page): array {
 return match($page){
 'events'=>isset($_GET['id'])?['details'=>'Event details','status'=>'Event status','translations'=>'Event translations','sessions'=>'Event sessions']:['requests'=>'Event applications','list'=>'Event directory'],
 'event_category'=>['list'=>'Event categories'],
 'venue'=>['list'=>'Venue directory','create'=>'Add venue','layouts'=>'Venue layouts','layout_form'=>'Add layout','blocks'=>'Venue availability','block_form'=>'Block venue'],
 'session'=>['list'=>'Event sessions','create'=>'Create session'], 'category'=>['list'=>'Ticket types','create'=>'Create ticket type'],
 'uam'=>['list'=>'User accounts','create'=>'Create staff account','permissions'=>'Staff permissions','reset'=>'Staff password reset','roles'=>'Assign account roles','assign'=>'Assign event organisers','revoke'=>'Revoke event access'],
 'schedule'=>['list'=>'Staff shifts','create'=>'Create shift'],
 'staff_tasks'=>['list'=>'Staff tasks','create'=>'Create task'],
 'booking'=>isset($_GET['order_id'])?['detail'=>'Booking details','order_tickets'=>'Order tickets','order_payments'=>'Order payments']:['list'=>'Bookings','tickets'=>'Issued tickets','payments'=>'Payment transactions','complimentary'=>'Complimentary tickets'],
 'support'=>isset($_GET['id'])?['detail'=>'Case conversation','manage'=>'Update case','decision'=>'Refund decision']: (isset($_GET['ticket_id'])?['ticket_refund'=>'Request refund']:['list'=>'Support cases','refunds'=>'Refund requests','create'=>'Create support case']),
 'policy'=>['list'=>'Refund policies','template'=>'Create policy template','publish'=>'Publish policy'],
 'rewards'=>['loyalty'=>'Loyalty settings','promotions'=>'Promotional campaigns','promo_create'=>'Create campaign','promo_edit'=>'Edit campaign','bundles'=>'Ticket bundles','bundle_create'=>'Create bundle'],
 'checkin'=>['scan'=>'Scan tickets','manual'=>'Manual check-in','history'=>'Admission history'],default=>[]};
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
 return $options[$task]??$fallback;
}
function adminTaskToolbar(string $page): void {
 $task=adminTaskCurrent($page);$options=adminTaskOptions($page);if(!$options)return;
 $links=match($page){
 'events'=>isset($_GET['id'])?['details','status','translations','sessions']:['requests','list'],
 'venue'=>match($task){'list','create'=>['list','create'],'layouts','layout_form'=>['layouts','layout_form'],default=>['blocks','block_form']},
 'uam'=>in_array($task,['list','create'],true)?['list','create']:[], 'booking'=>isset($_GET['order_id'])?['detail','order_tickets','order_payments']:[],
 'support'=>isset($_GET['id'])?['detail','manage','decision']:(isset($_GET['ticket_id'])?[]:['list','refunds','create']),
 'rewards'=>match($task){'promotions','promo_create','promo_edit'=>['promotions','promo_create'],'bundles','bundle_create'=>['bundles','bundle_create'],default=>[]},
 'policy'=>['list','template','publish'], 'checkin'=>[],default=>array_keys($options)};
 $params=[];foreach(['id','order_id','event_id'] as $k)if(isset($_GET[$k])&&is_scalar($_GET[$k]))$params[$k]=(string)$_GET[$k];
 if(isset($_GET['id'])||isset($_GET['order_id']))echo '<a class="admin-back" href="'.e(adminTaskLink($page,$page==='events'?'list':'list')).'">← '.e(tr('Back to records')).'</a>';
 if(count($links)<2)return;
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
