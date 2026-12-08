<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
define('APP_TZ','Asia/Kuching');
date_default_timezone_set(APP_TZ);
$bundleComponents=[];
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function cents(mixed $value):int{
 $value=trim((string)$value);if(!preg_match('/^\d{1,9}(\.\d{1,2})?$/D',$value))throw new DomainException('Invalid amount.');
 [$whole,$fraction]=array_pad(explode('.',$value),2,'');return (int)$whole*100+(int)str_pad($fraction,2,'0');
}
function myr(int $value):string{return number_format($value/100,2,'.','');}
function fixtureDate(int $offset):string{return date('Y-m-d H:i:s',time()+$offset);}
function secret():string{return 'offline-test-secret';}
function scalar(string $sql,array $params=[]):int{
 if(strpos($sql,'TABLE_NAME=\'promotions\'')!==false&&strpos($sql,'booking_deadline')!==false)return 2;
 if(strpos($sql,'TABLE_NAME=\'promotions\'')!==false)return 10;
 if(strpos($sql,'TABLE_NAME=\'event_categories\'')!==false)return 1;
 if(strpos($sql,'TABLE_NAME=\'bundle_offers\'')!==false&&strpos($sql,'IS_NULLABLE')!==false)return 2;
 if(strpos($sql,'TABLE_NAME=\'bundle_offers\'')!==false)return 6;
 if(strpos($sql,'TABLE_NAME=\'bundle_redemptions\'')!==false)return 1;
 if(strpos($sql,'reward_programs')!==false&&strpos($sql,'information_schema')!==false)return 0;
 if(strpos($sql,'reward_ledger')!==false&&strpos($sql,'SUM(points_delta)')!==false)return 1200;
 if(strpos($sql,'promo_redemptions')!==false)return 0;
 return 0;
}
function one(string $sql,array $params=[]):?array{
 if(strpos($sql,'reward_programs')!==false)return ['redeem_myr_per_point'=>'0.01'];
 if(strpos($sql,'FROM promotions WHERE code_hash=?')!==false)return ['id'=>4,'label'=>'Creator code','active'=>1,'campaign_category'=>'creator','creator_name'=>'Test Creator','application_mode'=>'manual','type'=>'percentage','value'=>4,'minimum_spend'=>'0.00','maximum_discount'=>null,'max_uses'=>20,'per_user_limit'=>null,'starts_at'=>fixtureDate(-3600),'ends_at'=>fixtureDate(3600),'event_id'=>7,'event_category_id'=>null];
 return null;
}
function all(string $sql,array $params=[]):array{
 if(strpos($sql,'FROM bundle_components WHERE bundle_id=?')!==false)return $GLOBALS['bundleComponents'];
 if(strpos($sql,'FROM promotions WHERE active=1 AND application_mode=\'automatic\'')!==false){
  return [
   ['id'=>1,'label'=>'Seasonal','active'=>1,'campaign_category'=>'seasonal','application_mode'=>'automatic','type'=>'percentage','value'=>6,'minimum_spend'=>'0.00','maximum_discount'=>null,'max_uses'=>20,'per_user_limit'=>null,'starts_at'=>fixtureDate(-3600),'ends_at'=>fixtureDate(3600),'event_id'=>null,'event_category_id'=>null],
   ['id'=>2,'label'=>'Early Bird','active'=>1,'campaign_category'=>'early_bird','application_mode'=>'automatic','type'=>'percentage','value'=>9,'minimum_spend'=>'0.00','maximum_discount'=>'8.00','max_uses'=>20,'per_user_limit'=>null,'starts_at'=>fixtureDate(-3600),'ends_at'=>fixtureDate(3600),'booking_deadline'=>fixtureDate(1800),'event_id'=>7,'event_category_id'=>null],
  ];
 }
 if(strpos($sql,'FROM bundle_offers b WHERE b.active=1 AND b.discount_percent IS NOT NULL')!==false){
  return [['id'=>3,'name'=>'Group saver','active'=>1,'event_id'=>7,'discount_percent'=>8,'minimum_quantity'=>2,'starts_at'=>fixtureDate(-3600),'ends_at'=>fixtureDate(3600),'max_uses'=>20,'redemption_count'=>0]];
 }
 return [];
}
function verify(bool $condition,string $message):void{if(!$condition)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
require_once dirname(__DIR__).'/features/Rewards.php';
require_once dirname(__DIR__).'/modules/Booking.php';

$order=['event_id'=>7,'session_id'=>4,'subtotal'=>'100.00','fee_total'=>'6.00','discount_source'=>null,'discount_ref'=>null];
$items=[
 ['category_id'=>11,'qty'=>1,'unit_price'=>'50.00','category_type'=>'paid'],
 ['category_id'=>12,'qty'=>1,'unit_price'=>'50.00','category_type'=>'paid'],
];
$candidates=bookingDiscountCandidates($order,$items,42);
$best=bookingBestDiscount($candidates);
verify(count($candidates)===4,'Eligible automatic promotions, Early Bird, bundle and loyalty candidates are compared');
verify($best!==null&&$best['source']==='points'&&$best['discount']===1000,'Recommendation selects the highest actual capped savings');
verify($best['confirmation_required']&&$best['points']===1000,'Loyalty recommendation requires explicit redemption confirmation');
$earlyBird=array_values(array_filter($candidates,fn(array $candidate):bool=>$candidate['source']==='promo'&&$candidate['ref']===2))[0];
verify($earlyBird['discount']===800,'Promotion maximum discount cap is used in the comparison');
$bundle=array_values(array_filter($candidates,fn(array $candidate):bool=>$candidate['source']==='bundle'))[0];
verify($bundle['discount']===800,'Eligible bundle savings are calculated for the same booking');
$withCreator=bookingDiscountCandidates($order,$items,42,'CREATOR42');
$creator=array_values(array_filter($withCreator,fn(array $candidate):bool=>$candidate['ref']===4))[0];
verify(count($withCreator)===5&&$creator['manual_code']&&$creator['discount']===400,'Entered creator code is compared with automatic discounts and caps');

$bundleComponents=[['category_id'=>11,'qty'=>1],['category_id'=>12,'qty'=>1]];
$fixedBundle=['id'=>9,'active'=>1,'price'=>'90.00'];
verify(bookingFixedBundleMatchesItems(9,$items),'Fixed bundle eligibility matches the reserved category quantities');
verify(bookingFixedBundleDiscountCents($fixedBundle,$items,10000)===1000,'Fixed bundle price produces one snapshotted discount');
$bundleComponents[1]['qty']=2;
verify(!bookingFixedBundleMatchesItems(9,$items),'Changed fixed bundle components invalidate payment eligibility');
