<?php
declare(strict_types=1);
require_once __DIR__.'/ReportExport.php';
require_once __DIR__.'/InsightsMetrics.php';
/** Read-only analytics; all parameters are validated by AdminAnalytics.php. */
function esAnalyticsText(string $s): string {
 $translations=[
 'Group by event name'=>['Kumpulkan mengikut nama acara','按活动名称分组','按活動名稱分組'],
 'Search event names'=>['Cari nama acara','搜索活动名称','搜尋活動名稱'],
 'Combines all matching event titles; overrides individual event selection.'=>['Gabungkan semua tajuk acara sepadan; mengatasi pilihan acara individu.','合并所有匹配的活动名称；优先于单个活动选择。','合併所有符合的活動名稱；優先於單個活動選擇。'],
 'Event group'=>['Kumpulan acara','活动分组','活動分組'],
 'matching events'=>['acara sepadan','个匹配活动','個符合活動'],
 'all dates'=>['semua tarikh','所有日期','所有日期'],
 'Clear group'=>['Kosongkan kumpulan','清除分组','清除分組'],
 'Enter valid start and end dates.'=>['Masukkan tarikh mula dan tamat yang sah.','请输入有效的开始和结束日期。','請輸入有效的開始和結束日期。'],
 'End date must be on or after the start date.'=>['Tarikh tamat mestilah pada atau selepas tarikh mula.','结束日期不得早于开始日期。','結束日期不得早於開始日期。'],
 'Reporting dates cannot be in the future.'=>['Tarikh laporan tidak boleh pada masa hadapan.','报告日期不能在未来。','報告日期不能在未來。'],
 'No matching records.'=>['Tiada rekod sepadan.','没有匹配记录。','沒有符合的記錄。'],
 'Download report'=>['Muat turun laporan','下载报告','下載報告'],
 'PDF download requires the PDF renderer. Install the existing mPDF dependencies or choose Preview to save as PDF.'=>['Muat turun PDF memerlukan pemapar PDF. Pasang kebergantungan mPDF atau pilih Pratonton untuk menyimpan PDF.','下载 PDF 需要 PDF 生成组件。请安装 mPDF 依赖，或选择预览后保存为 PDF。','下載 PDF 需要 PDF 產生元件。請安裝 mPDF 相依套件，或選擇預覽後儲存為 PDF。'],

 'Overview'=>['Gambaran keseluruhan','概览','概覽'], 'Ticket mix'=>['Campuran tiket','票券构成','票券構成'], 'Refunds'=>['Bayaran balik','退款','退款'], 'Revenue'=>['Hasil','收入','收入'], 'Executive overview'=>['Ringkasan eksekutif','管理概览','管理概覽'], 'Ticket sales by category'=>['Jualan mengikut kategori tiket','按票种统计销量','按票種統計銷量'], 'Tickets by admission category'=>['Tiket mengikut jenis kemasukan','按入场类型统计票券','按入場類型統計票券'], 'Event ticket configuration'=>['Konfigurasi tiket acara','活动票券配置','活動票券配置'], 'With ticket categories'=>['Dengan kategori tiket','已配置票种','已配置票種'], 'No active ticket categories'=>['Tiada kategori tiket aktif','无有效票种','無有效票種'], 'Paid'=>['Berbayar','付费','付費'], 'Free'=>['Percuma','免费','免費'], 'Complimentary'=>['Ihsan','赠票','贈票'], 'First admissions'=>['Kemasukan pertama','首次入场','首次入場'], 'Attendance rate'=>['Kadar kehadiran','出席率','出席率'], 'Eligible tickets'=>['Tiket layak','符合条件的票券','符合條件的票券'], 'Checked in'=>['Telah mendaftar masuk','已签到','已簽到'], 'Not checked in'=>['Belum mendaftar masuk','未签到','未簽到'], 'Refund status distribution'=>['Agihan status bayaran balik','退款状态分布','退款狀態分布'], 'Other statuses'=>['Status lain','其他状态','其他狀態'], 'No records in this period.'=>['Tiada rekod dalam tempoh ini.','此期间无记录。','此期間無紀錄。'], 'No eligible tickets'=>['Tiada tiket layak','无符合条件的票券','無符合條件的票券'], 'Event performance'=>['Prestasi acara','活动表现','活動表現'], 'Revenue by event'=>['Hasil mengikut acara','按活动统计收入','按活動統計收入'], 'Admissions by event'=>['Kemasukan mengikut acara','按活动统计入场','按活動統計入場'], 'Open-admission headcount is not recorded in the current schema.'=>['Bilangan kemasukan terbuka tidak direkodkan dalam skema semasa.','当前数据库未记录开放入场人数。','目前資料庫未記錄開放入場人數。'], 'Events with sessions starting in the selected period; ticket configuration is not proof of admission type.'=>['Acara dengan sesi bermula dalam tempoh dipilih; konfigurasi tiket bukan bukti jenis kemasukan.','所选期间开始的场次所属活动；票券配置不代表实际入场类型。','所選期間開始的場次所屬活動；票券配置不代表實際入場類型。'], 'Ended scheduled sessions in the selected period; currently valid issued tickets only.'=>['Sesi berjadual yang telah tamat dalam tempoh dipilih; tiket sah yang telah dikeluarkan sahaja.','所选期间已结束的计划场次；仅统计当前有效的已发行票券。','所選期間已結束的排定場次；僅統計目前有效的已發行票券。'], 'Top 8 events by recorded value'=>['8 acara teratas mengikut nilai direkodkan','按记录值排名前8的活动','按記錄值排名前8的活動'], 'Ticket counts, not revenue share.'=>['Bilangan tiket, bukan bahagian hasil.','票券数量，而非收入占比。','票券數量，而非收入占比。'], 'Recorded first check-ins during the selected period.'=>['Daftar masuk pertama dalam tempoh dipilih.','所选期间记录的首次签到。','所選期間記錄的首次簽到。'], 'Export analytics'=>['Eksport analitik','导出分析','匯出分析'], 'View data'=>['Lihat data','查看数据','查看資料'], 'Other ticket categories'=>['Kategori tiket lain','其他票种','其他票種'], 'Metric'=>['Metrik','指标','指標'], 'Group'=>['Kumpulan','分组','分組'], 'Value'=>['Nilai','数值','數值'], 'Unit'=>['Unit','单位','單位'], 'Percent'=>['Peratus','百分比','百分比'], 'Count'=>['Bilangan','数量','數量'], 'Selected period'=>['Tempoh dipilih','所选期间','所選期間'], 'Analytics overview'=>['Gambaran analitik','分析概览','分析概覽'], 'Event views are not recorded; no conversion rate is estimated.'=>['Paparan acara tidak direkodkan; kadar penukaran tidak dianggarkan.','未记录活动浏览量，不估算转化率。','未記錄活動瀏覽量，不估算轉化率。'],
 ];
 $i=['ms'=>0,'zh-CN'=>1,'zh-TW'=>2][localeCode()]??null;
 return $i!==null&&isset($translations[$s])?$translations[$s][$i]:tr($s);
}
function esAnalyticsRange(array $p,int $eventId): array {
 [, $scopeArgs]=analyticsEventScope($p,$eventId);return array_merge([$p['from'].' 00:00:00',$p['end_exclusive'].' 00:00:00'],$scopeArgs);
}
function esAnalyticsGrouped(array $rows): array {
 $out=[];foreach($rows as $r){$key=(string)$r['label'];$out[$key]=($out[$key]??0)+(float)$r['value'];}return $out;
}
/** Full distribution; combine small categories only for display, never truncate denominator. */
function esAnalyticsTopMix(array $values,int $limit=6): array {
 $values=array_filter($values,fn($v)=>$v>0);arsort($values,SORT_NUMERIC);
 if(count($values)<=$limit)return $values;
 $top=array_slice($values,0,$limit-1,true);$rest=array_sum(array_slice($values,$limit-1,null,true));
 $label=esAnalyticsText('Other ticket categories');while(array_key_exists($label,$top))$label.=' ·';$top[$label]=$rest;return $top;
}
function esAnalyticsDataSet(array $p,int $eventId): array {
 $args=esAnalyticsRange($p,$eventId);[$scope]=analyticsEventScope($p,$eventId);
 $data=[];foreach(array_keys(analyticsDefinitions()) as $key)$data['series'][$key]=analyticsSeries($key,$p,$eventId);
 $join=' FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id';
 $data['ticket_types']=esAnalyticsGrouped(all("SELECT c.type label, COUNT(*) value $join WHERE o.status='paid' AND t.issued_at>=? AND t.issued_at<? $scope GROUP BY c.type",$args));
 $data['ticket_categories']=esAnalyticsGrouped(all("SELECT c.name label,COUNT(*) value $join WHERE o.status='paid' AND c.type='paid' AND t.issued_at>=? AND t.issued_at<? $scope GROUP BY c.name ORDER BY value DESC",$args));
 // Event configuration proxy, not an invented admission-mode column. Count each event once.
 $data['event_config']=esAnalyticsGrouped(all("SELECT CASE WHEN MAX(EXISTS(SELECT 1 FROM ticket_categories c WHERE c.session_id=s.id AND c.status='active'))=1 THEN 'With ticket categories' ELSE 'No active ticket categories' END label, 1 value FROM event_sessions s WHERE s.start_at>=? AND s.start_at<? $scope GROUP BY s.event_id",$args));
 // Attendance denominator and numerator share the exact same ended-session cohort.
 $data['attendance']=esInsightsAttendance($p,$eventId);
  $data['event_revenue']=esAnalyticsGrouped(all("SELECT CONCAT(e.title,' #',e.id) label,COALESCE(SUM(o.grand_total),0) value FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.status='paid' AND o.paid_at>=? AND o.paid_at<? $scope GROUP BY e.id,e.title ORDER BY value DESC,e.id LIMIT 8",$args));
 $data['event_admissions']=esAnalyticsGrouped(all("SELECT CONCAT(e.title,' #',e.id) label,COUNT(*) value FROM checkins ci JOIN tickets t ON t.id=ci.ticket_id JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE ci.checked_in_at>=? AND ci.checked_in_at<? $scope GROUP BY e.id,e.title ORDER BY value DESC,e.id LIMIT 8",$args));
 $data['booking_statuses']=analyticsBreakdownSeries('booking_statuses',$p,$eventId);
 $data['refunds']=esAnalyticsRefundData($p,$eventId);
 return $data;
}
function esAnalyticsRefundData(array $p,int $eventId): array {
 // Use fixed reason prefixes only; no customer-supplied descriptions are exported.
 [$scope]=analyticsEventScope($p,$eventId,'c.event_id');$cases=[];$params=[];
 foreach(refundReasonOptions() as $label){$prefix='Reason: '.$label.'.';$cases[]="WHEN BINARY c.description=BINARY ? OR BINARY LEFT(c.description,CHAR_LENGTH(?)+1)=BINARY CONCAT(?,CHAR(10)) THEN ?";array_push($params,$prefix,$prefix,$prefix,$prefix);}
 $projection='CASE '.implode(' ',$cases)." ELSE '' END";
 $sql="SELECT type,approval_status,financial_status,subject,reason_prefix description,COUNT(*) case_count FROM (SELECT c.type,c.approval_status,c.financial_status,CASE WHEN c.subject='Ticket refund (withdrawn)' THEN 'Ticket refund (withdrawn)' ELSE '' END subject,$projection reason_prefix FROM support_cases c WHERE c.type='refund' AND c.submitted_at>=? AND c.submitted_at<?$scope) cohort GROUP BY type,approval_status,financial_status,subject,reason_prefix";
 return refundAnalyticsCounts(all($sql,array_merge($params,esAnalyticsRange($p,$eventId))));
}
function esAnalyticsRefundStatuses(array $r): array {
 return ['Pending approval'=>$r['pending'],'Completed refunds'=>$r['completed'],'Withdrawn requests'=>$r['withdrawn'],'Other statuses'=>max(0,$r['total']-$r['pending']-$r['completed']-$r['withdrawn'])];
}
function esAnalyticsRefundReasons(array $r): array {
 $out=[];$labels=refundReasonOptions()+['legacy'=>'Unclassified / legacy'];foreach($r['reasons'] as $key=>$n)if($n>0)$out[tr($labels[$key])]=$n;return $out;
}
function esAnalyticsPercent(float $v,float $total): string {return $total>0?number_format(100*$v/$total,1).'%':'—';}
function esAnalyticsEmpty(): string {return '<p class="es-an-empty">'.e(esAnalyticsText('No records in this period.')).'</p>';}
function esAnalyticsTable(array $series,string $unit='count',bool $share=false): string {
 if(!$series)return '';$total=array_sum($series);$html='<details class="es-an-data"><summary>'.e(esAnalyticsText('View data')).'</summary><div class="table-responsive"><table class="table table-sm"><thead><tr><th>'.e(esAnalyticsText('Group')).'</th><th>'.e(esAnalyticsText('Value')).'</th>'.($share?'<th>'.e(esAnalyticsText('Percent')).'</th>':'').'</tr></thead><tbody>';
 foreach($series as $label=>$value)$html.='<tr><td>'.e((string)$label).'</td><td>'.e(analyticsValue((float)$value,$unit)).'</td>'.($share?'<td>'.e(esAnalyticsPercent((float)$value,(float)$total)).'</td>':'').'</tr>';
 return $html.'</tbody></table></div></details>';
}
/** SVG strokes use circumference-normalised path lengths, with exact counts in tooltips. */
function esAnalyticsDonut(array $series): string {
 $series=array_filter($series,fn($v)=>$v>0);$total=array_sum($series);if($total<=0)return esAnalyticsEmpty();
 $palette=['#173754','#bd8a32','#537e9a','#778d64','#916c9c','#9aa9b8'];$offset=0;$i=0;
 $svg='<svg class="es-an-donut" viewBox="0 0 180 180" role="group" aria-label="'.e(esAnalyticsText('View data')).'"><circle cx="90" cy="90" r="65" fill="none" stroke="#edf1f5" stroke-width="29"/>';$legend='<ul class="es-an-legend">';
 foreach($series as $label=>$value){$pct=100*$value/$total;$color=$palette[$i++%count($palette)];$tip=$label.' · '.analyticsValue((float)$value,'count').' ('.esAnalyticsPercent((float)$value,(float)$total).')';
  $a=2*M_PI*$offset/100-M_PI/2;$b=2*M_PI*($offset+$pct)/100-M_PI/2;
  $point=static fn(float $angle):string=>number_format(90+65*cos($angle),4,'.','').' '.number_format(90+65*sin($angle),4,'.','');
  $path='M '.$point($a).' A 65 65 0 '.($pct>50&&$pct<100?'1':'0').' 1 '.$point($b);
  if($pct>=99.999999)$path='M 90 25 A 65 65 0 1 1 90 155 A 65 65 0 1 1 90 25';
  $svg.='<path class="es-an-slice" d="'.e($path).'" pathLength="100" fill="none" stroke="'.$color.'" stroke-width="29" data-an-start="'.$offset.'" data-an-share="'.$pct.'" tabindex="0" aria-label="'.e($tip).'" data-an-tip="'.e($tip).'"><title>'.e($tip).'</title></path>';
  $legend.='<li><span class="es-an-swatch" style="background:'.$color.'"></span><span>'.e((string)$label).'</span><strong>'.e(number_format($value)).' · '.e(esAnalyticsPercent((float)$value,(float)$total)).'</strong></li>';$offset+=$pct;
 }
 return '<div class="es-an-donut-layout">'.$svg.'<text x="90" y="87" text-anchor="middle" class="es-an-center" data-an-count="'.$total.'">'.number_format($total).'</text><text x="90" y="108" text-anchor="middle" class="es-an-axis">'.e(esAnalyticsText('Count')).'</text></svg>'.$legend.'</ul></div>';
}
function esAnalyticsLabelSeries(array $values,array $labels=[]): array { $out=[];foreach($values as $k=>$v)$out[$labels[$k]??esAnalyticsText((string)$k)]=$v;return $out;}
function esAnalyticsCard(string $title,string $note,string $body): void {echo '<section class="analytics-card es-an-card"><h3>'.e(esInsightsText(esAnalyticsText($title))).'</h3>'.($note!==''?'<p class="es-an-note">'.e(esInsightsText(esAnalyticsText($note))).'</p>':'').$body.'</section>';}
function esAnalyticsDonutCard(string $title,array $values,string $note='',?array $full=null): void {esAnalyticsCard($title,$note,esAnalyticsDonut($values).esAnalyticsTable($full??$values,'count',true));}
function esAnalyticsBarCard(string $title,array $values,string $unit='count',string $note=''): void {esAnalyticsCard($title,$note, array_sum($values)>0?analyticsBarSvg($values,$unit).esAnalyticsTable($values,$unit):esAnalyticsEmpty());}
function esAnalyticsTrendCard(string $key,array $data,array $p,int $eventId): void {
 $def=analyticsDefinitions()[$key];$series=$data['series'][$key];$link=url('analytics',analyticsPeriodParams($p,$eventId)+['chart'=>$key]);
 esAnalyticsCard($def['title'],esAnalyticsText('Selected period').': '.$p['from'].' – '.$p['to'], '<div class="es-an-trend-total">'.e(analyticsValue(array_sum($series),$def['unit'])).'</div>'.(isset($data['comparison']['changes'][$key])?esInsightsChangeHtml($data['comparison']['changes'][$key],$def['unit']):'').(array_sum($series)>0?analyticsSvg($series,$def['unit'],false,in_array($key,['admissions','bookings','tickets'],true)?'bar':'line'):esAnalyticsEmpty()).'<a class="analytics-detail-link" href="'.e($link).'">'.e(tr('View details')).' ↗</a>');
}
function esAnalyticsMetric(string $label,?float $value,string $unit,?array $change=null,string $icon=''): void {
 $shown=$value===null?'—':($unit==='percent'?number_format($value,1).'%':analyticsValue($value,$unit));
 echo '<div class="es-an-metric">'.($icon!==''?esInsightsIcon($icon):'').'<span>'.e(esInsightsText(esAnalyticsText($label))).'</span><strong'.($value===null?'':' data-an-count="'.e((string)$value).'" data-an-unit="'.e($unit).'"').'>'.e($shown).'</strong>'.($change!==null?esInsightsChangeHtml($change,$unit):'').'</div>';
}
function esAnalyticsExportRows(array $data): array {
 $rows=[];foreach(analyticsDefinitions() as $key=>$def)foreach($data['series'][$key] as $label=>$value)$rows[]=[esAnalyticsText($def['title']),(string)$label,(float)$value,$def['unit']==='money'?'MYR':'count'];
 foreach(['ticket_types'=>'Tickets by admission category','ticket_categories'=>'Ticket sales by category','event_config'=>'Event ticket configuration','event_revenue'=>'Revenue by event','event_admissions'=>'Admissions by event','booking_statuses'=>'Booking status distribution','attendance'=>'Attendance rate'] as $key=>$title)foreach($data[$key] as $label=>$value)$rows[]=[esAnalyticsText($title),in_array($key,['ticket_categories','event_revenue','event_admissions'],true)?(string)$label:esAnalyticsText((string)$label),(float)$value,$key==='event_revenue'?'MYR':'count'];
 foreach(esAnalyticsRefundStatuses($data['refunds']) as $label=>$value)$rows[]=[esAnalyticsText('Refund status distribution'),esAnalyticsText($label),(float)$value,'count'];foreach(esAnalyticsRefundReasons($data['refunds']) as $label=>$value)$rows[]=[tr('Most common refund reasons'),$label,(float)$value,'count'];
 if($data['attendance']['Eligible tickets']>0)$rows[]=[esAnalyticsText('Attendance rate'),esAnalyticsText('Attendance rate'),round(100*$data['attendance']['Checked in']/$data['attendance']['Eligible tickets'],2),'%'];
 foreach($data['finance']??[] as $label=>[$v,$unit])$rows[]=[esInsightsText($label),'Total',(float)$v,$unit==='money'?'MYR':'count'];
 foreach($data['event_status']??[] as $label=>$value)$rows[]=[esInsightsText('Event status distribution'),esAnalyticsText((string)$label),(float)$value,'count'];
 foreach($data['comparison']['changes']??[] as $key=>$change){$def=analyticsDefinitions()[$key]??['title'=>'Attendance rate','unit'=>'percent'];$unit=$def['unit']==='money'?'MYR':($def['unit']==='percent'?'%':'count');$title=esAnalyticsText($def['title']);foreach(['current'=>'Current period','previous'=>'Previous period'] as $field=>$label)if($change[$field]!==null)$rows[]=[$title,esInsightsText($label),$change[$field],$unit];if($change['difference']!==null)$rows[]=[$title,esInsightsText('Absolute change'),$change['difference'],$unit==='%'?'pp':$unit];if($change['percent']!==null)$rows[]=[$title,esInsightsText('Percentage change'),$change['percent'],'%'];}return $rows;
}
function esAnalyticsExport(array $data,array $p,int $eventId): never {
 requireRole('admin');[$format,$scope,$summary]=esReportOptions();if($scope!=='filtered')throw new DomainException('Analytics exports use the selected date and event filters.');
 esReportDeliver('Analytics',esAnalyticsText('Analytics overview'),[[esAnalyticsText('Metric'),32],[esAnalyticsText('Group'),54],[esAnalyticsText('Count'),18,'integer'],['MYR',18,'money'],[esAnalyticsText('Percent'),15]],array_map(static fn($r)=>[$r[0],$r[1],$r[3]==='count'?$r[2]:null,$r[3]==='MYR'?$r[2]:null,in_array($r[3],['%','pp'],true)?number_format($r[2],2,'.','').($r[3]==='pp'?' pp':'%'):null],esAnalyticsExportRows($data)),$format,$scope,$summary,['Period: '.$p['from'].' – '.$p['to'].' MYT',(($p['event_group']??'')!==''?esAnalyticsText('Event group').': '.$p['event_group']:'Event: '.($eventId?(string)$eventId:tr('All events'))),isset($data['comparison'])?'Previous period: '.$data['comparison']['period']['from'].' – '.$data['comparison']['period']['to'].' MYT':'',esAnalyticsText('Ended scheduled sessions in the selected period; currently valid issued tickets only.'),esAnalyticsText('Events with sessions starting in the selected period; ticket configuration is not proof of admission type.'),esAnalyticsText('Top 8 events by recorded value')]);
}
function esAnalyticsExportControl(array $p,int $eventId,string $section): void {
 echo '<details class="es-an-export"><summary class="btn btn-outline-primary btn-sm">'.e(esAnalyticsText('Export analytics')).'</summary><form method="get"><input type="hidden" name="page" value="dashboard"><input type="hidden" name="tab" value="analytics"><input type="hidden" name="section" value="'.e($section).'"><input type="hidden" name="report_scope" value="filtered">';foreach(analyticsPeriodParams($p,$eventId) as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e((string)$v).'">';echo '<label>'.esReportLabel('File format').'<select name="report_format" class="form-select"><option value="xlsx">'.esReportLabel('Excel workbook (.xlsx)').'</option><option value="pdf">'.esReportLabel('PDF / print').'</option><option value="csv">'.esReportLabel('CSV (raw data)').'</option></select></label><button class="btn btn-primary btn-sm">'.esReportLabel('Download report').'</button></form></details>';
}
function esAnalyticsRenderOverview(array $data,array $period,int $eventId,string $section): void {
 $series=$data['series'];$attendance=$data['attendance'];$eligible=$attendance['Eligible tickets'];$admitted=$attendance['Checked in'];$rate=$eligible?100*$admitted/$eligible:null;
 $comparison=$data['comparison']??null;
 echo '<div class="es-an-workspace">';
 if(!array_sum(array_map('array_sum',$series))&&!$eligible)echo '<p class="alert alert-info" role="status">'.e(esAnalyticsText('No records in this period.')).'</p>';
 if($section==='overview'){
  echo '<div class="es-insights-heading"><h2 class="es-an-heading">'.e(esAnalyticsText('Executive overview')).'</h2>'.($comparison?'<p class="es-an-note">'.e(esInsightsText('Compared with previous period')).': '.e($comparison['period']['from'].' – '.$comparison['period']['to']).' · '.e(esInsightsText('Today may be incomplete. Comparisons use equal numbers of calendar days.')).'</p>':'').'</div><div class="es-an-metrics">';
  foreach(['revenue','bookings','tickets','refunds','admissions'] as $key){$def=analyticsDefinitions()[$key];esAnalyticsMetric($def['title'],array_sum($series[$key]),$def['unit'],$comparison['changes'][$key]??null,$key);}esAnalyticsMetric('Attendance rate',$rate,'percent',$comparison['changes']['attendance']??null,'attendance');echo '</div>';
 }
 if($section!=='overview'&&$comparison)echo '<p class="es-an-note">'.e(esInsightsText('Compared with previous period')).': '.e($comparison['period']['from'].' – '.$comparison['period']['to']).'</p>';
 if($section==='sales'&&isset($data['finance']))esInsightsRenderFinance($data['finance']);
 echo '<div class="analytics-grid es-an-grid">';
 if(in_array($section,['overview','sales'],true))esAnalyticsTrendCard('revenue',$data,$period,$eventId);
 if($section==='sales')esAnalyticsTrendCard('bookings',$data,$period,$eventId);
 if(in_array($section,['overview','breakdown'],true)){
  esAnalyticsBarCard('Revenue by event',$data['event_revenue'],'money','Top 8 events by recorded value');if($section==='breakdown')esAnalyticsBarCard('Admissions by event',$data['event_admissions'],'count','Top 8 events by recorded value');
 }
 if(in_array($section,['overview','attendance'],true)){
  esAnalyticsTrendCard('admissions',$data,$period,$eventId);
  esAnalyticsDonutCard('Attendance rate',esAnalyticsLabelSeries(['Checked in'=>$admitted,'Not checked in'=>max(0,$eligible-$admitted)]),'Ended scheduled sessions in the selected period; currently valid issued tickets only.');
 }
 if(in_array($section,['overview','tickets','breakdown'],true)){
  esAnalyticsDonutCard('Ticket sales by category',esAnalyticsTopMix($data['ticket_categories']),'Ticket counts, not revenue share.',$data['ticket_categories']);
  esAnalyticsDonutCard('Tickets by admission category',esAnalyticsLabelSeries($data['ticket_types'],['paid'=>esAnalyticsText('Paid'),'free'=>esAnalyticsText('Free'),'complimentary'=>esAnalyticsText('Complimentary')]),'Ticket counts, not revenue share.');
  esAnalyticsDonutCard('Event ticket configuration',esAnalyticsLabelSeries($data['event_config']),'Events with sessions starting in the selected period; ticket configuration is not proof of admission type.');
  if($section==='overview')esAnalyticsBarCard('Admissions by event',$data['event_admissions'],'count','Top 8 events by recorded value');
  if($section!=='overview')esAnalyticsDonutCard('Booking status distribution',esAnalyticsLabelSeries($data['booking_statuses']));
 }
 if($section==='sales'||$section==='tickets')esAnalyticsTrendCard('tickets',$data,$period,$eventId);
 if(in_array($section,['overview','refunds','sales'],true)){
  $refund=$data['refunds'];esAnalyticsDonutCard('Refund status distribution',esAnalyticsLabelSeries(esAnalyticsRefundStatuses($refund)),'Requests submitted in the selected period; current status of those requests.');
  esAnalyticsBarCard('Most common refund reasons',esAnalyticsRefundReasons($refund));
  if($section!=='overview')esAnalyticsTrendCard('refunds',$data,$period,$eventId);
 }
 if(isset($data['event_status']))esAnalyticsDonutCard('Event status distribution',esAnalyticsLabelSeries($data['event_status']),'Events with sessions starting in the selected period; current event status.');
 if($section==='breakdown')foreach(['event_category_revenue','event_category_sales'] as $key)analyticsBreakdownCard($key,$period,$eventId);
 echo '</div>';if($section==='breakdown'&&isset($data['performance']))esInsightsRenderEventPage($data['performance'],$period,$eventId);echo '<p class="analytics-footnote">'.e(tr('Figures use payment, ticket issuance, refund processing, and admission dates as appropriate.')).' '.e(esAnalyticsText('Open-admission headcount is not recorded in the current schema.')).' '.e(esAnalyticsText('Event views are not recorded; no conversion rate is estimated.')).'</p></div>';
}
