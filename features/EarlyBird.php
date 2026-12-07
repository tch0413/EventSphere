<?php
declare(strict_types=1);

function earlyBirdSchemaReady(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 if(!function_exists('promotionSchemaReady')||!promotionSchemaReady())return $ready=false;
 $count=(int)scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='promotions' AND ((COLUMN_NAME='booking_deadline') OR (COLUMN_NAME='campaign_category' AND COLUMN_TYPE LIKE '%early_bird%'))");
 return $ready=$count===2;
}

function earlyBirdDeadlineEligible(array $promotion,int $now): bool {
 if(($promotion['campaign_category']??'')!=='early_bird'||!earlyBirdSchemaReady()||empty($promotion['booking_deadline']))return false;
 $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
 $deadline=new DateTimeImmutable((string)$promotion['booking_deadline'],$timezone);
 $instant=(new DateTimeImmutable('@'.$now))->setTimezone($timezone);
 return $instant<$deadline;
}
