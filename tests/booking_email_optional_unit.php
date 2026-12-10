<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/app/auth.php';
$fixture=['id'=>7,'status'=>'active','verified_at'=>null,'force_password_change'=>0,'current_session_hash'=>hash('sha256','fixture')];
$roles=['customer'];
function one(string $sql,array $params=[]):?array{return $GLOBALS['fixture'];}
function all(string $sql,array $params=[]):array{return array_map(fn($r)=>['role'=>$r],$GLOBALS['roles']);}
function message(string $text,string $level=''):void{}
function go(string $page,array $params=[]):never{throw new DomainException($page.':'.json_encode($params));}
function expectBookingReturn(string $page,array $params):void{
 $_SESSION=['uid'=>7,'login_key'=>'fixture','login_portal'=>'customer','booking_return'=>['event_id'=>42,'expires'=>time()+60]];
 try{afterUnifiedLogin();}catch(DomainException $e){if($e->getMessage()===$page.':'.json_encode($params))return;throw $e;}
 throw new RuntimeException('Expected redirect');
}
expectBookingReturn('booking',['event_id'=>42]);
if(isset($_SESSION['booking_return']))throw new RuntimeException('Booking return was not consumed');
echo "PASS Unverified customer returns directly to booking after successful sign-in.\n";
$fixture['force_password_change']=1;expectBookingReturn('account',['tab'=>'security']);
echo "PASS Mandatory password change still takes priority.\n";
$fixture['force_password_change']=0;$roles=['organiser'];expectBookingReturn('dashboard',[]);
echo "PASS Non-customer cannot enter customer booking from the return route.\n";
