<?php
declare(strict_types=1);
/** Read-only, allowlisted list sorting. SQL identifiers never come from a request. */
function esSortDefinitions(): array {
 return [
  'accounts'=>['u.id DESC','u.id',[['Name','LOWER(u.full_name)','text'],['Record ID','u.id','number'],['Email','LOWER(u.email)','text'],['Staff ID','LOWER(u.staff_id)','text'],['Status','LOWER(u.status)','text'],['Account reference','u.id','text']]],
  'assignment_events'=>['id DESC','id',[['Event name','LOWER(title)','text'],['Event ID','id','number'],['Status','LOWER(status)','text']]],
  'organiser_assignments'=>['u.id DESC,eo.event_id DESC','u.id,eo.event_id',[['Organiser name','LOWER(u.full_name)','text'],['Event name','LOWER(e.title)','text'],['Event ID','eo.event_id','number']]],
  'event_assignments'=>['eo.event_id,eo.user_id','eo.event_id,eo.user_id',[['Organiser name','LOWER(u.full_name)','text'],['Event name','LOWER(e.title)','text'],['Event ID','eo.event_id','number']]],
  'events'=>['e.id DESC','e.id',[['Event name','LOWER(e.title)','text'],['Event ID','e.id','number'],['Venue','LOWER(v.name)','text'],['Event date','ss.first_session','date'],['Sessions','session_count','number'],['Status','LOWER(e.status)','text']]],
  'requests'=>['a.id DESC','a.id',[['Event name','LOWER(a.title)','text'],['Request ID','a.id','number'],['Applicant name','LOWER(u.full_name)','text'],['Venue','LOWER(v.name)','text'],['Status','LOWER(a.status)','text']]],
  'organiser_events'=>['e.id DESC','e.id',[['Event name','LOWER(e.title)','text'],['Event ID','e.id','number'],['Venue','LOWER(v.name)','text'],['Event date','first_start','date'],['Status','LOWER(e.status)','text']]],
  'venues'=>['v.level_no,v.name,v.id','v.id',[['Venue name','LOWER(v.name)','text'],['Venue code','LOWER(v.code)','text'],['Capacity','v.capacity','number'],['Floor level','v.level_no','number'],['Venue ID','v.id','number'],['Status','LOWER(v.status)','text']]],
  'event_categories'=>['c.name,c.id','c.id',[['Category name','LOWER(c.name)','text'],['Category ID','c.id','number'],['Total events','event_count','number'],['Active status','c.active','number']]],
  'ticket_types'=>['c.id DESC','c.id',[['Ticket type name','LOWER(c.name)','text'],['Category ID','c.id','number'],['Session name','LOWER(s.label)','text'],['Session date','s.start_at','date'],['Price','c.price','number'],['Capacity','c.quota','number'],['Status','LOWER(c.status)','text']]],
  'sessions'=>['s.start_at DESC,s.id DESC','s.id',[['Session name','LOWER(s.label)','text'],['Event name','LOWER(e.title)','text'],['Session ID','s.id','number'],['Session date','s.start_at','date'],['Venue','LOWER(v.name)','text'],['Capacity','s.capacity','number'],['Status','LOWER(s.status)','text']]],
  'shifts'=>['s.start_at DESC,s.id DESC','s.id',[['Staff name','LOWER(u.full_name)','text'],['Event name','LOWER(e.title)','text'],['Shift ID','s.id','number'],['Shift date','s.start_at','date'],['Status','LOWER(s.status)','text']]],
  'staff_tasks'=>['t.due_at IS NULL,t.due_at,t.id DESC','t.id',[['Task name','LOWER(t.title)','text'],['Staff name','LOWER(u.full_name)','text'],['Event name','LOWER(e.title)','text'],['Task ID','t.id','number'],['Due date','t.due_at','date'],['Status','LOWER(t.status)','text']]],
  'booking_events'=>['CASE WHEN e.status=\'published\' AND ds.next_event_date IS NOT NULL THEN 0 ELSE 1 END,ds.next_event_date ASC,COALESCE(ds.event_date,\'9999-12-31\') DESC,e.id DESC','e.id',[['Event name','LOWER(e.title)','text'],['Event ID','e.id','number'],['Event date','event_date','date'],['Bookings','booking_count','number'],['Revenue','revenue','number'],['Issued tickets','issued_count','number']]],
  'issued_tickets'=>['t.id DESC','t.id',[['Ticket reference','LOWER(t.ticket_code)','text'],['Ticket ID','t.id','number'],['Customer name','LOWER(u.full_name)','text'],['Booking reference','LOWER(o.booking_ref)','text'],['Ticket type','LOWER(c.name)','text'],['Issued date','t.issued_at','date'],['Status','LOWER(t.status)','text']]],
  'complimentary_tickets'=>['t.id DESC','t.id',[['Ticket reference','LOWER(t.ticket_code)','text'],['Ticket ID','t.id','number'],['Customer name','LOWER(u.full_name)','text'],['Booking reference','LOWER(o.booking_ref)','text'],['Issued date','t.issued_at','date'],['Status','LOWER(t.status)','text']]],
  'payments'=>['p.id DESC','p.id',[['Transaction reference','LOWER(p.attempt_key)','text'],['Transaction ID','p.id','number'],['Booking reference','LOWER(o.booking_ref)','text'],['Amount','p.amount','number'],['Transaction date','p.created_at','date'],['Payment status','LOWER(p.status)','text'],['Payment method','LOWER(p.method)','text']]],
  'bookings'=>['o.id DESC','o.id',[['Customer name','LOWER(u.full_name)','text'],['Booking reference','LOWER(o.booking_ref)','text'],['Booking ID','o.id','number'],['Total amount','o.grand_total','number'],['Session date','s.start_at','date'],['Paid date','o.paid_at','date'],['Status','LOWER(o.status)','text']]],
  'booking_history'=>['o.id DESC','o.id',[['Event name','LOWER(e.title)','text'],['Booking reference','LOWER(o.booking_ref)','text'],['Booking ID','o.id','number'],['Session date','s.start_at','date'],['Total amount','o.grand_total','number'],['Status','LOWER(o.status)','text']]],
  'admissions'=>['c.checked_in_at DESC,c.ticket_id DESC','c.ticket_id',[['Ticket reference','LOWER(t.ticket_code)','text'],['Ticket ID','c.ticket_id','number'],['Event name','LOWER(e.title)','text'],['Staff name','LOWER(u.full_name)','text'],['Venue','LOWER(v.name)','text'],['Admission date','c.checked_in_at','date']]],
  'refunds'=>['c.id DESC','c.id',[['Case ID','c.id','number'],['Customer name','LOWER(u.full_name)','text'],['Booking reference','LOWER(o.booking_ref)','text'],['Requested amount','c.estimate','number'],['Decision','LOWER(c.approval_status)','text'],['Payout status','LOWER(c.financial_status)','text']]],
  'policy_history'=>['v.published_at DESC,v.id DESC','v.id',[['Policy ID','v.id','number'],['Policy name','LOWER(v.name)','text'],['Event name','LOWER(e.title)','text'],['Category name','LOWER(c.name)','text'],['Template name','LOWER(t.name)','text'],['Published date','v.published_at','date']]],
  'support_cases'=>['(m.response_due_at<NOW() AND m.first_response_at IS NULL AND m.workflow NOT IN (\'resolved\',\'closed\',\'archived\')) DESC,c.id DESC','c.id',[['Case ID','c.id','number'],['Category','LOWER(COALESCE(m.category,c.type))','text'],['Priority','LOWER(c.priority)','text'],['Status','LOWER(COALESCE(m.workflow,c.status))','text']]],
  'faq'=>['updated_at DESC,id DESC','id',[['FAQ title','LOWER(title)','text'],['FAQ ID','id','number'],['Category','LOWER(category)','text'],['Updated date','updated_at','date']]],
  'promotions'=>['p.id DESC','p.id',[['Promotion name','LOWER(p.label)','text'],['Promotion ID','p.id','number'],['Event name','LOWER(e.title)','text'],['Redemptions','used','number']]],
  'bundles'=>['b.id DESC','b.id',[['Bundle name','LOWER(b.name)','text'],['Bundle ID','b.id','number'],['Event name','LOWER(e.title)','text'],['Discount','b.discount_percent','number'],['Redemptions','used','number']]],
  'analytics_events'=>['revenue DESC,c.event_id','c.event_id',[['Event name','LOWER(c.title)','text'],['Event ID','c.event_id','number'],['Revenue','COALESCE(o.revenue,0)','number'],['Bookings','COALESCE(o.orders,0)','number'],['Tickets','COALESCE(t.tickets,0)','number'],['Sessions','c.sessions','number'],['Status','LOWER(c.event_status)','text']]],
  'customer_events'=>['next_session ASC, e.id DESC','e.id',[['Event name','LOWER(e.title)','text'],['Event ID','e.id','number'],['Event date','next_session','date'],['Starting price','starting_price','number'],['Venue','LOWER(v.name)','text']]],
  'customer_tickets'=>['preferred DESC,o.id DESC','o.id',[['Event name','LOWER(e.title)','text'],['Booking reference','LOWER(o.booking_ref)','text'],['Booking ID','o.id','number'],['Session date','s.start_at','date']]],
 ];
}
function esSortKey(string $scope): string {return 'es_sort_'.$scope;}
function esSortOptions(string $scope): array {
 $def=esSortDefinitions()[$scope]??null;if(!$def)return [];
 $out=[];foreach($def[2] as $i=>[$label,$expr,$type]){
  foreach(['asc','desc'] as $direction){
   $suffix=match($type){'text'=>$direction==='asc'?'A–Z':'Z–A','date'=>$direction==='asc'?'Oldest first':'Newest first',default=>$direction==='asc'?'Low to high':'High to low'};
   $out[$i.'_'.$direction]=[$label.' — '.$suffix,$expr.' '.strtoupper($direction).','.$def[1]];
  }
 }return $out;
}
function esSortValue(string $scope,?array $request=null): string {
 $raw=($request??$_GET)[esSortKey($scope)]??'';
 return is_string($raw)&&isset(esSortOptions($scope)[$raw])?$raw:'';
}
function esSortOrder(string $scope,?array $request=null): string {
 $def=esSortDefinitions()[$scope]??null;if(!$def)throw new LogicException('Unknown list sort scope');
 $value=esSortValue($scope,$request);return ' ORDER BY '.($value===''?$def[0]:esSortOptions($scope)[$value][1]);
}
/** The displayed account reference is role-specific; fall back to numeric ID on legacy schemas. */
function esAccountSortOrder(string $role,bool $codeReady,?array $request=null): string {
 $value=esSortValue('accounts',$request);
 if(!$codeReady||!in_array($value,['5_asc','5_desc'],true))return esSortOrder('accounts',$request);
 $roleFilter=match($role){'staff'=>" AND ac.role='staff'",'organiser'=>" AND ac.role='organiser'",'customer'=>" AND ac.role='customer'",default=>''};
 $direction=$value==='5_asc'?'ASC':'DESC';
 return " ORDER BY LOWER(COALESCE((SELECT ac.account_code FROM user_roles ac WHERE ac.user_id=u.id AND ac.account_code IS NOT NULL".$roleFilter." ORDER BY ac.role LIMIT 1),CAST(u.id AS CHAR))) ".$direction.",u.id";
}
function esSortPageKey(string $key): bool {
 return (bool)preg_match('/^(p|offset|[a-z_]+_page|event_p)$/D',$key);
}
function esSortParams(array $params,?array $request=null): array {
 $request=$request??$_GET;
 foreach(esSortDefinitions() as $scope=>$unused){$value=esSortValue($scope,$request);if($value!=='')$params[esSortKey($scope)]??=$value;}
 return $params;
}
function esSortPaginationParams(string $page,array $params): array {
 if(isset($_GET['page'])&&$_GET['page']!==$page)return $params;
 foreach(array_keys($params) as $key)if(is_string($key)&&(esSortPageKey($key)||$key==='report_format'))return esSortParams($params);
 return $params;
}
function esSortBar(string $scope): void {
 if(isset($_GET['report_format']))return;
 $key=esSortKey($scope);$value=esSortValue($scope);
 echo '<form method="get" class="es-list-sort" data-es-list-sort><label for="'.e($key).'">'.e(tr('Sort by')).'</label>';
 foreach($_GET as $name=>$raw){if(!is_string($name)||!is_scalar($raw)||$name===$key||esSortPageKey($name)||in_array($name,['report_format','report_scope','report_preview','print','export'],true))continue;echo '<input type="hidden" name="'.e($name).'" value="'.e($raw).'">';}
 echo '<select class="form-select" id="'.e($key).'" name="'.e($key).'"><option value="">'.e(tr('Default order')).'</option>';
 foreach(esSortOptions($scope) as $id=>[$label,$sql])echo '<option value="'.e($id).'"'.($value===$id?' selected':'').'>'.e(tr($label)).'</option>';
 echo '</select><button type="submit" class="btn btn-outline-secondary">'.e(tr('Apply sort')).'</button></form>';
}
