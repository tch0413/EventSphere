<?php
declare(strict_types=1);
// Database-free test for public floor-directory modal and planning estimates.
require_once dirname(__DIR__).'/shared/FloorDirectory.php';
function e(mixed $value):string { return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function tr(string $v):string { return $v; }
function isAdmin():bool { return false; }
function testVenue(bool $ok,string $text):void {
 if(!$ok){fwrite(STDERR,"FAIL $text\n");exit(1);}echo "PASS $text\n";
}
$floors=siccFloorDirectory();$info=siccVenuePlanningInfo();
testVenue(count($floors)===4 && array_sum(array_map('count',$floors))===40,'All forty SICC spaces are included');
$count=0;
foreach($floors as $floor=>$names){
 foreach($names as $name){
  testVenue(isset($info[$floor][$name]),"Planning metadata exists for $name (L$floor)");
  $record=siccVenueRecord($name,$floor);
  testVenue($record['name']===$name && $record['level']===$floor, "Metadata keyed to correct room $name");
  if($name==='Promenade'){
   testVenue($record['estimate']===null,'Outdoor Promenade does not have an estimated capacity');
  }else{
   testVenue(is_array($record['estimate']) && count($record['estimate'])===2 && $record['estimate'][0]>0 && $record['estimate'][1]>=$record['estimate'][0],"Positive provisional range for $name");
   $count++;
  }
 }
}
testVenue($count===39,'Exactly 39 spaces have indicative capacity ranges');
ob_start();floorDirectoryView();$html=(string)ob_get_clean();
testVenue(substr_count($html,'data-room-name=')===40,'Forty venue cards render');
testVenue(substr_count($html,'data-bs-target="#venueDetailsModal"')===40,'All cards open the same in-page details modal');

testVenue(
    substr_count($html, 'class="room-tile-photo"') === 40,
    'Forty venue photographs mapped across Levels 2, 3, 4 and 5'
);

testVenue(!str_contains($html,'target="_blank"'),'No venue opens in a new tab');
testVenue(!str_contains($html,'<a class="room-tile-photo"'),'Images are part of modal-opening cards, not direct links');
testVenue(str_contains($html,'modal-dialog-scrollable') && str_contains($html,'data-bs-dismiss="modal"'),'Scrollable dialog can be closed without navigation');
testVenue(str_contains($html,'Approx. 700–1,200 people'),'Estimated capacities are visible on cards');
testVenue(str_contains($html,'capacity not estimated'),'Outdoor Promenade remains unestimated');
testVenue(str_contains($html,'Planning estimates are not certified or approved attendance limits'),'Planning-only capacity warning appears');
testVenue(str_contains($html,'id="venueDirectoryData"'),'Modal venue records are available to client JS');
testVenue(!str_contains($html,'<script type="application/json" id="venueDirectoryData">{</script>'),'Venue dataset is nonempty');
$js=file_get_contents(dirname(__DIR__).'/assets/app.js');
testVenue(str_contains($js,'show.bs.modal') && str_contains($js,"document.createElement('img')"),'Modal populates image and information without new page');

// The floor tabs are fragment links; all levels remain available on one page.
testVenue(substr_count($html,'class="btn btn-primary room-detail-link"')===40,'All venue details links are styled as full buttons');
testVenue(substr_count($html,'>More details <span class="visually-hidden">')===40,'All forty floor directory buttons display More details');
testVenue(venueTranslation('More details','ms')==='Maklumat lanjut' && venueTranslation('More details','zh-CN')==='更多详情' && venueTranslation('More details','zh-TW')==='更多詳情','More details is translated for all supported non-English locales');
foreach([2,3,4,5] as $level){
 testVenue(str_contains($html,'href="#floor-level-'.$level.'"')&&str_contains($html,'id="floor-level-'.$level.'"'),'Level '.$level.' has a same-page link and destination');
}
$_GET=['level'=>'4'];ob_start();floorDirectoryView();$selectedHtml=(string)ob_get_clean();
testVenue(substr_count($selectedHtml,'data-room-name=')===40&&str_contains($selectedHtml,'data-initial-floor="4"'),'Level parameter is a jump target and keeps all venues on page');
$_GET=['search'=>'Mabul','level'=>'2'];ob_start();floorDirectoryView();$searchHtml=(string)ob_get_clean();
testVenue(substr_count($searchHtml,'data-room-name=')===1&&str_contains($searchHtml,'data-room-name="mabul"')&&substr_count($searchHtml,'class="floor-level-empty"')===3,'Search still filters venue cards and retains level destinations');
$_GET=[];
testVenue(str_contains($js,"window.addEventListener('hashchange',syncFloor)")&&str_contains($js,'window.location.hash=hash'),'Active tab and level select follow same-document navigation');

$_GET=[];
testVenue(venueFloorLabel(2)==='Level 1'&&venueFloorLabel(3)==='Level 2'&&venueFloorLabel(4)==='Level 3'&&venueFloorLabel(5)==='Level 5','Displayed floor aliases preserve underlying room keys');
foreach(['B1','B2'] as $basement){
 testVenue(str_contains($html,'href="#floor-level-'.$basement.'"')&&str_contains($html,'id="floor-level-'.$basement.'"')&&str_contains($html,$basement.' – Car park'),'Basement navigation and parking section '.$basement);
 testVenue(venueQuery(['level'=>$basement],true)['level']===$basement,'Basement accepted by floor filter '.$basement);
}
testVenue(!str_contains($html,'>Level 4<'),'No visible Level 4 option or heading');

$_GET=['search'=>'Car park'];ob_start();floorDirectoryView();$parkingHtml=(string)ob_get_clean();
testVenue(substr_count($parkingHtml,'Parking level for building visitors.')===2&&str_contains($parkingHtml,'Matching spaces: 2')&&!str_contains($parkingHtml,'data-room-name='),'Parking search returns two informational entries, no bookable rooms');
$_GET=[];
