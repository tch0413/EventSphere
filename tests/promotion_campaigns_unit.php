<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function cents(mixed $value):int{
 $value=trim((string)$value);if(!preg_match('/^\d{1,9}(\.\d{1,2})?$/D',$value))throw new DomainException('Invalid amount.');
 [$whole,$fraction]=array_pad(explode('.',$value),2,'');return (int)$whole*100+(int)str_pad($fraction,2,'0');
}
function myr(int $value):string{return number_format($value/100,2,'.','');}
function validatePeriod(string $start,string $end):void{if(strtotime($start)>=strtotime($end))throw new DomainException('Invalid period.');}
function eventAllowed(int $eventId,string $permission='view'):bool{return $eventId===7&&$permission==='operate';}
function scalar(string $sql,array $params=[]):int{
 if(strpos($sql,'booking_deadline')!==false)return 2;
 if(strpos($sql,'information_schema.TABLES')!==false)return 1;
 return 10;
}
function verify(bool $condition,string $message):void{if(!$condition)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
function denied(callable $fn,string $message):void{try{$fn();}catch(DomainException){echo "PASS $message\n";return;}throw new RuntimeException('FAIL '.$message);}
require_once dirname(__DIR__).'/features/Rewards.php';
require_once dirname(__DIR__).'/modules/Booking.php';
if(!defined('APP_TZ'))define('APP_TZ','Asia/Kuching');
date_default_timezone_set(APP_TZ);

$base=[
 'label'=>'Creator Launch','description'=>'Launch offer','code'=>'creator_5','campaign_category'=>'creator',
 'creator_name'=>'Aina Rahman','creator_platform'=>'instagram','type'=>'percentage','value'=>'5','minimum_spend'=>'50.00','maximum_discount'=>'25.00',
 'max_uses'=>'100','per_user_limit'=>'2','starts_at'=>'2026-12-01T00:00','ends_at'=>'2027-01-01T00:00',
 'event_id'=>'7','event_category_id'=>'0','application_mode'=>'manual'
];
$campaign=promotionValidateCampaign($base);
verify($campaign['code']==='CREATOR_5'&&$campaign['campaign_category']==='creator','Campaign code normalization and metadata');
verify($campaign['creator_name']==='Aina Rahman'&&$campaign['creator_platform']==='instagram','Creator identity and optional platform retained');
verify($campaign['minimum_spend']==='50.00'&&$campaign['maximum_discount']==='25.00','MYR thresholds normalized to cents');
verify(bookingPromotionDiscountCents($campaign,10000)===500,'Creator percentage discount calculated');
$capped=array_replace($campaign,['type'=>'percentage','campaign_category'=>'seasonal','value'=>10,'maximum_discount'=>'5.00','minimum_spend'=>'0.00']);
verify(bookingPromotionDiscountCents($capped,10000)===500,'Maximum discount cap is enforced');
$fixed=array_replace($campaign,['type'=>'fixed','value'=>'12.50','campaign_category'=>'other','maximum_discount'=>null,'minimum_spend'=>'10.00']);
verify(bookingPromotionDiscountCents($fixed,5000)===1250,'Fixed RM discount calculated');
denied(fn()=>bookingPromotionDiscountCents($fixed,900),'Minimum eligible spend enforced');
denied(fn()=>bookingPromotionDiscountCents(array_replace($campaign,['value'=>6]),10000),'Creator percentage restricted to 3 to 5%');
denied(fn()=>bookingPromotionDiscountCents(array_replace($campaign,['value'=>11]),10000),'Percentage capped at 10%');
denied(fn()=>bookingPromotionDiscountCents($campaign,0),'No discount for bookings without paid spend');

denied(fn()=>promotionValidateCampaign(array_replace($base,['value'=>'0.5'])),'Below-minimum percentage rejected');
denied(fn()=>promotionValidateCampaign(array_replace($base,['value'=>'6'])),'Creator percentage above 5% rejected at campaign validation');
denied(fn()=>promotionValidateCampaign(array_replace($base,['type'=>'fixed'])),'Creator fixed-amount discount rejected');
denied(fn()=>promotionValidateCampaign(array_replace($base,['creator_name'=>''])),'Creator name is required');
denied(fn()=>promotionValidateCampaign(array_replace($base,['creator_name'=>str_repeat('x',121)])),'Creator name length is bounded');
denied(fn()=>promotionValidateCampaign(array_replace($base,['creator_platform'=>'made_up'])),'Unknown creator platform rejected');
$creatorWithoutPlatform=promotionValidateCampaign(array_replace($base,['creator_platform'=>'']));
verify($creatorWithoutPlatform['creator_platform']===null,'Creator platform remains optional');
$seasonal=promotionValidateCampaign(array_replace($base,['campaign_category'=>'seasonal','creator_name'=>'','creator_platform'=>'']));
verify($seasonal['creator_name']===null&&$seasonal['creator_platform']===null,'Non-creator campaign metadata remains empty');
$custom=promotionValidateCampaign(array_replace($base,['campaign_category'=>'special_campaign','creator_name'=>'','creator_platform'=>'','type'=>'fixed','value'=>'12.50']));
verify($custom['campaign_category']==='special_campaign'&&$custom['type']==='fixed'&&$custom['value']==='12.50','Existing custom fixed-value campaigns remain supported');
$earlyInput=array_replace($base,['label'=>'Early Bird','code'=>'','campaign_category'=>'early_bird','creator_name'=>'','creator_platform'=>'','type'=>'percentage','value'=>'7.5','application_mode'=>'automatic','booking_deadline'=>'2026-12-20T12:00']);
$early=promotionValidateCampaign($earlyInput);
verify($early['campaign_category']==='early_bird'&&$early['code']===null&&$early['application_mode']==='automatic','Early Bird offers are automatic and need no customer code');
verify($early['value']===7.5&&$early['booking_deadline']==='2026-12-20 12:00:00','Early Bird discount and booking deadline are normalized');
denied(fn()=>promotionValidateCampaign(array_replace($earlyInput,['value'=>'4'])),'Early Bird minimum discount is 5%');
denied(fn()=>promotionValidateCampaign(array_replace($earlyInput,['value'=>'11'])),'Early Bird maximum discount is 10%');
denied(fn()=>promotionValidateCampaign(array_replace($earlyInput,['application_mode'=>'manual'])),'Early Bird cannot require manual code entry');
denied(fn()=>promotionValidateCampaign(array_replace($earlyInput,['booking_deadline'=>''])),'Early Bird deadline is required');
denied(fn()=>promotionValidateCampaign(array_replace($earlyInput,['booking_deadline'=>'2026-11-30T12:00'])),'Early Bird deadline must follow the campaign start');
denied(fn()=>promotionValidateCampaign(array_replace($earlyInput,['booking_deadline'=>'2027-01-02T00:00'])),'Early Bird deadline cannot exceed campaign end');
verify(bookingPromotionDiscountCents($early,10000)===750,'Early Bird discount is calculated on eligible paid spend');
denied(fn()=>bookingPromotionDiscountCents(array_replace($early,['value'=>4]),10000),'Early Bird runtime discount range is enforced');
verify(earlyBirdSchemaReady(),'Early Bird readiness requires the mocked schema prerequisites');
denied(fn()=>promotionValidateCampaign(array_replace($base,['max_uses'=>'0'])),'Zero total redemption limit rejected');
denied(fn()=>promotionValidateCampaign(array_replace($base,['per_user_limit'=>'101'])),'Per-customer limit cannot exceed total limit');
denied(fn()=>promotionValidateCampaign(array_replace($base,['starts_at'=>'2027-01-01T00:00'])),'Invalid campaign date range rejected');
denied(fn()=>promotionValidateCampaign(array_replace($base,['code'=>'bad code'])),'Malformed promo code rejected');
denied(fn()=>promotionValidateCampaign(array_replace($base,['campaign_category'=>'made_up'])),'Unknown campaign category rejected');
denied(fn()=>promotionValidateCampaign(array_replace($base,['label'=>str_repeat('x',101)])),'Campaign name respects the existing database column limit');
denied(fn()=>promotionValidateCampaign(array_replace($base,['campaign_category'=>'other','type'=>'fixed','value'=>'100000000'])),'Fixed discount respects the existing database column limit');

$eligible=array_replace($campaign,['active'=>1,'starts_at'=>'2026-12-01 00:00:00','ends_at'=>'2027-01-01 00:00:00']);
verify(promotionRulesEligible($eligible,7,null,5000,strtotime('2026-12-15 12:00:00'),true),'Manual campaign within event, spend and date scope');
verify(!promotionRulesEligible($eligible,8,null,5000,strtotime('2026-12-15 12:00:00')),'Event-specific scope enforced');
verify(!promotionRulesEligible($eligible,7,null,4999,strtotime('2026-12-15 12:00:00')),'Minimum spend enforced during eligibility check');
verify(!promotionRulesEligible(array_replace($eligible,['application_mode'=>'automatic']),7,null,5000,strtotime('2026-12-15 12:00:00'),true),'Automatic campaign rejects manual-code application');
$earlyEligible=array_replace($early,['active'=>1,'starts_at'=>'2026-12-01 00:00:00','ends_at'=>'2027-01-01 00:00:00']);
verify(promotionRulesEligible($earlyEligible,7,null,5000,strtotime('2026-12-20 11:59:59')),'Early Bird offer is eligible before its deadline');
verify(!promotionRulesEligible($earlyEligible,7,null,5000,strtotime('2026-12-20 12:00:00')),'Early Bird offer expires at its booking deadline');
verify(promotionStatus($earlyEligible,strtotime('2026-12-20 12:00:00'))==='expired','Early Bird status reflects its booking deadline');
verify(promotionStatus($eligible,strtotime('2026-11-30 23:59:59'))==='scheduled','Scheduled status boundary');
verify(promotionStatus($eligible,strtotime('2026-12-01 00:00:00'))==='active','Active status start boundary');
verify(promotionStatus($eligible,strtotime('2027-01-01 00:00:00'))==='expired','Expired status end boundary');
verify(promotionStatus(array_replace($eligible,['active'=>0]),strtotime('2026-12-15'))==='deactivated','Deactivated status has priority');
$limited=['max_uses'=>3,'per_user_limit'=>1];
verify(promotionRedemptionAllowed($limited,2,0),'Redemption allowed below global and per-customer limits');
verify(!promotionRedemptionAllowed($limited,3,0),'Global redemption limit enforced');
verify(!promotionRedemptionAllowed($limited,2,1),'Per-customer redemption limit enforced');
verify(promotionCanManage(['event_id'=>7],['roles'=>['organiser']]),'Organizer can manage assigned event campaign');
verify(!promotionCanManage(['event_id'=>8],['roles'=>['organiser']]),'Organizer cannot manage another event campaign');
verify(!promotionCanManage(['event_id'=>null],['roles'=>['organiser']]),'Organizer cannot manage system-wide campaign');
verify(promotionCanManage(['event_id'=>null],['roles'=>['admin']]),'Admin can manage system-wide campaign');
