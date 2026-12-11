<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
// Exercise the actual POST handler using in-memory database stubs and redirect exceptions.
class AdmissionRedirect extends RuntimeException {}
$staff=['id'=>8,'permissions'=>['checkin']];$actor=$staff;$admin=false;$allowed=true;$writes=[];$checked=false;
$ticket=['id'=>5,'ticket_code'=>'TK-DEMO-5','token_nonce'=>str_repeat('a',32),'event_id'=>7,'session_id'=>9,'status'=>'valid','checked_in_at'=>null,'eligibility'=>'','event_title'=>'Demo event','session_label'=>'Morning','venue_name'=>'Demo hall','ticket_type'=>'Standard','start_at'=>date('Y-m-d H:i:s',time()-60),'end_at'=>date('Y-m-d H:i:s',time()+3600),'session_status'=>'scheduled','event_status'=>'published'];
function secret():string{return 'offline-test-only';}
function must(bool $ok,string $message='Denied'):void{if(!$ok)throw new DomainException($message);}
function isAdmin():bool{return $GLOBALS['admin'];}
function staffPermissions(array $u):array{return $u['permissions']??[];}
function staffOnDuty(int $event,int $session):bool{return $GLOBALS['allowed']&&$event===7&&$session===9;}
function requireRole(string ...$roles):array{return $GLOBALS['actor'];}
function posted(string $action):bool{return ($_POST['action']??'')===$action;}
function req(string $key,int $max):string{return substr(trim((string)($_POST[$key]??'')),0,$max);}
function go(string $page,array $params=[]):never{throw new AdmissionRedirect($page);}
function one(string $sql,array $params=[]):?array{global $ticket;
 if(str_contains($sql,'WHERE ticket_code=?'))return $params===[$ticket['ticket_code']]?['id'=>5]:null;
 if(str_contains($sql,'SELECT id,token_nonce FROM tickets'))return $params===[5]?['id'=>5,'token_nonce'=>$ticket['token_nonce']]:null;
 if(str_contains($sql,'SELECT t.*,o.session_id'))return $params===[5]?$ticket:null;
 throw new RuntimeException('Unexpected query: '.$sql);
}
function scalar(string $sql,array $params=[]):int{return (int)$GLOBALS['checked'];}
function q(string $sql,array $params=[]):void{global $writes,$checked;if(str_starts_with($sql,'INSERT INTO checkins')){if($checked)throw new RuntimeException('Duplicate write');$checked=true;}$writes[]=[$sql,$params];}
function audit(string $action,string $table,int $id,string $note):void{$GLOBALS['writes'][]=[$action,$id];}
function tx(callable $fn):mixed{return $fn();}
require_once dirname(__DIR__).'/app/domain.php';
require_once dirname(__DIR__).'/shared/Checkin.php';
function verify(bool $ok,string $message):void{if(!$ok)throw new RuntimeException('FAIL '.$message);echo 'PASS '.$message.PHP_EOL;}
function submit(array $post):void{$_POST=$post;try{checkinHandle();throw new RuntimeException('Missing redirect');}catch(AdmissionRedirect $e){}}
function preview():array{return $_SESSION['booking_admission_preview']??[];}
function confirm(array $extra=[]):void{submit(['action'=>'checkin_scan','booking_confirm'=>preview()['nonce']??'missing']+$extra);}
function resetAdmission():void{$_SESSION=[];$GLOBALS['writes']=[];$GLOBALS['checked']=false;}
$manual=['action'=>'checkin_manual','ticket_code'=>'TK-DEMO-5','reason'=>'QR image cannot be scanned.','event_id'=>'999','session_id'=>'999'];
resetAdmission();submit($manual);verify(preview()['event']===7&&preview()['session']===9&&$writes===[],'Manual validation derives actual context, ignores posted selectors and does not admit');
verify(!isset(preview()['data']['token_nonce']),'Preview stores only necessary display fields');
confirm();verify($_SESSION['admission_result']['admitted']&&count($writes)===3,'Explicit confirmation records one check-in and audit');
confirm();verify(!$_SESSION['admission_result']['admitted']&&count($writes)===3,'Consumed preview cannot be replayed');
submit($manual);verify(!$_SESSION['admission_result']['admitted']&&preview()===[],'Already admitted manual code cannot create another preview');
resetAdmission();submit(array_replace($manual,['reason'=>'short']));verify(preview()===[]&&$writes===[],'Manual reason remains mandatory');
resetAdmission();$allowed=false;submit($manual);verify(preview()===[]&&$writes===[],'Staff outside assigned shift cannot preview');$allowed=true;
resetAdmission();submit($manual);$allowed=false;confirm();verify(!$_SESSION['admission_result']['admitted']&&$writes===[],'Shift permission is rechecked on confirmation');$allowed=true;
resetAdmission();$ticket['eligibility']='Student ID';submit($manual);confirm();verify(!$_SESSION['admission_result']['admitted']&&$writes===[],'Restricted category cannot be admitted without explicit confirmation');
submit($manual);confirm(['eligibility_confirmed'=>'1']);verify($_SESSION['admission_result']['admitted']&&count($writes)===3,'Confirmed restricted category may be admitted');$ticket['eligibility']='';
resetAdmission();submit($manual);$ticket['status']='refunded';confirm();verify(!$_SESSION['admission_result']['admitted']&&$writes===[],'Refund after preview blocks admission');$ticket['status']='valid';
resetAdmission();submit($manual);$_SESSION['booking_admission_preview']['expires']=time()-1;confirm();verify(!$_SESSION['admission_result']['admitted']&&$writes===[],'Expired preview rejected');
resetAdmission();$payload=ticketPayload($ticket);submit(['action'=>'checkin_scan','qr_payload'=>$payload]);verify(preview()['kind']==='ticket'&&$writes===[],'Legacy signed QR also requires preview');$ticket['token_nonce']=str_repeat('b',32);confirm();verify(!$_SESSION['admission_result']['admitted']&&$writes===[],'Superseded signed QR rejected on confirmation');
resetAdmission();$actor=['id'=>1];$admin=true;$allowed=false;submit($manual);verify(preview()['staff']===1&&$writes===[],'Admin can preview without assigned staff shift');confirm();verify($_SESSION['admission_result']['admitted'],'Admin uses same confirmation path');
resetAdmission();submit($manual);$ticket['event_status']='cancelled';confirm();verify(!$_SESSION['admission_result']['admitted']&&$writes===[],'Admin cannot admit cancelled event');
echo 'Individual admission handler tests complete (offline stubs).'.PHP_EOL;
