<?php
declare(strict_types=1);
// Database-free tests. Query functions are deliberately stubbed; no real records are written.
require_once dirname(__DIR__).'/modules/Venue.php';
require_once dirname(__DIR__).'/modules/Event.php';
require_once dirname(__DIR__).'/shared/FloorDirectory.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $v):string{return $v;}
function user():array{global $roles;return ['roles'=>$roles];}
function isAdmin():bool{return in_array('admin',user()['roles'],true);}
function requireRole(string ...$roles):array{if(!array_intersect($roles,user()['roles']))throw new DomainException('Denied');return user();}
function postButton(string $action,string $label,string $css,array $extra):string{return '<button data-action="'.e($action).'">'.e($label).'</button>';}
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function rejects(callable $fn,string $label):void{try{$fn();}catch(DomainException){ck(true,$label);return;}ck(false,$label);}
$fixture=['id'=>22,'name'=>'Kinabalu I','code'=>'L5-KINABALU-I','level_no'=>5,'capacity'=>80,'parent_id'=>21,'parent_name'=>'Kinabalu I-III','status'=>'active','facilities'=>'Projector & <test>'];
$parent=['id'=>21,'name'=>'Kinabalu I-III','code'=>'L5-COMBINED','level_no'=>5,'capacity'=>250,'parent_id'=>null,'status'=>'active'];
$directoryRows=null;$roles=['organiser'];$queryFail=false;$blocked=false;$booked=false;$cancelled=false;
function one(string $sql,array $params=[]):?array{global $fixture,$parent;return ($params[0]??null)==21?$parent:$fixture;}
function scalar(string $sql,array $params=[]):int{return 1;}
function all(string $sql,array $params=[]):array{
 global $fixture,$parent,$queryFail,$booked,$blocked,$cancelled,$directoryRows;
 if(str_contains($sql,'DISTINCT level_no'))return [['level_no'=>5]];
 if(str_contains($sql,'FROM venues v LEFT JOIN'))return $directoryRows??[$fixture];
 if(str_contains($sql,'FROM venues ORDER BY'))return [$fixture,$parent];
 if($queryFail)throw new RuntimeException('fixture failure');
 $r=['id'=>1,'venue_id'=>21,'venue_name'=>'Kinabalu I-III','start_at'=>'2090-12-14 10:00:00','end_at'=>'2090-12-14 12:00:00'];
 if(str_contains($sql,'venue_blocks'))return $blocked||$cancelled?[$r+['status'=>$blocked?'active':'cancelled','reason'=>'PRIVATE REASON']]:[];
 if(str_contains($sql,'event_sessions'))return $booked?[$r+['status'=>'scheduled','venue_mismatch'=>0]]:[];
 throw new RuntimeException('Unexpected query');
}
function renderDetail():string{ob_start();venueDetailView();return (string)ob_get_clean();}
ck(vdCanRequest(['organiser']),'Organiser may request');ck(!vdCanRequest(['admin'])&&!vdCanRequest(['admin','organiser'])&&!vdCanRequest(['customer'])&&!vdCanRequest(['staff']),'Other roles and dual-role admin cannot request from venue page');
ck(venueDirectoryName('KINABALU I',5)==='Kinabalu I'&&venueDirectoryName('Kianbalu I',5)==='Kinabalu I','Case-insensitive mapping and legacy spelling');ck(siccVenueImage(venueDirectoryName('KINABALU I',5),5)==='assets/venues/kianbalu-i.webp','Original image reused');
ck(venueDirectoryName('KINABALU I',2)==='KINABALU I'&&siccVenueImage('KINABALU I',2)===null,'No image borrowed from another floor');
$allConfigured=[2=>['Kinabatangan I','Kinabatangan II','Kinabatangan III','Kapalai & Manukan','Mabul','Mataking','Balambangan'],3=>['Jesselton Square (Open Plaza)','Sayat-Sayat'],4=>['Sipadan I-III'],5=>['Kadamaian','Mesilau','Dinawan','Madai','Sepilok','Selingan','Monsopiad','Klias','Mantanani','Rafflesia','Kinabalu I-III','Kinabalu I','Kinabalu II','Kinabalu III']];
foreach($allConfigured as $floor=>$names)foreach($names as $name){$img=siccVenueImage(venueDirectoryName($name,$floor),$floor);ck($img&&is_file(dirname(__DIR__).'/'.$img),'Configured venue image: '.$name);}
$now=new DateTimeImmutable('2090-12-13 12:00:00',new DateTimeZone('Asia/Kuching'));$f=vdAvailabilityInput([],$now);ck($f['vd_start']==='2090-12-14T09:00','MYT default');rejects(fn()=>vdAvailabilityInput(['vd_start'=>'2090-02-30T09:00'],$now),'Reject nonexistent date');rejects(fn()=>vdAvailabilityInput(['vd_month'=>[]],$now),'Reject array input');
$rows=[['occupied'=>true,'kind'=>'allocated','start_at'=>'2090-12-14 10:00:00','end_at'=>'2090-12-14 12:00:00']];
ck(vdDayState($rows,'2090-12-14',true)==='booked','Allocated day red');ck(vdDayState($rows,'2090-12-15',true)==='clear','Other day clear');ck(vdDayState($rows,'2090-12-14',false)==='unavailable','Non-requestable never green');ck(!vdOverlaps($rows,'2090-12-14 12:00:00','2090-12-14 14:00:00'),'Adjacent period is free');
$h=vaHierarchy([$fixture,$parent],22);ck($h['related']===[22,21],'Parent conflicts checked');
$_GET=['venue_id'=>'22','vd_start'=>'2090-12-14T09:00','vd_end'=>'2090-12-14T13:00','vd_month'=>'2090-12','vd_check'=>'1'];
$html=renderDetail();ck(str_contains($html,'data-vd-request')&&str_contains($html,'venue_request=22')&&str_contains($html,'preferred_start=2090-12-14T09%3A00'),'Clear organiser request carries venue and period');ck(str_contains($html,'80</strong> people')&&str_contains($html,'Projector &amp; &lt;test&gt;'),'Configured capacity and escaped facilities');ck(str_contains($html,'assets/venues/kianbalu-i.webp'),'Detail shows original image');
$booked=true;$html=renderDetail();ck(!str_contains($html,'data-vd-request')&&str_contains($html,'vd-day vd-booked'),'Booked calendar red and no request link');$booked=false;
$blocked=true;$html=renderDetail();ck(!str_contains($html,'data-vd-request')&&str_contains($html,'vd-day vd-blocked')&&!str_contains($html,'PRIVATE REASON'),'Blocked period prevents request and hides private reason');$blocked=false;
$cancelled=true;ck(str_contains(renderDetail(),'data-vd-request'),'Cancelled block does not prevent request');$cancelled=false;
$roles=['admin','organiser'];$html=renderDetail();ck(!str_contains($html,'Request this venue')&&str_contains($html,'Edit venue &amp; facilities')&&str_contains($html,'Create unavailable period'),'Admin sees management only');
$roles=['organiser'];$queryFail=true;$html=renderDetail();ck(!str_contains($html,'data-vd-request')&&str_contains($html,'Availability could not be loaded'),'Query failure fails closed');$queryFail=false;
$_GET=[];ob_start();venueDirectoryView();$html=(string)ob_get_clean();ck(str_contains($html,'ven-card-grid')&&str_contains($html,'assets/venues/kianbalu-i.webp')&&str_contains($html,'View details')&&!str_contains($html,'archive_venue'),'Organiser directory cards read-only');ck(!str_contains($html,'Capacity and record status information')&&!str_contains($html,'Recorded unavailable periods'),'Organiser footer links removed');
$roles=['admin'];ob_start();venueDirectoryView();$html=(string)ob_get_clean();ck(str_contains($html,'archive_venue')&&str_contains($html,'Add venue'),'Admin retains add and archive');
echo "Offline venue redesign tests complete.\n";

ck(venueDirectoryEligible($fixture)&&venueDirectoryEligible(array_replace($fixture,['status'=>'inactive']))&&venueDirectoryEligible(array_replace($fixture,['status'=>'archived'])),'Eligible venue types remain listed regardless of record status');
foreach(['Car Park','VVIP Room','Kinabatangan Foyer','Meranti Cafe'] as $name)ck(!venueDirectoryEligible(array_replace($fixture,['name'=>$name])),'Directory-only space excluded: '.$name);

$roles=['organiser'];$directoryRows=[$fixture,array_replace($fixture,['id'=>31,'name'=>'Mabul','status'=>'inactive']),array_replace($fixture,['id'=>32,'name'=>'Meranti Cafe']),array_replace($fixture,['id'=>33,'name'=>'Car park'])];
$_GET=[];ob_start();venueDirectoryView();$filtered=(string)ob_get_clean();
ck(str_contains($filtered,'Matching venues: 2')&&str_contains($filtered,'Mabul')&&str_contains($filtered,'ven-state-inactive')&&!str_contains($filtered,'Meranti Cafe')&&!str_contains($filtered,'Car park'),'Organiser list excludes non-requestable spaces before counting and retains inactive venues');
