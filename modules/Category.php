<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/search.php';
function categoryHandle(): void {
 $a=(string)($_POST['action']??'');if(!in_array($a,['category_create','category_update','category_delete'],true))return;requireRole('admin');
 if($a==='category_delete'){
  $id=positive('id');$count=(int)scalar('SELECT COUNT(*) FROM booking_items WHERE category_id=?',[$id])+(int)scalar('SELECT COUNT(*) FROM bundle_components WHERE category_id=?',[$id])+(int)scalar('SELECT COUNT(*) FROM refund_policy_versions WHERE category_id=?',[$id]);
  if($count)q("UPDATE ticket_categories SET status='archived' WHERE id=?",[$id]);else q('DELETE FROM ticket_categories WHERE id=?',[$id]);
  audit('category_delete_or_archive','ticket_categories',$id);message('Category safely deleted or archived.');go('category');
 }
 $session=positive('session_id');$name=req('name',100);$description=optional('description',500);$type=req('type');must(in_array($type,['paid','free','complimentary'],true),'Invalid ticket type.');
 $price=myr(cents(req('price')));if($type!=='paid')must(cents($price)===0,'Free/complimentary tickets require zero price.');
 $quota=positive('quota',100000);$eligibility=optional('eligibility',120);$id=$a==='category_update'?positive('id'):0;
 tx(function()use($session,$name,$description,$type,$price,$quota,$eligibility,$id,$a){
  $s=one('SELECT s.*,e.sales_start,e.id event_id,e.status event_status FROM event_sessions s JOIN events e ON e.id=s.event_id WHERE s.id=? FOR UPDATE',[$session]);
  must((bool)$s,'Unknown session.');
  must(!$s['sales_start']||strtotime($s['sales_start'])>time(),'Ticket categories and prices are locked once ticket sales begin.');
  $sum=(int)scalar('SELECT COALESCE(SUM(quota),0) FROM ticket_categories WHERE session_id=? AND status="active" AND id<>?',[$session,$id]);
  must($sum+$quota<=(int)$s['capacity'],'Combined category quotas exceed approved session capacity.');
  if($id){
   $existing=one('SELECT * FROM ticket_categories WHERE id=?',[$id]);must((bool)$existing&&(int)$existing['session_id']===$session,'Category belongs to another session.');
   q('UPDATE ticket_categories SET name=?,description=?,type=?,price=?,quota=?,eligibility=? WHERE id=?',[$name,$description,$type,$price,$quota,$eligibility,$id]);
  }else{q('INSERT INTO ticket_categories(session_id,name,description,type,price,quota,eligibility) VALUES(?,?,?,?,?,?,?)',[$session,$name,$description,$type,$price,$quota,$eligibility]);$id=(int)db()->lastInsertId();}
  audit($a,'ticket_categories',$id);
 });message('Category saved.');go('category');
}
function categoryView(): void {
 if(adminTaskIs('list')){
  $u=requireRole('admin','organiser');$eventId=filter_var($_GET['event_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
  $eventId=$eventId===false?0:(int)$eventId;
  if(!$eventId){bookingManagementEvents($u);return;}
  $event=bookingManagementEvent($eventId,$u);
  bookingManagementEventsReturn('booking','list');
  bookingManagementEventHeader($event,$eventId);
  bookingManagementTabs($eventId,'list','category');
  bookingManagementSurfaceStart(bookingManagementText('Ticket types'));
  $f=bookingManagementQuery($_GET,'ticket_type_');
  $type=is_string($_GET['ticket_type_kind']??null)?substr(trim($_GET['ticket_type_kind']),0,20):'';
  $categoryStatus=is_string($_GET['ticket_type_status']??null)?substr(trim($_GET['ticket_type_status']),0,20):'';
  $sessions=all('SELECT id,label,start_at,end_at FROM event_sessions WHERE event_id=? ORDER BY start_at,id',[$eventId]);
  echo '<form method="get" class="booking-management-filters" data-ticket-operations-filter><input type="hidden" name="page" value="category"><input type="hidden" name="task" value="list"><input type="hidden" name="event_id" value="'.$eventId.'"><label><span>'.e(bookingManagementText('Search records')).'</span><input class="form-control" type="search" name="ticket_type_search" maxlength="100" value="'.e($f['search']).'" placeholder="'.e(bookingManagementText('Ticket type')).'"></label><label><span>'.e(bookingManagementText('Session')).'</span><select class="form-select" name="ticket_type_session"><option value="">'.e(bookingManagementText('All sessions')).'</option>';
  foreach($sessions as $session)echo '<option value="'.e($session['id']).'"'.($f['session']===(int)$session['id']?' selected':'').'>'.e($session['label'].' · Session ID: #'.$session['id'].' · '.bookingManagementFormatDate((string)$session['start_at']).' · '.bookingManagementFormatTimeRange((string)$session['start_at'],(string)$session['end_at'])).'</option>';
  echo '</select></label><label><span>'.e(bookingManagementText('Ticket type')).'</span><select class="form-select" name="ticket_type_kind"><option value="">'.e(bookingManagementText('All ticket types')).'</option>';
  foreach(['paid'=>bookingManagementText('Paid'),'free'=>bookingManagementText('Public free'),'complimentary'=>bookingManagementText('Complimentary tickets')] as $value=>$label)echo '<option value="'.e($value).'"'.($type===$value?' selected':'').'>'.e($label).'</option>';
  echo '</select></label><label><span>'.e(bookingManagementText('Status')).'</span><select class="form-select" name="ticket_type_status"><option value="">'.e(bookingManagementText('All statuses')).'</option>';
  foreach(['active','archived'] as $status)echo '<option value="'.e($status).'"'.($categoryStatus===$status?' selected':'').'>'.e(ucfirst($status)).'</option>';
  echo '</select></label><label><span>'.e(bookingManagementText('From date')).'</span><input class="form-control" type="date" name="ticket_type_from" value="'.e($f['from']).'"></label><label><span>'.e(bookingManagementText('To date')).'</span><input class="form-control" type="date" name="ticket_type_to" value="'.e($f['to']).'"></label><button class="btn btn-primary" type="submit">'.e(bookingManagementText('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(url('category',['task'=>'list','event_id'=>$eventId])).'">'.e(bookingManagementText('Clear')).'</a>'.bookingManagementFilterLoading().'</form>';
  $where=['e.id=?'];$params=[$eventId];
  if($f['search']!=='')$where[]=esSearchSql(['c.name','c.eligibility','c.id','c.status','c.type','s.label','s.id'],$f['search'],$params);
  if($f['session']>0){$where[]='s.id=?';$params[]=$f['session'];}
  if($f['from']!==''){$where[]='DATE(s.start_at)>=?';$params[]=$f['from'];}
  if($f['to']!==''){$where[]='DATE(s.start_at)<=?';$params[]=$f['to'];}
  if(in_array($type,['paid','free','complimentary'],true)){$where[]='c.type=?';$params[]=$type;}
  if(in_array($categoryStatus,['active','archived'],true)){$where[]='c.status=?';$params[]=$categoryStatus;}
  $clause=' WHERE '.implode(' AND ',$where);$from='ticket_categories c JOIN event_sessions s ON s.id=c.session_id JOIN events e ON e.id=s.event_id';
  $total=(int)scalar('SELECT COUNT(*) FROM '.$from.$clause,$params);$perPage=20;$pages=max(1,(int)ceil($total/$perPage));$page=min($f['page'],$pages);$offset=($page-1)*$perPage;
  $cats=all('SELECT c.*,s.id session_id,s.label session_label,s.start_at,s.end_at FROM '.$from.$clause.esSortOrder('ticket_types').' LIMIT '.$perPage.' OFFSET '.$offset,$params);
 esSortBar('ticket_types');
  $table=array_map(fn(array $c):array=>[bookingManagementIdentity((string)$c['session_label'],'Session ID',(int)$c['session_id']),e(bookingManagementFormatDate((string)$c['start_at'])),e(bookingManagementFormatTimeRange((string)$c['start_at'],(string)$c['end_at'])),bookingManagementIdentity((string)$c['name'],'Category ID',(int)$c['id']).(!empty($c['eligibility'])?'<small class="booking-management-record-meta">'.e((string)$c['eligibility']).'</small>':''),e(bookingManagementText(match($c['type']){'paid'=>'Paid','free'=>'Public free',default=>'Complimentary tickets'})),money($c['price']),e(number_format((int)$c['quota'])),bookingManagementStatusBadge((string)$c['status']),isAdmin()?'<details class="booking-management-actions-menu"><summary aria-label="'.e(bookingManagementText('Actions')).' for '.e((string)$c['name']).'">&#8942;</summary><div class="booking-management-actions-menu__items"><a href="'.e(url('category',['task'=>'create','event_id'=>$eventId,'edit'=>$c['id']])).'">'.e(tr('Edit')).'</a>'.postButton('category_delete','Delete/archive','btn btn-sm btn-outline-danger',['id'=>$c['id']]).'</div></details>':'—'],$cats);
  bookingManagementTable(['Session',bookingManagementText('Session date'),bookingManagementText('Session time'),bookingManagementText('Ticket type'),bookingManagementText('Type'),bookingManagementText('Price'),bookingManagementText('Reserved capacity'),bookingManagementText('Status'),bookingManagementText('Actions')],$table,'booking-management-table--types');
  $base=['task'=>'list','event_id'=>$eventId,'ticket_type_search'=>$f['search'],'ticket_type_session'=>$f['session']?:'','ticket_type_kind'=>$type,'ticket_type_status'=>$categoryStatus,'ticket_type_from'=>$f['from'],'ticket_type_to'=>$f['to']];
  bookingTicketPagination('category','list',$eventId,$base,$page,$pages,$offset,$total,$perPage,'ticket_type_page');bookingManagementSurfaceEnd();
  return;
 }
 $u=requireRole('admin','organiser');
 if(!isAdmin()||!adminTaskIs('create'))return;
 $edit=isset($_GET['edit'])?one('SELECT * FROM ticket_categories WHERE id=?',[(int)$_GET['edit']]):null;
 $ss=all('SELECT s.id,CONCAT(e.title," / ",s.label," (Session ID: ",s.id,", ",s.capacity," seats)") AS name FROM event_sessions s JOIN events e ON e.id=s.event_id WHERE s.status="scheduled"');
 panel($edit?'Edit ticket type':'Create ticket type');startForm($edit?'category_update':'category_create',$edit?['id'=>$edit['id']]:[]);
 choices('session_id','Session',array_column($ss,'name','id'),$edit['session_id']??null);field('name','Category name','text',$edit['name']??'Standard');field('description','Description','text',$edit['description']??'');choices('type','Ticket type',['paid'=>'Paid','free'=>'Public free','complimentary'=>'Complimentary'],$edit['type']??'paid');field('price','Unit price (MYR)','number',$edit['price']??'25.00','step="0.01" min="0"');field('quota','Category quota','number',$edit['quota']??50,'min="1"');field('eligibility','Eligibility rule (e.g., student/ID check)','text',$edit['eligibility']??'');endForm('Save ticket type');endPanel();
}
