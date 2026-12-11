<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');

$testLocale='en';
function localeCode():string{return $GLOBALS['testLocale'];}
function tr(string $label):string{return $label;}
function e(mixed $value):string{return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function requireRole(string ...$roles):array{return $GLOBALS['admissionTestUser'];}
function must(bool $condition,string $message='Denied'):void{if(!$condition)throw new DomainException($message);}
function isAdmin():bool{return (bool)$GLOBALS['admissionTestAdmin'];}
function staffPermissions(?array $user=null):array{return $user['permissions']??[];}
function adminTaskEnabled():bool{return false;}
function all(string $sql,array $params=[]):array{
 if(strpos($sql,'SELECT s.id,s.event_id,s.label,s.start_at,e.title')===0)return [];
 if(strpos($sql,'SELECT DISTINCT e.id,e.title FROM events e JOIN event_sessions')===0)return [['id'=>7,'title'=>'Offline event']];
 throw new RuntimeException('Unexpected query in offline test: '.$sql);
}
function csrfInput():string{return '<input type="hidden" name="csrf" value="offline">';}
require_once dirname(__DIR__).'/shared/Checkin.php';

function admissionVerify(bool $condition,string $message):void{
 if(!$condition)throw new RuntimeException('FAIL '.$message);
 echo "PASS $message\n";
}

admissionVerify(checkinDateQuery('2024-02-29')==='2024-02-29','Valid leap-day filter is accepted');
admissionVerify(checkinDateQuery('2026-02-29')===''&&checkinDateQuery(['2026-01-01'])==='','Invalid and non-scalar dates are ignored');
$staff=checkinHistoryCriteria([
 'search'=>'  TK-42  ','event_id'=>'7','session_id'=>'9','staff_id'=>'99',
 'date_from'=>'2026-03-01','date_to'=>'2026-03-04','history_page'=>'3'
],false,8);
admissionVerify($staff['search']==='TK-42'&&$staff['event_id']===7&&$staff['session_id']===9&&$staff['staff_id']===8&&$staff['page']===3,'Staff history criteria force the signed-in staff identity');
[$staffWhere,$staffParams]=checkinHistoryWhere($staff,false,8);
admissionVerify(str_contains($staffWhere,'c.staff_id=?')&&str_contains($staffWhere,'c.checked_in_at>=?')&&str_contains($staffWhere,'c.checked_in_at<?')&&$staffParams[0]===8&&$staffParams[3]==='2026-03-01 00:00:00'&&$staffParams[4]==='2026-03-05 00:00:00','History date and staff filters are parameterized and use an inclusive end date');
$admin=checkinHistoryCriteria([
 'search'=>'ticket','event_id'=>'7','session_id'=>'9','staff_id'=>'11','date_from'=>'2026-03-05',
 'date_to'=>'2026-03-01','history_page'=>['4']
],true,1);
admissionVerify($admin['staff_id']===11&&$admin['date_from']===''&&$admin['date_to']===''&&$admin['page']===1,'Admin filters accept staff selection and discard reversed dates or malformed page values');
[$adminWhere,$adminParams]=checkinHistoryWhere($admin,true,1);
admissionVerify(str_contains($adminWhere,'e.id=?')&&str_contains($adminWhere,'s.id=?')&&str_contains($adminWhere,'CAST(u.full_name AS CHAR)')&&$adminParams===array_merge([11,7,9],array_fill(0,12,'ticket')),'Admin history search and event/session/staff filters stay bound to query parameters');
foreach(['en','ms','zh-CN','zh-TW'] as $locale){
 $GLOBALS['testLocale']=$locale;
 admissionVerify(checkinText('Admission control')!==''&&checkinText('Admission history')!=='','Admission navigation labels are available in '.$locale);
 admissionVerify(checkinText('Scan QR')!==''&&checkinText('Upload QR')!==''&&checkinText('Switch camera')!==''&&checkinText('Reading QR image…')!=='','Scanner controls are localized in '.$locale);
}
$GLOBALS['testLocale']='en';$GLOBALS['admissionTestAdmin']=false;$GLOBALS['admissionTestUser']=['id'=>8,'roles'=>['staff'],'permissions'=>['checkin']];
$_GET=['task'=>'scan'];$_SESSION=[];
ob_start();checkinView();$scanHtml=(string)ob_get_clean();
admissionVerify(str_contains($scanHtml,'name="action" value="checkin_scan"')&&str_contains($scanHtml,'name="action" value="checkin_manual"')&&str_contains($scanHtml,'name="reason"'),'Admission control includes signed QR and justified manual forms');
admissionVerify(str_contains($scanHtml,'id="admission-camera"')&&str_contains($scanHtml,'id="admission-image"')&&str_contains($scanHtml,'name="qr_payload"')&&!str_contains($scanHtml,'name="event_id"')&&!str_contains($scanHtml,'name="session_id"')&&str_contains($scanHtml,'<details class="admission-v2-external">'),'All methods render without event or session selectors; external input is collapsible');
admissionVerify(str_contains($scanHtml,'data-admission-tab="scan"')&&str_contains($scanHtml,'data-admission-tab="upload"')&&str_contains($scanHtml,'data-admission-tab="manual"')&&str_contains($scanHtml,'admission-camera-scanline'),'Scanner renders the three modes and live camera framing');
$GLOBALS['admissionTestAdmin']=true;$GLOBALS['admissionTestUser']=['id'=>1,'roles'=>['admin']];
ob_start();checkinView();$adminHtml=(string)ob_get_clean();
admissionVerify(str_contains($adminHtml,'id="admission-manual-form"')&&!str_contains($adminHtml,'name="event_id"')&&str_contains($adminHtml,'data-admission-delay="1500"')&&str_contains($adminHtml,'data-admission-delay="2000"'),'Admin shares automatic context and loading settings');
$preview=['nonce'=>'test','data'=>['order'=>['event_title'=>'Offline event','booking_ref'=>'DEMO','session_label'=>'Morning','start_at'=>'Now'],'total'=>3,'admitted'=>1,'remaining'=>2,'categories'=>[1=>['name'=>'Standard','ids'=>[1,2],'eligibility'=>'']]]];
ob_start();checkinBookingPreview($preview);$previewHtml=(string)ob_get_clean();
admissionVerify(str_contains($previewHtml,'data-admission-stepper')&&str_contains($previewHtml,'data-admission-delay="1000"')&&!str_contains($previewHtml,'name="eligibility_confirmed"'),'Shared preview includes quantity stepper, confirmation delay and no irrelevant eligibility field');
$preview['data']['categories'][1]['eligibility']='Student ID';
ob_start();checkinBookingPreview($preview);$restrictedHtml=(string)ob_get_clean();
admissionVerify(str_contains($restrictedHtml,'name="eligibility_confirmed"'),'Restricted preview requests eligibility confirmation');
$preview['data']['remaining']=0;
ob_start();checkinBookingPreview($preview);$emptyHtml=(string)ob_get_clean();
admissionVerify(str_contains($emptyHtml,'cancel_booking_preview')&&!str_contains($emptyHtml,'name="booking_confirm"'),'Exhausted pass has a way back and cannot be confirmed');
$source=file_get_contents(dirname(__DIR__).'/shared/Checkin.php');
$duplicateCheck=strpos($source,"must(!\$t['checked_in_at']&&!(bool)scalar('SELECT COUNT(*) FROM checkins WHERE ticket_id=?',[\$ticketId])");
$insert=strpos($source,"q('INSERT INTO checkins(ticket_id,staff_id)",$duplicateCheck?:0);
admissionVerify($duplicateCheck!==false&&$insert!==false&&$insert>$duplicateCheck,'Admission insert remains after the duplicate check');
admissionVerify(str_contains($source,'checkinBookingRows($orderId,$u,null,null)')&&str_contains($source,"(int)\$t['session_id']===(int)\$pending['session']")&&strpos($source,"must(checkinCanAccessTicket(\$u,\$t)")!==false,'Admission derives context and rechecks preview context and staff access');
admissionVerify(strpos($source,'if(!$isManual)must(decodeTicketPayload($payload)===$ticketId')!==false,'Signed QR payload is rechecked after locking the ticket');
admissionVerify(str_contains($source,'LIMIT \'.$perPage.\' OFFSET \'.$offset')&&str_contains($source,"'SELECT COUNT(*)'.\$joins.\$where"),'History uses server-side count and pagination');
$scanner=file_get_contents(dirname(__DIR__).'/assets/admission-control.js');
admissionVerify(str_contains($scanner,'facingMode: { ideal: preferredFacingMode }')&&str_contains($scanner,'track.stop()')&&str_contains($scanner,'window.jsQR')&&str_contains($scanner,'enumerateDevices()'),'Scanner supports mobile rear camera preference, device switching, stream cleanup, and local decoding');
admissionVerify(str_contains($scanner,'admission-camera-retry')&&str_contains($scanner,'pagehide')&&str_contains($scanner,'selected !== "scan"'),'Scanner supports retry and releases camera when leaving its active view');
admissionVerify(is_file(dirname(__DIR__).'/assets/jsqr.min.js')&&filesize(dirname(__DIR__).'/assets/jsqr.min.js')>100000&&is_file(dirname(__DIR__).'/assets/jsqr.LICENSE'),'Local QR decoder and license are present');
echo "TO-05/TO-06 offline admission checks completed.\n";
