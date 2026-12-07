<?php
declare(strict_types=1);

function rewardsSchemaReady(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 $count=(int)scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='reward_programs' AND COLUMN_NAME='points_expiry_days') OR (TABLE_NAME='reward_ledger' AND COLUMN_NAME IN ('expires_at','source_ledger_id','reverses_ledger_id')))");
 return $ready=$count===4;
}

function rewardsCurrentTimestamp(): string {
 $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
 return (new DateTimeImmutable('now',$timezone))->format('Y-m-d H:i:s');
}

function rewardsExpiryExpired(string $expiresAt,?DateTimeImmutable $now=null): bool {
 $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
 $expiry=new DateTimeImmutable($expiresAt,$timezone);
 $instant=$now?$now->setTimezone($timezone):new DateTimeImmutable('now',$timezone);
 return $expiry<=$instant;
}

function rewardsBalance(int $userId): int {
 if($userId<1)return 0;
 $expiryReady=rewardsSchemaReady();
 $sql=$expiryReady
  ?'SELECT COALESCE(SUM(points_delta),0) FROM reward_ledger WHERE user_id=? AND (expires_at IS NULL OR expires_at>?)'
  :'SELECT COALESCE(SUM(points_delta),0) FROM reward_ledger WHERE user_id=?';
 return max(0,(int)scalar($sql,$expiryReady?[$userId,rewardsCurrentTimestamp()]:[$userId]));
}

function rewardsAvailableLots(int $userId): array {
 if(!rewardsSchemaReady())return [];
 $now=rewardsCurrentTimestamp();
 return all("SELECT e.id,e.expires_at,e.points_delta+COALESCE(SUM(l.points_delta),0) available_points
  FROM reward_ledger e LEFT JOIN reward_ledger l ON l.source_ledger_id=e.id AND l.user_id=e.user_id
  WHERE e.user_id=? AND e.entry_type='earn' AND e.points_delta>0
   AND (e.expires_at IS NULL OR e.expires_at>?)
  GROUP BY e.id,e.expires_at,e.points_delta,e.created_at
  HAVING e.points_delta+COALESCE(SUM(l.points_delta),0)>0
  ORDER BY e.expires_at IS NULL,e.expires_at,e.created_at,e.id",[$userId,$now]);
}

function rewardsAllocatePoints(array $lots,int $points,int $totalBalance): array {
 must($points>0&&$totalBalance>=$points,'Insufficient loyalty points.');
 $availableTotal=0;
 foreach($lots as $lot)$availableTotal+=max(0,(int)($lot['available_points']??0));
 $remaining=$points;$allocations=[];
 foreach($lots as $lot){
  $available=max(0,(int)($lot['available_points']??0));
  if(!$available||!$remaining)continue;
  $take=min($available,$remaining);
  $allocations[]=['points'=>$take,'source_ledger_id'=>(int)$lot['id'],'expires_at'=>$lot['expires_at']??null];
  $remaining-=$take;
 }
 $legacy=max(0,$totalBalance-$availableTotal);
 if($remaining>0&&$legacy>=$remaining){
  $allocations[]=['points'=>$remaining,'source_ledger_id'=>null,'expires_at'=>null];
  $remaining=0;
 }
 must($remaining===0,'Insufficient loyalty points.');
 return $allocations;
}

function rewardsWriteLedgerEntry(int $userId,?int $orderId,int $points,string $type,string $referenceKey,?string $expiresAt=null,?int $sourceLedgerId=null,?int $reversesLedgerId=null): void {
 if(rewardsSchemaReady()){
  q('INSERT INTO reward_ledger(user_id,order_id,points_delta,entry_type,reference_key,expires_at,source_ledger_id,reverses_ledger_id) VALUES(?,?,?,?,?,?,?,?)',[$userId,$orderId,$points,$type,$referenceKey,$expiresAt,$sourceLedgerId,$reversesLedgerId]);
  return;
 }
 q('INSERT INTO reward_ledger(user_id,order_id,points_delta,entry_type,reference_key) VALUES(?,?,?,?,?)',[$userId,$orderId,$points,$type,$referenceKey]);
}

function rewardsRecordDebit(int $userId,int $points,?int $orderId,string $type,string $referencePrefix,bool $allowPartial=false,?array $sourceLedgerIds=null): int {
 must($points>0,'Invalid loyalty point debit.');
 $balance=rewardsBalance($userId);
 $lots=null;$allocationBalance=$balance;
 if(rewardsSchemaReady()&&$sourceLedgerIds!==null){
  $sourceSet=array_fill_keys(array_map('intval',$sourceLedgerIds),true);
  $lots=array_values(array_filter(rewardsAvailableLots($userId),static fn(array $lot):bool=>isset($sourceSet[(int)$lot['id']])));
  $allocationBalance=0;foreach($lots as $lot)$allocationBalance+=max(0,(int)$lot['available_points']);
  $allocationBalance=min($allocationBalance,$balance);
 }
 if($allowPartial)$points=min($points,$allocationBalance);
 else must($allocationBalance>=$points,'Insufficient loyalty points.');
 if($points===0)return 0;
 if(!rewardsSchemaReady()){
  rewardsWriteLedgerEntry($userId,$orderId,-$points,$type,$referencePrefix);
  return $points;
 }
 $allocations=rewardsAllocatePoints($lots??rewardsAvailableLots($userId),$points,$allocationBalance);
 foreach($allocations as $index=>$allocation){
  rewardsWriteLedgerEntry($userId,$orderId,-$allocation['points'],$type,$referencePrefix.'-'.$index,$allocation['expires_at'],$allocation['source_ledger_id']);
 }
 return $points;
}

function rewardsExpiryAt(int $days,?DateTimeImmutable $now=null): ?string {
 must($days>=0&&$days<=3650,'Expiry period must be between 0 and 3650 days.');
 if($days===0)return null;
 $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
 $instant=$now?$now->setTimezone($timezone):new DateTimeImmutable('now',$timezone);
 return $instant->modify('+'.$days.' days')->format('Y-m-d H:i:s');
}

function rewardEarnedPoints(int $paidAmountCents,float $pointsPerMyr): int {
 must($pointsPerMyr>=0&&is_finite($pointsPerMyr),'Invalid earning rate.');
 if($paidAmountCents<=0||$pointsPerMyr===0.0)return 0;
 return (int)floor($paidAmountCents*$pointsPerMyr/100);
}

function rewardPointsDiscountCents(int $points,float $myrPerPoint,?int $eligibleSpendCents=null): int {
 must($points>0&&$myrPerPoint>0&&is_finite($myrPerPoint),'Invalid points redemption rate.');
 $discount=(int)round($points*$myrPerPoint*100,0,PHP_ROUND_HALF_UP);
 if($eligibleSpendCents!==null)must($eligibleSpendCents>0&&$discount<=intdiv($eligibleSpendCents,10),'Loyalty point redemption cannot exceed 10% of the ticket subtotal.');
 return $discount;
}

function rewardRefundTargetPoints(int $earnedPoints,int $refundedPaidCents,int $totalPaidCents,int $alreadyReversed=0): int {
 if($earnedPoints<=0||$refundedPaidCents<=0||$totalPaidCents<=0)return 0;
 $target=min($earnedPoints,(int)round($earnedPoints*min($refundedPaidCents,$totalPaidCents)/$totalPaidCents,0,PHP_ROUND_HALF_UP));
 return max(0,$target-max(0,$alreadyReversed));
}

function rewardRestoreTargetPoints(int $redeemedPoints,int $refundedDiscountCents,int $totalDiscountCents,int $alreadyRestored=0): int {
 if($redeemedPoints<=0||$refundedDiscountCents<=0||$totalDiscountCents<=0)return 0;
 $target=min($redeemedPoints,(int)round($redeemedPoints*min($refundedDiscountCents,$totalDiscountCents)/$totalDiscountCents,0,PHP_ROUND_HALF_UP));
 return max(0,$target-max(0,$alreadyRestored));
}

function rewardRestorationAllocations(array $redemptions,int $refundedDiscountCents,int $totalDiscountCents,array $alreadyByRedemption=[]): array {
 $redeemed=0;$alreadyTotal=0;
 foreach($redemptions as $redemption){
  $id=(int)$redemption['id'];$redeemed+=abs((int)$redemption['points_delta']);$alreadyTotal+=max(0,(int)($alreadyByRedemption[$id]??0));
 }
 $remaining=rewardRestoreTargetPoints($redeemed,$refundedDiscountCents,$totalDiscountCents,$alreadyTotal);
 $allocations=[];
 foreach($redemptions as $redemption){
  $id=(int)$redemption['id'];$available=max(0,abs((int)$redemption['points_delta'])-max(0,(int)($alreadyByRedemption[$id]??0)));
  $restore=min($available,$remaining);
  if($restore>0){$allocations[$id]=$restore;$remaining-=$restore;}
  if($remaining===0)break;
 }
 must($remaining===0,'Could not allocate proportional loyalty point restoration.');
 return $allocations;
}
