<?php
declare(strict_types=1);
require_once __DIR__.'/venue_booking_policy.php';
require_once __DIR__.'/venue_i18n.php';
/** Read-only VEN V01–V03 presentation. No allocation, availability or mutation rules. */
function venueText(string $label):string {return venueTranslation($label,function_exists('localeCode')?localeCode():'en')??tr($label);}
function venueDirectoryAccess():bool {
 try{requireRole('admin','organiser');return true;}
 catch(DomainException){
  $signedIn=user()!==null;http_response_code($signedIn?403:401);
  echo '<div class="alert alert-warning" role="alert">'.e(venueText($signedIn?'You do not have permission for this page.':'Please log in first.')).'</div><a class="btn btn-primary" href="'.e(venueUrl($signedIn?'floor':'login')).'">'.e(venueText($signedIn?'Browse floor directory':'Sign in')).'</a>';
  return false;
 }
}
function venueUrl(string $page,array $params=[]):string {return '?'.http_build_query(['page'=>$page]+$params);}
function venueQuery(array $input,bool $floor=false):array {
 $out=['search'=>'','level'=>'','status'=>'','venue_page'=>1];
 foreach(['search','level','status','venue_page'] as $key){
  if(!isset($input[$key]))continue;
  if(!is_string($input[$key]))throw new DomainException('Check the venue filters and try again.');
  $value=trim($input[$key]);
  if($key==='search'){if(strlen($value)>160||preg_match('//u',$value)!==1)throw new DomainException('Check the venue filters and try again.');$out[$key]=$value;}
  elseif($key==='level'){if($value!==''&&(!preg_match('/^(0|[1-9][0-9]?)$/D',$value)||(int)$value>30||($floor&&!in_array((int)$value,[2,3,4,5],true))))throw new DomainException('Check the venue filters and try again.');$out[$key]=$value;}
  elseif($key==='status'){if(!in_array($value,['','active','inactive','archived'],true))throw new DomainException('Check the venue filters and try again.');$out[$key]=$value;}
  else{if(!preg_match('/^[1-9][0-9]{0,6}$/D',$value))throw new DomainException('Check the venue filters and try again.');$out[$key]=(int)$value;}
 }
 return $out;
}
function venueCriteria(array $filter):array {
 $where=[];$params=[];
 if($filter['search']!==''){$where[]='(v.name LIKE ? OR v.code LIKE ?)';$like='%'.strtr($filter['search'],['\\'=>'\\\\','%'=>'\\%','_'=>'\\_']).'%';array_push($params,$like,$like);}
 if($filter['level']!==''){$where[]='v.level_no=?';$params[]=(int)$filter['level'];}
 if($filter['status']!==''){$where[]='v.status=?';$params[]=$filter['status'];}
 return [$where?' WHERE '.implode(' AND ',$where):'',$params];
}
function venueNotice(string $message,string $page='venue',bool $error=true):void {
 echo '<div class="alert '.($error?'alert-warning':'alert-info').'"'.($error?' role="alert" tabindex="-1"':' role="status"').'>'.e(venueText($message)).'</div><a class="btn btn-outline-primary" href="'.e(venueUrl($page)).'">'.e(venueText('Reset filters')).'</a>';
}
function venueFilters(array $f,string $page,array $levels,bool $operational=true):void {
 echo '<form method="get" class="ven-filters" aria-label="'.e(venueText('Venue filters')).'"><input type="hidden" name="page" value="'.$page.'">';
 echo '<div><label for="ven-search">'.e(venueText($operational?'Search name or code':'Find a space')).'</label><input id="ven-search" name="search" class="form-control" maxlength="160" value="'.e($f['search']).'"></div><div><label for="ven-level">'.e(venueText('Level')).'</label><select id="ven-level" name="level" class="form-select"><option value="">'.e(venueText('All levels')).'</option>';
 foreach($levels as $level)echo '<option value="'.e($level).'"'.((string)$level===$f['level']?' selected':'').'>'.e(venueText('Level')).' '.e($level).'</option>';echo '</select></div>';
 if($operational){echo '<div><label for="ven-status">'.e(venueText('Record status')).'</label><select id="ven-status" name="status" class="form-select">';foreach([''=>'All statuses','active'=>'Active','inactive'=>'Inactive','archived'=>'Archived'] as $value=>$label)echo '<option value="'.$value.'"'.($value===$f['status']?' selected':'').'>'.e(venueText($label)).'</option>';echo '</select></div>';}
 echo '<div class="ven-actions"><button class="btn btn-primary">'.e(venueText('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(venueUrl($page)).'">'.e(venueText('Reset filters')).'</a></div></form>';
}
function venueCapacityNote():string {return 'Configured capacity is the recorded operational limit, not proof of current SICC approval. Confirm the approved layout and event capacity before use.';}
function venueStatusNote():string {return 'Status describes this venue record only. It does not show real-time availability or confirm a booking.';}
function venueDirectoryView():void {
 requireRole('admin','organiser');
 echo '<section class="ven-directory"><h2>'.e(venueText('Operational venue directory')).'</h2><p>'.e(venueText(venueStatusNote())).'</p>';
 try {
  $f=venueQuery($_GET);$levels=array_column(all('SELECT DISTINCT level_no FROM venues ORDER BY level_no'),'level_no');venueFilters($f,'venue',$levels);
  [$where,$params]=venueCriteria($f);$total=(int)scalar('SELECT COUNT(*) FROM venues v'.$where,$params);$pages=max(1,(int)ceil($total/20));$page=min($f['venue_page'],$pages);$offset=($page-1)*20;
  $rows=all('SELECT v.*,p.name parent_name FROM venues v LEFT JOIN venues p ON p.id=v.parent_id'.$where.' ORDER BY v.level_no,v.name,v.id LIMIT 20 OFFSET '.$offset,$params);
  echo '<p role="status">'.e(venueText('Matching venues')).': '.$total.' · '.e(venueText('Showing')).' '.count($rows).'</p><p class="ven-note">'.e(venueText(venueCapacityNote())).'</p>';
  if(!$rows)venueNotice('No matching venues. Change or reset the filters.','venue',false);
  else{
   echo '<div class="ven-table-wrap" role="region" aria-label="'.e(venueText('Venue results')).'" tabindex="0"><table class="table"><caption class="visually-hidden">'.e(venueText('Venue results')).'</caption><thead><tr>';
   foreach(['Space','Level','Configured operational capacity','Facilities','Record status','Action'] as $label)echo '<th scope="col">'.e(venueText($label)).'</th>';echo '</tr></thead><tbody>';
   foreach($rows as $v){$context=array_filter(['search'=>$f['search'],'level'=>$f['level'],'status'=>$f['status'],'venue_page'=>$page],fn($x)=>$x!=='');
    echo '<tr><th scope="row"><a href="'.e(venueUrl('venue',['venue_id'=>$v['id']]+$context)).'">'.e($v['name']).'</a><br><small>'.e($v['code']).'</small>'.($v['parent_name']?'<br><small>'.e(venueText('Parent venue')).': '.e($v['parent_name']).'</small>':'').'</th><td>'.e($v['level_no']).'</td><td>'.e(number_format((int)$v['capacity'])).'</td><td>'.e($v['facilities']?:venueText('Not recorded')).'</td><td>'.e(venueText(ucfirst($v['status']))).'</td><td>';
    if(isAdmin()&&$v['status']!=='archived')echo '<a href="'.e(venueUrl('venue',['edit'=>$v['id']])).'">'.e(venueText('Edit')).'</a> '.postButton('archive_venue',venueText('Archive'),'btn btn-sm btn-outline-danger',['id'=>$v['id']]);else echo e(venueText('Read only'));echo '</td></tr>';
   }echo '</tbody></table></div>';
  }
  echo '<nav class="ven-actions" aria-label="'.e(venueText('Pagination')).'">';$query=['search'=>$f['search'],'level'=>$f['level'],'status'=>$f['status']];
  if($page>1)echo '<a href="'.e(venueUrl('venue',$query+['venue_page'=>$page-1])).'">'.e(venueText('Previous')).'</a>';
  echo '<span>'.e(venueText('Page')).' '.$page.' / '.$pages.'</span>';
  if($page<$pages)echo '<a href="'.e(venueUrl('venue',$query+['venue_page'=>$page+1])).'">'.e(venueText('Next')).'</a>';echo '</nav>';
 }catch(DomainException){http_response_code(422);venueNotice('Check the venue filters and try again.');}
 catch(Throwable){http_response_code(503);venueNotice('Venue information could not be loaded. Try again or contact the administrator.');}
 echo '<nav class="ven-actions" aria-label="'.e(venueText('Related actions')).'"><a href="'.e(venueUrl('floor')).'">'.e(venueText('Browse floor directory')).'</a><a href="'.e(venueUrl('venue',['task'=>'layouts'])).'">'.e(venueText('Venue layouts')).'</a><a href="'.e(venueUrl('venue',['task'=>'blocks'])).'">'.e(venueText('Recorded unavailable periods')).'</a></nav></section>';
}
function venueDetailView():void {
 requireRole('admin','organiser');echo '<section class="ven-detail">';
 try {
  $raw=$_GET['venue_id'];if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,17}$/D',$raw))throw new DomainException('Invalid venue');
  $v=one('SELECT v.*,p.name parent_name FROM venues v LEFT JOIN venues p ON p.id=v.parent_id WHERE v.id=?',[$raw]);
  if(!$v){http_response_code(404);venueNotice('This venue was not found. Return to the directory and choose another record.');echo '</section>';return;}
  $context=venueQuery($_GET);echo '<a href="'.e(venueUrl('venue',$context)).'">'.e(venueText('Back to venue directory')).'</a><h2>'.e($v['name']).'</h2><p>'.e($v['code']).' · '.e(venueText('Level')).' '.e($v['level_no']).'</p>';
  venueImage($v['name'],(int)$v['level_no']);
  echo '<dl class="ven-facts"><dt>'.e(tr('Event booking')).'</dt><dd>'.e(tr(venueBookingAllowed((int)$v['id'])?'Requestable':'Not requestable')).'</dd><dt>'.e(venueText('Record status')).'</dt><dd>'.e(venueText(ucfirst($v['status']))).'</dd><dt>'.e(venueText('Configured operational capacity')).'</dt><dd>'.e(number_format((int)$v['capacity'])).'</dd><dt>'.e(venueText('Facilities')).'</dt><dd>'.nl2br(e($v['facilities']?:venueText('Not recorded'))).'</dd><dt>'.e(venueText('Parent venue')).'</dt><dd>'.e($v['parent_name']?:venueText('None')).'</dd></dl><p>'.e(venueText(venueCapacityNote())).'</p><p>'.e(venueText(venueStatusNote())).'</p>';
  if(siccRoomAtFloor($v['name'],(int)$v['level_no']))echo '<a href="'.e(venueUrl('floor',['room'=>$v['level_no'].':'.$v['name']])).'">'.e(venueText('View planning information')).'</a>';
 }catch(DomainException){http_response_code(422);venueNotice('Check the venue filters and try again.');}
 catch(Throwable){http_response_code(503);venueNotice('Venue information could not be loaded. Try again or contact the administrator.');}
 echo '</section>';
}
function venueImage(string $name,int $level):void {
 $image=siccVenueImage($name,$level);
 echo '<figure class="ven-image">';
 if($image&&is_file(dirname(__DIR__).'/'.$image))echo '<img src="'.e($image).'" alt="'.e($name).'" width="1280" height="960" loading="lazy" decoding="async">';
 else echo '<p class="ven-image-placeholder">'.e(venueText('Image unavailable. Use the venue details or contact SICC.')).'</p>';
 echo '<figcaption>'.e(venueText('Reference image only; not a verified floor plan or current room condition.')).'</figcaption></figure>';
}
function venueFloorDetail(string $key):void {
 $parts=explode(':',$key,2);if(count($parts)!==2||!ctype_digit($parts[0])||!siccRoomAtFloor($parts[1],(int)$parts[0])){http_response_code(404);venueNotice('This venue was not found. Return to the directory and choose another record.','floor');return;}
 $record=siccVenueRecord($parts[1],(int)$parts[0]);echo '<section class="ven-detail"><a href="'.e(venueUrl('floor',['level'=>$record['level']])).'">'.e(venueText('Back to floor directory')).'</a><h2>'.e($record['name']).'</h2><p>'.e(venueText('Level')).' '.$record['level'].' · SICC</p>';venueImage($record['name'],$record['level']);
 echo '<h3>'.e(venueText('Estimated planning capacity')).'</h3><p>'.e(venuePlanningLabel($record['estimate'])).'</p><p>'.e(venueText('Planning estimates are not certified or approved attendance limits. Final venue capacity, seating configuration and availability must be confirmed by SICC before booking.')).'</p><h3>'.e(venueText('About this venue')).'</h3><p>'.e(venueText($record['description'])).'</p><h3>'.e(venueText('Suggested uses')).'</h3><p>'.e(venueText($record['uses'])).'</p></section>';
}
function venuePlanningLabel(?array $range):string {return $range===null?venueText('Not estimated (outdoor)'):venueText('Approx.').' '.number_format($range[0]).'–'.number_format($range[1]).' '.venueText('people');}
