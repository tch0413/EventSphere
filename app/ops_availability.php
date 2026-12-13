<?php
declare(strict_types=1);
function esOpsJson(array $data,int $status=200): never {
 http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');echo json_encode($data,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
function esOpsId(mixed $raw): int {return eventApplicationInt($raw,'Choose a valid record.');}
function esOpsVenueCalendar(int $id,string $month,string $from,string $to,int $omit=0): array {
 $m=vaDate($month.'-01');must($m!==null,'Choose a valid month.');
 $h=vaHierarchy(vaRows(),$id);must(venueSpaceAllowed($h['venue']),'Venue not available.');$usable=venueRequestable($h['venue'])&&venueRequestable($h['root']);
 $rows=vaCalendarRows(['from'=>$m->format('Y-m-01'),'to'=>$m->format('Y-m-t')],$h,$omit);
 $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching')))->format('Y-m-d');$days=[];
 for($d=$m;$d->format('Y-m')===$month;$d=$d->modify('+1 day')){
  $day=$d->format('Y-m-d');$busy=vaDayRows($rows,$day);$kinds=array_column(array_filter($busy,fn($r)=>$r['occupied']),'kind');
  $days[$day]=!$usable||$day<$today?'unavailable':(in_array('allocated',$kinds,true)?'reserved':(in_array('maintenance',$kinds,true)?'unavailable':(in_array('hold',$kinds,true)?'hold':'available')));
 }
 $error='';$status='unknown';$periods=[];
 try {
  $a=eventApplicationParseDate($from,'start');$b=eventApplicationParseDate($to,'end');eventApplicationPeriod($a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s'));must($a->setTime(0,0)->diff($b->setTime(0,0))->days<=61,'Choose a period of up to 62 calendar days.');
  $selected=vaCalendarRows(['from'=>$a->format('Y-m-d'),'to'=>$b->format('Y-m-d')],$h,$omit);
  $busy=array_filter($selected,fn($r)=>$r['occupied']&&$r['start_at']<$b->format('Y-m-d H:i:s')&&$r['end_at']>$a->format('Y-m-d H:i:s'));
  $status=!$usable?'unavailable':(!$busy?'available':(in_array('allocated',array_column($busy,'kind'),true)?'reserved':(in_array('maintenance',array_column($busy,'kind'),true)?'unavailable':'hold')));
  foreach(array_slice($busy,0,20) as $r)$periods[]=['from'=>$r['start_at'],'to'=>$r['end_at'],'kind'=>$r['kind']];
  if($status!=='available')$error=match($status){'reserved'=>'Venue unavailable: the selected period overlaps an existing reservation (including setup or teardown).','hold'=>'Venue unavailable: the selected period overlaps an active venue hold.',default=>in_array('maintenance',array_column($busy,'kind'),true)?'Venue unavailable: the selected period overlaps an existing unavailable period.':'Venue unavailable for the selected period.'};
 }catch(DomainException $ex){$error=$ex->getMessage();}
 return ['days'=>$days,'status'=>$status,'error'=>$error,'periods'=>$periods,'checked_at'=>date('c')];
}
function esOpsEventAccess(?array $u,int $id): bool {
 if(!$u)return false;
 if(in_array('admin',$u['roles'],true))return true;
 if(in_array('organiser',$u['roles'],true))return (bool)scalar('SELECT 1 FROM event_organisers WHERE event_id=? AND user_id=?',[$id,$u['id']]);
 if(in_array('customer',$u['roles'],true))return (bool)scalar("SELECT 1 FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=? AND o.user_id=? AND o.status='paid' LIMIT 1",[$id,$u['id']]);
 return false;
}
function esOpsSessionData(int $id,?array $u): ?array {
 $s=sessionBookingInfo($id);if(!$s)return null;
 $public=$s['event_status']==='published'&&(bool)scalar('SELECT 1 FROM events WHERE id=? AND (visible_before_sales=1 OR sales_start<=NOW())',[$s['event_id']]);
 if(!$public&&!esOpsEventAccess($u,(int)$s['event_id']))return null;
 $issued=array_column(all("SELECT bi.category_id,COUNT(*) n FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id WHERE o.session_id=? AND t.status IN ('valid','refund_pending') GROUP BY bi.category_id",[$id]),'n','category_id');
 $held=array_column(all("SELECT bi.category_id,COALESCE(SUM(bi.qty),0) n FROM booking_items bi JOIN booking_orders o ON o.id=bi.order_id WHERE o.session_id=? AND o.status IN ('pending','failed') AND o.hold_expires_at>NOW() GROUP BY bi.category_id",[$id]),'n','category_id');
 $capacity=(int)$s['capacity'];$inv=esOpsPublicInventory($capacity,all("SELECT id,quota FROM ticket_categories WHERE session_id=? AND status='active' AND type<>'complimentary'",[$id]),$issued,$held);$cats=$inv['categories'];$remaining=$inv['available'];$open=venueSessionBookingAllowed($id)&&eventIsOnSale($s);
 $status=esOpsTicketStatus($s,$open,$remaining,$inv['releasable'],$capacity,(bool)$cats);
 return ['available'=>$remaining,'categories'=>(object)$cats,'open'=>$open&&$remaining>0,'status'=>$status,'limit'=>min(100,(int)$s['max_per_order'],$remaining)];
}
function esOpsPublicInventory(int $capacity,array $categories,array $issued,array $held): array {
 $free=max(0,$capacity-array_sum($issued)-array_sum($held));$withoutHolds=max(0,$capacity-array_sum($issued));$counts=[];$potential=0;
 foreach($categories as $c){$id=(int)$c['id'];$quota=max(0,(int)$c['quota']-(int)($issued[$id]??0));$counts[$id]=min($free,max(0,$quota-(int)($held[$id]??0)));$potential+=$quota;}
 $available=min($free,array_sum($counts));return ['categories'=>$counts,'available'=>$available,'releasable'=>max(0,min($withoutHolds,$potential)-$available)];
}
function esOpsSellingFast(): int {static $n=null;return $n??=(int)esOpsPolicy()['selling_fast'];}
function esOpsTicketStatus(array $s,bool $open,int $remaining,int $held,int $capacity,bool $hasCategories): string {
 if(in_array($s['event_status'],['cancelled','postponed','completed','archived'],true))return $s['event_status'];
 if($s['status']!=='scheduled')return $s['status'];
 if(strtotime($s['end_at'])<=time())return 'completed';if(strtotime($s['start_at'])<=time())return 'ongoing';
 if(!$hasCategories)return 'coming soon';
 if(!$open)return !empty($s['sales_start'])&&strtotime($s['sales_start'])>time()?'coming soon':'booking closed';
 if(!$remaining)return $held>0?'temporarily fully held':'sold out';
 return $remaining<=max(1,(int)floor($capacity*esOpsSellingFast()/100))?'selling fast':'available';
}
function esOpsAvailabilityResponse(?array $u): never {
 if(($_SERVER['REQUEST_METHOD']??'')!=='GET')esOpsJson(['error'=>'Method not allowed.'],405);
 if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
 try{
  $type=$_GET['kind']??'';
  if($type==='venue'){
   $id=esOpsId($_GET['venue_id']??null);$omit=0;
   if(isset($_GET['application_id'])&&$_GET['application_id']!==''){
    $omit=esOpsId($_GET['application_id']);must($u&&eventApplicantAllowed($u['roles'])&&(bool)one('SELECT id FROM event_applications WHERE id=? AND applicant_id=?',[$omit,$u['id']]),'Application not available.');
   }
   $month=$_GET['month']??'';$a=$_GET['from']??'';$b=$_GET['to']??'';must(is_string($month)&&strlen($month)===7&&is_string($a)&&is_string($b)&&strlen($a)<=19&&strlen($b)<=19,'Invalid date selection.');
   esOpsJson(tx(fn()=>esOpsVenueCalendar($id,$month,$a,$b,$omit)));
  }
  if($type==='sessions'){
   $raw=$_GET['ids']??'';must(is_string($raw)&&preg_match('/^[1-9][0-9]*(,[1-9][0-9]*){0,19}$/D',$raw)&&strlen($raw)<=380,'Choose up to 20 sessions.');
   $ids=array_unique(array_map('intval',explode(',',$raw)));$data=tx(function()use($ids,$u){$out=[];foreach($ids as $id){$row=esOpsSessionData($id,$u);if($row)$out[$id]=$row;}return $out;});esOpsJson(['sessions'=>(object)$data,'checked_at'=>date('c')]);
  }
  if($type==='events'){
   $raw=$_GET['ids']??'';must(is_string($raw)&&preg_match('/^[1-9][0-9]*(,[1-9][0-9]*){0,19}$/D',$raw)&&strlen($raw)<=380,'Choose up to 20 events.');
   $data=tx(function()use($raw,$u){$out=[];foreach(array_unique(array_map('intval',explode(',',$raw))) as $id){
    $e=one('SELECT id,status,visible_before_sales,sales_start FROM events WHERE id=?',[$id]);if(!$e)continue;
    $public=$e['status']==='published'&&($e['visible_before_sales']||(!empty($e['sales_start'])&&strtotime($e['sales_start'])<=time()));
    if(!$public&&!esOpsEventAccess($u,$id))continue;
    if(in_array($e['status'],['cancelled','postponed','completed','archived','draft'],true)){$out[$id]=['status'=>$e['status'],'open'=>false];continue;}
    $sessions=all("SELECT id FROM event_sessions WHERE event_id=? AND status='scheduled' AND start_at>NOW() ORDER BY start_at LIMIT 41",[$id]);$available=0;$open=false;$statuses=[];
    foreach(array_slice($sessions,0,40) as $s){$item=esOpsSessionData((int)$s['id'],$u);if(!$item)continue;$statuses[]=$item['status'];if($item['open']){$available+=$item['available'];$open=true;}}
    // Never label an unexamined remainder sold out.
    $status=$open?'available':(count($sessions)>40?'check sessions':(in_array('temporarily fully held',$statuses,true)?'temporarily fully held':(in_array('coming soon',$statuses,true)?'coming soon':(in_array('sold out',$statuses,true)?'sold out':($e['status']==='ongoing'?'ongoing':'booking closed')))));
    $out[$id]=['status'=>$status,'open'=>$open];
   }return $out;});esOpsJson(['events'=>(object)$data]);
  }
  if($type==='venues_now'){
   $raw=$_GET['ids']??'';must(is_string($raw)&&preg_match('/^[1-9][0-9]*(,[1-9][0-9]*){0,19}$/D',$raw)&&strlen($raw)<=380,'Choose up to 20 venues.');
   $data=tx(function()use($raw){$out=[];$rows=vaRows();$now=date('Y-m-d H:i:s');$end=date('Y-m-d H:i:s',time()+1);foreach(array_unique(array_map('intval',explode(',',$raw))) as $id){$h=vaHierarchy($rows,$id);if(!venueSpaceAllowed($h['venue']))continue;$busy=vaCalendarRows(['from'=>substr($now,0,10),'to'=>substr($end,0,10)],$h);$k=array_column(array_filter($busy,fn($r)=>$r['occupied']&&$r['start_at']<$end&&$r['end_at']>$now),'kind');$out[$id]=!venueRequestable($h['venue'])||!venueRequestable($h['root'])||in_array('maintenance',$k,true)?'unavailable':(in_array('allocated',$k,true)?'in use':(in_array('hold',$k,true)?'hold':'available'));}return $out;});esOpsJson(['venues'=>(object)$data]);
  }
  esOpsJson(['error'=>'Unknown availability type.'],404);
 }catch(DomainException $e){esOpsJson(['error'=>$e->getMessage()],422);}catch(Throwable $e){error_log('EventSphere availability refresh failed: '.get_class($e));esOpsJson(['error'=>'Availability could not be refreshed. Please retry.'],503);}
}
/** Labels for the explicit calendar controls in the four core UI languages. */
function esOpsCalendarControlText(string $key): string {
 $locale=function_exists('localeCode')?localeCode():'en';
 $labels=[
  'start'=>['en'=>'Select start date','ms'=>'Pilih tarikh mula','zh-CN'=>'选择开始日期','zh-TW'=>'選擇開始日期'],
  'end'=>['en'=>'Select end date','ms'=>'Pilih tarikh tamat','zh-CN'=>'选择结束日期','zh-TW'=>'選擇結束日期'],
  'check'=>['en'=>'Check availability','ms'=>'Semak ketersediaan','zh-CN'=>'检查可用时段','zh-TW'=>'檢查可用時段'],
  'reset'=>['en'=>'Reset to tomorrow','ms'=>'Tetapkan semula ke esok','zh-CN'=>'重置为明天','zh-TW'=>'重設為明天'],
  'help'=>['en'=>'Malaysia time (MYT) · Minimum 2 hours. Choose the start and end dates using the buttons or date fields, then adjust the times and check availability.','ms'=>'Waktu Malaysia (MYT) · Minimum 2 jam. Pilih tarikh mula dan tamat menggunakan butang atau medan tarikh, laraskan masa dan semak ketersediaan.','zh-CN'=>'马来西亚时间 (MYT) · 至少 2 小时。使用按钮或日期输入框选择开始和结束日期，调整时间后检查可用时段。','zh-TW'=>'馬來西亞時間 (MYT) · 至少 2 小時。使用按鈕或日期輸入框選擇開始和結束日期，調整時間後檢查可用時段。'],
  'date'=>['en'=>'Date','ms'=>'Tarikh','zh-CN'=>'日期','zh-TW'=>'日期'],
  'time'=>['en'=>'Time','ms'=>'Masa','zh-CN'=>'时间','zh-TW'=>'時間'],
  'same'=>['en'=>'+2 hours from start','ms'=>'Tambah 2 jam dari mula','zh-CN'=>'开始时间后 2 小时','zh-TW'=>'開始時間後 2 小時'],
  'block'=>['en'=>'Create unavailable period','ms'=>'Cipta tempoh tidak tersedia','zh-CN'=>'创建不可用时段','zh-TW'=>'建立不可用時段'],
  'records'=>['en'=>'Recorded unavailable periods','ms'=>'Tempoh tidak tersedia yang direkodkan','zh-CN'=>'已记录的不可用时段','zh-TW'=>'已記錄的不可用時段'],
  'block_help'=>['en'=>'Select an available period, then create an unavailable period. You will review the venue, times and reason before saving.','ms'=>'Pilih tempoh tersedia, kemudian cipta tempoh tidak tersedia. Semak tempat, masa dan sebab sebelum menyimpan.','zh-CN'=>'选择可用时段，然后创建不可用时段。保存前请确认场地、时间和原因。','zh-TW'=>'選擇可用時段，然後建立不可用時段。儲存前請確認場地、時間和原因。'],
  'pending'=>['en'=>'Checking your selected period…','ms'=>'Menyemak tempoh pilihan anda…','zh-CN'=>'正在检查所选时段…','zh-TW'=>'正在檢查所選時段…'],
 ];
 return $labels[$key][$locale]??$labels[$key]['en'];
}
function esOpsCalendarMarkup(int $venue,string $start,string $end,int $application=0,bool $request=false,bool $block=false): void {
 echo '<noscript><p class="alert alert-warning">JavaScript is required for live availability and calendar selection. Enable it and reload before making a reservation.</p></noscript><section class="ops-calendar" data-ops-calendar data-venue="'.$venue.'" data-application="'.$application.'" data-request="'.($request?'1':'0').'"><div class="ops-calendar-head"><strong>Live venue availability</strong><span data-ops-live role="status">Checking…</span></div><div class="ops-dates">';
 foreach(['start'=>['From',$start],'end'=>['To',$end]] as $key=>[$label,$value]){
  echo '<fieldset class="ops-date-panel"><legend>'.e($label).'</legend><div class="ops-date-fields"><label>'.e(esOpsCalendarControlText('date')).'<input type="date" min="2000-01-01" max="2199-12-31" class="form-control" data-ops-'.$key.'-date value="'.e(substr($value,0,10)).'"></label><label>'.e(esOpsCalendarControlText('time')).'<input type="time" step="60" class="form-control" data-ops-'.$key.'-time value="'.e(substr($value,11,5)).'"></label></div></fieldset>';
 }
 echo '</div><p class="small text-muted ops-calendar-help">'.e(esOpsCalendarControlText('help')).'</p><div class="ops-calendar-actions"><button type="button" class="btn btn-primary ops-check" data-ops-check>'.e(esOpsCalendarControlText('check')).'</button>'.($block?'<button type="button" class="btn btn-outline-primary ops-block" data-ops-block disabled>'.e(esOpsCalendarControlText('block')).'</button><a class="btn btn-outline-secondary ops-records" data-ops-records href="'.e('?'.http_build_query(['page'=>'venue']+vaRecordedParams($venue,substr($start,0,10),substr($end,0,10)))).'">'.e(esOpsCalendarControlText('records')).'</a>':'').'<button type="button" class="btn btn-outline-secondary" data-ops-same>'.e(esOpsCalendarControlText('same')).'</button><button type="button" class="btn btn-outline-secondary" data-ops-reset>'.e(esOpsCalendarControlText('reset')).'</button></div>'.($block?'<p class="small text-muted ops-block-help">'.e(esOpsCalendarControlText('block_help')).'</p>':'').'<p class="small ops-duration" data-ops-duration></p><div data-ops-feedback data-pending-label="'.e(esOpsCalendarControlText('pending')).'" role="status" aria-live="polite"></div><div data-ops-periods></div><div class="ops-calendar-targets" role="group" aria-label="Calendar date selection"><button type="button" data-ops-start-target aria-pressed="true">'.e(esOpsCalendarControlText('start')).'</button><button type="button" data-ops-end-target aria-pressed="false">'.e(esOpsCalendarControlText('end')).'</button></div><div class="ops-month"><button type="button" data-ops-prev aria-label="Previous month">‹</button><strong data-ops-month></strong><button type="button" data-ops-next aria-label="Next month">›</button></div><div class="ops-days" data-ops-days></div><div class="ops-legend"><span class="ops-available">Available</span><span class="ops-hold">On hold</span><span class="ops-reserved">Reserved</span><span class="ops-unavailable">Unavailable</span></div><p class="small text-muted">A coloured day can contain only a partial conflict. Choose exact times to check.</p>'.($request?'<a class="btn btn-primary disabled" aria-disabled="true" data-ops-request>Continue venue application →</a>':'').'</section>';
}
