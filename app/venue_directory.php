<?php
declare(strict_types=1);
require_once __DIR__.'/search.php';
require_once __DIR__.'/venue_booking_policy.php';
require_once __DIR__.'/venue_i18n.php';
require_once __DIR__.'/venue_detail_availability.php';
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
function venueUrl(string $page,array $params=[]):string {return '?'.http_build_query(['page'=>$page]+esSortPaginationParams($page,$params));}
/** Display aliases only: do not change physical records, IDs or image keys. */
function venueDisplayLevel(int|string $level): string {
 return match((string)$level){'2'=>'1','3'=>'2','4'=>'3',default=>(string)$level};
}
function venueFloorLabel(int|string $level): string {
 return in_array((string)$level,['B1','B2'],true)?(string)$level:venueText('Level').' '.venueDisplayLevel($level);
}
function venueDirectoryEligible(array $v): bool {
 // Structural eligibility, independent of current status and temporary availability.
 return venueSpaceAllowed($v) && (int)($v['capacity']??0)>0;
}
function venueQuery(array $input,bool $floor=false):array {
 $out=['search'=>'','level'=>'','status'=>'','venue_page'=>1];
 foreach(['search','level','status','venue_page'] as $key){
  if(!isset($input[$key]))continue;
  if(!is_string($input[$key]))throw new DomainException('Check the venue filters and try again.');
  $value=trim($input[$key]);
  if($key==='search'){if(strlen($value)>160||preg_match('//u',$value)!==1)throw new DomainException('Check the venue filters and try again.');$out[$key]=$value;}
  elseif($key==='level'){if($floor&&in_array($value,['B1','B2'],true)){$out[$key]=$value;continue;}if($value!==''&&(!preg_match('/^(0|[1-9][0-9]?)$/D',$value)||(int)$value>30||($floor&&!in_array((int)$value,[2,3,4,5],true))))throw new DomainException('Check the venue filters and try again.');$out[$key]=$value;}
  elseif($key==='status'){if(!in_array($value,['','active','inactive','archived'],true))throw new DomainException('Check the venue filters and try again.');$out[$key]=$value;}
  else{if(!preg_match('/^[1-9][0-9]{0,6}$/D',$value))throw new DomainException('Check the venue filters and try again.');$out[$key]=(int)$value;}
 }
 return $out;
}
function venueCriteria(array $filter):array {
 $where=[];$params=[];
 if($filter['search']!=='')$where[]=esSearchSql(['v.name','v.code','v.id','v.status'],$filter['search'],$params);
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
 foreach($levels as $level)echo '<option value="'.e($level).'"'.((string)$level===$f['level']?' selected':'').'>'.e(venueFloorLabel($level)).'</option>';echo '</select></div>';
 if($operational){echo '<div><label for="ven-status">'.e(venueText('Record status')).'</label><select id="ven-status" name="status" class="form-select">';foreach([''=>'All statuses','active'=>'Active','inactive'=>'Inactive','archived'=>'Archived'] as $value=>$label)echo '<option value="'.$value.'"'.($value===$f['status']?' selected':'').'>'.e(venueText($label)).'</option>';echo '</select></div>';}
 echo '<div class="ven-actions"><button class="btn btn-primary">'.e(venueText('Apply filters')).'</button><a class="btn btn-outline-secondary" href="'.e(venueUrl($page)).'">'.e(venueText('Reset filters')).'</a></div></form>';
}
function venueCapacityNote():string {return 'Configured capacity is the recorded operational limit, not proof of current SICC approval. Confirm the approved layout and event capacity before use.';}
function venueStatusNote():string {return 'Status describes this venue record only. It does not show real-time availability or confirm a booking.';}
function venueDirectoryName(string $name,int $level):string {
 $key=venueSpaceKey($name);if($level===5&&$key==='kianbalu i')$key='kinabalu i';
 foreach(siccFloorDirectory()[$level]??[] as $candidate)if(venueSpaceKey($candidate)===$key)return $candidate;
 return $name;
}
function venueDirectoryView():void {
 requireRole('admin','organiser');
 echo '<section class="ven-directory ven-redesign"><header class="ven-heading"><div><h1>'.e(venueText('Venue directory')).'</h1><p>'.e(venueText(isAdmin()?'Browse venues, view details and check availability.':'Browse requestable venue types and check their availability.')).'</p></div>';
 if(isAdmin())echo '<a class="btn btn-primary" href="'.e(venueUrl('venue',['task'=>'create'])).'">+ '.e(venueText('Add venue')).'</a>';
 echo '</header>';
 try {
  $f=venueQuery($_GET);$levels=array_column(all('SELECT DISTINCT level_no FROM venues ORDER BY level_no'),'level_no');venueFilters($f,'venue',$levels);
  [$where,$params]=venueCriteria($f);
  $sql='SELECT v.*,p.name parent_name FROM venues v LEFT JOIN venues p ON p.id=v.parent_id'.$where.esSortOrder('venues').'';
 esSortBar('venues');
  if(isAdmin()){
   $total=(int)scalar('SELECT COUNT(*) FROM venues v'.$where,$params);$pages=max(1,(int)ceil($total/6));$page=min($f['venue_page'],$pages);$offset=($page-1)*6;
   $rows=all($sql.' LIMIT 6 OFFSET '.$offset,$params);
  }else{
   // Exclude directory-only spaces before counting or slicing; keep inactive/archived venues visible.
   $eligible=array_values(array_filter(all($sql,$params),'venueDirectoryEligible'));
   $total=count($eligible);$pages=max(1,(int)ceil($total/6));$page=min($f['venue_page'],$pages);$rows=array_slice($eligible,($page-1)*6,6);
  }
  echo '<div id="venue-results" class="ven-results-heading" tabindex="-1">';
  if($f['level']!=='')echo '<h2>'.e(venueFloorLabel($f['level'])).'</h2>';
  echo '<p class="ven-result-count" role="status">'.e(venueText('Matching venues')).': '.$total.' · '.e(venueText('Showing')).' '.count($rows).'</p></div>';
  if(!$rows)venueNotice('No matching venues. Change or reset the filters.','venue',false);
  else {
   echo '<div class="ven-card-grid" role="region" aria-label="'.e(venueText('Venue results')).'">';
   foreach($rows as $v){$context=array_filter(['search'=>$f['search'],'level'=>$f['level'],'status'=>$f['status'],'venue_page'=>$page],fn($x)=>$x!=='');$detail=venueUrl('venue',['venue_id'=>$v['id']]+$context);
    $name=venueDirectoryName($v['name'],(int)$v['level_no']);$info=siccVenueRecord($name,(int)$v['level_no']);
    echo '<article class="ven-card">';venueImage($name,(int)$v['level_no']);echo '<div class="ven-card-body"><div class="ven-card-meta"><span class="ven-level">'.e(venueFloorLabel($v['level_no'])).'</span><span class="ven-state ven-state-'.e($v['status']).'">'.e(venueText(ucfirst($v['status']))).'</span></div><h3><a href="'.e($detail).'">'.e($v['name']).'</a></h3><small>'.e($v['code']).'</small><p class="ops-live-label" data-ops-venue-now="'.(int)$v['id'].'">Checking current availability…</p><p class="ven-card-capacity">'.e(venueText('Capacity')).': <strong>'.e(number_format((int)$v['capacity'])).' '.e(venueText('people')).'</strong></p><p class="ven-card-description">'.e(venueText($info['description'])).'</p>';
    if($v['parent_name'])echo '<small>'.e(venueText('Parent venue')).': '.e($v['parent_name']).'</small>';
    echo '<div class="ven-card-actions"><a class="btn btn-primary" href="'.e($detail).'">'.e(venueText('View details')).' →</a>';
    if(isAdmin())echo '<a class="btn btn-sm btn-outline-primary" href="'.e(venueUrl('venue',vaRecordedParams((int)$v['id']))).'">'.e(venueText('Recorded unavailable periods')).'</a>';
    if(isAdmin()&&$v['status']!=='archived')echo '<div class="ven-manage-actions"><a class="btn btn-sm btn-outline-secondary" href="'.e(venueUrl('venue',['edit'=>$v['id']])).'">'.e(venueText('Edit')).'</a>'.postButton('archive_venue',venueText('Archive'),'btn btn-sm btn-outline-danger',['id'=>$v['id']]).'</div>';
    echo '</div></div></article>';
   }echo '</div>';
  }
  echo '<nav class="ven-actions ven-pagination" aria-label="'.e(venueText('Pagination')).'">';$query=['search'=>$f['search'],'level'=>$f['level'],'status'=>$f['status']];
  if($page>1)echo '<a class="btn btn-outline-secondary" href="'.e(venueUrl('venue',$query+['venue_page'=>$page-1])).'">'.e(venueText('Previous')).'</a>';
  echo '<span>'.e(venueText('Page')).' '.$page.' / '.$pages.'</span>';
  if($page<$pages)echo '<a class="btn btn-outline-secondary" href="'.e(venueUrl('venue',$query+['venue_page'=>$page+1])).'">'.e(venueText('Next')).'</a>';echo '</nav>';
 }catch(DomainException){http_response_code(422);venueNotice('Check the venue filters and try again.');}
 catch(Throwable){http_response_code(503);venueNotice('Venue information could not be loaded. Try again or contact the administrator.');}
 if(isAdmin()){
 echo '<details class="ven-help"><summary>'.e(venueText('Capacity and record status information')).'</summary><p>'.e(venueText(venueCapacityNote())).'</p><p>'.e(venueText(venueStatusNote())).'</p></details>';
 echo '<nav class="ven-actions" aria-label="'.e(venueText('Related actions')).'"><a href="'.e(venueUrl('floor')).'">'.e(venueText('Browse floor directory')).'</a><a href="'.e(venueUrl('venue',['task'=>'layouts'])).'">'.e(venueText('Venue layouts')).'</a><a class="btn btn-outline-primary" href="'.e(venueUrl('venue',vaRecordedParams())).'">'.e(venueText('Recorded unavailable periods')).'</a></nav>';
 }
 echo '</section><script src="assets/venue-directory-scroll.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/venue-directory-scroll.js')).'" defer></script>';
}
function venueDetailView():void {
 requireRole('admin','organiser');echo '<section class="ven-detail ven-redesign">';
 try {
  $raw=$_GET['venue_id'];if(!is_string($raw)||!preg_match('/^[1-9][0-9]{0,17}$/D',$raw))throw new DomainException('Invalid venue');
  $v=one('SELECT v.*,p.name parent_name FROM venues v LEFT JOIN venues p ON p.id=v.parent_id WHERE v.id=?',[$raw]);
  if(!$v||(!isAdmin()&&!venueDirectoryEligible($v))){http_response_code(404);venueNotice('This venue was not found. Return to the directory and choose another record.');echo '</section>';return;}
  $context=venueQuery($_GET);$name=venueDirectoryName($v['name'],(int)$v['level_no']);$info=siccVenueRecord($name,(int)$v['level_no']);
  echo '<a class="ven-back" href="'.e(venueUrl('venue',$context)).'">← '.e(venueText('Back to venue directory')).'</a><header class="ven-heading"><div><h1>'.e($v['name']).'</h1><p>'.e($v['code']).' · SICC</p></div>';
  if(isAdmin()&&$v['status']!=='archived')echo '<a class="btn btn-primary" href="'.e(venueUrl('venue',['edit'=>$v['id']])).'">'.e(venueText('Edit venue & facilities')).'</a>';
  echo '</header><div class="ven-detail-hero">';venueImage($name,(int)$v['level_no']);
  echo '<div class="ven-surface ven-overview"><div class="ven-card-meta"><span class="ven-level">'.e(venueFloorLabel($v['level_no'])).'</span><span class="ven-state ven-state-'.e($v['status']).'">'.e(venueText(ucfirst($v['status']))).'</span></div><p class="ven-big-capacity"><strong>'.e(number_format((int)$v['capacity'])).'</strong> '.e(venueText('people')).'</p><p>'.e(venueText('Capacity')).' · '.e(tr(venueBookingAllowed((int)$v['id'])?'Requestable':'Not requestable')).'</p><p>'.e(venueText($info['description'])).'</p><small>'.e(venueText(venueCapacityNote())).'</small>';
  if($v['parent_name'])echo '<p>'.e(venueText('Parent venue')).': '.e($v['parent_name']).'</p>';
  echo '</div></div><section class="ven-surface"><h3>'.e(venueText('Facilities')).'</h3><p class="ven-facilities">'.nl2br(e($v['facilities']?:venueText('Not recorded'))).'</p></section>';
  echo '<div id="va-live-availability" class="va-live-section">';
  venueDetailAvailability($v,$context);echo '</div>';
  echo '<nav class="ven-actions">';if(siccRoomAtFloor($name,(int)$v['level_no']))echo '<a href="'.e(venueUrl('floor',['room'=>$v['level_no'].':'.$name])).'">'.e(venueText('View planning information')).'</a>';
  echo '<a href="'.e(venueUrl('venue',['task'=>'layouts'])).'">'.e(venueText('Venue layouts')).'</a>'.(!isAdmin()?'<a href="'.e(venueUrl('venue',['task'=>'blocks','availability_venue'=>$v['id']])).'">'.e(venueText('Recorded unavailable periods')).'</a>':'').'</nav>';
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
 $parts=explode(':',$key,2);
 $facility=count($parts)===2?siccGuideFacility($parts[1],$parts[0]):null;
 if($facility){
  echo '<section class="ven-detail"><a href="'.e(venueUrl('floor',['level'=>$facility['level']])).'">'.e(venueText('Back to floor directory')).'</a><h2>'.e($facility['name']).'</h2><p>'.e(venueFloorLabel($facility['level'])).' · SICC</p><figure class="ven-image"><img src="'.e($facility['image']).'" alt="'.e($facility['name']).'" loading="lazy" decoding="async" width="1280" height="720"><figcaption>'.e(venueText('Reference image only; not a verified floor plan or current room condition.')).'</figcaption></figure><p>'.e(venueText($facility['description'])).'</p><p>'.e(venueText($facility['uses'])).'</p></section>';return;
 }
 if(count($parts)!==2||!ctype_digit($parts[0])||!siccRoomAtFloor($parts[1],(int)$parts[0])){http_response_code(404);venueNotice('This venue was not found. Return to the directory and choose another record.','floor');return;}
 $record=siccVenueRecord($parts[1],(int)$parts[0]);echo '<section class="ven-detail"><a href="'.e(venueUrl('floor',['level'=>$record['level']])).'">'.e(venueText('Back to floor directory')).'</a><h2>'.e($record['name']).'</h2><p>'.e(venueFloorLabel($record['level'])).' · SICC</p>';venueImage($record['name'],$record['level']);
 echo '<h3>'.e(venueText('Estimated planning capacity')).'</h3><p>'.e(venuePlanningLabel($record['estimate'])).'</p><p>'.e(venueText('Planning estimates are not certified or approved attendance limits. Final venue capacity, seating configuration and availability must be confirmed by SICC before booking.')).'</p><h3>'.e(venueText('About this venue')).'</h3><p>'.e(venueText($record['description'])).'</p><h3>'.e(venueText('Suggested uses')).'</h3><p>'.e(venueText($record['uses'])).'</p></section>';
}
function venuePlanningLabel(?array $range):string {return $range===null?venueText('Not estimated (outdoor)'):venueText('Approx.').' '.number_format($range[0]).'–'.number_format($range[1]).' '.venueText('people');}
