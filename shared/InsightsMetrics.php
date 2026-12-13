<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/search.php';
/** Read-only Insights helpers. All comparisons use the same event scope and metric definition. */
function esInsightsText(string $label): string {
 $labels=[
 'Compared with previous period'=>['Berbanding tempoh sebelumnya','与上一期间比较','與上一期間比較'],
 'Absolute change'=>['Perubahan mutlak','绝对变化','絕對變化'],
 'Percentage change'=>['Perubahan peratus','百分比变化','百分比變化'],
 'All events, including events with no scheduled sessions.'=>['Semua acara, termasuk acara tanpa sesi dijadualkan.','全部活动，包括没有计划场次的活动。','全部活動，包括沒有排定場次的活動。'],
 'Previous period'=>['Tempoh sebelumnya','上一期间','上一期間'],
 'Current period'=>['Tempoh semasa','当前期间','目前期間'],
 'No change'=>['Tiada perubahan','无变化','無變化'],
 'No comparable data'=>['Tiada data setanding','无可比数据','無可比資料'],
 'New; percentage unavailable'=>['Baharu; peratus tidak tersedia','新增；百分比不可用','新增；百分比不可用'],
 'Percentage change unavailable'=>['Perubahan peratus tidak tersedia','百分比变化不可用','百分比變化不可用'],
 'Today may be incomplete. Comparisons use equal numbers of calendar days.'=>['Data hari ini mungkin belum lengkap. Perbandingan menggunakan bilangan hari kalendar yang sama.','今日数据可能尚不完整。比较使用相同日数。','今日資料可能尚不完整。比較使用相同日數。'],
 'Financial breakdown'=>['Pecahan kewangan','财务明细','財務明細'],
 'Gross charged (includes customer fees)'=>['Jumlah dicaj (termasuk fi pelanggan)','收费总额（含客户费用）','收費總額（含客戶費用）'],
 'Completed simulated refunds'=>['Bayaran balik simulasi selesai','已完成模拟退款','已完成模擬退款'],
 'Net revenue'=>['Hasil bersih','净收入','淨收入'],
 'Historical paid tickets'=>['Tiket berbayar terdahulu','历史付费票券','歷史付費票券'],
 'Net paid tickets'=>['Tiket berbayar bersih','净付费票券','淨付費票券'],
 'Free & complimentary tickets'=>['Tiket percuma dan ihsan','免费票及赠票','免費票及贈票'],
 'First check-ins'=>['Daftar masuk pertama','首次签到','首次簽到'],
 'Previous bucket'=>['Tempoh data sebelumnya','上一数据区间','上一資料區間'],
 'Event status distribution'=>['Agihan status acara','活动状态分布','活動狀態分布'],
 'Events with sessions starting in the selected period; current event status.'=>['Acara dengan sesi bermula dalam tempoh dipilih; status acara semasa.','所选期间开始的场次所属活动；当前活动状态。','所選期間開始的場次所屬活動；目前活動狀態。'],
 'No scheduled sessions'=>['Tiada sesi dijadualkan','无计划场次','無排定場次'],
 'Event comparison'=>['Perbandingan acara','活动比较','活動比較'],
 'Events with sessions starting in the selected period. Booking, revenue and ticket totals belong to those sessions, regardless of purchase date.'=>['Acara dengan sesi bermula dalam tempoh dipilih. Jumlah tempahan, hasil dan tiket merujuk kepada sesi tersebut tanpa mengira tarikh pembelian.','统计所选期间开始的场次；预订、收入和票券为这些场次的累计值，不限购买日期。','統計所選期間開始的場次；預訂、收入和票券為這些場次的累計值，不限購買日期。'],
 'Attendance rate uses valid tickets for ended, scheduled sessions only.'=>['Kadar kehadiran hanya menggunakan tiket sah bagi sesi berjadual yang telah tamat.','出席率仅统计已结束的计划场次的有效票券。','出席率僅統計已結束的排定場次的有效票券。'],
 'Search event name'=>['Cari nama acara','搜索活动名称','搜尋活動名稱'],
 'Report centre'=>['Pusat laporan','报表中心','報表中心'],
 'Generate and download SICC operational reports.'=>['Jana dan muat turun laporan operasi SICC.','生成并下载 SICC 运营报表。','產生並下載 SICC 營運報表。'],
 'Select report'=>['Pilih laporan','选择报表','選擇報表'],
 'Report configuration'=>['Konfigurasi laporan','报表设置','報表設定'],
 'Revenue report'=>['Laporan hasil','收入报表','收入報表'],
 'Ticket and attendance'=>['Tiket dan kehadiran','票券与出席','票券與出席'],
 'All time'=>['Sepanjang masa','全部时间','全部時間'],
 'All records for the selected scope'=>['Semua rekod bagi skop dipilih','所选范围的全部记录','所選範圍的全部紀錄'],
 'Generate report'=>['Jana laporan','生成报表','產生報表'],
 'Event status, bookings and tickets'=>['Status acara, tempahan dan tiket','活动状态、预订及票券','活動狀態、預訂及票券'],
 'Financial totals and daily or periodic trends'=>['Jumlah kewangan dan trend mengikut tempoh','财务总额及期间趋势','財務總額及期間趨勢'],
 'Ticket distribution and recorded check-ins'=>['Agihan tiket dan daftar masuk','票券分布及签到记录','票券分布及簽到紀錄'],
 'Enquiries, disputes and case status'=>['Pertanyaan, pertikaian dan status kes','咨询、争议及个案状态','諮詢、爭議及個案狀態'],
 'Refund decisions and settlement'=>['Keputusan dan penyelesaian bayaran balik','退款决定及结算','退款決定及結算'],
 'Published policies and version history'=>['Polisi diterbitkan dan sejarah versi','已发布政策及版本历史','已發布政策及版本歷史'],
 'Event filter matches the recorded event reference; unlinked cases and platform policies are excluded when an event is selected.'=>['Penapis acara memadankan rujukan acara; kes tanpa pautan dan polisi platform dikecualikan apabila acara dipilih.','选择活动时，仅匹配已记录的活动引用；排除未关联个案及平台政策。','選擇活動時，僅匹配已記錄的活動引用；排除未關聯個案及平台政策。'],
 'Support and refund dates are submission dates; policy dates are publication dates.'=>['Tarikh sokongan dan bayaran balik ialah tarikh penyerahan; tarikh polisi ialah tarikh penerbitan.','支持及退款日期按提交时间，政策日期按发布时间。','支援及退款日期按提交時間，政策日期按發布時間。'],
 ];$i=['ms'=>0,'zh-CN'=>1,'zh-TW'=>2][localeCode()]??null;
 return $i!==null&&isset($labels[$label])?$labels[$label][$i]:tr($label);
}
function esInsightsIcon(string $name): string {
 $paths=[
 'revenue'=>'<ellipse cx="9" cy="5" rx="6" ry="3"/><path d="M3 5v4c0 2 3 3 6 3s6-1 6-3V5M3 9v4c0 2 3 3 6 3h1M3 13v4c0 2 3 3 6 3h1"/><ellipse cx="17" cy="13" rx="4" ry="2.5"/><path d="M13 13v6c0 1.5 2 2.5 4 2.5s4-1 4-2.5v-6m-8 3c0 1.5 2 2.5 4 2.5s4-1 4-2.5"/>',
 'bookings'=>'<path d="m2 12 15-9 3 5a2.5 2.5 0 0 0 2 4l-15 9-3-5a2.5 2.5 0 0 0-2-4Z"/><path d="m11 7 1 2m1 2 1 2m1 2 1 2"/>',
 'tickets'=>'<path d="M3 5h18v4a3 3 0 0 0 0 6v4H3v-4a3 3 0 0 0 0-6V5Zm9 1v2m0 3v2m0 3v2"/>',
 'refunds'=>'<path d="M4 11a8 8 0 1 1 2 7M4 5v6h6M20 13v6h-6"/><path d="M20 13a8 8 0 0 1-2 5"/>',
 'admissions'=>'<circle cx="10" cy="7" r="3.5"/><path d="M3 21v-3a7 7 0 0 1 14 0v3M16 4a3.5 3.5 0 0 1 0 7m3 3a6 6 0 0 1 3 5v2"/>',
 'attendance'=>'<circle cx="9" cy="6" r="3.5"/><path d="M2 20v-3a7 7 0 0 1 12-5"/><circle cx="18" cy="17" r="5"/><path d="m15.5 17 1.7 1.7 3.2-3.5"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-12 5h2m3 0h2"/>',
 'support'=>'<path d="M3 13v-1a9 9 0 0 1 18 0v5a4 4 0 0 1-4 4h-4M3 13h3v6H4a1 1 0 0 1-1-1v-5Zm18 0h-3v6h2a1 1 0 0 0 1-1v-5Z"/>',
 'policy'=>'<path d="M12 2 4 5v6c0 5 3 8 8 11 5-3 8-6 8-11V5l-8-3Zm-4 9 3 3 5-6"/>',
 'download'=>'<path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>',
 ];return '<svg class="es-insights-icon" aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">'.($paths[$name]??$paths['calendar']).'</svg>';
}
function esInsightsPreviousPeriod(array $p): array {
 $start=analyticsDate($p['from']);$end=analyticsDate($p['end_exclusive']);
 $days=(int)$start->diff($end)->days;
 $first=$start->modify('-'.$days.' days');$keys=[];
 for($d=$first;$d<$start;$d=$d->modify('+1 day'))$keys[]=$d->format('Y-m-d');
 return ['range'=>'custom','from'=>$first->format('Y-m-d'),'to'=>$start->modify('-1 day')->format('Y-m-d'),'end_exclusive'=>$start->format('Y-m-d'),'monthly'=>false,'granularity'=>'daily','keys'=>$keys,'event_group'=>$p['event_group']??''];
}
function esInsightsDelta(?float $current,?float $previous,string $unit): array {
 if($current===null||$previous===null)return ['current'=>$current,'previous'=>$previous,'difference'=>null,'percent'=>null,'direction'=>'na'];
 $diff=round($current-$previous,$unit==='money'?2:($unit==='percent'?4:0));
 return ['current'=>$current,'previous'=>$previous,'difference'=>$diff,'percent'=>$previous>0?100*$diff/$previous:($diff==0.0?0.0:null),'direction'=>$diff>0?'up':($diff<0?'down':'flat')];
}
function esInsightsValue(float $value,string $unit): string {return $unit==='percent'?number_format($value,1).'%':analyticsValue($value,$unit);}
function esInsightsChangeHtml(array $c,string $unit): string {
 $dir=$c['direction'];$diff=$c['difference'];$relative=$c['percent'];
 $arrow=['up'=>'↑','down'=>'↓','flat'=>'—','na'=>'—'][$dir];
 $signed=static fn(float $v,string $u):string=>($v>0?'+':($v<0?'−':'')).($u==='percent'?number_format(abs($v),1).' pp':analyticsValue(abs($v),$u));
 if($diff===null)$label=esInsightsText('No comparable data');
 elseif($dir==='flat')$label=$unit==='percent'?'0.0 pp ('.esInsightsText('No change').')':'0.0% ('.esInsightsText('No change').')';
 elseif($unit==='percent')$label=$signed($diff,'percent').($relative===null?'':' ('.($relative>0?'+':'−').number_format(abs($relative),1).'%)');
 elseif($relative===null)$label=esInsightsText($c['previous']==0.0&&$diff>0?'New; percentage unavailable':'Percentage change unavailable').' ('.$signed($diff,$unit).')';
 else $label=($relative>0?'+':'−').number_format(abs($relative),1).'% ('.$signed($diff,$unit).')';
 $tip=esInsightsText('Current period').': '.($c['current']===null?'—':esInsightsValue($c['current'],$unit)).' · '.esInsightsText('Previous period').': '.($c['previous']===null?'—':esInsightsValue($c['previous'],$unit));
 return '<span class="es-insights-change es-insights-'.$dir.'" tabindex="0" title="'.e($tip).'" data-an-tip="'.e($tip).'" aria-label="'.e($label.' · '.$tip).'"><span aria-hidden="true">'.$arrow.'</span> '.e($label).'</span>';
}
function esInsightsRate(array $attendance): ?float {return $attendance['Eligible tickets']>0?100*$attendance['Checked in']/$attendance['Eligible tickets']:null;}
function esInsightsComparison(array $data,array $p,int $eventId): array {
 $prior=esInsightsPreviousPeriod($p);$changes=[];
 foreach(analyticsDefinitions() as $key=>$def)$changes[$key]=esInsightsDelta(array_sum($data['series'][$key]),array_sum(analyticsSeries($key,$prior,$eventId)),$def['unit']);
 $changes['attendance']=esInsightsDelta(esInsightsRate($data['attendance']),esInsightsRate(esInsightsAttendance($prior,$eventId)),'percent');
 return ['period'=>$prior,'changes'=>$changes];
}
function esInsightsAttendance(array $p,int $eventId): array {
 $args=esAnalyticsRange($p,$eventId);[$scope]=analyticsEventScope($p,$eventId);
 $row=all("SELECT COUNT(t.id) eligible,COUNT(ci.ticket_id) admitted FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id LEFT JOIN checkins ci ON ci.ticket_id=t.id WHERE o.status='paid' AND t.status='valid' AND s.status='scheduled' AND e.status IN ('published','ongoing','completed') AND s.end_at>=? AND s.end_at<? $scope AND s.end_at<=?",array_merge($args,[(new DateTimeImmutable('now',new DateTimeZone(APP_TZ)))->format('Y-m-d H:i:s')]))[0]??[];
 return ['Eligible tickets'=>(int)($row['eligible']??0),'Checked in'=>(int)($row['admitted']??0)];
}
function esInsightsFinance(array $data,array $p,int $eventId): array {
 $gross=array_sum($data['series']['revenue']);$refunds=array_sum($data['series']['refunds']);[$scope]=analyticsEventScope($p,$eventId);
 $netTickets=(int)scalar("SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE o.status='paid' AND c.type='paid' AND t.status IN ('valid','refund_pending') AND t.issued_at>=? AND t.issued_at<? $scope",esAnalyticsRange($p,$eventId));
 return ['Gross charged (includes customer fees)'=>[$gross,'money','revenue'],'Completed simulated refunds'=>[$refunds,'money','refunds'],'Net revenue'=>[round($gross-$refunds,2),'money','revenue'],'Historical paid tickets'=>[array_sum($data['series']['tickets']),'count','tickets'],'Net paid tickets'=>[$netTickets,'count','tickets'],'Free & complimentary tickets'=>[($data['ticket_types']['free']??0)+($data['ticket_types']['complimentary']??0),'count','tickets'],'First check-ins'=>[array_sum($data['series']['admissions']),'count','admissions']];
}
function esInsightsRenderFinance(array $f): void {
 echo '<section class="analytics-card es-insights-finance"><h2 class="es-an-heading">'.e(esInsightsText('Financial breakdown')).'</h2><div class="es-insights-finance-main">';
 foreach(array_slice($f,0,3,true) as $label=>[$v,$unit,$icon])esAnalyticsMetric($label,(float)$v,$unit,null,$icon);
 echo '</div><div class="es-insights-finance-tickets">';foreach(array_slice($f,3,null,true) as $label=>[$v,$unit,$icon])esAnalyticsMetric($label,(float)$v,$unit,null,$icon);echo '</div></section>';
}
/** Session cohort, not payment-date totals. Aggregates orders and tickets separately, avoiding multiplied revenue. */
function esInsightsEventWhere(?array $p,int $eventId,string $search=''): array {
 $where=[];$params=[];
 if($p){$where[]='s.start_at>=? AND s.start_at<?';array_push($params,$p['from'].' 00:00:00',$p['end_exclusive'].' 00:00:00');}
 [$scope,$scopeArgs]=analyticsEventScope($p,$eventId,'e.id');if($scope!==''){$where[]=substr($scope,5);$params=array_merge($params,$scopeArgs);}
 if($search!=='')$where[]=esSearchSql(['e.title','e.id','e.category_tag','e.status'],$search,$params);
 return [$where?' WHERE '.implode(' AND ',$where):'',$params];
}
function esInsightsEventRows(?array $p,int $eventId,string $search='',int $limit=25,int $offset=0): array {
 [$where,$params]=esInsightsEventWhere($p,$eventId,$search);
 $limit=max(1,min(20001,$limit));$offset=max(0,$offset);
 $now=(new DateTimeImmutable('now',new DateTimeZone(APP_TZ)))->format('Y-m-d H:i:s');
 $source=$p?'event_sessions s JOIN events e ON e.id=s.event_id':'events e LEFT JOIN event_sessions s ON s.event_id=e.id';
 $sql="WITH cohort AS (SELECT s.id session_id,e.id event_id,e.title,e.status event_status,s.status session_status,s.end_at FROM $source $where),
 order_totals AS (SELECT c.event_id,COUNT(o.id) orders,COALESCE(SUM(CASE WHEN o.status='paid' THEN o.grand_total ELSE 0 END),0) revenue FROM cohort c JOIN booking_orders o ON o.session_id=c.session_id GROUP BY c.event_id),
 ticket_totals AS (SELECT c.event_id,COUNT(t.id) tickets,COALESCE(SUM(ci.ticket_id IS NOT NULL),0) admissions,
 SUM(CASE WHEN c.end_at<=? AND c.session_status='scheduled' AND c.event_status IN ('published','ongoing','completed') AND t.status='valid' AND o.status='paid' THEN 1 ELSE 0 END) eligible,
 SUM(CASE WHEN c.end_at<=? AND c.session_status='scheduled' AND c.event_status IN ('published','ongoing','completed') AND t.status='valid' AND o.status='paid' AND ci.ticket_id IS NOT NULL THEN 1 ELSE 0 END) attended
 FROM cohort c JOIN booking_orders o ON o.session_id=c.session_id JOIN booking_items bi ON bi.order_id=o.id JOIN tickets t ON t.booking_item_id=bi.id LEFT JOIN checkins ci ON ci.ticket_id=t.id GROUP BY c.event_id),
 event_totals AS (SELECT event_id,title,event_status,COUNT(session_id) sessions FROM cohort GROUP BY event_id,title,event_status)
 SELECT c.event_id,c.title,c.event_status,c.sessions,COALESCE(o.orders,0) orders,COALESCE(o.revenue,0) revenue,COALESCE(t.tickets,0) tickets,COALESCE(t.admissions,0) admissions,COALESCE(t.eligible,0) eligible,COALESCE(t.attended,0) attended FROM event_totals c LEFT JOIN order_totals o ON o.event_id=c.event_id LEFT JOIN ticket_totals t ON t.event_id=c.event_id".esSortOrder('analytics_events')." LIMIT $limit OFFSET $offset";
 return all($sql,array_merge($params,[$now,$now]));
}
function esInsightsEventPage(array $p,int $eventId,array $request): array {
 $search=is_string($request['event_q']??null)?trim(substr($request['event_q'],0,160)):'';[$where,$params]=esInsightsEventWhere($p,$eventId,$search);
 $total=(int)scalar('SELECT COUNT(DISTINCT e.id) FROM event_sessions s JOIN events e ON e.id=s.event_id'.$where,$params);
 $pages=max(1,(int)ceil($total/15));$page=filter_var($request['event_p']??1,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]])?:1;$page=min($page,$pages);
 return ['rows'=>esInsightsEventRows($p,$eventId,$search,15,($page-1)*15),'search'=>$search,'page'=>$page,'pages'=>$pages,'total'=>$total];
}
function esInsightsEventColumns(): array {return [['Event ID',13,'integer'],['Event',50],['Status',20,'status'],['Sessions',14,'integer'],['Bookings',14,'integer'],['Gross revenue',23,'money'],['Tickets issued',18,'integer'],['First admissions',18,'integer'],['Attendance rate',18]];}
function esInsightsEventExportRows(array $rows): array {return array_map(static fn($r)=>[(int)$r['event_id'],$r['title'],$r['event_status'],(int)$r['sessions'],(int)$r['orders'],(float)$r['revenue'],(int)$r['tickets'],(int)$r['admissions'],(int)$r['eligible']?number_format(100*$r['attended']/$r['eligible'],1).'%':null],$rows);}
function esInsightsRenderEventPage(array $data,array $p,int $eventId): void {
 $params=['tab'=>'analytics','section'=>'breakdown']+analyticsPeriodParams($p,$eventId);
 esSortBar('analytics_events');
 echo '<section class="analytics-card es-insights-event-table"><h2 class="es-an-heading">'.e(esInsightsText('Event comparison')).'</h2><p class="es-an-note">'.e(esInsightsText('Events with sessions starting in the selected period. Booking, revenue and ticket totals belong to those sessions, regardless of purchase date.')).' '.e(esInsightsText('Attendance rate uses valid tickets for ended, scheduled sessions only.')).'</p><form class="es-insights-search" method="get"><input type="hidden" name="page" value="dashboard">';foreach($params as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e((string)$v).'">';echo '<label class="visually-hidden" for="insights-event-q">'.e(esInsightsText('Search event name')).'</label><input class="form-control" id="insights-event-q" name="event_q" maxlength="160" value="'.e($data['search']).'" placeholder="'.e(esInsightsText('Search event name')).'"><button class="btn btn-primary">'.e(tr('Search')).'</button></form><div class="table-responsive"><table class="table"><thead><tr>';foreach(array_slice(esInsightsEventColumns(),1) as $c)echo '<th scope="col">'.e(esAnalyticsText($c[0])).'</th>';echo '</tr></thead><tbody>';
 foreach(esInsightsEventExportRows($data['rows']) as $r){echo '<tr>';foreach(array_slice($r,1) as $i=>$v)echo '<td>'.e($v===null?'—':($i===4?analyticsValue((float)$v,'money'):(string)$v)).'</td>';echo '</tr>';}
 if(!$data['rows'])echo '<tr><td colspan="8" role="status">'.e(esAnalyticsText($data['search']!==''?'No matching records.':'No records in this period.')).'</td></tr>';echo '</tbody></table></div><div class="es-insights-pagination"><span>'.e(number_format($data['total'])).' · '.e((string)$data['page']).' / '.e((string)$data['pages']).'</span>';
 foreach(['Previous'=>-1,'Next'=>1] as $label=>$delta){$target=$data['page']+$delta;if($target>=1&&$target<=$data['pages'])echo '<a class="btn btn-outline-primary btn-sm" href="'.e(url('dashboard',$params+['event_q'=>$data['search'],'event_p'=>$target])).'">'.e(tr($label)).'</a>';}
 echo '</div></section>';
}

function esInsightsEventStatus(array $p,int $eventId): array {
 [$where,$params]=esInsightsEventWhere($p,$eventId);
 return esAnalyticsGrouped(all('SELECT e.status label,COUNT(DISTINCT e.id) value FROM event_sessions s JOIN events e ON e.id=s.event_id'.$where.' GROUP BY e.status ORDER BY value DESC',$params));
}
