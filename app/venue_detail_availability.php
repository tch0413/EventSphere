<?php
declare(strict_types=1);
/** Read-only UI; the existing Event module still authorizes and locks all writes. */
function vdCanRequest(array $roles):bool {
 return in_array('organiser',$roles,true)&&!in_array('admin',$roles,true);
}
function vdAvailabilityInput(array $in,?DateTimeImmutable $now=null):array {
 $now??=new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching'));
 $tomorrow=$now->modify('+1 day')->format('Y-m-d');
 $defaults=['vd_start'=>$tomorrow.'T09:00','vd_end'=>$tomorrow.'T17:00','vd_month'=>substr($tomorrow,0,7),'vd_check'=>''];
 foreach($defaults as $key=>$value){if(isset($in[$key])){if(!is_string($in[$key])||strlen($in[$key])>20)throw new DomainException('Invalid date selection.');$defaults[$key]=$in[$key];}}
 $a=vaDate($defaults['vd_start'],true);$b=vaDate($defaults['vd_end'],true);$month=vaDate($defaults['vd_month'].'-01');
 if(!$a||!$b||!$month||!in_array($defaults['vd_check'],['','1'],true))throw new DomainException('Invalid date selection.');
 return $defaults+['start'=>$a,'end'=>$b,'month'=>$month];
}
function vdOverlaps(array $rows,string $a,string $b):array {
 return array_values(array_filter($rows,fn($r)=>!empty($r['occupied'])&&$r['start_at']<$b&&$r['end_at']>$a));
}
function vdDayState(array $rows,string $day,bool $usable):string {
 if(!$usable)return 'unavailable';
 $next=vaDate($day)->modify('+1 day')->format('Y-m-d').' 00:00:00';
 $busy=vdOverlaps($rows,$day.' 00:00:00',$next);
 if(array_filter($busy,fn($r)=>$r['kind']==='allocated'))return 'booked';
 if($busy)return 'blocked';
 return 'clear';
}
function venueDetailAvailability(array $v,array $context):void {
 $id=(int)$v['id'];$base=['venue_id'=>$id]+$context;$canRequest=vdCanRequest(user()['roles']??[]);
 echo '<section class="ven-surface vd-availability" id="venue-availability"><h3>'.e(venueText('Check availability')).'</h3><p>'.e(venueText('Choose a date and time. Malaysia time (MYT).')).'</p>';
 try{
  $f=vdAvailabilityInput($_GET);$a=$f['start'];$b=$f['end'];$month=$f['month'];
  $h=vaHierarchy(vaRows(),$id);$usable=venueRequestable($h['venue'])&&venueRequestable($h['root']);
  $monthRows=vaCalendarRows(['from'=>$month->format('Y-m-01'),'to'=>$month->format('Y-m-t')],$h);
  $checked=$f['vd_check']==='1';$valid=false;$busy=[];$warning='';
  if($checked){
   try{eventApplicationPeriod($a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s'));if($a->diff($b)->days>61)throw new DomainException('Choose a date range of up to 62 days.');
    $selectedRows=vaCalendarRows(['from'=>$a->format('Y-m-d'),'to'=>$b->format('Y-m-d')],$h);
    $busy=vdOverlaps($selectedRows,$a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s'));$valid=true;
   }catch(DomainException $ex){$warning=$ex instanceof VenueFormError?'Availability could not be loaded. Narrow the date range.':$ex->getMessage();}
  }
  echo '<form method="get" class="vd-filter" data-vd-filter><input type="hidden" name="page" value="venue">';foreach($base as $key=>$value)echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
  echo '<input type="hidden" name="vd_check" value="1"><input type="hidden" name="vd_month" value="'.e($f['vd_month']).'"><div><label for="vd-start">'.e(venueText('From')).'</label><input class="form-control" required type="datetime-local" id="vd-start" name="vd_start" value="'.e($f['vd_start']).'" min="2000-01-01T00:00" max="2199-12-31T23:59"></div><div><label for="vd-end">'.e(venueText('To')).'</label><input class="form-control" required type="datetime-local" id="vd-end" name="vd_end" value="'.e($f['vd_end']).'" min="2000-01-01T00:00" max="2199-12-31T23:59"></div><button class="btn btn-primary" type="submit">'.e(venueText('Check availability')).'</button></form>';
  $nav=$base+['vd_start'=>$f['vd_start'],'vd_end'=>$f['vd_end'],'vd_check'=>$f['vd_check']];
  echo '<div class="vd-calendar-layout"><div class="vd-calendar-panel"><nav class="vd-month-nav" aria-label="'.e(venueText('Month navigation')).'">';
  foreach([-1,0,1] as $offset){if(!$offset){echo '<strong>'.e($month->format('F Y')).'</strong>';continue;}$m=$month->modify(($offset<0?'-1':'+1').' month');$label=$offset<0?'Previous month':'Next month';if(vaDate($m->format('Y-m-01')))echo '<a class="btn btn-sm btn-outline-secondary" aria-label="'.e(venueText($label)).'" href="'.e(venueUrl('venue',$nav+['vd_month'=>$m->format('Y-m')])).'#venue-availability">'.($offset<0?'‹':'›').'</a>';else echo '<span></span>';}
  echo '</nav><div class="vd-calendar">';foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day)echo '<span class="vd-weekday">'.e(venueText($day)).'</span>';
  for($i=1;$i<(int)$month->format('N');$i++)echo '<span aria-hidden="true"></span>';
  for($d=$month;$d->format('Y-m')===$month->format('Y-m');$d=$d->modify('+1 day')){
   $day=$d->format('Y-m-d');$state=vdDayState($monthRows,$day,$usable);$label=['booked'=>'Booked period','blocked'=>'Blocked period','clear'=>'No recorded conflict','unavailable'=>'Not requestable'][$state];
   $selected=$day>=$a->format('Y-m-d')&&$day<=$b->format('Y-m-d');
   $url=venueUrl('venue',$base+['vd_month'=>$f['vd_month'],'vd_start'=>$day.'T'.$a->format('H:i'),'vd_end'=>$day.'T'.$b->format('H:i')]);
   echo '<a class="vd-day vd-'.$state.($selected?' vd-selected':'').'" href="'.e($url).'#venue-availability" aria-label="'.e($day.' — '.venueText($label)).'" title="'.e(venueText($label)).'"><span>'.e($d->format('j')).'</span><small>'.e(venueText($label)).'</small></a>';
  }
  echo '</div><div class="vd-legend"><span class="vd-clear">'.e(venueText('No recorded conflict')).'</span><span class="vd-booked">'.e(venueText('Booked period')).'</span><span class="vd-blocked">'.e(venueText('Blocked period')).'</span></div></div><div class="vd-result" aria-live="polite"><h4>'.e(venueText('Availability result')).'</h4>';
  if(!$usable)echo '<p class="vd-message vd-blocked">'.e(venueText('This venue is not requestable.')).'</p>';
  elseif($warning!=='')echo '<p class="vd-message vd-blocked">'.e(venueText($warning)).'</p>';
  elseif($checked&&$valid&&$busy)echo '<p class="vd-message vd-booked">'.e(venueText('Not available for the selected period.')).'</p>';
  elseif($checked&&$valid)echo '<p class="vd-message vd-clear">'.e(venueText('No recorded conflict for the selected period.')).'</p>';
  else echo '<p>'.e(venueText('Select a period and check availability.')).'</p>';
  echo '<p class="small">'.e(venueText('A red day contains at least one booked period; other times that day may be free.')).'</p><p class="small">'.e(venueText('Calendar snapshot only; no booking is held. Refresh before planning. Times are Malaysia time (UTC+08:00).')).'</p>';
  if($canRequest){
   if($usable&&$checked&&$valid&&!$busy)echo '<a class="btn btn-primary vd-request" data-vd-request href="'.e(venueUrl('events',['venue_request'=>$id,'preferred_start'=>$f['vd_start'],'preferred_end'=>$f['vd_end']])).'">'.e(venueText('Request this venue')).' →</a>';
   else echo '<button class="btn btn-primary" disabled>'.e(venueText('Request this venue')).'</button>';
   echo '<p class="small mt-2">'.e(venueText('A request is not a reservation until Admin approval.')).'</p>';
  }
  if(isAdmin())echo '<a class="btn btn-outline-secondary" href="'.e(venueUrl('venue',['task'=>'block_form'])).'">'.e(venueText('Create unavailable period')).'</a>';
  echo '</div></div><script src="assets/venue-detail.js" defer></script>';
 }catch(Throwable){echo '<p class="alert alert-warning" role="alert">'.e(venueText('Availability could not be loaded. Retry or contact the administrator; do not assume the venue is free.')).'</p><a href="'.e(venueUrl('venue',$base)).'#venue-availability">'.e(venueText('Reset filters')).'</a>';}
 echo '</section>';
}
