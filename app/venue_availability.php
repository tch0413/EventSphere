<?php
declare(strict_types=1);
require_once __DIR__.'/venue_availability_i18n.php';
function vaText(string $s):string {return vaTranslation($s,function_exists('localeCode')?localeCode():'en')??vmText($s);}
function vaDate(mixed $s,bool $time=false):?DateTimeImmutable {
 if(!is_string($s)||!preg_match($time?'/^(20|21)[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}$/D':'/^(20|21)[0-9]{2}-[0-9]{2}-[0-9]{2}$/D',$s))return null;
 $format=$time?'Y-m-d\TH:i':'Y-m-d';$d=DateTimeImmutable::createFromFormat('!'.$format,$s,new DateTimeZone('Asia/Kuala_Lumpur'));
 return $d&&$d->format($format)===$s?$d:null;
}
function vaQuery(array $in):array {
 $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur'));
 $f=['availability_venue'=>'','from'=>$now->format('Y-m-01'),'to'=>$now->format('Y-m-t'),'calendar_status'=>'all','calendar_day'=>''];
 foreach(array_keys($f) as $k)if(isset($in[$k])){if(!is_string($in[$k]))vmFail($k,'Check the calendar filters. Choose a venue and a valid date range of up to 62 days.');$f[$k]=$in[$k];}
 $a=vaDate($f['from']);$b=vaDate($f['to']);
 if(!$a||!$b||$a>$b||$a->diff($b)->days>61||($f['availability_venue']!==''&&!vmId($f['availability_venue']))||!in_array($f['calendar_status'],['all','allocated','maintenance','cancelled','hold','clear'],true)||($f['calendar_day']!==''&&(!vaDate($f['calendar_day'])||$f['calendar_day']<$f['from']||$f['calendar_day']>$f['to'])))vmFail('_form','Check the calendar filters. Choose a venue and a valid date range of up to 62 days.');
 return $f;
}
/** Flat hall/subdivision model: parent and children exclude one another; siblings do not. */
function vaHierarchy(array $rows,int $id,bool $write=false):array {
 $map=[];foreach($rows as $r)$map[(int)$r['id']]=$r;
 if(!isset($map[$id]))vmFail('venue_id','Choose an existing venue from the directory.');
 $v=$map[$id];$path=[];$node=$id;
 while($node){if(isset($path[$node])||!isset($map[$node]))vmFail('venue_id','The venue hierarchy is invalid. Ask an administrator to correct it before continuing.');$path[$node]=true;$node=(int)($map[$node]['parent_id']??0);}
 if(count($path)>2)vmFail('venue_id','The venue hierarchy is invalid. Ask an administrator to correct it before continuing.');
 $root=(int)($v['parent_id']?:$id);$children=[];
 foreach($map as $r)if((int)($r['parent_id']??0)===$root){
  $child=(int)$r['id'];$children[]=$child;
  if($child===$root||(int)$r['capacity']>(int)$map[$root]['capacity'])vmFail('venue_id','The venue hierarchy is invalid. Ask an administrator to correct it before continuing.');
  foreach($map as $sub)if((int)($sub['parent_id']??0)===$child)vmFail('venue_id','The venue hierarchy is invalid. Ask an administrator to correct it before continuing.');
 }
 if($write&&($v['status']!=='active'||$map[$root]['status']!=='active'))vmFail('venue_id','Choose an active venue with an active parent hall.');
 return ['venue'=>$v,'root'=>$map[$root],'related'=>array_values(array_unique($root===$id?[$id,...$children]:[$id,$root])),'children'=>$children];
}
function vaRows():array {return all('SELECT id,code,name,level_no,capacity,parent_id,status FROM venues ORDER BY level_no,name,id');}
function vaPeriodValues(array $in):array {$v=[];foreach(['venue_id','start_at','end_at','reason'] as $k)$v[$k]=is_string($in[$k]??null)?trim(substr($in[$k],0,2000)):'';return $v;}
function vaPeriodErrors(array $v,bool $cancel=false):array {
 $e=[];
 if(!$cancel){
  if(!vmId($v['venue_id']??null))$e['venue_id']='Choose an active venue with an active parent hall.';
  $a=vaDate($v['start_at']??null,true);$b=vaDate($v['end_at']??null,true);
  if(!$a)$e['start_at']='Enter a valid start date and time (2000–2199).';
  if(!$b)$e['end_at']='Enter a valid end date and time (2000–2199).';
  if($a&&$b&&$a>=$b)$e['end_at']='End must be after start. Adjacent periods may share a boundary.';
 }
 $reason=$v['reason']??'';
 if(strip_tags($reason)!==$reason)$e['reason']='HTML or scripts are not permitted.';
 if(trim($reason)==='')$e['reason']=$cancel?'Cancellation reason is required.':'Reason is required.';
 elseif(strlen($reason)>255||preg_match('//u',$reason)!==1||preg_match('/[\x00-\x1F\x7F]/',$reason))$e['reason']='Enter a clear reason of 1–255 bytes without control characters.';
 return $e;
}
/** Current reads under the shared allocation mutex. Never rely on the calendar snapshot. */
function vaCheckPeriod(array $v,bool $locked=false):array {
 $errors=vaPeriodErrors($v);if($errors)throw new VenueFormError($errors);
 $id=(int)$v['venue_id'];
 $h=vaHierarchy($locked?venueAllocationLock():vaRows(),$id,true);$ids=$h['related'];$marks=implode(',',array_fill(0,count($ids),'?'));
 $a=vaDate($v['start_at'],true)->format('Y-m-d H:i:s');$b=vaDate($v['end_at'],true)->format('Y-m-d H:i:s');$p=[...$ids,$b,$a];$suffix=$locked?' FOR UPDATE':'';
 if(one("SELECT id FROM venue_blocks WHERE venue_id IN ($marks) AND status='active' AND start_at<? AND end_at>? LIMIT 1".$suffix,$p))vmFail('start_at','This period overlaps an active unavailable period on this venue or its parent/child. Choose another time.');
 if(one("SELECT id FROM event_sessions WHERE venue_id IN ($marks) AND status IN ('scheduled','postponed') AND DATE_SUB(start_at,INTERVAL setup_minutes MINUTE)<? AND DATE_ADD(end_at,INTERVAL teardown_minutes MINUTE)>? LIMIT 1".$suffix,$p))vmFail('start_at','This period overlaps an allocation, including setup or teardown. Review the calendar and choose another time.');
 if(esHoldConflict($ids,$a,$b,0,$locked))vmFail('start_at','This period overlaps an active venue hold. Choose another time.');
 return [$a,$b];
}
function vaCalendarRows(array $f,array $h,int $omit=0):array {
 $ids=$h['related'];$marks=implode(',',array_fill(0,count($ids),'?'));$a=$f['from'].' 00:00:00';$b=vaDate($f['to'])->modify('+1 day')->format('Y-m-d H:i:s');$p=[...$ids,$b,$a];
 $blocks=all("SELECT b.*,v.name venue_name FROM venue_blocks b JOIN venues v ON v.id=b.venue_id WHERE b.venue_id IN ($marks) AND b.start_at<? AND b.end_at>? ORDER BY b.start_at,b.id LIMIT 501",$p);
 $sessions=all("SELECT s.id,s.venue_id,s.status,DATE_SUB(s.start_at,INTERVAL s.setup_minutes MINUTE) start_at,DATE_ADD(s.end_at,INTERVAL s.teardown_minutes MINUTE) end_at,v.name venue_name,(s.venue_id<>e.venue_id) venue_mismatch FROM event_sessions s JOIN venues v ON v.id=s.venue_id JOIN events e ON e.id=s.event_id WHERE s.venue_id IN ($marks) AND s.status IN ('scheduled','postponed') AND DATE_SUB(s.start_at,INTERVAL s.setup_minutes MINUTE)<? AND DATE_ADD(s.end_at,INTERVAL s.teardown_minutes MINUTE)>? ORDER BY s.start_at,s.id LIMIT 501",$p);
 if(count($blocks)>500||count($sessions)>500)vmFail('_form','Too many records for this view. Narrow the date range before checking availability.');
 foreach($blocks as &$r){$r['kind']=$r['status']==='active'?'maintenance':'cancelled';$r['occupied']=$r['status']==='active';}unset($r);
 foreach($sessions as &$r){$r['kind']='allocated';$r['occupied']=true;$r['reason']='Allocated period (includes setup and teardown)';}unset($r);
 $holds=esHoldRows($ids,$a,$b,$omit);if(count($holds)>500)vmFail('_form','Too many holds. Narrow the date range.');
 $rows=[...$blocks,...$sessions,...$holds];usort($rows,fn($a,$b)=>[$a['start_at'],$a['id']]<=>[$b['start_at'],$b['id']]);return $rows;
}
function vaDayRows(array $rows,string $day):array {$a=$day.' 00:00:00';$b=vaDate($day)->modify('+1 day')->format('Y-m-d H:i:s');return array_values(array_filter($rows,fn($r)=>$r['start_at']<$b&&$r['end_at']>$a));}
function vaVisible(array $r,string $status):bool {return $status==='all'||$status===$r['kind'];}
function vaNav():void {
 echo '<nav class="ven-actions" aria-label="'.e(vaText('Related actions')).'">';
 foreach(['blocks'=>'Venue availability','hierarchy'=>'Venue hierarchy'] as $view=>$label)echo '<a href="'.e(venueUrl('venue',['task'=>'blocks']+($view==='hierarchy'?['calendar_view'=>'hierarchy']:[]))).'">'.e(vaText($label)).'</a>';
 if(isAdmin())echo '<a class="btn btn-primary" href="'.e(venueUrl('venue',['task'=>'block_form'])).'">'.e(vaText('Create unavailable period')).'</a> <a class="btn btn-outline-primary" href="'.e(venueUrl('venue',vaRecordedParams(vmId($_GET['availability_venue']??null)))).'">'.e(vaText('Recorded unavailable periods')).'</a>';
 echo '<a href="'.e(venueUrl('venue')).'">'.e(vaText('Back to venue directory')).'</a></nav>';
}
function vaError(array $errors):void {echo '<div class="alert alert-warning" role="alert" id="va-errors" tabindex="-1"><ul>';foreach($errors as $f=>$s)echo '<li><a href="#va-'.e($f).'">'.e(vaText($s)).'</a></li>';echo '</ul></div>';}
/** Dedicated admin records view, independent of the reservation calendar. */
function vaRecordedParams(int $venue=0,string $from='',string $to=''):array {
 $p=['task'=>'blocks','calendar_view'=>'periods'];
 if($venue>0)$p['availability_venue']=$venue;
 if(vaDate($from)&&vaDate($to)&&$from<=$to&&vaDate($from)->diff(vaDate($to))->days<=61){$p['from']=$from;$p['to']=$to;}
 return $p;
}
function vaPeriodReturnParams(array $values):array {
 $from=substr((string)($values['start_at']??''),0,10);$to=substr((string)($values['end_at']??''),0,10);
 if(vaDate($from)&&vaDate($to)&&vaDate($from)->diff(vaDate($to))->days>61)$to=vaDate($from)->modify('+61 days')->format('Y-m-d');
 return vaRecordedParams((int)($values['venue_id']??0),$from,$to);
}
function vaRecordsTable(array $rows):void {
 if(!$rows){echo '<p class="va-records-empty" role="status">'.e(vaText('No unavailable periods match these filters.')).'</p>';return;}
 echo '<div class="ven-table-wrap" role="region" tabindex="0" aria-label="'.e(vaText('Recorded unavailable periods')).'"><table class="table va-records-table"><thead><tr>';
 foreach(['Venue','From','To','Record status','Reason','Action'] as $label)echo '<th scope="col">'.e(vaText($label)).'</th>';
 echo '</tr></thead><tbody>';
 foreach($rows as $r){$active=$r['status']==='active';echo '<tr><th scope="row">'.e($r['venue_name']).'</th><td>'.e($r['start_at']).'</td><td>'.e($r['end_at']).'</td><td><span class="va-record-badge '.($active?'va-record-active':'va-record-cancelled').'">'.e(vaText($active?'Active unavailable period':'Cancelled unavailable period')).'</span></td><td>'.e($r['reason']).'</td><td>';
  if($active&&isAdmin())echo '<a class="btn btn-outline-danger va-cancel-period" href="'.e(venueUrl('venue',['task'=>'block_form','cancel_block'=>(int)$r['id']])).'">'.e(vaText('Cancel unavailable period')).'</a>';else echo '—';
  echo '</td></tr>';}
 echo '</tbody></table></div>';
}
function vaRecordedView():void {
 requireRole('admin');
 echo '<section class="ven-availability va-records" id="va-_form" tabindex="-1"><h2>'.e(vaText('Recorded unavailable periods')).'</h2>';
 try{
  $errors=[];try{$f=vaQuery($_GET);if(!in_array($f['calendar_status'],['all','maintenance','cancelled'],true))vmFail('_form','Check the calendar filters. Choose a venue and a valid date range of up to 62 days.');}catch(VenueFormError $e){$errors=$e->fields;$f=vaQuery([]);http_response_code(422);vaError($errors);}
  $venues=vaRows();$id=(int)$f['availability_venue'];$detail=$id?venueUrl('venue',['venue_id'=>$id]):venueUrl('venue');
  echo '<nav class="ven-actions va-period-actions"><a class="btn btn-outline-secondary" href="'.e($detail).'">'.e(vaText($id?'Back to venue details':'Back to venue directory')).'</a>';
  if($id)echo '<a class="btn btn-primary" href="'.e($detail).'#va-live-availability">'.e(vaText('Check availability / create unavailable period')).'</a>';
  else echo '<a class="btn btn-primary" href="'.e(venueUrl('venue',['task'=>'block_form'])).'">'.e(vaText('Create unavailable period')).'</a>';
  echo '</nav><p>'.e(vaText('Select a venue and dates to find recorded unavailable periods. Cancel an active period to release that block only.')).'</p><form method="get" class="ven-filters" data-availability-filter><input type="hidden" name="page" value="venue"><input type="hidden" name="task" value="blocks"><input type="hidden" name="calendar_view" value="periods"><div><label for="va-availability_venue">'.e(vaText('Venue')).'</label><select class="form-select" id="va-availability_venue" name="availability_venue" required><option value="">'.e(vaText('Choose an existing venue from the directory.')).'</option>';
  foreach($venues as $venue)echo '<option value="'.(int)$venue['id'].'"'.((int)$venue['id']===$id?' selected':'').'>'.e($venue['name']).'</option>';
  echo '</select></div>';
  foreach(['from'=>'From','to'=>'To'] as $k=>$label)echo '<div><label for="va-'.$k.'">'.e(vaText($label)).'</label><input class="form-control" id="va-'.$k.'" type="date" name="'.$k.'" value="'.e($f[$k]).'" min="2000-01-01" max="2199-12-31" required data-range-error="'.e(vaText('Check the calendar filters. Choose a venue and a valid date range of up to 62 days.')).'"></div>';
  echo '<div><label for="va-calendar_status">'.e(vaText('Show records')).'</label><select id="va-calendar_status" class="form-select" name="calendar_status">';
  foreach(['all'=>'All records','maintenance'=>'Active unavailable periods','cancelled'=>'Cancelled unavailable periods'] as $key=>$label)echo '<option value="'.$key.'"'.($f['calendar_status']===$key?' selected':'').'>'.e(vaText($label)).'</option>';
  echo '</select></div><div class="ven-actions"><button class="btn btn-primary">'.e(vaText('Apply filters')).'</button></div></form>';
  if(!$errors&&$id){$h=vaHierarchy($venues,$id);$end=vaDate($f['to'])->modify('+1 day')->format('Y-m-d H:i:s');$params=[$id,$end,$f['from'].' 00:00:00'];$sql='SELECT b.*,v.name venue_name FROM venue_blocks b JOIN venues v ON v.id=b.venue_id WHERE b.venue_id=? AND b.start_at<? AND b.end_at>?';
   if($f['calendar_status']!=='all'){$sql.=' AND b.status=?';$params[]=$f['calendar_status']==='maintenance'?'active':'cancelled';}
   $rows=all($sql." ORDER BY CASE WHEN b.status='active' THEN 0 ELSE 1 END,b.start_at,b.id LIMIT 501",$params);
   if(count($rows)>500)vmFail('_form','Too many records for this view. Narrow the date range before checking availability.');
   echo '<h3>'.e($h['venue']['name']).'</h3>';vaRecordsTable($rows);
  }elseif(!$errors)echo '<p role="status">'.e(vaText('Choose a venue to view recorded allocations and unavailable periods.')).'</p>';
 }catch(VenueFormError $e){http_response_code(422);vaError($e->fields);}catch(Throwable){http_response_code(503);vaError(['_form'=>'Availability could not be loaded. Retry or contact the administrator; do not assume the venue is free.']);}
 echo '</section><script src="assets/venue-availability.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/venue-availability.js')).'" defer></script>';
}
function vaCalendarView():void {
 echo '<section class="ven-availability" id="va-_form" tabindex="-1"><h2>'.e(vaText('Venue availability')).'</h2>';vaNav();
 try{
  $filterErrors=[];
  try{$f=vaQuery($_GET);}catch(VenueFormError $e){$filterErrors=$e->fields;http_response_code(422);$f=vaQuery([]);foreach(array_keys($f) as $key)if(is_string($_GET[$key]??null)&&strlen($_GET[$key])<=60)$f[$key]=$_GET[$key];vaError(['_form'=>'Check the calendar filters. Choose a venue and a valid date range of up to 62 days.']);}
  $venues=vaRows();
  echo '<p>'.e(vaText('The live calendar below updates automatically. The detailed records table is a snapshot. Times are Malaysia time (UTC+08:00).')).'</p><form method="get" class="ven-filters" data-availability-filter><input type="hidden" name="page" value="venue"><input type="hidden" name="task" value="blocks"><div><label for="va-availability_venue">'.e(vaText('Venue')).'</label><select id="va-availability_venue" class="form-select" name="availability_venue" required><option value="">'.e(vaText('Choose an existing venue from the directory.')).'</option>';
  foreach($venues as $v)echo '<option value="'.$v['id'].'"'.((string)$v['id']===$f['availability_venue']?' selected':'').'>'.e($v['name']).' — '.e(vaText(ucfirst($v['status']))).'</option>';echo '</select></div>';
  foreach(['from'=>'From','to'=>'To'] as $k=>$label)echo '<div><label for="va-'.$k.'">'.e(vaText($label)).'</label><input id="va-'.$k.'" class="form-control" data-range-error="'.e(vaText('Check the calendar filters. Choose a venue and a valid date range of up to 62 days.')).'" type="date" name="'.$k.'" value="'.e($f[$k]).'" min="2000-01-01" max="2199-12-31" required></div>';
  echo '<div><label for="va-calendar_status">'.e(vaText('Show records')).'</label><select id="va-calendar_status" class="form-select" name="calendar_status">';foreach(['all'=>'All records','allocated'=>'Allocated periods','hold'=>'Temporary holds','maintenance'=>'Active unavailable periods','cancelled'=>'Cancelled unavailable periods','clear'=>'Days without recorded conflicts'] as $key=>$label)echo '<option value="'.$key.'"'.($key===$f['calendar_status']?' selected':'').'>'.e(vaText($label)).'</option>';echo '</select></div><div class="ven-actions"><button class="btn btn-primary">'.e(vaText('Apply filters')).'</button><a href="'.e(venueUrl('venue',['task'=>'blocks'])).'">'.e(vaText('Reset filters')).'</a></div></form>';
  if($filterErrors){/* Keep safe filter input visible; do not calculate availability from invalid filters. */}
  elseif($f['availability_venue']===''){echo '<p role="status">'.e(vaText('Choose a venue to view recorded allocations and unavailable periods.')).'</p>';}
  else{
   $h=vaHierarchy($venues,(int)$f['availability_venue']);$rows=vaCalendarRows($f,$h);
   esOpsCalendarMarkup((int)$f['availability_venue'],$f['from'].'T09:00',$f['from'].'T17:00');
   echo '<h3>'.e($h['venue']['name']).'</h3><p>'.e(vaText('Record status')).': '.e(vaText(ucfirst($h['venue']['status']))).'</p><p>'.e(vaText('Parent halls and their subdivisions exclude each other. Sibling partitions remain independently usable.')).'</p>';
   if($h['venue']['status']!=='active'||$h['root']['status']!=='active')echo '<p class="alert alert-warning">'.e(vaText('This venue or its parent is inactive or archived. A clear calendar does not make it usable.')).'</p>';
   if(array_filter($rows,fn($r)=>!empty($r['venue_mismatch'])))echo '<p class="alert alert-warning" role="alert">'.e(vaText('An allocation differs from its event venue. Ask the Event/Session owner to reconcile it; this calendar does not change allocations.')).'</p>';
   $base=['task'=>'blocks']+$f;unset($base['calendar_day']);$month=vaDate($f['from'])->modify('first day of this month');
   echo '<nav class="ven-actions" aria-label="'.e(vaText('Month navigation')).'">';foreach([-1=>'Previous month',1=>'Next month'] as $offset=>$label){$d=$month->modify(($offset>0?'+':'').$offset.' month');if(vaDate($d->format('Y-m-d')))echo '<a href="'.e(venueUrl('venue',array_replace($base,['from'=>$d->format('Y-m-01'),'to'=>$d->format('Y-m-t')]))).'">'.e(vaText($label)).'</a>';}echo '</nav><ol class="va-calendar" aria-label="'.e(vaText('Choose a day')).'">';
   for($d=vaDate($f['from']);$d<=vaDate($f['to']);$d=$d->modify('+1 day')){
    $day=$d->format('Y-m-d');$items=vaDayRows($rows,$day);$busy=count(array_filter($items,fn($r)=>$r['occupied']));$matches=$f['calendar_status']==='clear'?!$busy:(bool)array_filter($items,fn($r)=>vaVisible($r,$f['calendar_status']));
    echo '<li class="'.($busy?'va-busy':'va-clear').($matches?' va-matches':'').'"><a data-calendar-day href="'.e(venueUrl('venue',$base+['calendar_day'=>$day])).'#va-day"'.($f['calendar_day']===$day?' aria-current="date"':'').'><time datetime="'.$day.'">'.$day.'</time><span>'.e(vaText($busy?'Recorded conflicts':'No recorded conflict')).($busy?' ('.$busy.')':'').'</span>'.($matches&&$f['calendar_status']!=='all'?'<strong class="va-match-tag">'.e(vaText('Matches selected filter')).'</strong>':'').'</a></li>';
   }echo '</ol><h3 id="va-day" tabindex="-1">'.e($f['calendar_day']?:$f['from'].' – '.$f['to']).'</h3><p>'.e(vaText('Status filters change the record list, never the conflict calculation.')).'</p>';
   $shown=array_values(array_filter($f['calendar_day']!==''?vaDayRows($rows,$f['calendar_day']):$rows,fn($r)=>vaVisible($r,$f['calendar_status'])));
   if(!$shown)echo '<p role="status">'.e(vaText('No records match this filter. Change the status or dates; this is not a booking confirmation.')).'</p>';
   else {echo '<div class="ven-table-wrap" role="region" tabindex="0" aria-label="'.e(vaText('Recorded periods')).'"><table class="table"><caption>'.e(vaText('Recorded periods')).'</caption><thead><tr>';foreach(['Venue','From','To','Record status','Reason','Action'] as $label)echo '<th scope="col">'.e(vaText($label)).'</th>';echo '</tr></thead><tbody>';
    foreach($shown as $r){echo '<tr><th scope="row">'.e($r['venue_name']).'</th><td>'.e($r['start_at']).'</td><td>'.e($r['end_at']).'</td><td>'.e(vaText($r['kind']==='hold'?'On hold':($r['kind']==='allocated'?ucfirst($r['status']):($r['occupied']?'Active unavailable period':'Cancelled unavailable period')))).'</td><td>'.e($r['kind']==='allocated'?vaText($r['reason']):$r['reason']).'</td><td>';if(isAdmin()&&$r['kind']==='maintenance')echo '<a class="btn btn-outline-danger va-cancel-period" href="'.e(venueUrl('venue',['task'=>'block_form','cancel_block'=>$r['id']])).'">'.e(vaText('Cancel unavailable period')).'</a>';echo '</td></tr>';}echo '</tbody></table></div>';
   }
  }
 }catch(VenueFormError $e){http_response_code(422);vaError($e->fields);echo '<a href="'.e(venueUrl('venue',['task'=>'blocks'])).'">'.e(vaText('Reset filters')).'</a>';}
 catch(Throwable){http_response_code(503);vaError(['_form'=>'Availability could not be loaded. Retry or contact the administrator; do not assume the venue is free.']);}
 echo '</section><script src="assets/venue-availability.js" defer></script>';
}
function vaHierarchyView():void {
 echo '<section id="va-_form" tabindex="-1"><h2>'.e(vaText('Venue hierarchy')).'</h2>';vaNav();echo '<p>'.e(vaText('Parent halls and their subdivisions exclude each other. Sibling partitions remain independently usable.')).'</p>';
 try{$rows=vaRows();$names=array_column($rows,'name','id');if(!$rows)echo '<p role="status">'.e(vaText('No venues are configured. Add a verified venue before planning allocations.')).'</p>';
 echo '<div class="ven-table-wrap" role="region" tabindex="0" aria-label="'.e(vaText('Venue hierarchy')).'"><table class="table"><thead><tr>';foreach(['Venue','Parent venue','Capacity','Record status','Hierarchy check','Action'] as $s)echo '<th scope="col">'.e(vaText($s)).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $r){try{vaHierarchy($rows,(int)$r['id']);$state='Valid hall or subdivision';}catch(VenueFormError){$state='Invalid hierarchy; review before use';}echo '<tr><th scope="row">'.e($r['name']).'</th><td>'.e($names[$r['parent_id']]??($r['parent_id']?'#'.$r['parent_id']:vaText('None'))).'</td><td>'.(int)$r['capacity'].'</td><td>'.e(vaText(ucfirst($r['status']))).'</td><td>'.e(vaText($state)).'</td><td>';if(isAdmin()&&$r['status']!=='archived')echo '<a href="'.e(venueUrl('venue',['edit'=>$r['id']])).'">'.e(vaText('Edit')).'</a>';echo '</td></tr>';}echo '</tbody></table></div>';
 }catch(Throwable){http_response_code(503);vaError(['_form'=>'Availability could not be loaded. Retry or contact the administrator; do not assume the venue is free.']);}echo '</section>';
}
