<?php
declare(strict_types=1);

function bundleOfferSchemaReady(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 $columns=(int)scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bundle_offers' AND COLUMN_NAME IN ('event_id','discount_percent','minimum_quantity','starts_at','ends_at','max_uses')");
 $nullable=(int)scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bundle_offers' AND COLUMN_NAME IN ('session_id','price') AND IS_NULLABLE='YES'");
 $redemptions=(int)scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='bundle_redemptions'");
 return $ready=$columns===6&&$nullable===2&&$redemptions===1;
}

function bundleOfferDate(string $value,string $field): string {
 $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
 $date=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,$timezone);
 $errors=DateTimeImmutable::getLastErrors();
 if(!$date||($errors!==false&&($errors['warning_count']||$errors['error_count']))||$date->format('Y-m-d\TH:i')!==$value)throw new DomainException("Invalid bundle $field date/time.");
 return $date->format('Y-m-d H:i:s');
}

function bundleOfferInteger(mixed $value,string $field,int $min,int $max): int {
 if((!is_string($value)&&!is_int($value))||!preg_match('/^\d+$/D',trim((string)$value)))throw new DomainException("Invalid bundle $field.");
 $number=(int)$value;must($number>=$min&&$number<=$max,"Invalid bundle $field.");
 return $number;
}

function bundleOfferString(mixed $value,string $field): string {
 if(!is_string($value)&&!is_int($value)&&!is_float($value))throw new DomainException("Invalid bundle $field.");
 return trim((string)$value);
}

function bundleOfferValidate(array $input): array {
 $name=bundleOfferString($input['name']??null,'name');
 $length=function_exists('mb_strlen')?mb_strlen($name,'UTF-8'):preg_match_all('/./us',$name);
 must($name!==''&&$length!==false&&$length<=120,'Bundle name must be 1–120 characters.');
 $percentRaw=bundleOfferString($input['discount_percent']??null,'discount percentage');
 must(preg_match('/^\d{1,2}(\.\d{1,2})?$/D',$percentRaw)===1,'Bundle discount must be between 3% and 8%.');
 $percent=(float)$percentRaw;must($percent>=3&&$percent<=8,'Bundle discount must be between 3% and 8%.');
 $minimum=bundleOfferInteger($input['minimum_quantity']??null,'minimum quantity',2,100);
 $maxUses=bundleOfferInteger($input['max_uses']??null,'redemption limit',1,1000000);
 $starts=bundleOfferDate(bundleOfferString($input['starts_at']??null,'start'),'start');
 $ends=bundleOfferDate(bundleOfferString($input['ends_at']??null,'end'),'end');
 $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
 must(new DateTimeImmutable($starts,$timezone)<new DateTimeImmutable($ends,$timezone),'Bundle end must be after its start.');
 $eventRaw=bundleOfferString($input['event_id']??'','event');
 $eventId=$eventRaw===''||$eventRaw==='0'?null:bundleOfferInteger($eventRaw,'event',1,PHP_INT_MAX);
 return ['name'=>$name,'discount_percent'=>$percent,'minimum_quantity'=>$minimum,'max_uses'=>$maxUses,'starts_at'=>$starts,'ends_at'=>$ends,'event_id'=>$eventId];
}

function bundleOfferCanManage(array $offer,array $user): bool {
 if(in_array('admin',$user['roles']??[],true))return true;
 return in_array('organiser',$user['roles']??[],true)&&!empty($offer['event_id'])&&eventAllowed((int)$offer['event_id'],'operate');
}

function bundleOfferValidateScope(array $offer,array $user): void {
 if($offer['event_id']!==null)must((bool)one('SELECT id FROM events WHERE id=?',[$offer['event_id']]),'Choose an existing event.');
 if(!in_array('admin',$user['roles']??[],true)){
  must($offer['event_id']!==null,'Organizers must select one of their own events.');
  must(eventAllowed((int)$offer['event_id'],'operate'),'Organizers can manage bundle offers only for their own events.');
 }
}

function bundleOfferEligible(array $offer,int $eventId,int $paidQuantity,int $paidSubtotal,int $now,?int $used=null): bool {
 if(!(int)($offer['active']??0)||$paidQuantity<(int)($offer['minimum_quantity']??0)||$paidSubtotal<=0)return false;
 if(!empty($offer['event_id'])&&(int)$offer['event_id']!==$eventId)return false;
 $percent=(float)($offer['discount_percent']??0);
 if($percent<3||$percent>8)return false;
 $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
 $starts=new DateTimeImmutable((string)($offer['starts_at']??''),$timezone);
 $ends=new DateTimeImmutable((string)($offer['ends_at']??''),$timezone);
 $instant=(new DateTimeImmutable('@'.$now))->setTimezone($timezone);
 if($instant<$starts||$instant>=$ends)return false;
 if($used!==null&&$used>=(int)($offer['max_uses']??0))return false;
 return true;
}

function bundleOfferDiscountCents(array $offer,int $paidSubtotal): int {
 $percent=(float)($offer['discount_percent']??0);
 must($percent>=3&&$percent<=8&&$paidSubtotal>0,'Invalid eligible bundle offer.');
 return min(intdiv($paidSubtotal,10),(int)round($paidSubtotal*$percent/100,0,PHP_ROUND_HALF_UP));
}

function bundleAutomaticOffer(int $eventId,int $paidQuantity,int $paidSubtotal,int $now): array {
 if(!bundleOfferSchemaReady()||$paidQuantity<2||$paidSubtotal<=0)return [null,0];
 $offers=all("SELECT b.*,(SELECT COUNT(*) FROM bundle_redemptions r WHERE r.bundle_offer_id=b.id) redemption_count FROM bundle_offers b WHERE b.active=1 AND b.discount_percent IS NOT NULL AND (b.event_id IS NULL OR b.event_id=?) ORDER BY b.id",[$eventId]);
 $best=null;$bestDiscount=0;
 foreach($offers as $offer){
  if(!bundleOfferEligible($offer,$eventId,$paidQuantity,$paidSubtotal,$now,(int)$offer['redemption_count']))continue;
  $discount=bundleOfferDiscountCents($offer,$paidSubtotal);
  if($discount>$bestDiscount){$best=$offer;$bestDiscount=$discount;}
 }
 return [$best,$bestDiscount];
}
