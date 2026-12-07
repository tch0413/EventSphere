<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
if(!defined('APP_TZ'))define('APP_TZ','Asia/Kuching');
$offerRows=[];
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function verify(bool $ok,string $message):void{if(!$ok)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
function denied(callable $fn,string $message):void{try{$fn();}catch(DomainException){echo "PASS $message\n";return;}throw new RuntimeException('FAIL '.$message);}
function scalar(string $sql,array $params=[]):mixed{
 if(str_contains($sql,'information_schema.COLUMNS')&&str_contains($sql,'IS_NULLABLE'))return 2;
 if(str_contains($sql,'information_schema.COLUMNS'))return 6;
 if(str_contains($sql,'information_schema.TABLES'))return 1;
 return 0;
}
function one(string $sql,array $params=[]):?array{return str_contains($sql,'FROM events WHERE id=?')&&($params[0]??0)==7?['id'=>7]:null;}
function all(string $sql,array $params=[]):array{global $offerRows;return str_contains($sql,'FROM bundle_offers')?$offerRows:[];}
function eventAllowed(int $id,string $permission='operate'):bool{return $id===7&&$permission==='operate';}
require_once dirname(__DIR__).'/features/BundleOffers.php';

verify(bundleOfferSchemaReady(),'Percentage offers enable only when all required schema elements exist');
$now=strtotime('2026-01-15 12:00:00');
$offer=['id'=>1,'active'=>1,'event_id'=>7,'discount_percent'=>'5.00','minimum_quantity'=>3,'max_uses'=>10,'starts_at'=>'2026-01-01 00:00:00','ends_at'=>'2026-02-01 00:00:00'];
verify(bundleOfferEligible($offer,7,3,100000,$now,9),'Offer is eligible at its event, quantity, date and usage boundaries');
verify(!bundleOfferEligible($offer,8,3,100000,$now,0),'Event-scoped offer excludes other events');
verify(!bundleOfferEligible($offer,7,2,100000,$now,0),'Minimum paid ticket quantity is enforced');
verify(!bundleOfferEligible($offer,7,3,100000,$now,10),'Total redemption limit is enforced');
verify(!bundleOfferEligible($offer,7,3,100000,strtotime('2026-02-01 00:00:00'),0),'Offer end time is exclusive');
verify(bundleOfferDiscountCents($offer,100000)===5000,'Percentage savings are calculated in cents');

$valid=['name'=>'Family Event Bundle','discount_percent'=>'8.00','minimum_quantity'=>'4','max_uses'=>'25','starts_at'=>'2026-02-01T10:00','ends_at'=>'2026-03-01T10:00','event_id'=>'7'];
$normalized=bundleOfferValidate($valid);
verify($normalized['discount_percent']===8.0&&$normalized['minimum_quantity']===4&&$normalized['event_id']===7,'Offer inputs normalize to the validated percentage, quantity and event');
$global=bundleOfferValidate(array_replace($valid,['event_id'=>'0']));
verify($global['event_id']===null,'Admin global event scope is represented explicitly');
denied(fn()=>bundleOfferValidate(array_replace($valid,['discount_percent'=>'8.01'])),'Percentage above 8% is rejected');
denied(fn()=>bundleOfferValidate(array_replace($valid,['minimum_quantity'=>'1'])),'Bundle quantity below two is rejected');
denied(fn()=>bundleOfferValidate(array_replace($valid,['ends_at'=>'2026-01-01T10:00'])),'Invalid offer date range is rejected');

$organizer=['id'=>9,'roles'=>['organiser']];$admin=['id'=>1,'roles'=>['admin']];
verify(bundleOfferCanManage($offer,$organizer),'Organizer can manage an offer for an assigned event');
verify(!bundleOfferCanManage(array_replace($offer,['event_id'=>8]),$organizer),'Organizer cannot manage another event offer');
verify(bundleOfferCanManage(array_replace($offer,['event_id'=>null]),$admin),'Admin can manage global offers');
bundleOfferValidateScope($normalized,$organizer);
denied(fn()=>bundleOfferValidateScope(array_replace($normalized,['event_id'=>8]),$organizer),'Organizer offer creation rejects an unassigned event');

$offerRows=[
 array_replace($offer,['id'=>2,'event_id'=>null,'discount_percent'=>'5.00','minimum_quantity'=>2,'redemption_count'=>0]),
 array_replace($offer,['id'=>3,'discount_percent'=>'8.00','minimum_quantity'=>4,'max_uses'=>1,'redemption_count'=>1])
];
[$best,$discount]=bundleAutomaticOffer(7,4,100000,$now);
verify((int)$best['id']===2&&$discount===5000,'Automatic selection skips exhausted offers and chooses the best available saving');
$offerRows[1]['redemption_count']=0;
[$best,$discount]=bundleAutomaticOffer(7,4,100000,$now);
verify((int)$best['id']===3&&$discount===8000,'Automatic selection applies the highest eligible percentage offer');
[$best,$discount]=bundleAutomaticOffer(7,1,100000,$now);
verify($best===null&&$discount===0,'Single-ticket bookings do not receive group bundle discounts');
