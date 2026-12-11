<?php
declare(strict_types=1);
require_once __DIR__.'/search.php';
require_once dirname(__DIR__).'/shared/ReportExport.php';
require_once __DIR__.'/organiser_report.php';
/** Organiser-only event selection and performance, with assignment checks at every entry. */
function oeText(string $label): string {
 static $copy=[
  'Manage your events'=>['Urus acara anda','管理您的活动','管理您的活動'],
  'Double-click an event to open its details. On touch screens, tap the event name.'=>['Klik dua kali acara untuk membuka butiran. Pada skrin sentuh, ketik nama acara.','双击活动打开详情。触摸屏上请点击活动名称。','雙擊活動開啟詳情。觸控螢幕上請點選活動名稱。'],
  'Press Enter to search.'=>['Tekan Enter untuk mencari.','按回车键搜索。','按 Enter 鍵搜尋。'],
  'Event updated. Affected customers and administrators notified.'=>['Acara dikemas kini. Pelanggan terlibat dan pentadbir dimaklumkan.','活动已更新，已通知相关客户和管理员。','活動已更新，已通知相關客戶和管理員。'],
  'Event performance'=>['Prestasi acara','活动表现','活動表現'],
  'Back to My events'=>['Kembali ke acara saya','返回我的活动','返回我的活動'],
  'Select an event first.'=>['Pilih acara dahulu.','请先选择活动。','請先選擇活動。'],
  'This event is read-only.'=>['Acara ini hanya boleh dilihat.','此活动仅供查看。','此活動僅供查看。'],
  'Only upcoming events may be edited.'=>['Hanya acara akan datang boleh disunting.','仅可编辑尚未开始的活动。','僅可編輯尚未開始的活動。'],
  'Performance overview'=>['Ringkasan prestasi','表现概览','表現概覽'],
  'Confirmed bookings'=>['Tempahan disahkan','已确认预订','已確認預訂'],
  'Recorded check-ins'=>['Daftar masuk direkodkan','已记录签到','已記錄簽到'],
  'Gross booking receipts'=>['Terimaan tempahan kasar','预订总收入','預訂總收入'],
  'Average paid ticket amount'=>['Purata amaun tiket berbayar','平均付费票金额','平均付費票金額'],
  'Attendance rate'=>['Kadar kehadiran','出席率','出席率'],
  'Tickets by category'=>['Tiket mengikut kategori','按类别统计门票','按類別統計門票'],
  'Cumulative confirmed bookings'=>['Jumlah kumulatif tempahan disahkan','累计已确认预订','累計已確認預訂'],
  'No dated bookings recorded.'=>['Tiada tempahan bertarikh direkodkan.','暂无带日期的预订记录。','暫無帶日期的預訂記錄。'],
  'No tickets issued.'=>['Tiada tiket dikeluarkan.','尚未出票。','尚未出票。'],
  'Not available'=>['Tidak tersedia','不可用','不可用'],
  'Before refunds, including fees. Not organiser profit.'=>['Sebelum bayaran balik, termasuk fi. Bukan keuntungan penganjur.','退款前金额，含手续费；非主办方利润。','退款前金額，含手續費；非主辦方利潤。'],
  'Paid ticket amount after discounts, excluding fees.'=>['Amaun tiket berbayar selepas diskaun, tidak termasuk fi.','折扣后付费票金额，不含手续费。','折扣後付費票金額，不含手續費。'],
  'Check-ins divided by eligible issued tickets; excludes unrecorded attendance.'=>['Daftar masuk dibahagi tiket layak yang dikeluarkan; tidak termasuk kehadiran tidak direkodkan.','签到数除以符合条件的已发行门票数，不含未记录的出席人数。','簽到數除以符合條件的已發行門票數，不含未記錄的出席人數。'],
  'Only recorded ticket activity is shown.'=>['Hanya aktiviti tiket yang direkodkan ditunjukkan.','仅显示已记录的票务活动。','僅顯示已記錄的票務活動。'],
  'Select a completed event to view performance.'=>['Pilih acara selesai untuk melihat prestasi.','选择已完成活动以查看表现。','選擇已完成活動以查看表現。'],
  'Search events'=>['Cari acara','搜索活动','搜尋活動'],
  'Event date'=>['Tarikh acara','活动日期','活動日期'],
  'Rows per page'=>['Baris setiap halaman','每页行数','每頁列數'],
  'No assigned events match your search.'=>['Tiada acara yang sepadan.','没有匹配的已分配活动。','沒有符合的已分配活動。'],
 ];
 $idx=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);return $idx!==false&&isset($copy[$label])?$copy[$label][$idx]:tr($label);
}
function oeInt(mixed $value,int $default=0): int {
 if(!is_string($value)&&!is_int($value))return $default;
 $n=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);return $n===false?$default:$n;
}
/** Editing is allowed only before the first scheduled session starts. A stale status alone is insufficient. */
function oeEditable(array $event,array $sessions,?string $now=null): bool {
 if(!in_array($event['status']??'',['draft','published','postponed'],true))return false;
 $now??=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching')))->format('Y-m-d H:i:s');
 $future=false;
 foreach($sessions as $s){if(($s['status']??'')!=='scheduled')continue;$start=$s['start_at']??'';if(!is_string($start)||$start===''||$start<=$now)return false;$future=true;}
 return $future;
}
function oeAssignedEvent(int $id,bool $completed=false): array {
 $u=requireRole('organiser');must(!isAdmin()&&$id>0,'Choose one of your assigned events.');
 $ev=one('SELECT e.*,v.name venue_name,(SELECT MIN(s.start_at) FROM event_sessions s WHERE s.event_id=e.id) first_start FROM events e JOIN venues v ON v.id=e.venue_id WHERE e.id=? AND EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=e.id AND eo.user_id=?)',[$id,(int)$u['id']]);
 must((bool)$ev,'Outside assigned event scope.');
 if($completed)must($ev['status']==='completed','Select a completed event to view performance.');
 return $ev;
}
function oeDate(mixed $value): string {return $value?esReportDate($value):'—';}
function oeDirectory(array $u): void {
 $search=mbSafe(trim(is_string($_GET['search']??null)?$_GET['search']:''),100);
 $size=oeInt($_GET['rows']??10,10);if(!in_array($size,[10,20,50],true))$size=10;
 $page=oeInt($_GET['event_page']??1,1);
 $where=' WHERE EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=e.id AND eo.user_id=?)';$args=[(int)$u['id']];
 if($search!=='')$where.=' AND '.esSearchSql(['e.title','e.id','e.description','v.name','e.category_tag','e.status'],$search,$args);
 $total=(int)scalar('SELECT COUNT(*) FROM events e JOIN venues v ON v.id=e.venue_id'.$where,$args);
 $pages=max(1,(int)ceil($total/$size));$page=min($page,$pages);$offset=($page-1)*$size;
 $rows=all('SELECT e.id,e.title,e.status,v.name venue_name,(SELECT MIN(s.start_at) FROM event_sessions s WHERE s.event_id=e.id) first_start FROM events e JOIN venues v ON v.id=e.venue_id'.$where.esSortOrder('organiser_events').' LIMIT '.$size.' OFFSET '.$offset,$args);
 esSortBar('organiser_events');
 $base=['organiser_view'=>'events','search'=>$search,'rows'=>$size,'event_page'=>$page];
 panel(oeText('Manage your events'));echo '<p class="text-muted">'.e(oeText('Double-click an event to open its details. On touch screens, tap the event name.')).'</p><div class="oe-toolbar"><form method="get" class="oe-filter" data-oe-filter><input type="hidden" name="page" value="events"><input type="hidden" name="organiser_view" value="events"><label>'.e(oeText('Search events')).'<input class="form-control" type="search" name="search" maxlength="100" value="'.e($search).'" placeholder="'.e(oeText('Search events')).'"></label><label>'.e(oeText('Rows per page')).'<select class="form-select" name="rows">';
 foreach([10,20,50] as $n)echo '<option value="'.$n.'"'.($n===$size?' selected':'').'>'.$n.'</option>';
 echo '</select></label></form></div><div class="table-responsive"><table class="table align-middle oe-table"><thead><tr>';
 foreach(['Event','Status','Venue','Event date'] as $label)echo '<th scope="col">'.e(oeText($label)).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $row){$id=(int)$row['id'];echo '<tr data-oe-row data-ops-event="'.(int)$id.'"><td><a class="oe-row-link" href="'.e(url('events',['id'=>$id])).'">'.e($row['title']).'</a><small class="d-block text-muted">'.e(tr('Event ID')).': #'.e($id).'</small></td><td>'.b($row['status'],$row['status']==='published'?'success':'secondary').'<small class="d-block ops-status" data-ops-status>Checking availability…</small></td><td>'.e($row['venue_name']).'</td><td>'.e(oeDate($row['first_start'])).'</td></tr>';}
 if(!$rows)echo '<tr><td colspan="4" class="text-muted py-4">'.e(oeText('No assigned events match your search.')).'</td></tr>';
 echo '</tbody></table></div><div class="oe-pagination"><span>'.e(tr('Showing')).' '.($total?$offset+1:0).'–'.min($offset+$size,$total).' / '.$total.' '.e(tr('Events')).'</span><nav aria-label="'.e(tr('Pagination')).'">';
 if($page>1)echo '<a class="oe-page-link" href="'.e(url('events',array_merge($base,['event_page'=>$page-1]))).'">'.e(tr('Previous')).'</a>';
 echo '<span>'.e(tr('Page')).' '.$page.' / '.$pages.'</span>';
 if($page<$pages)echo '<a class="oe-page-link" href="'.e(url('events',array_merge($base,['event_page'=>$page+1]))).'">'.e(tr('Next')).'</a>';
 echo '</nav></div>';endPanel();echo '<script defer src="assets/organiser-events.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/organiser-events.js')).'"></script>';
}
/** Notify active admins and customers associated with paid bookings or eligible issued tickets. */
function oeNotifyDetailsChanged(array $event,string $title,string $description,string $category): bool {
 $changed=[];
 foreach(['title'=>['Event title',$title],'description'=>['Description',$description],'category_tag'=>['Event category',$category]] as $key=>[$label,$value])if((string)$event[$key]!==$value)$changed[]=$label;
 if(!$changed)return false;
 $id=(int)$event['id'];
 $recipients=all("SELECT DISTINCT u.id FROM users u JOIN user_roles r ON r.user_id=u.id WHERE u.status='active' AND (r.role='admin' OR (r.role='customer' AND (EXISTS(SELECT 1 FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=? AND o.status='paid' AND o.user_id=u.id) OR EXISTS(SELECT 1 FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=? AND o.status='paid' AND t.status IN ('valid','refund_pending') AND t.holder_email=u.email))))",[$id,$id]);
 $body='The organiser updated event #'.$id.' ('.$event['title'].'). Updated title: '.$title.'. Changed fields: '.implode(', ',$changed).'. Please review the latest event details in EventSphere.';
 foreach($recipients as $r)notify((int)$r['id'],'Event details updated',$body);
 return true;
}
function oeReadOnly(array $ev): void {
 panel('Event details');echo '<div class="oe-readonly-note">'.e(oeText('This event is read-only.')).' '.e(oeText('Only upcoming events may be edited.')).'</div><div class="oe-info"><div><small>'.e(tr('Event title')).'</small><strong>'.e($ev['title']).'</strong><small>'.e(tr('Description')).'</small><p>'.nl2br(e($ev['description'])).'</p></div><div><small>'.e(tr('Event category')).'</small><strong>'.e($ev['category_tag']).'</strong><small>'.e(tr('Venue')).'</small><strong>'.e($ev['venue_name']).'</strong><small>'.e(tr('Status')).'</small>'.b($ev['status']).'</div></div>';endPanel();
}
/** Aggregate order totals separately from tickets, avoiding join multiplication. Only paid orders count as confirmed. */
function oePerformanceData(array $ev): array {
 $id=(int)$ev['id'];
 $order=one("SELECT COUNT(*) confirmed,COALESCE(SUM(o.grand_total),0) gross FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=? AND o.status='paid'",[$id])??[];
 $ticket=one("SELECT COUNT(*) issued,COALESCE(SUM(CASE WHEN t.status IN ('valid','refund_pending') THEN 1 ELSE 0 END),0) eligible,COALESCE(SUM(CASE WHEN t.status IN ('valid','refund_pending') AND c.ticket_id IS NOT NULL THEN 1 ELSE 0 END),0) eligible_checkins,COUNT(c.ticket_id) checkins,AVG(CASE WHEN tc.type='paid' THEN t.paid_amount END) avg_paid FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories tc ON tc.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id LEFT JOIN checkins c ON c.ticket_id=t.id WHERE s.event_id=? AND o.status='paid'",[$id])??[];
 $categories=all("SELECT tc.name category,COUNT(*) tickets FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories tc ON tc.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=? AND o.status='paid' GROUP BY tc.name ORDER BY tickets DESC,tc.name",[$id]);
 $days=all("SELECT DATE(o.paid_at) day,COUNT(*) bookings FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE s.event_id=? AND o.status='paid' AND o.paid_at IS NOT NULL GROUP BY DATE(o.paid_at) ORDER BY day",[$id]);
 $eligible=(int)($ticket['eligible']??0);$rate=$eligible?100*(int)($ticket['eligible_checkins']??0)/$eligible:null;
 return ['confirmed'=>(int)($order['confirmed']??0),'gross'=>(string)($order['gross']??'0.00'),'issued'=>(int)($ticket['issued']??0),'checkins'=>(int)($ticket['checkins']??0),'avg_paid'=>$ticket['avg_paid']??null,'rate'=>$rate,'categories'=>$categories,'days'=>$days];
}
function oeMetrics(array $d): array {
 return [['Confirmed bookings',number_format($d['confirmed']),'calendar'],['Tickets issued',number_format($d['issued']),'ticket'],['Recorded check-ins',number_format($d['checkins']),'users'],['Gross booking receipts',money($d['gross']),'chart'],['Average paid ticket amount',$d['avg_paid']===null?oeText('Not available'):money($d['avg_paid']),'ticket'],['Attendance rate',$d['rate']===null?oeText('Not available'):number_format($d['rate'],1).'%','check']];
}
function oeChart(array $days): void {
 if(!$days){echo '<p class="text-muted">'.e(oeText('No dated bookings recorded.')).'</p>';return;}
 $total=array_sum(array_map('intval',array_column($days,'bookings')));$first=strtotime($days[0]['day'].' UTC');$last=strtotime($days[count($days)-1]['day'].' UTC');$span=max(86400,$last-$first);$running=0;$points=[];$table=[];
 foreach($days as $row){$running+=(int)$row['bookings'];$x=48+480*(strtotime($row['day'].' UTC')-$first)/$span;$y=170-140*$running/max(1,$total);$points[]=round($x,2).','.round($y,2);$table[]=[e($row['day']),e($row['bookings']),e($running)];}
 $path=implode(' ',$points);$firstPoint=explode(',',$points[0]);$lastPoint=explode(',',$points[count($points)-1]);
 echo '<svg class="oe-chart" viewBox="0 0 560 205" role="img" aria-label="'.e(oeText('Cumulative confirmed bookings')).'"><path d="M48 20 V170 H528" stroke="#a6b5c4" fill="none"/><text x="40" y="33" text-anchor="end">'.e($total).'</text><text x="40" y="174" text-anchor="end">0</text><polygon points="'.$firstPoint[0].',170 '.$path.' '.$lastPoint[0].',170" fill="#d9e6f3"/><polyline points="'.$path.'" stroke="#1c4567" stroke-width="2.5" fill="none"/>';
 foreach($points as $p){[$x,$y]=explode(',',$p);echo '<circle cx="'.$x.'" cy="'.$y.'" r="3" fill="#1c4567"/>';}
 echo '<text x="48" y="193">'.e($days[0]['day']).'</text>';if(count($days)>1)echo '<text x="528" y="193" text-anchor="end">'.e($days[count($days)-1]['day']).'</text>';echo '</svg><details><summary>'.e(tr('View details')).'</summary>';tbl(['Date','Bookings','Total'],$table);echo '</details>';
}
function oePerformanceView(int $id): void {
 $ev=oeAssignedEvent($id,true);$d=oePerformanceData($ev);
 $preview=isset($_GET['report_preview'])?oeReportFormat($_GET['report_preview']):null;
 echo '<div class="oe-toolbar oe-performance-toolbar mb-3"><a class="btn btn-outline-primary" href="'.e(url('events',['organiser_view'=>'events'])).'">← '.e(oeText('Back to My events')).'</a><div class="oe-actions"><a class="btn btn-outline-primary" href="'.e(url('events',['id'=>$id])).'">'.e(tr('Event details')).'</a>';oeExportControl($id);echo '</div></div>';
 panel(oeText('Event performance'));echo '<div class="oe-toolbar"><div><h2 class="oe-title">'.e($ev['title']).'</h2><p>'.e($ev['venue_name']).' · '.e(oeDate($ev['first_start']??null)).' · '.b($ev['status']).'</p></div></div><h3 class="oe-title">'.e(oeText('Performance overview')).'</h3><div class="oe-metrics">';
 foreach(oeMetrics($d) as [$label,$value,$icon])echo '<article>'.esUiIcon($icon).'<small>'.e(oeText($label)).'</small><strong>'.e($value).'</strong></article>';
 echo '</div><p class="small text-muted">'.e(oeText('Before refunds, including fees. Not organiser profit.')).' '.e(oeText('Paid ticket amount after discounts, excluding fees.')).' '.e(oeText('Check-ins divided by eligible issued tickets; excludes unrecorded attendance.')).' '.e(oeText('Only recorded ticket activity is shown.')).'</p><div class="oe-charts"><section><h3 class="oe-title">'.e(oeText('Tickets by category')).'</h3>';
 if(!$d['categories'])echo '<p class="text-muted">'.e(oeText('No tickets issued.')).'</p>';
 else{$colors=['#173b5a','#3879ac','#8bb5d6','#bd964c','#667b8c','#93a8b7'];$sum=max(1,$d['issued']);$start=0;$stops=[];$legend='';foreach($d['categories'] as $i=>$r){$n=(int)$r['tickets'];$end=$start+100*$n/$sum;$color=$colors[$i%count($colors)];$stops[]=$color.' '.round($start,4).'% '.round($end,4).'%';$legend.='<li><i style="background:'.$color.'"></i><span>'.e($r['category']).'</span><strong>'.number_format($n).' ('.number_format(100*$n/$sum,1).'%)</strong></li>';$start=$end;}echo '<div class="oe-donut-layout"><div class="oe-donut" style="background:conic-gradient('.implode(',',$stops).')"><div><strong>'.number_format($d['issued']).'</strong><small>'.e(tr('Tickets issued')).'</small></div></div><ul>'.$legend.'</ul></div>';}
 echo '</section><section><h3 class="oe-title">'.e(oeText('Cumulative confirmed bookings')).'</h3>';oeChart($d['days']);echo '</section></div>';endPanel();
 if($preview!==null)oeReportPreview($ev,$d,$preview);
 echo '<script defer src="assets/organiser-events.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/organiser-events.js')).'"></script>';
}
function oePerformanceExport(int $id): never {
 $ev=oeAssignedEvent($id,true);[$format]=esReportOptions();$d=oePerformanceData($ev);
 oeReportDownload($ev,$d,$format);
}
