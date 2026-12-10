<?php
declare(strict_types=1);
// Isolated in-memory workflow test. No PDO, config, database, or network.
require_once dirname(__DIR__).'/app/domain.php';
require_once dirname(__DIR__).'/features/RefundPolicy.php';
require_once dirname(__DIR__).'/modules/Support.php';
date_default_timezone_set('Asia/Kuala_Lumpur');$_SESSION=['locale'=>'en'];$_GET=[];
function must(bool $ok,string $m='Denied'):void{if(!$ok)throw new DomainException($m);}
function requireLogin():array{return ['id'=>7,'verified_at'=>'yes','roles'=>['customer']];}
function requireVerified():array{return requireLogin();}
function positive(string $key):int{return (int)$_POST[$key];}
function cents(mixed $v):int{return (int)round((float)$v*100);}
function myr(int $v):string{return number_format($v/100,2,'.','');}
function message(string $m,string $type='success'):void{$GLOBALS['flash']=[$m,$type];}
final class Redirected extends RuntimeException{public function __construct(public string $page,public array $params){parent::__construct('redirect');}}
function go(string $page,array $params=[]):never{throw new Redirected($page,$params);}
function db():object{return new class{function lastInsertId():string{return (string)$GLOBALS['lastId'];}};}
function audit(string $action,string $entity,int $id,string $detail=''):void{$GLOBALS['audit'][]=[$action,$id];}
function tx(callable $f):mixed{$state=[$GLOBALS['tickets'],$GLOBALS['cases'],$GLOBALS['audit'],$GLOBALS['lastId']];try{return $f();}catch(Throwable $e){[$GLOBALS['tickets'],$GLOBALS['cases'],$GLOBALS['audit'],$GLOBALS['lastId']]=$state;throw $e;}}
function activeFor(int $ticket,int $exclude=0):array{return array_values(array_filter($GLOBALS['cases'],fn($c)=>$c['ticket_id']===$ticket&&$c['id']!==$exclude&&in_array($c['approval_status'],['pending','approved'],true)));}
function one(string $s,array $p=[]):?array{
 $t=$GLOBALS['tickets'][$p[0]??0]??null;
 if(str_starts_with($s,'SELECT o.id order_id'))return $t?array_intersect_key($t,array_flip(['order_id','user_id','event_id','session_id'])):null;
 if(str_starts_with($s,'SELECT id,status FROM booking_orders'))return ['id'=>$p[0],'status'=>$GLOBALS['orderStatus']??'paid'];
 if(str_starts_with($s,'SELECT id FROM events')||str_starts_with($s,'SELECT id FROM event_sessions'))return ['id'=>$p[0]];
 if(str_starts_with($s,'SELECT t.*,bi.order_id'))return $t;
 if(str_starts_with($s,'SELECT s.*,e.id event_id'))return ['event_id'=>5,'event_status'=>'published','status'=>'scheduled','start_at'=>$GLOBALS['start'],'postponed_at'=>null,'postpone_window_days'=>14];
 if(str_starts_with($s,'SELECT * FROM refund_policy_versions'))return ['id'=>3,'fee_refundable'=>0];
 if(str_starts_with($s,'SELECT id FROM support_cases'))return activeFor((int)$p[0])[0]??null;
 if(str_starts_with($s,'SELECT * FROM support_cases'))return $GLOBALS['cases'][$p[0]]??null;
 if(str_starts_with($s,'SELECT t.*,o.user_id'))return $t;
 throw new RuntimeException('Unknown one '.$s);
}
function scalar(string $s,array $p=[]):mixed{
 if(str_starts_with($s,'SELECT COUNT(*) FROM tickets'))return (int)(($GLOBALS['tickets'][$p[0]]['user_id']??0)===$p[1]);
 if(str_starts_with($s,'SELECT percentage FROM refund_tiers')){foreach([31=>100,16=>50,8=>25,0=>0] as $d=>$r)if($p[1]>=$d*86400)return $r;}
 throw new RuntimeException('Unknown scalar '.$s);
}
function all(string $s,array $p=[]):array{
 if(str_starts_with($s,'SELECT id FROM refund_transactions'))return $GLOBALS['attempts'][$p[0]]??[];
 if(str_starts_with($s,'SELECT id FROM support_cases'))return activeFor((int)$p[0],(int)$p[1]);
 throw new RuntimeException('Unknown all '.$s);
}
function q(string $s,array $p=[]):void{
 if(str_starts_with($s,'INSERT INTO support_cases')){$id=++$GLOBALS['lastId'];[$uid,$event,$ticket,$reason,$amount,$policy]=$p;$GLOBALS['cases'][$id]=['id'=>$id,'user_id'=>$uid,'event_id'=>$event,'ticket_id'=>$ticket,'type'=>'refund','subject'=>'Ticket refund','description'=>$reason,'approval_status'=>'pending','financial_status'=>'pending','status'=>'open','estimate'=>$amount,'policy_id'=>$policy];return;}
 if(str_starts_with($s,"UPDATE tickets SET status='refund_pending'")){$GLOBALS['tickets'][$p[0]]['status']='refund_pending';return;}
 if(str_starts_with($s,"UPDATE support_cases SET subject='Ticket refund (withdrawn)'")){$GLOBALS['cases'][$p[0]]=array_replace($GLOBALS['cases'][$p[0]],['subject'=>'Ticket refund (withdrawn)','approval_status'=>'none','financial_status'=>'none','status'=>'closed']);return;}
 if(str_starts_with($s,"UPDATE tickets SET status='valid'")){$GLOBALS['tickets'][$p[0]]['status']='valid';return;}
 throw new RuntimeException('Unknown write '.$s);
}
function check(bool $ok,string $m):void{if(!$ok)throw new RuntimeException('FAIL '.$m);echo 'PASS '.$m."\n";}
function resetFixture():void{
 $GLOBALS['start']=date('Y-m-d H:i:s',time()+20*86400);$base=['id'=>42,'user_id'=>7,'order_id'=>9,'booking_item_id'=>1,'session_id'=>4,'event_id'=>5,'order_status'=>'paid','event_status'=>'published','session_status'=>'scheduled','start_at'=>$GLOBALS['start'],'status'=>'valid','checked_in_at'=>null,'policy_id'=>3,'paid_amount'=>'100.00','fee_paid'=>'5.00'];
 $GLOBALS['tickets']=[42=>$base,43=>array_replace($base,['id'=>43,'paid_amount'=>'50.00']),44=>array_replace($base,['id'=>44,'order_id'=>10]),45=>array_replace($base,['id'=>45,'user_id'=>8])];$GLOBALS['cases']=[];$GLOBALS['audit']=[];$GLOBALS['lastId']=100;$GLOBALS['attempts']=[];$GLOBALS['flash']=[];
}
function batch(array $ids=['42','43'],array $quotes=[42=>'5000',43=>'2500']):?Redirected{
 $_POST=['action'=>'refund_create','ticket_id'=>'42','refund_batch'=>'1','refund_tickets'=>$ids,'refund_quote'=>$quotes,'refund_reason'=>'wrong_ticket','refund_confirm'=>'1'];try{supportHandle();return null;}catch(Redirected $e){return $e;}
}
resetFixture();$r=batch();check($r?->params===['id'=>101]&&count($cases)===2&&$cases[101]['estimate']==='50.00'&&$cases[102]['estimate']==='25.00'&&$tickets[42]['status']==='refund_pending'&&$tickets[43]['status']==='refund_pending'&&count($audit)===2,'Batch creates two separate correctly calculated requests and holds only selected tickets');
try{batch();throw new RuntimeException('Duplicate accepted');}catch(DomainException){check(count($cases)===2,'Repeated batch has no duplicate writes');}
resetFixture();$r=batch(['42','43'],[42=>'5000',43=>'5000']);check($r?->params===['ticket_id'=>42]&&$flash[1]==='warning'&&count($cases)===0&&$tickets[42]['status']==='valid','Changed quote aborts entire batch and returns to fresh preview');
foreach([['42','44'],['42','45'],['42','999']] as $bad){resetFixture();try{batch($bad,[42=>'5000',44=>'5000',45=>'5000']);throw new RuntimeException('Unauthorized batch accepted');}catch(DomainException){check(count($cases)===0&&$tickets[42]['status']==='valid','Cross-booking, cross-owner or nonexistent ticket aborts all writes');}}
resetFixture();$tickets[43]['checked_in_at']='2026-01-01';try{batch();throw new RuntimeException('Checked-in accepted');}catch(DomainException){check(count($cases)===0&&$tickets[42]['status']==='valid','Ineligible second ticket prevents partial submission');}
resetFixture();batch();$_POST=['action'=>'refund_withdraw','id'=>'101','withdraw_confirm'=>'1'];try{supportHandle();}catch(Redirected $e){check($e->params===['id'=>101],'Withdraw handler returns to same case');}
check(refundIsWithdrawn($cases[101])&&$tickets[42]['status']==='valid'&&$tickets[43]['status']==='refund_pending'&&$cases[101]['estimate']==='50.00'&&end($audit)===['refund_withdrawn',101],'Withdrawal preserves estimate and other ticket, restores only eligible ticket and writes audit');
try{refundWithdraw(101,7);throw new RuntimeException('Duplicate withdrawal accepted');}catch(DomainException){check(count($audit)===3,'Repeat withdrawal rejected without extra write');}
resetFixture();batch();foreach(['cancelled','approved','payout','wrong_owner'] as $mode){$origCases=$cases;$origTickets=$tickets;$attempts=[];if($mode==='cancelled')$tickets[42]['event_status']='cancelled';if($mode==='approved')$cases[101]['approval_status']='approved';if($mode==='payout')$attempts[101]=[['id'=>999]];$before=[$cases,$tickets,$audit];try{refundWithdraw(101,$mode==='wrong_owner'?8:7);throw new RuntimeException('Unsafe withdrawal accepted');}catch(DomainException){check([$cases,$tickets,$audit]===$before,'Withdrawal blocked with no writes: '.$mode);}$cases=$origCases;$tickets=$origTickets;}

function singleRequest(array $extra=[]):?Redirected{
 $_POST=array_replace(['action'=>'refund_create_single','ticket_id'=>'42','refund_quote'=>[42=>'5000'],'refund_reason'=>'wrong_ticket','refund_confirm'=>'1'],$extra);try{supportHandle();return null;}catch(Redirected $e){return $e;}
}
resetFixture();$r=singleRequest();check($r?->params===['id'=>101]&&count($cases)===1&&$cases[101]['ticket_id']===42&&$tickets[42]['status']==='refund_pending'&&$tickets[43]['status']==='valid','Single ticket request affects only clicked ticket');
resetFixture();$r=singleRequest(['refund_quote'=>[42=>'1']]);check($r?->params===['ticket_id'=>42]&&count($cases)===0,'Changed single quote returns to fresh estimate without writes');
foreach([['refund_tickets'=>['42','43']],['refund_batch'=>'1'],['ticket_id'=>'45']] as $bad){resetFixture();try{singleRequest($bad);throw new RuntimeException('Invalid single request accepted');}catch(DomainException){check(count($cases)===0,'Single refund rejects extra ticket selection or wrong owner');}}
resetFixture();$GLOBALS['orderStatus']='pending';try{singleRequest();throw new RuntimeException('Unpaid booking accepted');}catch(DomainException){check(count($cases)===0,'Unpaid booking rejected before refund writes');}unset($GLOBALS['orderStatus']);
