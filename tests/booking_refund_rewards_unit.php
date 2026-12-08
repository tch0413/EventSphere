<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
if(!defined('APP_TZ'))define('APP_TZ','Asia/Kuching');

$GLOBALS['refundRows']=[['amount'=>'40.00']];
$GLOBALS['ledgerRows']=[];
$GLOBALS['caseRefundRows']=[];
$GLOBALS['duplicateRefundRows']=[];
$GLOBALS['ticketFixture']=['id'=>42,'status'=>'refund_pending'];
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function cents(mixed $value):int{
 $value=trim((string)$value);if(!preg_match('/^\d{1,9}(\.\d{1,2})?$/D',$value))throw new DomainException('Invalid amount.');
 [$whole,$fraction]=array_pad(explode('.',$value),2,'');return (int)$whole*100+(int)str_pad($fraction,2,'0');
}
function myr(int $value):string{return number_format($value/100,2,'.','');}
function token(int $length):string{return str_repeat('a',$length);}
function scalar(string $sql,array $params=[]):int{
 if(strpos($sql,'information_schema.COLUMNS')!==false)return 0;
 if(strpos($sql,"entry_type='refund_reversal'")!==false){$sum=0;foreach($GLOBALS['ledgerRows'] as $row)if($row['type']==='refund_reversal')$sum+=$row['points'];return $sum;}
 if(strpos($sql,"entry_type='redeem_restore'")!==false){$sum=0;foreach($GLOBALS['ledgerRows'] as $row)if($row['type']==='redeem_restore')$sum+=$row['points'];return $sum;}
 if(strpos($sql,'WHERE reverses_ledger_id=?')!==false)return 0;
 if(strpos($sql,'WHERE user_id=?')!==false)return 1000;
 return 0;
}
function one(string $sql,array $params=[]):?array{
 if(strpos($sql,'FROM users WHERE id=? FOR UPDATE')!==false)return ['id'=>$params[0]];
 if(strpos($sql,'FROM tickets WHERE id=? FOR UPDATE')!==false)return $GLOBALS['ticketFixture'];
 if(strpos($sql,"FROM refund_transactions WHERE ticket_id=? AND status='completed'")!==false)return $GLOBALS['duplicateRefundRows'][0]??null;
 return null;
}
function all(string $sql,array $params=[]):array{
 if(strpos($sql,'FROM refund_transactions rt JOIN tickets')!==false)return $GLOBALS['refundRows'];
 if(strpos($sql,"entry_type='earn'")!==false)return [['id'=>5,'points_delta'=>100]];
 if(strpos($sql,"entry_type='redeem'")!==false)return [['id'=>8,'points_delta'=>-200]];
 if(strpos($sql,'FROM refund_transactions WHERE case_id=?')!==false)return $GLOBALS['caseRefundRows'];
 return [];
}
function q(string $sql,array $params=[]):void{
 if(strpos($sql,'INSERT INTO reward_ledger')===false)throw new RuntimeException('Unexpected write: '.$sql);
 $GLOBALS['ledgerRows'][]=['points'=>(int)$params[2],'type'=>(string)$params[3]];
}
function verify(bool $condition,string $message):void{if(!$condition)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
require_once dirname(__DIR__).'/modules/Booking.php';

$order=['id'=>9,'user_id'=>7,'grand_total'=>'80.00','discount_total'=>'20.00','discount_source'=>'points'];
bookingRefundRewardEntries($order,42);
$first=$GLOBALS['ledgerRows'];
verify(count($first)===2&&$first[0]===['points'=>-50,'type'=>'refund_reversal'],'Earned points reverse in proportion to the actual completed refund amount');
verify($first[1]===['points'=>100,'type'=>'redeem_restore'],'Redeemed points restore in proportion to actual paid value, not ticket discount allocation');
bookingRefundRewardEntries($order,42);
verify(count($GLOBALS['ledgerRows'])===2,'Repeated reward adjustment does not duplicate reversals or restorations');

$GLOBALS['caseRefundRows']=[['id'=>90,'status'=>'failed']];
$GLOBALS['duplicateRefundRows']=[['id'=>91,'status'=>'completed']];
$GLOBALS['writesBefore']=count($GLOBALS['ledgerRows']);
try{
 bookingRefundSettlement(['id'=>11,'type'=>'refund','approval_status'=>'approved','financial_status'=>'needs_action','ticket_id'=>42,'estimate'=>'40.00'],'success');
 throw new RuntimeException('FAIL duplicate completed refund was accepted');
}catch(DomainException){verify(count($GLOBALS['ledgerRows'])===$GLOBALS['writesBefore'],'Completed refund on the same ticket blocks a duplicate settlement');}
