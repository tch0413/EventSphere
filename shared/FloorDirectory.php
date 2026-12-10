<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/venue_directory.php';
/**
 * SICC space names transcribed from the supplied floor-by-floor reference.
 * These are directory entries, NOT approved venue allocations, capacities,
 * actual geometries, seating plans, or an official SICC architectural drawing.
 */
function siccFloorDirectory(): array {
 return [
  2=>[
   'Kinabatangan Foyer','Kinabatangan I','Kinabatangan II','Kinabatangan III',
   'Business Centre','Kapalai & Manukan','Mabul','Mataking','Balambangan',
   'Silam Lounge (VVIP Lounge)','Silam Foyer','Promenade',
  ],
  3=>[
   'Jesselton Square (Open Plaza)','Danum (VVIP Room)','Imbak I (VVIP Room)',
   'Imbak Lounge (VIP Lounge)','Imbak II (VVIP Room)','VIP/Imbak Foyer',
   'Lobby','Meranti Cafe','Porte Cochere','Sayat-Sayat',
  ],
  4=>[
    'Sipadan Foyer','Sipadan I-III','PAH Foyer'
    ],
  5=>[
   'Kadamaian','Mesilau','Dinawan','Madai','Sepilok','Selingan',
   'Monsopiad','Klias','Mantanani','Rafflesia','Kinabalu I',
   'Kinabalu II','Kinabalu III','Kinabalu I-III','Kinabalu Foyer I',
  ],
 ];
}
/** Image assets match the named venue entries. Other rooms remain without an image until available. */
function siccVenueImage(string $name, int $level): ?string {

    // Level 5 venue images
    if ($level === 5) {
        $images = [
            'Kadamaian' => 'kadamaian.webp',
            'Mesilau' => 'mesilau.webp',
            'Dinawan' => 'dinawan.webp',
            'Madai' => 'madai.webp',
            'Sepilok' => 'sepilok.webp',
            'Selingan' => 'selingan.webp',
            'Monsopiad' => 'monsopiad.webp',
            'Klias' => 'klias.webp',
            'Mantanani' => 'mantanani.webp',
            'Rafflesia' => 'rafflesia.webp',
            'Kinabalu I' => 'kianbalu-i.webp',
            'Kinabalu II' => 'kinabalu-ii.webp',
            'Kinabalu III' => 'kinabalu-iii.webp',
            'Kinabalu I-III' => 'kinabalu-i-iii.webp',
            'Kinabalu Foyer I' => 'kinabalu-foyer-i.webp',
        ];

        return isset($images[$name])
            ? 'assets/venues/' . $images[$name]
            : null;
    }

    // Level 4 venue images
    if ($level === 4) {
        $images = [
            'Sipadan Foyer' => 'sipadan-foyer.webp',
            'Sipadan I-III' => 'sipadan-i-iii.webp',
            'PAH Foyer' => 'pah-foyer.webp',
        ];

        return isset($images[$name])
            ? 'assets/venues/' . $images[$name]
            : null;
    }

    // Level 3 SICC venue illustrations. Level 2 mappings below remain unchanged.
    if ($level === 3) {
        $images = [
            'Jesselton Square (Open Plaza)' => 'jesselton-square.webp',
            'Danum (VVIP Room)' => 'danum.webp',
            'Imbak I (VVIP Room)' => 'imbak-i.webp',
            'Imbak Lounge (VIP Lounge)' => 'imbak-lounge.webp',
            'Imbak II (VVIP Room)' => 'imbak-ii.webp',
            'VIP/Imbak Foyer' => 'vip-imbak-foyer.webp',
            'Lobby' => 'lobby.webp',
            'Meranti Cafe' => 'meranti-cafe.webp',
            'Porte Cochere' => 'porte-cochere.webp',
            'Sayat-Sayat' => 'sayat-sayat.webp',
        ];
        return isset($images[$name]) ? 'assets/venues/' . $images[$name] : null;
    }
    
    if ($level !== 2) return null;
    $images = [
        'Kinabatangan Foyer' => 'kinabatangan-foyer.webp',
        'Kinabatangan I' => 'kinabatangan-i.webp',
        'Kinabatangan II' => 'kinabatangan-ii.webp',
        'Kinabatangan III' => 'kinabatangan-iii.webp',
        'Business Centre' => 'business-centre.webp',
        'Kapalai & Manukan' => 'kapalai-manukan.webp',
        'Mabul' => 'mabul.webp',
        'Mataking' => 'mataking.webp',
        'Balambangan' => 'balambangan.webp',
        'Silam Lounge (VVIP Lounge)' => 'silam-lounge.webp',
        'Silam Foyer' => 'silam-foyer.png',
        'Promenade' => 'promenade.png',
    ];
    return isset($images[$name]) ? 'assets/venues/'.$images[$name] : null;
}
/**
 * Provisional planning ranges for the student demo UI, NOT official or certified
 * occupancy limits. Do not use these values for bookings, safety approvals,
 * layout capacity, or ticket allocations. The venue module retains authoritative
 * administrator-approved numbers.
 */
function siccVenuePlanningInfo(): array {
 return [
  2 => [
   'Kinabatangan Foyer'=>[[350,600],'Pre-function foyer','A flexible arrival and gathering area serving the Kinabatangan halls.','Registration, receptions, networking'],
   'Kinabatangan I'=>[[700,1200],'Exhibition / conference hall','Large divisible convention-hall space suited to adaptable event layouts.','Exhibitions, conferences, large seminars'],
   'Kinabatangan II'=>[[700,1200],'Exhibition / conference hall','Large convention-hall section suitable for organised visitor flow and temporary event layouts.','Exhibitions, conventions, showcases'],
   'Kinabatangan III'=>[[700,1200],'Exhibition / conference hall','Large configurable hall section for exhibitions, presentations and formal functions.','Trade events, conferences, receptions'],
   'Business Centre'=>[[20,40],'Business support space','A quieter support area for small professional meetings and event-related work.','Business services, consultations, small briefings'],
   'Kapalai & Manukan'=>[[60,100],'Combined meeting suite','A flexible combined meeting space for discussion-led events and presentations.','Meetings, workshops, training'],
   'Mabul'=>[[20,40],'Meeting room','A smaller meeting room suited to focused discussions and workshops.','Boardroom meetings, interviews, breakouts'],
   'Mataking'=>[[30,60],'Meeting room','A compact space for collaborative sessions and scheduled talks.','Training, workshops, small seminars'],
   'Balambangan'=>[[40,80],'Meeting room','A versatile meeting space for medium-sized professional gatherings.','Briefings, seminars, meetings'],
   'Silam Lounge (VVIP Lounge)'=>[[15,30],'VVIP lounge','A private hospitality setting intended for more intimate guest reception.','VIP reception, private hosting, meetings'],
   'Silam Foyer'=>[[40,80],'Foyer','An adjoining circulation and gathering area for lounge guests.','Guest arrival, registration, networking'],
   'Promenade'=>[null,'Outdoor promenade','An outdoor waterfront-oriented space; no numerical capacity is estimated here.','Walking, sightseeing, informal gatherings'],
  ],
  3 => [
   'Jesselton Square (Open Plaza)'=>[[500,1500],'Outdoor open plaza','An open-air plaza adaptable to event setups, subject to access and safety plans.','Community events, outdoor showcases, public gatherings'],
   'Danum (VVIP Room)'=>[[12,24],'VVIP room','A private meeting and hosting space for small groups.','VIP meetings, private discussions'],
   'Imbak I (VVIP Room)'=>[[15,30],'VVIP room','A compact high-privacy room for hosted discussions.','Executive meetings, VIP briefings'],
   'Imbak Lounge (VIP Lounge)'=>[[20,40],'VIP lounge','An intimate waiting and hospitality setting for invited guests.','VIP receptions, guest hospitality'],
   'Imbak II (VVIP Room)'=>[[15,30],'VVIP room','A private breakout or hosting room for selected attendees.','Executive meetings, private sessions'],
   'VIP/Imbak Foyer'=>[[40,70],'VIP foyer','A transition and reception area adjoining the VIP facilities.','Arrival, informal networking, check-in'],
   'Lobby'=>[[150,300],'Main lobby','The central arrival and circulation area of the venue.','Visitor orientation, registration, arrivals'],
   'Meranti Cafe'=>[[60,120],'Café / dining','A dining and hospitality venue within SICC. This is a planning-only guest range.','Dining, refreshments, small hospitality functions'],
   'Porte Cochere'=>[[30,60],'Vehicle drop-off / arrivals','An arrival and vehicle-access area; the estimate is for indicative transient visitors, not seated event occupancy.','Drop-off, pick-up, guest arrivals'],
   'Sayat-Sayat'=>[[40,80],'Meeting / hospitality space','A small-to-medium space for hosted gatherings, pending venue-layout confirmation.','Meetings, small functions'],
  ],
  4 => [
   'Sipadan Foyer'=>[[300,500],'Convention foyer','A pre-function space adjoining the Sipadan convention facilities.','Registration, receptions, networking'],
   'Sipadan I-III'=>[[2000,4000],'Combined convention hall','Large combined hall for major events; capacity varies substantially by seating plan.','Conferences, conventions, banquets'],
   'PAH Foyer'=>[[200,400],'Performing arts foyer','An arrival and interval gathering area supporting the performing arts facilities.','Ticket check-in, interval gatherings, receptions'],
  ],
  5 => [
   'Kadamaian'=>[[80,150],'Meeting / conference room','A flexible meeting room for formal programmes and group sessions.','Conferences, workshops, training'],
   'Mesilau'=>[[60,120],'Meeting room','A versatile professional room suited to presentations and discussions.','Seminars, meetings, training'],
   'Dinawan'=>[[60,120],'Meeting room','A configurable meeting space for mid-sized groups.','Workshops, briefings, breakout events'],
   'Madai'=>[[30,70],'Meeting room','An intimate meeting area for focused sessions.','Training, consultations, group meetings'],
   'Sepilok'=>[[30,70],'Meeting room','A small meeting room for a range of discussion-led formats.','Board meetings, workshops'],
   'Selingan'=>[[25,50],'Meeting room','A compact breakout room for facilitated sessions.','Team meetings, private workshops'],
   'Monsopiad'=>[[80,150],'Meeting / function room','A flexible room for seminars and small formal functions.','Seminars, networking, group sessions'],
   'Klias'=>[[30,70],'Meeting room','A smaller professional space suited to short sessions.','Meetings, workshops, talks'],
   'Mantanani'=>[[40,80],'Meeting room','An adaptable space for discussions and scheduled activities.','Training, meetings, presentations'],
   'Rafflesia'=>[[80,160],'Meeting / function room','A medium-sized function space for formal or collaborative programmes.','Conferences, meetings, receptions'],
   'Kinabalu I'=>[[80,140],'Divisible meeting room','One section of the combined Kinabalu meeting suite; estimates are not additive to the combined configuration.','Presentations, seminars, workshops'],
   'Kinabalu II'=>[[80,140],'Divisible meeting room','A section of the Kinabalu suite for individually scheduled meetings.','Seminars, training, presentations'],
   'Kinabalu III'=>[[80,140],'Divisible meeting room','A flexible section of the Kinabalu suite for independent events.','Meetings, discussions, presentations'],
   'Kinabalu I-III'=>[[250,450],'Combined meeting suite','The full three-room combined arrangement; not a separate simultaneous capacity from the individual rooms.','Conferences, workshops, medium functions'],
   'Kinabalu Foyer I'=>[[100,200],'Meeting-suite foyer','An arrival and gathering area supporting adjacent meeting rooms.','Registration, receptions, networking'],
  ],
 ];
}
function siccVenueEstimate(string $name,int $level): ?array {
 return siccVenuePlanningInfo()[$level][$name][0]??null;
}
function siccVenueRecord(string $name,int $level): array {
 $row=siccVenuePlanningInfo()[$level][$name]??[null,'Venue','Contact the venue for approved arrangements.','Venue-dependent'];
 return [
  'name'=>$name,'level'=>$level,'estimate'=>$row[0],
  'category'=>$row[1],'description'=>$row[2],'uses'=>$row[3],
  'image'=>siccVenueImage($name,$level),
 ];
}
function siccEstimatedCapacityLabel(?array $range): string {
 return $range===null?'Not estimated':number_format($range[0]).'–'.number_format($range[1]).' people';
}
function siccRoomAtFloor(string $name, int $level): bool {
 return in_array($name,siccFloorDirectory()[$level]??[],true);
}
function siccProposedCode(string $name,int $level): string {
 $slug=strtoupper((string)preg_replace('/[^A-Za-z0-9]+/','-',$name));
 return substr('L'.$level.'-'.trim($slug,'-'),0,23).'-'.strtoupper(substr(hash('sha256',$level.'-'.$name),0,6));
}
/** Informational facilities are deliberately separate from the operational venue catalogue. */
function siccGuideFacilities(): array {
 return ['B2'=>['Car Park'],'B1'=>['Car Park'],2=>['Car Park','Washroom'],3=>['Washroom'],4=>['Washroom'],5=>['Washroom']];
}
function siccGuideFloors(): array {
 $floors=['B2'=>[],'B1'=>[]]+siccFloorDirectory();
 foreach(siccGuideFacilities() as $floor=>$names)$floors[$floor]=array_merge($floors[$floor],$names);
 return $floors;
}
function siccGuideFacility(string $name,int|string $floor): ?array {
 if(!in_array($name,siccGuideFacilities()[$floor]??[],true))return null;
 $parking=$name==='Car Park';$display=venueDisplayLevel($floor);
 return ['name'=>venueText($name),'level'=>$floor,'estimate'=>null,'facility'=>true,
  'category'=>$parking?'Visitor parking':'Public washroom',
  'description'=>$parking?'Parking area for building visitors.':'Washroom entrance for building visitors.',
  'uses'=>'Directory only · Not requestable',
  'image'=>'assets/venues/guide-'.strtolower($display).'-'.($parking?'car-park':'washroom').'.webp'];
}
function siccGuideMatches(string $name,int|string $floor,string $search): bool {
 if($search==='')return true;
 $haystack=$name.' '.venueText($name);
 if(siccGuideFacility($name,$floor))$haystack.=' '.venueFloorLabel($floor);
 return stripos($haystack,$search)!==false;
}
/**
 * Render every venue card as an accessible modal trigger. Never navigate away
 * or link directly to a photo; visitors can scroll the details and close it.
 */
function floorDirectoryView(): void {
 if(isset($_GET['room'])){if(!is_string($_GET['room'])){http_response_code(422);venueNotice('Check the venue filters and try again.','floor');return;}venueFloorDetail($_GET['room']);return;}
 try{$filter=venueQuery($_GET,true);}catch(DomainException){http_response_code(422);venueNotice('Check the venue filters and try again.','floor');return;}
 $guideFloors=siccGuideFloors();$total=array_sum(array_map('count',$guideFloors));
 $admin=isAdmin();$configured=[];$records=[];$configuredLoaded=true;
 if($admin){
  try{foreach(all('SELECT name,level_no,status FROM venues') as $venue){
   $configured[$venue['level_no'].':'.$venue['name']]=$venue['status'];
  }}catch(Throwable){$configuredLoaded=false;venueNotice('Venue information could not be loaded. Try again or contact the administrator.','floor');}
 }
 echo '<div class="directory-intro"><div><span class="directory-kicker">SABAH INTERNATIONAL CONVENTION CENTRE</span><h2>'.e(tr('Spaces by floor')).'</h2><p>'.e(venueText('B2, B1, Levels 1, 2, 3 and 5')).' · '.e($total).' '.e(tr('spaces')).' · SICC, Sabah</p></div><div class="directory-sculpture" aria-hidden="true"><span>B2</span><span>B1</span><span>01</span><span>02</span><span>03</span><span>05</span></div></div>';
 venueFilters($filter,'floor',array_keys($guideFloors),false);
 echo '<nav class="floor-tabs" aria-label="'.e(venueText('Spaces by floor')).'">';
 foreach([''=>'All levels']+$guideFloors as $number=>$label){$target=$number===''?'floorCollections':'floor-level-'.$number;$active=(string)$number===$filter['level'];echo '<a class="floor-filter'.($active?' is-active':'').'" href="#'.e($target).'" data-floor-jump="'.e($number).'"'.($active?' aria-current="location"':'').'>'.e($number===''?venueText($label):venueFloorLabel($number)).'</a>';}echo '</nav>';
 echo '<p class="directory-disclaimer"><span aria-hidden="true">ⓘ</span> '.e(venueText('Estimated guest ranges are illustrative planning figures only, not SICC-approved capacities. Actual safe occupancy depends on the room layout and SICC approval. Illustrations are not verified room photographs.')).'</p>';
 echo '<div class="floor-collections" id="floorCollections" tabindex="-1" data-initial-floor="'.e($filter['level']).'">';
 foreach($guideFloors as $number=>$rooms){
  // Keep every level on this page; the level parameter is a jump target.
  $rooms=array_values(array_filter($rooms,fn($name)=>siccGuideMatches($name,$number,$filter['search'])));
  echo '<section class="floor-section" id="floor-level-'.e($number).'" data-floor-section="'.e($number).'" tabindex="-1"><div class="floor-section-header"><span class="floor-index">'.(is_int($number)?sprintf('%02d',(int)venueDisplayLevel($number)):e($number)).'</span><div><span class="floor-section-eyebrow">SICC / '.e(venueText('Spaces by floor')).'</span><h3>'.e(venueFloorLabel($number)).'</h3></div><span class="floor-room-count">'.count($rooms).' '.e(tr('spaces')).'</span></div><div class="floor-room-grid">';
  if(!$rooms)echo '<p class="floor-level-empty">'.e(venueText('No matching spaces found. Try another search or level.')).'</p>';
  foreach($rooms as $name){
   $key=$number.':'.$name;
   $facility=siccGuideFacility($name,$number);$record=$facility??siccVenueRecord($name,(int)$number);
   foreach(['category','description','uses'] as $field)$record[$field]=venueText($record[$field]);
   $record['capacity_label']=$facility?'':venuePlanningLabel($record['estimate']);$record['floor_label']=venueFloorLabel($number);$record['level_label']=venueText('Level');$record['display_level']=venueDisplayLevel($number);
   $record['image_error']=venueText('Image unavailable. Use the venue details or contact SICC.');
   $records[$key]=$record;
   $image=$record['image'];
   echo '<article class="room-tile room-tile--modal'.($image?' room-tile--illustrated':'').'" data-room-name="'.e(strtolower($name)).'">';
   echo '<button class="room-tile-open" type="button" data-bs-toggle="modal" data-bs-target="#venueDetailsModal" data-venue-key="'.e($key).'" aria-label="'.e(venueText('Venue details').': '.$name).'">';
   if($image){
    echo '<span class="room-tile-photo"><img src="'.e($image).'" alt="'.e($record['name']).'" loading="lazy" decoding="async" width="1280" height="960"></span>';
   } else {
    echo '<span class="room-tile-placeholder" aria-hidden="true"><span class="room-tile-placeholder-emblem">SICC</span><span class="room-tile-placeholder-level">'.e('LEVEL '.str_pad(venueDisplayLevel($number),2,'0',STR_PAD_LEFT)).'</span></span>';
   }
   echo '<span class="room-tile-info"><span class="room-tile-marker" aria-hidden="true">◆</span><span class="room-tile-body"><span class="room-tile-title">'.e($record['name']).'</span><span class="room-tile-meta">'.e(venueFloorLabel($number)).' · '.e($record['category']).'</span>'.($facility?'':'<span class="room-tile-capacity">'.e(venueText('Estimated planning capacity')).': '.e($record['estimate']?venuePlanningLabel($record['estimate']):venueText('Outdoor · capacity not estimated')).'</span>').'</span><span class="room-tile-arrow" aria-hidden="true">↗</span></span>';
   echo '</button>';
   if($facility||!venueSpaceAllowed(['name'=>$name]))echo '<p class="small text-muted px-3 mb-1">'.e(tr('Directory only · Not requestable')).'</p>';
   echo '<a class="btn btn-primary room-detail-link" href="'.e(venueUrl('floor',['room'=>$key])).'">'.e(venueText('More details')).' <span class="visually-hidden">'.e($name).'</span></a>';
   if($admin&&$configuredLoaded&&!$facility){
    if(isset($configured[$key]))echo '<div class="room-tile-admin"><span class="room-status">'.e(venueText('Record status')).': '.e(venueText(ucfirst($configured[$key]))).'</span></div>';
    else echo '<div class="room-tile-admin"><a class="room-manage-link" href="'.e(url('venue',['prefill'=>$name,'floor'=>$number])).'" aria-label="'.e(tr('Add to venue management')).': '.e($name).'">+ '.e(tr('Add to venue management')).'</a></div>';
   }
   echo '</article>';
  }
  echo '</div></section>';
 }
 echo '</div><p role="status">'.e(venueText('Matching spaces')).': '.count($records).'</p>';if(!$records)venueNotice('No matching spaces found. Try another search or level.','floor',false);
 echo '<p class="ven-note">'.e(venueText(venueStatusNote())).'</p>';
 if($admin)echo '<div class="directory-bottom-link"><a class="btn btn-outline-primary" href="'.e(url('venue')).'">'.e(tr('View operational venues')).' <span aria-hidden="true">↗</span></a></div>';
 echo '<div class="modal fade venue-detail-modal" id="venueDetailsModal" tabindex="-1" aria-labelledby="venueModalName" aria-hidden="true">';
 echo '<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">';
 echo '<div class="modal-header venue-modal-heading"><div><span class="venue-modal-eyebrow">SICC · '.e(venueText('Venue details')).'</span><h2 class="modal-title" id="venueModalName">'.e(venueText('Venue details')).'</h2><p class="venue-modal-level" id="venueModalLevel"></p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="'.e(venueText('Close venue details')).'"></button></div>';
 echo '<div class="modal-body venue-modal-body"><div class="venue-modal-image" id="venueModalImage"></div><div class="venue-modal-content">';
 echo '<span class="venue-modal-kicker" id="venueModalCategory"></span><h3>'.e(venueText('About this venue')).'</h3><p id="venueModalDescription"></p>';
 echo '<div class="venue-modal-details"><div class="venue-modal-fact" id="venueModalCapacityFact"><span>'.e(venueText('Estimated planning capacity')).'</span><strong id="venueModalCapacity"></strong></div><div class="venue-modal-fact"><span>'.e(venueText('Location')).'</span><strong id="venueModalLocation"></strong></div></div>';
 echo '<h3>'.e(venueText('Suggested uses')).'</h3><p id="venueModalUses"></p><p class="venue-modal-caveat" id="venueModalCaveat">'.e(venueText('Planning estimates are not certified or approved attendance limits. Final venue capacity, seating configuration and availability must be confirmed by SICC before booking.')).'</p>';
 echo '</div></div><div class="modal-footer"><button type="button" class="btn btn-primary venue-modal-close" data-bs-dismiss="modal">'.e(venueText('Back to floor directory')).'</button></div>';
 echo '</div></div></div>';
 $json=json_encode($records,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
 echo '<script type="application/json" id="venueDirectoryData">'.$json.'</script>';
}
