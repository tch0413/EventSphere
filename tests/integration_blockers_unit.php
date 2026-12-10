<?php
declare(strict_types=1);
// Offline contracts with synthetic rows. No database or browser.
require_once dirname(__DIR__).'/config.php';
require_once dirname(__DIR__).'/modules/Venue.php';
require_once dirname(__DIR__).'/modules/Session.php';
require_once dirname(__DIR__).'/modules/Booking.php';
require_once dirname(__DIR__).'/modules/Event.php';
function must(bool $v,string $m='Not permitted'):void{if(!$v)throw new DomainException($m);}
function ck(bool $v,string $m):void{if(!$v)throw new RuntimeException('FAIL '.$m);echo "PASS $m\n";}
function rejected(callable $fn,string $m):void{try{$fn();}catch(DomainException){ck(true,$m);return;}throw new RuntimeException('FAIL '.$m);}
$venues=[['id'=>1,'name'=>'Combined hall','code'=>'HALL','parent_id'=>null,'capacity'=>500,'status'=>'active'],['id'=>2,'name'=>'Hall A','code'=>'A','parent_id'=>1,'capacity'=>200,'status'=>'active'],['id'=>3,'name'=>'Hall B','code'=>'B','parent_id'=>1,'capacity'=>200,'status'=>'active']];
$eventFixture=['id'=>5,'venue_id'=>2,'status'=>'published','title'=>'Synthetic'];$sessionFixture=['id'=>9,'event_id'=>5,'venue_id'=>3,'status'=>'postponed','start_at'=>'2088-01-01 10:00:00','end_at'=>'2088-01-01 11:00:00','capacity'=>100,'layout_id'=>null,'setup_minutes'=>0,'teardown_minutes'=>0];
$blockVenue=0;$sessionVenue=0;$account=['id'=>7,'status'=>'active','verified_at'=>'yes','force_password_change'=>0,'current_session_hash'=>hash('sha256','fixture')];$customer=true;$calls=[];
function all(string $sql,array $p=[]):array{global $venues,$calls,$sessionFixture;$calls[]=[$sql,$p];if(str_contains($sql,'FROM venues')){ck(str_contains($sql,'ORDER BY id FOR UPDATE'),'Current hierarchy, ordered mutex');return $venues;}if(str_contains($sql,'FROM event_sessions WHERE event_id=?'))return [$sessionFixture];throw new RuntimeException('Unexpected query: '.$sql);}
function one(string $sql,array $p=[]):?array{global $blockVenue,$sessionVenue,$account,$customer,$calls,$eventFixture,$sessionFixture;$calls[]=[$sql,$p];if(str_contains($sql,'FROM events WHERE id=?'))return $eventFixture;if(str_contains($sql,'FROM event_sessions WHERE id=?'))return $sessionFixture;if(str_contains($sql,'venue_blocks')||str_contains($sql,'event_sessions')){ck(str_ends_with($sql,'FOR UPDATE'),'Current conflict read');$n=substr_count(explode(')',explode('IN (',$sql)[1])[0],'?');$match=in_array(str_contains($sql,'venue_blocks')?$blockVenue:$sessionVenue,array_slice($p,0,$n),true);return $match?['id'=>99]:null;}if(str_contains($sql,'FROM users')){ck(str_ends_with($sql,'FOR UPDATE'),'Account locked before reservation');return $account;}if(str_contains($sql,'FROM user_roles'))return $customer?['user_id'=>7]:null;if(str_contains($sql,'FROM venue_layouts'))return ['venue_id'=>2,'capacity'=>150,'status'=>'active'];throw new RuntimeException('Unexpected query: '.$sql);}
sessionCanonicalVenue(['venue_id'=>2],2);rejected(fn()=>sessionCanonicalVenue(['venue_id'=>2],3),'I01 rejects cross-venue submission');
$blockVenue=1;ck(!venueFree(2,'2088-01-01 10:00:00','2088-01-01 11:00:00'),'I02 child sees parent maintenance');ck(!venueAvailableExcludingEvent(2,'2088-01-01 10:00:00','2088-01-01 11:00:00',15,20,5),'I02 whole-event sees maintenance');
$blockVenue=3;ck(venueFree(2,'2088-01-01 10:00:00','2088-01-01 11:00:00'),'Independent siblings');ck(!venueFree(1,'2088-01-01 10:00:00','2088-01-01 11:00:00'),'Parent sees child maintenance');
$blockVenue=0;$sessionVenue=2;ck(!venueFree(1,'2088-01-01 10:00:00','2088-01-01 11:00:00'),'Parent sees child session');$sessionVenue=0;ck(venueFree(2,'2088-01-01 10:00:00','2088-01-01 11:00:00',9,5),'No conflicts permits allocation');$last=end($calls);ck(str_contains($last[0],'setup_minutes')&&str_contains($last[0],'teardown_minutes')&&str_contains($last[0],'AND id<>?')&&str_contains($last[0],'AND event_id<>?'),'Buffers and exclusions retained');
venueAllocationLimits(2,150,1);rejected(fn()=>venueAllocationLimits(2,151,1),'Layout maximum enforced');$venues[0]['status']='archived';rejected(fn()=>venueAllocationLimits(2,100),'Archived parent rejected');$venues[0]['status']='active';
$_SESSION=['uid'=>7,'login_key'=>'fixture'];bookingLockPurchaser(7);ck(true,'Eligible customer accepted');foreach(['anonymized','inactive'] as $state){$account['status']=$state;rejected(fn()=>bookingLockPurchaser(7),'I03 rejects '.$state.' account');}$account['status']='active';$account['verified_at']=null;bookingLockPurchaser(7);ck(true,'Active unverified purchaser accepted');$account['verified_at']='yes';$account['force_password_change']=1;rejected(fn()=>bookingLockPurchaser(7),'Forced password change rejected');$account['force_password_change']=0;$_SESSION['login_key']='revoked';rejected(fn()=>bookingLockPurchaser(7),'Revoked session rejected');$_SESSION['login_key']='fixture';$customer=false;rejected(fn()=>bookingLockPurchaser(7),'Revoked role rejected');
// Exercise the actual session action handlers with a mutation-failing fixture.
function requireRole(string ...$r):array{return ['id'=>1,'roles'=>['admin']];}
function positive(string $k,int $max=1000000):int{return (int)$_POST[$k];}
function nonnegative(string $k,int $max=1000000):int{return (int)$_POST[$k];}
function req(string $k,int $max=255):string{return (string)$_POST[$k];}
function optional(string $k,int $max=255):string{return (string)($_POST[$k]??'');}
function safeText(string $v,int $min=1,int $max=1000):string{return $v;}
function at(string $k):string{return str_replace('T',' ',$_POST[$k]).':00';}
function validatePeriod(string $a,string $b):void{must($b>$a);}
function tx(callable $fn):mixed{return $fn();}
function q(string $sql,array $p=[]):never{throw new RuntimeException('Unexpected mutation before rejection: '.$sql);}
$base=['id'=>'9','event_id'=>'5','venue_id'=>'2','label'=>'Synthetic','start_at'=>'2088-02-01T10:00','end_at'=>'2088-02-01T11:00','capacity'=>'100','setup_minutes'=>'0','teardown_minutes'=>'0','layout_id'=>'0','reason'=>'Synthetic correction'];
foreach(['session_create'=>['venue_id'=>'3'],'session_update'=>[],'session_state'=>['status'=>'scheduled'],'session_reschedule'=>[],'event_reschedule'=>[]] as $action=>$overrides){
 $_POST=array_replace($base,['action'=>$action],$overrides);
 try{sessionHandle();throw new RuntimeException('Unexpected successful request');}catch(DomainException $e){ck(str_contains($e->getMessage(),'venue assigned'),'I01 actual handler rejects '.$action.' without mutation');}
}
$_POST=[];
$root=dirname(__DIR__);$s=file_get_contents($root.'/modules/Booking.php');$reserve=substr($s,strpos($s,"if(\$a==='reserve')"),strpos($s,"if(\$a==='update_booking')")-strpos($s,"if(\$a==='reserve')"));ck(strpos($reserve,'FOR UPDATE')<strpos($reserve,'bookingLockPurchaser(')&&strpos($reserve,'bookingLockPurchaser(')<strpos($reserve,'INSERT INTO booking_orders'),'Reservation revalidation before hold write');
$close=file_get_contents($root.'/app/uam_phase02.php');ck(str_contains($close,'hold_expires_at>NOW() LIMIT 1 FOR UPDATE'),'Closure checks current holds');
foreach(['modules/Event.php','modules/Booking.php','shared/Export.php','shared/CustomerPortal.php','features/MFA.php'] as $f)ck(!preg_match('/Tickets4You|>T4Y<|active T4Y customer/i',file_get_contents($root.'/'.$f)),'B04 legacy strings removed: '.$f);
ck(str_contains($s,"\$ref='T4Y-'"),'Technical booking prefix retained');ck(is_file($root.'/config/development.lock'),'Development lock retained');echo "Offline helper and source contracts only; actual concurrency unverified.\n";
