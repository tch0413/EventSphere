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
testVenue(substr_count($html,'data-room-name=')===47,'47 directory cards render');
testVenue(substr_count($html,'data-bs-target="#venueDetailsModal"')===47,'All cards open the same in-page details modal');

testVenue(
    substr_count($html, 'class="room-tile-photo"') === 47,
    '47 directory images mapped across all six floors'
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
testVenue(substr_count($html,'class="btn btn-primary room-detail-link"')===47,'All venue details links are styled as full buttons');
testVenue(substr_count($html,'>More details <span class="visually-hidden">')===47,'All 47 floor directory buttons display More details');
testVenue(venueTranslation('More details','ms')==='Maklumat lanjut' && venueTranslation('More details','zh-CN')==='更多详情' && venueTranslation('More details','zh-TW')==='更多詳情','More details is translated for all supported non-English locales');
foreach([2,3,4,5] as $level){
 testVenue(str_contains($html,'href="#floor-level-'.$level.'"')&&str_contains($html,'id="floor-level-'.$level.'"'),'Level '.$level.' has a same-page link and destination');
}
$_GET=['level'=>'4'];ob_start();floorDirectoryView();$selectedHtml=(string)ob_get_clean();
testVenue(substr_count($selectedHtml,'data-room-name=')===47&&str_contains($selectedHtml,'data-initial-floor="4"'),'Level parameter is a jump target and keeps all venues on page');
$_GET=['search'=>'Mabul','level'=>'2'];ob_start();floorDirectoryView();$searchHtml=(string)ob_get_clean();
testVenue(substr_count($searchHtml,'data-room-name=')===1&&str_contains($searchHtml,'data-room-name="mabul"')&&substr_count($searchHtml,'class="floor-level-empty"')===5,'Search still filters venue cards and retains level destinations');
$_GET=[];
testVenue(str_contains($js,"window.addEventListener('hashchange',syncFloor)")&&str_contains($js,'window.location.hash=hash'),'Active tab and level select follow same-document navigation');

$_GET=[];
testVenue(venueFloorLabel(2)==='Level 1'&&venueFloorLabel(3)==='Level 2'&&venueFloorLabel(4)==='Level 3'&&venueFloorLabel(5)==='Level 5','Displayed floor aliases preserve underlying room keys');
foreach(['B1','B2'] as $basement){
 testVenue(str_contains($html,'href="#floor-level-'.$basement.'"')&&str_contains($html,'id="floor-level-'.$basement.'"')&&str_contains($html,'<h3>'.$basement.'</h3>'),'Basement navigation and parking section '.$basement);
 testVenue(venueQuery(['level'=>$basement],true)['level']===$basement,'Basement accepted by floor filter '.$basement);
}
testVenue(!str_contains($html,'>Level 4<'),'No visible Level 4 option or heading');

$_GET=['search'=>'Car park'];ob_start();floorDirectoryView();$parkingHtml=(string)ob_get_clean();
testVenue(substr_count($parkingHtml,'data-room-name=')===3&&str_contains($parkingHtml,'Matching spaces: 3'),'Parking search returns three informational cards');
$_GET=[];

// Guide facilities are not operational venues and cannot be requested.
testVenue(array_map('count',siccGuideFloors())===['B2'=>1,'B1'=>1,2=>14,3=>11,4=>4,5=>16],'Correct counts on all six floors');
$facilityImages=[];
foreach(siccGuideFacilities() as $floor=>$names){
 foreach($names as $name){
  $record=siccGuideFacility($name,$floor);
  testVenue($record!==null && $record['estimate']===null && !venueSpaceAllowed(['name'=>$name]),"Guide only: $floor $name");
  testVenue(is_file(dirname(__DIR__).'/'.$record['image']),"Image exists: $floor $name");
  $facilityImages[]=hash_file('sha256',dirname(__DIR__).'/'.$record['image']);
  $_GET=['room'=>$floor.':'.$name];ob_start();floorDirectoryView();$detail=(string)ob_get_clean();
  testVenue(str_contains($detail,$record['image'])&&str_contains($detail,'Directory only · Not requestable')&&!str_contains($detail,'Estimated planning capacity')&&!str_contains($detail,'Request this venue'),"Read-only detail: $floor $name");
 }
}
testVenue(count(array_unique($facilityImages))===7,'Seven distinct facility image files');
$_GET=['search'=>'Washroom'];ob_start();floorDirectoryView();$washrooms=(string)ob_get_clean();
testVenue(substr_count($washrooms,'data-room-name="washroom"')===4 && str_contains($washrooms,'Matching spaces: 4')&&!str_contains($washrooms,'class="room-tile-capacity"'),'Washroom search and no event capacity');
testVenue(siccGuideFacility('Washroom','B1')===null&&siccGuideFacility('Car Park',5)===null,'No facility invented on another floor');
$_GET=[];
