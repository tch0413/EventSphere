<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
if(!defined('APP_TZ'))define('APP_TZ','Asia/Kuching');
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function verify(bool $ok,string $message):void{if(!$ok)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
function denied(callable $fn,string $message):void{try{$fn();}catch(DomainException){echo "PASS $message\n";return;}throw new RuntimeException('FAIL '.$message);}
require_once dirname(__DIR__).'/features/RewardLedger.php';

$now=new DateTimeImmutable('2026-12-01 10:00:00',new DateTimeZone('Asia/Kuching'));
verify(rewardsExpiryAt(0,$now)===null,'Zero expiry period means points never expire');
verify(rewardsExpiryAt(30,$now)==='2026-12-31 10:00:00','Expiry uses the configured local calendar period');
verify(rewardsExpiryExpired('2026-12-01 10:00:00',$now),'Expiry timestamp is inclusive at the configured local instant');
verify(!rewardsExpiryExpired('2026-12-01 10:00:01',$now),'Points remain available until their expiry instant');
denied(fn()=>rewardsExpiryAt(3651,$now),'Expiry period is bounded');
verify(rewardEarnedPoints(1599,1.25)===19,'Earned points use actual paid cents and floor fractional points');
verify(rewardEarnedPoints(0,10)===0,'Free bookings do not earn points');
verify(rewardPointsDiscountCents(250,0.015)===375,'Redemption rate converts points to rounded cents');
verify(rewardPointsDiscountCents(100,0.01,1000)===100,'Loyalty discount may use the full standard 10% limit');
denied(fn()=>rewardPointsDiscountCents(101,0.01,1000),'Loyalty discount cannot exceed the standard 10% limit');

$allocations=rewardsAllocatePoints([
 ['id'=>1,'available_points'=>20,'expires_at'=>'2027-01-01 00:00:00'],
 ['id'=>2,'available_points'=>30,'expires_at'=>'2027-06-01 00:00:00']
],75,75);
verify(array_column($allocations,'points')===[20,30,25],'Redemption allocates earliest-expiring points before non-expiring legacy points');
verify($allocations[0]['source_ledger_id']===1&&$allocations[1]['source_ledger_id']===2&&$allocations[2]['source_ledger_id']===null,'Redemption allocations retain their source earning entries');
denied(fn()=>rewardsAllocatePoints([],2,1),'Redemption allocation rejects insufficient available balance');

$first=rewardRefundTargetPoints(10,100,300);
$second=rewardRefundTargetPoints(10,200,300,$first);
$last=rewardRefundTargetPoints(10,300,300,$first+$second);
verify([$first,$second,$last]===[3,4,3],'Cumulative proportional refund reversals restore exact earned points');
$first=rewardRestoreTargetPoints(5,100,300);
$second=rewardRestoreTargetPoints(5,200,300,$first);
$last=rewardRestoreTargetPoints(5,300,300,$first+$second);
verify([$first,$second,$last]===[2,1,2],'Cumulative proportional refunds restore exact redeemed points');
verify(rewardRestorationAllocations([['id'=>1,'points_delta'=>-1],['id'=>2,'points_delta'=>-1]],100,200)=== [1=>1],'Restoration rounds against the whole redemption rather than each ledger row');
verify(rewardRestorationAllocations([['id'=>1,'points_delta'=>-1],['id'=>2,'points_delta'=>-1]],200,200,[1=>1])=== [2=>1],'Restoration resumes proportionally across source-linked debit rows');
verify(rewardRefundTargetPoints(10,300,300,10)===0,'Refund reversals are capped at the original earning');
verify(rewardRestoreTargetPoints(5,300,300,5)===0,'Redemption restoration is capped at original points spent');
