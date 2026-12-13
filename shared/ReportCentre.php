<?php
declare(strict_types=1);
require_once __DIR__.'/AdminAnalytics.php';
/** Dedicated admin report selection. Existing organiser exports retain their original route and scope. */
function esReportCentreTypes(): array {
 return [
 'events'=>['Event performance','Event status, bookings and tickets','calendar'],
 'revenue'=>['Revenue report','Financial totals and daily or periodic trends','revenue'],
 'tickets'=>['Ticket and attendance','Ticket distribution and recorded check-ins','attendance'],
 'support'=>['Support cases','Enquiries, disputes and case status','support'],
 'refunds'=>['Refund requests','Refund decisions and settlement','refunds'],
 'policies'=>['Refund policies','Published policies and version history','policy'],
 ];
}
function esReportCentreKind(array $request): string {
 $kind=$request['report_kind']??'events';if(!is_string($kind)||!isset(esReportCentreTypes()[$kind]))throw new DomainException('Unknown report type.');return $kind;
}
function esReportCentrePeriod(array $request): ?array {
 $range=$request['range']??'all';if(!is_string($range)||!in_array($range,['all','7d','30d','90d','12m','5y','10y','custom'],true))throw new DomainException('Invalid reporting period.');
 return $range==='all'?null:analyticsPeriod($request);
}
/** All-time analytics derive their start from actual transaction timestamps, not an arbitrary ten-year cutoff. */
function esReportCentreAllTime(): array {
 $today=new DateTimeImmutable('today',new DateTimeZone(APP_TZ));$first=$today;
 foreach(['SELECT MIN(paid_at) FROM booking_orders','SELECT MIN(issued_at) FROM tickets','SELECT MIN(processed_at) FROM refund_transactions','SELECT MIN(checked_in_at) FROM checkins'] as $sql){$raw=scalar($sql);$d=is_string($raw)?analyticsDate(substr($raw,0,10)):null;if($d&&$d<$first)$first=$d;}
 $days=(int)$first->diff($today)->days+1;$granularity=$days<=95?'daily':($days<=1900?'monthly':'yearly');
 $cursor=match($granularity){'monthly'=>$first->modify('first day of this month'),'yearly'=>$first->setDate((int)$first->format('Y'),1,1),default=>$first};$step=match($granularity){'monthly'=>'+1 month','yearly'=>'+1 year',default=>'+1 day'};$format=match($granularity){'monthly'=>'Y-m','yearly'=>'Y',default=>'Y-m-d'};$keys=[];
 for(;$cursor<=$today;$cursor=$cursor->modify($step))$keys[]=$cursor->format($format);
 return ['range'=>'all','from'=>$first->format('Y-m-d'),'to'=>$today->format('Y-m-d'),'end_exclusive'=>$today->modify('+1 day')->format('Y-m-d'),'monthly'=>$granularity==='monthly','granularity'=>$granularity,'keys'=>$keys];
}
function esReportCentreScopeNotes(?array $p,int $eventId): array {
 return [esAnalyticsText('Selected period').': '.($p?$p['from'].' – '.$p['to'].' MYT':esInsightsText('All time')),tr('Event').': '.($eventId?'#'.$eventId:tr('All events'))];
}
function esReportCentreView(string $error=''): void {
 requireRole('admin');$kind=esReportCentreKind($_GET);$types=esReportCentreTypes();$events=all('SELECT id,title FROM events ORDER BY title,id');$selectedEvent=analyticsEventId($_GET);
 $ranges=['all'=>'All time','7d'=>'Last 7 days','30d'=>'Last 30 days','90d'=>'Last 90 days','12m'=>'Last 12 months','5y'=>'Last 5 years','10y'=>'Last 10 years','custom'=>'Custom dates'];
 $range=is_string($_GET['range']??null)&&isset($ranges[$_GET['range']])?$_GET['range']:'all';
 $requestedFormat=$_GET['config_format']??$_GET['report_format']??'xlsx';$format=is_string($requestedFormat)&&in_array($requestedFormat,['xlsx','pdf','csv'],true)?$requestedFormat:'xlsx';
 $summary=($_GET['report_summary']??'1')!=='0';
 echo '<div class="es-report-centre"><header class="es-report-centre-hero"><div><small>EVENTSPHERE · SICC</small><h1>'.e(esInsightsText('Report centre')).'</h1><p>'.e(esInsightsText('Generate and download SICC operational reports.')).'</p></div></header><h2 class="es-an-heading">'.e(esInsightsText('Select report')).'</h2><nav class="es-report-choices" aria-label="'.e(esInsightsText('Select report')).'">';
 foreach($types as $key=>[$title,$description,$icon])echo '<a class="es-report-choice'.($key===$kind?' active':'').'" href="'.e(url('report',['report_kind'=>$key])).'"'.($key===$kind?' aria-current="page"':'').'>'.esInsightsIcon($icon).'<strong>'.e(esInsightsText($title)).'</strong><span>'.e(esInsightsText($description)).'</span></a>';
 echo '</nav>';if($error!=='')echo '<div class="alert alert-warning" role="alert">'.e($error).'</div>';echo '<section class="analytics-card es-report-config"><h2 class="es-an-heading">'.e(esInsightsText('Report configuration')).'</h2><p class="es-an-note">'.e(esInsightsText($types[$kind][0])).' · '.e(esInsightsText('All records for the selected scope')).'</p><form method="get" class="analytics-controls es-report-filters" data-analytics-date-form data-date-order-error="'.e(esAnalyticsText('End date must be on or after the start date.')).'"><input type="hidden" name="page" value="report"><input type="hidden" name="report_kind" value="'.e($kind).'"><input type="hidden" name="report_scope" value="filtered"><label>'.e(tr('Time range')).'<select name="range" class="form-select" data-analytics-range>';
 foreach($ranges as $key=>$label)echo '<option value="'.$key.'"'.($key===$range?' selected':'').'>'.e(esInsightsText($label)).'</option>';
 echo '</select></label><label>'.e(tr('Event')).'<select name="event_id" class="form-select"><option value="0">'.e(tr('All authorised events')).'</option>';foreach($events as $ev)echo '<option value="'.(int)$ev['id'].'"'.($selectedEvent===(int)$ev['id']?' selected':'').'>'.e($ev['title']).'</option>';
 $today=(new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->format('Y-m-d');
 $from=is_string($_GET['from']??null)&&analyticsDate($_GET['from'])?$_GET['from']:($range==='custom'?'':$today);
 $to=is_string($_GET['to']??null)&&analyticsDate($_GET['to'])?$_GET['to']:($range==='custom'?'':$today);
 echo '</select></label><label class="analytics-custom-date">'.e(tr('From')).'<input type="date" name="from" class="form-control" value="'.e($from).'" min="'.e((new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->modify('-10 years')->format('Y-m-d')).'" max="'.e($today).'"></label><label class="analytics-custom-date">'.e(tr('To')).'<input type="date" name="to" class="form-control" value="'.e($to).'" min="'.e((new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->modify('-10 years')->format('Y-m-d')).'" max="'.e($today).'"></label><label>'.esReportLabel('File format').'<select name="report_format" class="form-select"><option value="xlsx"'.($format==='xlsx'?' selected':'').'>'.esReportLabel('Excel workbook (.xlsx)').'</option><option value="pdf"'.($format==='pdf'?' selected':'').'>'.esReportLabel('PDF / print').'</option><option value="csv"'.($format==='csv'?' selected':'').'>'.esReportLabel('CSV (raw data)').'</option></select></label><label>'.esReportLabel('Include summary').'<select name="report_summary" class="form-select"><option value="1"'.($summary?' selected':'').'>'.esReportLabel('Yes').'</option><option value="0"'.(!$summary?' selected':'').'>'.esReportLabel('No').'</option></select></label><div class="es-report-config-actions"><button class="btn btn-primary" type="submit" name="direct_download" value="1">'.esInsightsIcon('download').e(esAnalyticsText('Download report')).'</button> <button class="btn btn-outline-primary" type="submit" name="report_preview" value="1">'.e(esInsightsText('Generate report')).' · '.e(tr('Preview')).'</button></div></form>';
 if(in_array($kind,['support','refunds','policies'],true))echo '<p class="es-an-note">'.e(esInsightsText('Support and refund dates are submission dates; policy dates are publication dates.')).' '.e(esInsightsText('Event filter matches the recorded event reference; unlinked cases and platform policies are excluded when an event is selected.')).'</p>';
 if($kind==='events')echo '<p class="es-an-note">'.e(esInsightsText('Events with sessions starting in the selected period. Booking, revenue and ticket totals belong to those sessions, regardless of purchase date.')).'</p>';
 echo '</section></div>';
}
/** Validate once, then dispatch to an existing permission-checked projection or a read-only analytics report. */
function esReportCentreDownload(): never {
 $u=requireRole('admin');$kind=esReportCentreKind($_GET);[$format,$scope,$summary]=esReportOptions();
 if($scope!=='filtered')throw new DomainException('Choose the filtered report scope.');
 $p=esReportCentrePeriod($_GET);$raw=$_GET['event_id']??'0';if(!is_scalar($raw)||!preg_match('/^\d{1,10}$/D',(string)$raw))throw new DomainException('Invalid event filter.');$eventId=(int)$raw;
 if($eventId&&!scalar('SELECT COUNT(*) FROM events WHERE id=?',[$eventId]))throw new DomainException(tr('Unknown event.'));
 $notes=esReportCentreScopeNotes($p,$eventId);
 if(($_GET['direct_download']??null)==='1'&&($_GET['report_preview']??null)!=='1'&&$format==='pdf'){
  if(!esReportPdfReady())throw new DomainException(esAnalyticsText('PDF download requires the PDF renderer. Install the existing mPDF dependencies or choose Preview to save as PDF.'));
  $GLOBALS['esReportCentreDirectPdf']=true;
 }
 // Preserve validated filters even when the Care report dispatch rewrites $_GET.
 if(($_GET['report_preview']??null)==='1'){
  $params=['report_kind'=>$kind,'report_scope'=>'filtered','report_format'=>$format,'report_summary'=>$summary?'1':'0','range'=>$_GET['range']??'all','event_id'=>$eventId];
  if($p&&$params['range']==='custom'){$params['from']=$p['from'];$params['to']=$p['to'];}
  $GLOBALS['esReportCentrePreviewParams']=$params;
 }
 if(in_array($kind,['support','refunds','policies'],true)){
  // Discard unrelated query parameters rather than unexpectedly applying hidden queue filters.
  $_GET=['report_format'=>$format,'report_scope'=>'filtered','report_summary'=>$summary?'1':'0'];
  if($kind==='support'){if(!careReady())throw new DomainException('Customer Care database upgrade required.');careAdminQueue($u,'',[$p,$eventId]);}
  if($kind==='refunds')careAdminRefundQueue([$p,$eventId]);
  if($kind==='policies')careAdminPolicyHistory('published',[$p,$eventId]);
  throw new LogicException('Report route returned without a download.');
 }
 if($kind==='events'){
  $rows=esInsightsEventRows($p,$eventId,'',20001);esReportLimit(count($rows));
  esReportDeliver('Event_Performance',esAnalyticsText('Event performance'),esInsightsEventColumns(),esInsightsEventExportRows($rows),$format,'All matching records',$summary,array_merge($notes,[$p?esInsightsText('Events with sessions starting in the selected period. Booking, revenue and ticket totals belong to those sessions, regardless of purchase date.'):esInsightsText('All events, including events with no scheduled sessions.'),esInsightsText('Attendance rate uses valid tickets for ended, scheduled sessions only.')]));
 }
 $p=$p??esReportCentreAllTime();$data=esAnalyticsDataSet($p,$eventId);$notes=esReportCentreScopeNotes($p,$eventId);
 $columns=[[esAnalyticsText('Metric'),36],[esAnalyticsText('Group'),48],[esAnalyticsText('Count'),18,'integer'],['MYR',20,'money'],[esAnalyticsText('Percent'),18]];$rows=[];
 if($kind==='revenue'){
  foreach(esInsightsFinance($data,$p,$eventId) as $label=>[$v,$unit])if($unit==='money')$rows[]=[esInsightsText($label),'Total',null,$v,null];
  foreach(['revenue','refunds'] as $key)foreach($data['series'][$key] as $date=>$v)$rows[]=[esAnalyticsText(analyticsDefinitions()[$key]['title']),$date,null,$v,null];
  foreach($data['event_revenue'] as $label=>$v)$rows[]=[esAnalyticsText('Revenue by event'),$label,null,$v,null];
  $notes[]=esAnalyticsText('Top 8 events by recorded value');
 }else{
  foreach(['bookings','tickets','admissions'] as $key)foreach($data['series'][$key] as $date=>$v)$rows[]=[esAnalyticsText(analyticsDefinitions()[$key]['title']),$date,$v,null,null];
  foreach(['ticket_types'=>'Tickets by admission category','ticket_categories'=>'Ticket sales by category','event_config'=>'Event ticket configuration','attendance'=>'Attendance rate'] as $key=>$title)foreach($data[$key] as $label=>$v)$rows[]=[esAnalyticsText($title),$key==='ticket_categories'?$label:esAnalyticsText((string)$label),$v,null,null];
  $rate=esInsightsRate($data['attendance']);$rows[]=[esAnalyticsText('Attendance rate'),'Total',null,null,$rate===null?null:number_format($rate,1).'%'];
  $notes[]=esAnalyticsText('Ended scheduled sessions in the selected period; currently valid issued tickets only.');$notes[]=esAnalyticsText('Open-admission headcount is not recorded in the current schema.');
 }
 esReportDeliver($kind==='revenue'?'Revenue':'Ticket_Attendance',esInsightsText(esReportCentreTypes()[$kind][0]),$columns,$rows,$format,'All matching records',$summary,$notes);
}
