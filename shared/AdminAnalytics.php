<?php
declare(strict_types=1);
require_once __DIR__.'/AnalyticsOverview.php';
/** Admin-only, read-only analytics. Never accepts a raw SQL expression from the URL. */
function analyticsDefinitions(): array {
 return [
  'revenue'=>['title'=>'Gross revenue','unit'=>'money','date'=>'o.paid_at',
   'sql'=>"SELECT DATE_FORMAT(o.paid_at, '%s') bucket, COALESCE(SUM(o.grand_total),0) value FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE o.status='paid' AND o.paid_at>=? AND o.paid_at<? %s GROUP BY bucket ORDER BY bucket"],
  'bookings'=>['title'=>'Paid bookings','unit'=>'count','date'=>'o.paid_at',
   'sql'=>"SELECT DATE_FORMAT(o.paid_at, '%s') bucket, COUNT(*) value FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE o.status='paid' AND o.paid_at>=? AND o.paid_at<? %s GROUP BY bucket ORDER BY bucket"],
  'tickets'=>['title'=>'Paid tickets issued','unit'=>'count','date'=>'t.issued_at',
   'sql'=>"SELECT DATE_FORMAT(t.issued_at, '%s') bucket, COUNT(*) value FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE o.status='paid' AND c.type='paid' AND t.issued_at>=? AND t.issued_at<? %s GROUP BY bucket ORDER BY bucket"],
  'refunds'=>['title'=>'Completed refunds','unit'=>'money','date'=>'r.processed_at',
   'sql'=>"SELECT DATE_FORMAT(r.processed_at, '%s') bucket, COALESCE(SUM(r.amount),0) value FROM refund_transactions r JOIN tickets t ON t.id=r.ticket_id JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE r.status='completed' AND r.processed_at>=? AND r.processed_at<? %s GROUP BY bucket ORDER BY bucket"],
  'admissions'=>['title'=>'First admissions','unit'=>'count','date'=>'ci.checked_in_at',
   'sql'=>"SELECT DATE_FORMAT(ci.checked_in_at, '%s') bucket, COUNT(*) value FROM checkins ci JOIN tickets t ON t.id=ci.ticket_id JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id WHERE ci.checked_in_at>=? AND ci.checked_in_at<? %s GROUP BY bucket ORDER BY bucket"],
 ];
}
function analyticsDate(string $raw): ?DateTimeImmutable {
 if(!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$raw))return null;
 $dt=DateTimeImmutable::createFromFormat('!Y-m-d',$raw,new DateTimeZone(APP_TZ));
 return $dt&&$dt->format('Y-m-d')===$raw?$dt:null;
}
function analyticsPeriod(array $params): array {
 $today=new DateTimeImmutable('today',new DateTimeZone(APP_TZ));
 $range=is_string($params['range']??null)?$params['range']:'30d';
 if(!in_array($range,['7d','30d','90d','12m','5y','10y','custom'],true))$range='30d';
 $end=$today;
 if($range==='custom'){
  $from=analyticsDate(is_string($params['from']??null)?$params['from']:'');
  $to=analyticsDate(is_string($params['to']??null)?$params['to']:'');
  if(!$from||!$to)throw new DomainException(esAnalyticsText('Enter valid start and end dates.'));
  if($from>$to)throw new DomainException(esAnalyticsText('End date must be on or after the start date.'));
  if($to>$today)throw new DomainException(esAnalyticsText('Reporting dates cannot be in the future.'));
  if($from<$today->modify('-10 years')||($to->getTimestamp()-$from->getTimestamp())>3660*86400)
   throw new DomainException(tr('Choose valid dates (maximum 10 years, ending today).'));
  $start=$from;$end=$to;
 }else{
  $start=match($range){
   '7d'=>$end->modify('-6 days'), '30d'=>$end->modify('-29 days'),
   '90d'=>$end->modify('-89 days'),
   '12m'=>$end->modify('first day of this month')->modify('-11 months'),
   '5y'=>$end->modify('first day of this month')->modify('-59 months'),
   '10y'=>$end->modify('first day of this month')->modify('-119 months'),
   default=>$end->modify('-29 days')
  };
 }
 $days=(int)$start->diff($end)->days+1;
 // Hourly for close inspection, daily for weeks, monthly for years and annual
 // for decade-scale overview. Limit bucket counts to protect large event datasets.
 $granularity=$days<=3?'hourly':($days<=95?'daily':($days<=1900?'monthly':'yearly'));
 $format=match($granularity){
  'hourly'=>'Y-m-d H:00', 'daily'=>'Y-m-d', 'monthly'=>'Y-m', 'yearly'=>'Y'
 };
 $cursor=match($granularity){
  'monthly'=>$start->modify('first day of this month'),
  'yearly'=>$start->setDate((int)$start->format('Y'),1,1),
  default=>$start
 };
 $last=match($granularity){
  'monthly'=>$end->modify('first day of this month'),
  'yearly'=>$end->setDate((int)$end->format('Y'),1,1),
  'hourly'=>$end->setTime(23,0),
  default=>$end
 };
 $step=match($granularity){'hourly'=>'+1 hour','daily'=>'+1 day','monthly'=>'+1 month','yearly'=>'+1 year'};
 $keys=[];
 while($cursor<=$last){$keys[]=$cursor->format($format);$cursor=$cursor->modify($step);}
 return ['range'=>$range,'from'=>$start->format('Y-m-d'),'to'=>$end->format('Y-m-d'),
  'end_exclusive'=>$end->modify('+1 day')->format('Y-m-d'),
  'monthly'=>$granularity==='monthly','granularity'=>$granularity,'keys'=>$keys,'event_group'=>analyticsEventGroup($params)];
}
function analyticsPeriodParams(array $period,int $eventId=0): array {
 $p=['range'=>$period['range']];if($period['range']==='custom'){$p['from']=$period['from'];$p['to']=$period['to'];}
 if(($period['event_group']??'')!=='')$p['event_group']=$period['event_group'];
 else if($eventId>0)$p['event_id']=$eventId;
 return $p;
}
// A literal, case-insensitive title search. Matching event records stay distinct in the database.
function analyticsEventGroup(array $params): string {
 $raw=$params['event_group']??'';
 if(!is_string($raw))return '';
 $raw=trim($raw);
 return function_exists('mb_substr')?mb_substr($raw,0,160,'UTF-8'):substr($raw,0,160);
}
/** Internal column is supplied only by fixed call sites, never by the request. */
function analyticsEventScope(?array $period,int $eventId,string $column='s.event_id'): array {
 $group=$period['event_group']??'';
 if($group!=='')return [" AND $column IN (SELECT eg.id FROM events eg WHERE LOCATE(LOWER(?),LOWER(eg.title))>0)",[$group]];
 return $eventId?[" AND $column=?",[$eventId]]:['',[]];
}
function analyticsEventId(array $params): int {
 if(analyticsEventGroup($params)!=='')return 0;
 $v=$params['event_id']??'0';
 if(!is_scalar($v)||!preg_match('/^\d{1,10}$/D',(string)$v))return 0;
 return (int)$v;
}
function analyticsSeries(string $chart,array $period,int $eventId=0): array {
 $def=analyticsDefinitions()[$chart]??null;
 if(!$def)throw new DomainException(tr('Unknown chart.'));
 $dateFormat=match($period['granularity']??($period['monthly']?'monthly':'daily')){
  'hourly'=>'%Y-%m-%d %H:00', 'monthly'=>'%Y-%m', 'yearly'=>'%Y', default=>'%Y-%m-%d'
 };
 [$scope,$scopeArgs]=analyticsEventScope($period,$eventId);
 $sql=sprintf($def['sql'],$dateFormat,$scope);
 $parameters=array_merge([$period['from'].' 00:00:00',$period['end_exclusive'].' 00:00:00'],$scopeArgs);
 $rows=all($sql,$parameters);
 $map=array_fill_keys($period['keys'],0.0);
 foreach($rows as $row)if(array_key_exists((string)$row['bucket'],$map))$map[(string)$row['bucket']]=(float)$row['value'];
 return $map;
}
function analyticsValue(float $value,string $unit): string {
 return $unit==='money'?'RM '.number_format($value,2,'.',','):number_format((int)round($value));
}
/** Server-side SVG chart; labels are escaped, no third-party JS or external network dependency. */
function analyticsSvg(array $series,string $unit,bool $large=false,string $kind='line'): string {
 $w=760;$h=$large?310:225;$left=65;$right=20;$top=22;$bottom=$large?54:38;
 $pw=$w-$left-$right;$ph=$h-$top-$bottom;
 $max=max(1.0,...array_values($series));
 // Friendly grid maximum, with an integer ceiling for count charts.
 $ceiling=$unit==='count'?max(1,(int)ceil($max/4)*4):max(1,ceil($max/4)*4);
 $n=count($series);$points=[];$xValues=[];$i=0;
 foreach($series as $bucket=>$value){$x=$left+($kind==='bar'?($i+.5)*$pw/max(1,$n):($n>1?$i*$pw/($n-1):$pw/2));$y=$top+$ph-($value/$ceiling*$ph);$points[]=[$x,$y,$bucket,$value];$xValues[]=$x;$i++;}
 $svg='<svg xmlns="http://www.w3.org/2000/svg" class="t4y-analytics-svg" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.e(tr('Chart showing historical values for selected period')).'">';
 for($line=0;$line<=4;$line++){$y=$top+$line*$ph/4;$value=$ceiling*(4-$line)/4;
  $svg.='<line x1="'.$left.'" y1="'.round($y,1).'" x2="'.($w-$right).'" y2="'.round($y,1).'" stroke="#e6ecf3" stroke-width="1"/>';
  $svg.='<text x="'.($left-10).'" y="'.round($y+4,1).'" text-anchor="end" class="t4y-chart-axis">'.e($unit==='money'?number_format($value,0):number_format((int)round($value))).'</text>';
 }
 if($points){
  $lineCoords=implode(' ',array_map(fn($p)=>round($p[0],1).','.round($p[1],1),$points));
  $first=$points[0];$last=end($points);
  $fillCoords=round($first[0],1).','.($top+$ph).' '.$lineCoords.' '.round($last[0],1).','.($top+$ph);
  if($kind!=='bar'){ $svg.='<polygon class="es-an-area" points="'.e($fillCoords).'" fill="#e6f0f9" opacity="0.9"/>';
  $svg.='<polyline class="es-an-line" pathLength="1" points="'.e($lineCoords).'" fill="none" stroke="#173754" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round"/>'; }
  $stride=max(1,(int)ceil($n/($large?10:6)));
  foreach($points as $idx=>$point){[$x,$y,$bucket,$value]=$point;
   $tooltip=$bucket.' · '.analyticsValue((float)$value,$unit);
   if($idx>0){$change=esInsightsDelta((float)$value,(float)$points[$idx-1][3],$unit);$diff=$change['difference'];$tooltip.=' · '.esInsightsText('Previous bucket').' ('.$points[$idx-1][2].'): '.analyticsValue((float)$points[$idx-1][3],$unit).' · '.($diff>0?'↑ +':($diff<0?'↓ −':'— ')).analyticsValue(abs($diff),$unit).($change['percent']===null?' · '.esInsightsText('Percentage change unavailable'):' ('.($change['percent']>0?'+':'').number_format($change['percent'],1).'%)');}
   $tip=e($tooltip);
   if($kind==='bar'){$bw=max(2,min(36,$pw/max(1,$n)*.68));$svg.='<rect class="es-an-col" x="'.round($x-$bw/2,1).'" y="'.round($y,1).'" width="'.round($bw,1).'" height="'.round(max(0,$top+$ph-$y),1).'" rx="2" fill="#537e9a"/>';}
   else $svg.='<circle class="es-an-point" cx="'.round($x,1).'" cy="'.round($y,1).'" r="'.($large?4:3).'" fill="#c69c53" stroke="#ffffff" stroke-width="1.2"/>';
   $hitLeft=$idx===0?$left:($x+$points[$idx-1][0])/2;$hitRight=$idx===$n-1?$w-$right:($x+$points[$idx+1][0])/2;
   $svg.='<rect class="es-an-hit" x="'.round($hitLeft,1).'" y="'.$top.'" width="'.round($hitRight-$hitLeft,1).'" height="'.$ph.'" fill="transparent" tabindex="0" aria-label="'.$tip.'" data-an-tip="'.$tip.'"><title>'.$tip.'</title></rect>';
   if($idx%$stride===0||$idx===$n-1){
    $shortLabel=($n>50&&str_contains($bucket,' '))?substr($bucket,5,5).' '.substr($bucket,11,2):($n>25&&strlen($bucket)===10?substr($bucket,5):$bucket);
    $svg.='<text x="'.round($x,1).'" y="'.($top+$ph+22).'" text-anchor="middle" class="t4y-chart-axis">'.e($shortLabel).'</text>';
   }
  }
 }
 $svg.='</svg>';return $svg;
}
/** Preserve submitted dates when validation fails; do not substitute data from another period. */
function analyticsDateFormValues(array $request): array {
 $period=analyticsPeriod(['range'=>'30d']);
 if(($request['range']??null)==='custom'){
  $period['range']='custom';
  foreach(['from','to'] as $key)$period[$key]=is_string($request[$key]??null)&&analyticsDate($request[$key])?$request[$key]:'';
 }
 return $period;
}
function analyticsFilters(array $period,int $eventId,string $page,string $chart=''): void {
 $events=all('SELECT id,title FROM events ORDER BY title');$group=$period['event_group']??'';
 echo '<form class="analytics-controls" method="get" data-analytics-date-form data-date-order-error="'.e(esAnalyticsText('End date must be on or after the start date.')).'"><input type="hidden" name="page" value="'.e($page).'">';
 if($page==='dashboard')echo '<input type="hidden" name="tab" value="analytics"><input type="hidden" name="section" value="'.e(adminAnalyticsSection()).'">';
 if($chart!=='')echo '<input type="hidden" name="chart" value="'.e($chart).'">';
 echo '<label>'.e(tr('Time range')).'<select class="form-select" name="range" id="analyticsRange" data-analytics-range>';
 foreach(['7d'=>'Last 7 days','30d'=>'Last 30 days','90d'=>'Last 90 days','12m'=>'Last 12 months','5y'=>'Last 5 years','10y'=>'Last 10 years','custom'=>'Custom dates'] as $value=>$label)
  echo '<option value="'.e($value).'"'.($period['range']===$value?' selected':'').'>'.e(tr($label)).'</option>';
 echo '</select></label><label>'.e(tr('Event')).'<select class="form-select" name="event_id"><option value="0">'.e(tr('All events')).'</option>';
 foreach($events as $ev)echo '<option value="'.(int)$ev['id'].'"'.($eventId===(int)$ev['id']?' selected':'').'>'.e($ev['title']).'</option>';
 echo '</select></label>';
 echo '<label>'.e(esAnalyticsText('Group by event name')).'<input class="form-control" type="search" name="event_group" maxlength="160" list="analytics-event-groups" value="'.e($group).'" placeholder="'.e(esAnalyticsText('Search event names')).'"><small class="text-muted">'.e(esAnalyticsText('Combines all matching event titles; overrides individual event selection.')).'</small></label><datalist id="analytics-event-groups">';
 foreach(array_unique(array_column($events,'title')) as $title)echo '<option value="'.e($title).'"></option>';echo '</datalist>';
 echo '<label class="analytics-custom-date">'.e(tr('From')).'<input class="form-control" type="date" name="from" min="'.e((new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->modify('-10 years')->format('Y-m-d')).'" max="'.e((new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->format('Y-m-d')).'" value="'.e($period['from']).'"></label>';
 echo '<label class="analytics-custom-date">'.e(tr('To')).'<input class="form-control" type="date" name="to" max="'.e((new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->format('Y-m-d')).'" value="'.e($period['to']).'"></label>';
 echo '<button class="btn btn-primary" type="submit">'.e(tr('Apply filters')).'</button></form>';
}
function analyticsChartCard(string $key,array $period,int $eventId): void {
 $defs=analyticsDefinitions();$def=$defs[$key];$series=analyticsSeries($key,$period,$eventId);
 $params=analyticsPeriodParams($period,$eventId);$params['chart']=$key;
 echo '<section class="analytics-card"><div class="analytics-card-head"><div><h3>'.e(tr($def['title'])).'</h3><p>'.e(tr('Selected period')).': '.e($period['from']).' – '.e($period['to']).'</p></div><strong>'.e(analyticsValue(array_sum($series),$def['unit'])).'</strong></div>';
 echo '<a class="analytics-chart-click" href="'.e(url('analytics',$params)).'" aria-label="'.e(tr('View details').' – '.tr($def['title'])).'">'.analyticsSvg($series,$def['unit']).'</a>';
 if(array_sum($series)===0.0)echo '<p class="analytics-empty-hint">'.e(tr('No records in this period.')).'</p>';
 echo '<a class="analytics-detail-link" href="'.e(url('analytics',$params)).'">'.e(tr('View details')).' <span aria-hidden="true">↗</span></a></section>';
}

/** Breakdown graphs complement time-series trends and use the same date/event filters. */
function analyticsBreakdownDefinitions(): array {
 return [
  'event_revenue'=>['title'=>'Revenue by event','unit'=>'money','sql'=>"SELECT e.title label, COALESCE(SUM(o.grand_total),0) value FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.status='paid' AND o.paid_at>=? AND o.paid_at<? %s GROUP BY e.id,e.title ORDER BY value DESC LIMIT 8"],
  'category_sales'=>['title'=>'Ticket category sales','unit'=>'count','sql'=>"SELECT c.name label, COUNT(t.id) value FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE c.type='paid' AND o.status='paid' AND t.issued_at>=? AND t.issued_at<? %s GROUP BY c.name ORDER BY value DESC LIMIT 8"],
  'event_category_revenue'=>['title'=>'Revenue by event category','unit'=>'money','sql'=>"SELECT e.category_tag label, COALESCE(SUM(o.grand_total),0) value FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.status='paid' AND o.paid_at>=? AND o.paid_at<? %s GROUP BY e.category_tag ORDER BY value DESC LIMIT 8"],
  'event_category_sales'=>['title'=>'Paid ticket sales by event category','unit'=>'count','sql'=>"SELECT e.category_tag label, COUNT(t.id) value FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE c.type='paid' AND o.status='paid' AND t.issued_at>=? AND t.issued_at<? %s GROUP BY e.category_tag ORDER BY value DESC LIMIT 8"],
  'booking_statuses'=>['title'=>'Booking status distribution','unit'=>'count','sql'=>"SELECT o.status label, COUNT(o.id) value FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.created_at>=? AND o.created_at<? %s GROUP BY o.status ORDER BY value DESC LIMIT 8"]
 ];
}
function analyticsBreakdownSeries(string $chart,array $period,int $eventId=0): array {
 $def=analyticsBreakdownDefinitions()[$chart]??null;
 if(!$def)throw new DomainException(tr('Unknown chart.'));
 $params=[$period['from'].' 00:00:00',$period['end_exclusive'].' 00:00:00'];
 [$scope,$scopeArgs]=analyticsEventScope($period,$eventId,'e.id');
 $rows=all(sprintf($def['sql'],$scope),array_merge($params,$scopeArgs));
 $values=[];foreach($rows as $r)$values[(string)$r['label']]=(float)$r['value'];
 return $values;
}
function analyticsBarSvg(array $series,string $unit,bool $large=false): string {
 if(!$series)return '<p class="analytics-no-data">'.e(tr('No records in this period.')).'</p>';
 $w=760;$left=$large?245:196;$right=100;$top=18;$rowH=$large?42:36;$h=$top+count($series)*$rowH+20;$width=$w-$left-$right;
 $max=max(1,...array_values($series));$svg='<svg xmlns="http://www.w3.org/2000/svg" class="t4y-analytics-svg" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.e(tr('Chart showing historical values for selected period')).'">';
 $i=0;foreach($series as $name=>$value){$y=$top+$i*$rowH;$length=round($value/$max*$width,1);$caption=tr($name);$short=function_exists('mb_strimwidth')?mb_strimwidth($caption,0,$large?32:25,'…','UTF-8'):substr($caption,0,$large?32:25);
  $svg.='<text class="t4y-chart-axis" x="'.($left-10).'" y="'.($y+19).'" text-anchor="end">'.e($short).'</text>';
  $svg.='<rect x="'.$left.'" y="'.$y.'" width="'.$width.'" height="25" rx="8" fill="#eef3f8"/>';
  $tip=e($name.' · '.analyticsValue((float)$value,$unit));
  $svg.='<rect class="es-an-bar" x="'.$left.'" y="'.$y.'" width="'.$length.'" height="25" rx="8" fill="#173754"/>';
  $svg.='<rect class="es-an-hit" x="0" y="'.$y.'" width="'.$w.'" height="25" fill="transparent" tabindex="0" aria-label="'.$tip.'" data-an-tip="'.$tip.'"><title>'.$tip.'</title></rect>';
  $svg.='<text class="t4y-chart-axis" x="'.($left+$width+10).'" y="'.($y+18).'">'.e(analyticsValue((float)$value,$unit)).'</text>';
  $i++;
 }
 return $svg.'</svg>';
}
function analyticsBreakdownCard(string $key,array $period,int $eventId): void {
 $def=analyticsBreakdownDefinitions()[$key];$series=analyticsBreakdownSeries($key,$period,$eventId);$params=analyticsPeriodParams($period,$eventId);$params['chart']=$key;
 echo '<section class="analytics-card"><div class="analytics-card-head"><div><h3>'.e(tr($def['title'])).'</h3><p>'.e(tr('Selected period')).': '.e($period['from']).' – '.e($period['to']).'</p></div></div>';
 echo '<a class="analytics-chart-click" href="'.e(url('analytics',$params)).'" aria-label="'.e(tr('View details').' – '.tr($def['title'])).'">'.analyticsBarSvg($series,$def['unit']).'</a>';
 echo '<a class="analytics-detail-link" href="'.e(url('analytics',$params)).'">'.e(tr('View details')).' <span aria-hidden="true">↗</span></a></section>';
}

function adminAnalyticsSection(): string { $value=$_GET['section']??match($_GET['tab']??''){'finance'=>'sales','events'=>'breakdown',default=>'overview'};return is_string($value)&&in_array($value,['overview','sales','attendance','tickets','refunds','breakdown'],true)?$value:'overview';}
function adminAnalyticsOverview(): void {
 requireRole('admin');
 $eventId=analyticsEventId($_GET);
 try{$period=analyticsPeriod($_GET);}catch(DomainException $ex){
  http_response_code(422);
  echo '<div class="alert alert-warning" role="alert">'.e($ex->getMessage()).'</div>';
  analyticsFilters(array_replace(analyticsDateFormValues($_GET),['event_group'=>analyticsEventGroup($_GET)]),$eventId,'dashboard');
  return;
 }
 if($eventId && !(bool)scalar('SELECT COUNT(*) FROM events WHERE id=?',[$eventId]))throw new DomainException(tr('Unknown event.'));
 $section=adminAnalyticsSection();$data=esAnalyticsDataSet($period,$eventId);
 $data['comparison']=esInsightsComparison($data,$period,$eventId);
 if($section==='sales'||esReportRequested())$data['finance']=esInsightsFinance($data,$period,$eventId);
 if(in_array($section,['overview','breakdown'],true)||esReportRequested())$data['event_status']=esInsightsEventStatus($period,$eventId);
 if($section==='breakdown'&&!esReportRequested())$data['performance']=esInsightsEventPage($period,$eventId,$_GET);
 if(esReportRequested())esAnalyticsExport($data,$period,$eventId);
 echo '<div class="es-an-toolbar"><p class="text-muted">'.e(tr('Explore SICC performance using real recorded transactions.')).'</p>';esAnalyticsExportControl($period,$eventId,$section);echo '</div>';
 echo '<nav class="admin-task-nav es-an-tabs" aria-label="Analytics categories">';foreach(['overview'=>'Overview','sales'=>'Revenue','attendance'=>'Attendance','tickets'=>'Ticket mix','refunds'=>'Refunds','breakdown'=>'Event performance'] as $k=>$label)echo '<a class="admin-task-link'.($section===$k?' active':'').'"'.($section===$k?' aria-current="page"':'').' href="'.e(url('dashboard',['tab'=>'analytics','section'=>$k]+analyticsPeriodParams($period,$eventId))).'">'.e(esAnalyticsText($label)).'</a>';echo '</nav>';
 analyticsFilters($period,$eventId,'dashboard');
 if(($period['event_group']??'')!==''){
  $group=$period['event_group'];$count=(int)scalar('SELECT COUNT(*) FROM events eg WHERE LOCATE(LOWER(?),LOWER(eg.title))>0',[$group]);
  echo '<p class="es-an-note" role="status"><strong>'.e(esAnalyticsText('Event group')).': '.e($group).'</strong> · '.e(number_format($count)).' '.e(esAnalyticsText('matching events')).' ('.e(esAnalyticsText('all dates')).') · <a href="'.e(url('dashboard',['tab'=>'analytics','section'=>$section]+analyticsPeriodParams(array_diff_key($period,['event_group'=>true]),0))).'">'.e(esAnalyticsText('Clear group')).'</a></p>';
  if(!$count)echo '<p class="es-an-note" role="status">'.e(esAnalyticsText('No matching records.')).'</p>';
 }
 echo '<p class="es-an-note" role="status">'.e(esAnalyticsText('Selected period')).': '.e($period['from'].' – '.$period['to']).'</p>';
 esAnalyticsRenderOverview($data,$period,$eventId,$section);
 // Customer Care analytics remains available under Customer Care > More tools.
}
/** Read-only JSON endpoint called only when an Admin zooms/pans a time-series graph. */
function adminAnalyticsData(): never {
 header('Content-Type: application/json; charset=utf-8');
 header('Cache-Control: no-store, private');
 $authorized=false;
 try {
  requireRole('admin');$authorized=true;
  $chart=is_string($_GET['chart']??null)?$_GET['chart']:'';
  $defs=analyticsDefinitions();
  if(!isset($defs[$chart]))throw new DomainException(tr('Unknown chart.'));
  $period=analyticsPeriod($_GET);
  $eventId=analyticsEventId($_GET);
  if($eventId && !(bool)scalar('SELECT COUNT(*) FROM events WHERE id=?',[$eventId]))
   throw new DomainException(tr('Unknown event.'));
  $series=analyticsSeries($chart,$period,$eventId);
  echo json_encode([
   'from'=>$period['from'], 'to'=>$period['to'],
   'granularity'=>tr(ucfirst($period['granularity'])),
   'unit'=>$defs[$chart]['unit'],
   'total'=>analyticsValue(array_sum($series),$defs[$chart]['unit']),
   'svg'=>analyticsSvg($series,$defs[$chart]['unit'],true,in_array($chart,['bookings','tickets','admissions'],true)?'bar':'line'),
   'rows'=>array_map(static fn($date,$value)=>[
    'period'=>(string)$date,'value'=>analyticsValue((float)$value,$defs[$chart]['unit'])
   ],array_keys($series),array_values($series))
  ],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }catch(DomainException $e){
  http_response_code($authorized?422:403);echo json_encode(['error'=>$e->getMessage()],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }catch(Throwable $e){
  error_log('[T4Y analytics] '.$e->getMessage());
  http_response_code(500);echo json_encode(['error'=>tr('Unable to load chart data.')],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 }
 exit;
}
function adminAnalyticsDetails(): void {
 requireRole('admin');$timeseries=analyticsDefinitions();$breakdown=analyticsBreakdownDefinitions();
 $chart=is_string($_GET['chart']??null)?$_GET['chart']:'revenue';
 if(!isset($timeseries[$chart])&&!isset($breakdown[$chart]))$chart='revenue';
 $period=analyticsPeriod($_GET);$eventId=analyticsEventId($_GET);
 if($eventId && !(bool)scalar('SELECT COUNT(*) FROM events WHERE id=?',[$eventId]))$eventId=0;
 $isBreakdown=isset($breakdown[$chart]);$def=$isBreakdown?$breakdown[$chart]:$timeseries[$chart];
 $series=$isBreakdown?analyticsBreakdownSeries($chart,$period,$eventId):analyticsSeries($chart,$period,$eventId);
 echo '<p><a class="btn btn-outline-primary btn-sm" href="'.e(url('dashboard',['tab'=>'analytics','section'=>$isBreakdown?'breakdown':($chart==='admissions'?'attendance':'sales')]+analyticsPeriodParams($period,$eventId))).'">← '.e(tr('Back to dashboard')).'</a></p>';
 echo '<div class="analytics-heading"><div><h2>'.e(tr($def['title'])).'</h2><p>'.e(tr('Detailed analytics and recorded figures')).'</p></div><strong data-analytics-total>'.e(analyticsValue(array_sum($series),$def['unit'])).'</strong></div>';
 analyticsFilters($period,$eventId,'analytics',$chart);
 if(!$isBreakdown){
  $today=(new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->format('Y-m-d');
  $min=(new DateTimeImmutable('today',new DateTimeZone(APP_TZ)))->modify('-10 years')->format('Y-m-d');
  echo '<section class="analytics-zoom" data-analytics-zoom="1" data-chart="'.e($chart).'" data-event="'.(int)$eventId.'" data-event-group="'.e($period['event_group']??'').'" data-from="'.e($period['from']).'" data-to="'.e($period['to']).'" data-min="'.e($min).'" data-max="'.e($today).'" data-loading="'.e(tr('Loading chart…')).'" data-error="'.e(tr('Could not update chart')).'" data-buckets="'.e(tr('time buckets')).'">';
  echo '<div class="analytics-zoom-toolbar"><div class="analytics-zoom-buttons" role="group" aria-label="'.e(tr('Chart zoom controls')).'">';
  echo '<button type="button" class="btn btn-outline-primary btn-sm" data-zoom-action="in" title="'.e(tr('Zoom in')).'">＋ '.e(tr('Zoom in')).'</button>';
  echo '<button type="button" class="btn btn-outline-primary btn-sm" data-zoom-action="out" title="'.e(tr('Zoom out')).'">－ '.e(tr('Zoom out')).'</button>';
  echo '<button type="button" class="btn btn-outline-secondary btn-sm" data-zoom-action="reset">'.e(tr('Reset view')).'</button>';
  echo '<button type="button" class="btn btn-outline-secondary btn-sm" data-zoom-action="full">'.e(tr('10-year view')).'</button></div>';
  echo '<span class="analytics-zoom-visible" aria-live="polite" data-zoom-visible>'.e($period['from']).' – '.e($period['to']).'</span></div>';
  echo '<p class="analytics-zoom-help">'.e(tr('Scroll over the chart to zoom; drag left or right to move through time.')).'</p>';
  echo '<div class="analytics-large-panel analytics-zoom-plot" data-zoom-plot tabindex="0" aria-label="'.e(tr('Interactive chart; use zoom buttons or mouse wheel')).'">'.analyticsSvg($series,$def['unit'],true,in_array($chart,['bookings','tickets','admissions'],true)?'bar':'line').'</div>';
  echo '<div class="analytics-zoom-feedback" role="status" aria-live="polite" data-zoom-feedback></div></section>';
 }else echo '<div class="analytics-large-panel">'.analyticsBarSvg($series,$def['unit'],true).'</div>';
 panel(tr('Detailed data'));
 if(!$isBreakdown){
  echo '<div class="table-responsive"><table class="table table-hover align-middle"><thead><tr><th scope="col">'.e(tr('Period')).'</th><th scope="col">'.e(tr('Value')).'</th></tr></thead><tbody data-analytics-detail-rows>';
  foreach($series as $date=>$value)echo '<tr><td>'.e($date).'</td><td>'.e(analyticsValue((float)$value,$def['unit'])).'</td></tr>';
  echo '</tbody></table></div>';
 }else{
  $rows=[];foreach($series as $date=>$value)$rows[]=[e(tr((string)$date)),e(analyticsValue((float)$value,$def['unit']))];
  tbl([tr('Group'),tr('Value')],$rows);
 }
 endPanel();
}
