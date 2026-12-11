<?php
declare(strict_types=1);
require_once __DIR__.'/BundleOffers.php';
require_once __DIR__.'/EarlyBird.php';
require_once __DIR__.'/RewardLedger.php';

function promotionCategoryOptions(): array {
 return [
  'seasonal'=>'Seasonal','special_campaign'=>'Special campaign','creator'=>'Content creator','early_bird'=>'Early Bird',
  'welcome'=>'Welcome','anniversary'=>'Anniversary','event_specific'=>'Event-specific','other'=>'Other'
 ];
}

function promotionSocialPlatformOptions(): array {
 return ['instagram'=>'Instagram','tiktok'=>'TikTok','youtube'=>'YouTube','facebook'=>'Facebook','x'=>'X','other'=>'Other'];
}

function promotionStatus(array $promotion,?int $now=null): string {
 if(!(int)($promotion['active']??0))return 'deactivated';
 $now??=time();$start=strtotime((string)($promotion['starts_at']??''));$end=strtotime((string)($promotion['ends_at']??''));
 if($start===false||$end===false)return 'expired';
 if($now<$start)return 'scheduled';
 if($now>=$end)return 'expired';
 if(($promotion['campaign_category']??'')==='early_bird'){
  $deadline=strtotime((string)($promotion['booking_deadline']??''));
  if($deadline===false||$now>=$deadline)return 'expired';
 }
 return 'active';
}

function promotionSchemaReady(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 $columns=['description','campaign_category','minimum_spend','maximum_discount','per_user_limit','application_mode','event_category_id','created_by','creator_name','creator_platform'];
 $count=(int)scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='promotions' AND COLUMN_NAME IN ('description','campaign_category','minimum_spend','maximum_discount','per_user_limit','application_mode','event_category_id','created_by','creator_name','creator_platform')");
 $categoryTable=(int)scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='event_categories'");
 return $ready=$count===count($columns)&&$categoryTable===1;
}

function promotionDate(string $value,string $field): string {
 $dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone(APP_TZ));
 $errors=DateTimeImmutable::getLastErrors();
 if(!$dt||($errors!==false&&($errors['warning_count']||$errors['error_count']))||$dt->format('Y-m-d\TH:i')!==$value)throw new DomainException("Invalid $field date/time.");
 return $dt->format('Y-m-d H:i:s');
}

function promotionInteger(mixed $value,string $field,int $min,int $max): int {
 if(!is_scalar($value)||!preg_match('/^\d+$/D',trim((string)$value)))throw new DomainException("Invalid $field.");
 $number=(int)$value;must($number>=$min&&$number<=$max,"Invalid $field.");
 return $number;
}

function promotionOptionalId(mixed $value,string $field): int {
 if($value===null||$value==='')return 0;
 return promotionInteger($value,$field,0,PHP_INT_MAX);
}

function promotionValidateCampaign(array $input,?array $existing=null): array {
 $label=trim((string)($input['label']??''));$description=trim((string)($input['description']??''));
 $labelLength=function_exists('mb_strlen')?mb_strlen($label,'UTF-8'):preg_match_all('/./us',$label);
 must($label!==''&&$labelLength!==false&&$labelLength<=100,'Campaign name must be 1–100 characters.');
 must(strlen($description)<=3000,'Campaign description must be 3000 characters or fewer.');
 $category=(string)($input['campaign_category']??'other');
 must(array_key_exists($category,promotionCategoryOptions()),'Choose a valid promotion category.');
 $creatorName=trim((string)($input['creator_name']??''));$creatorPlatform=(string)($input['creator_platform']??'');
 $creatorNameLength=function_exists('mb_strlen')?mb_strlen($creatorName,'UTF-8'):preg_match_all('/./us',$creatorName);
 if($category==='creator'){
  must($creatorName!==''&&$creatorNameLength!==false&&$creatorNameLength<=120,'Creator name must be 1–120 characters.');
  must($creatorPlatform===''||array_key_exists($creatorPlatform,promotionSocialPlatformOptions()),'Choose a valid creator platform.');
 }else{$creatorName='';$creatorPlatform='';}
 $rawCode=strtoupper(trim((string)($input['code']??'')));$code=null;
 if($rawCode!==''){
  must((bool)preg_match('/^[A-Z0-9_-]{4,32}$/D',$rawCode),'Promo code must be 4–32 letters, numbers, underscores or hyphens.');
  $code=$rawCode;
 }else must($existing!==null||$category==='early_bird','Enter a promo code.');
 $type=(string)($input['type']??'');
 must(in_array($type,['percentage','fixed'],true),'Choose a valid discount type.');
 if($category==='creator')must($type==='percentage','Creator campaigns must use a percentage discount.');
 $valueRaw=trim((string)($input['value']??''));
 if($type==='percentage'){
  must((bool)preg_match('/^\d{1,2}(\.\d{1,2})?$/D',$valueRaw),'Enter a percentage from 1 to 10.');
  $value=(float)$valueRaw;must($value>=1&&$value<=10,'Percentage discounts must be from 1% to 10%.');
  if($category==='creator')must($value>=3&&$value<=5,'Creator percentage discounts must be from 3% to 5%.');
 }else{
  $value=cents($valueRaw);must($value>0&&$value<=9999999999,'Fixed discounts must be from RM 0.01 to RM 99,999,999.99.');$value=myr($value);
 }
 $minimum=cents((string)($input['minimum_spend']??'0'));$capRaw=trim((string)($input['maximum_discount']??''));
 $maximum=$capRaw===''?null:myr(cents($capRaw));
 if($maximum!==null)must(cents($maximum)>0,'Maximum discount must be greater than RM 0.00.');
 $maxUses=promotionInteger($input['max_uses']??null,'total redemption limit',1,1000000);
 $perUserRaw=trim((string)($input['per_user_limit']??''));$perUser=$perUserRaw===''?null:promotionInteger($perUserRaw,'per-customer limit',1,1000000);
 if($perUser!==null)must($perUser<=$maxUses,'Per-customer limit cannot exceed the total redemption limit.');
 $starts=promotionDate((string)($input['starts_at']??''),'start');$ends=promotionDate((string)($input['ends_at']??''),'end');
 validatePeriod($starts,$ends);
 $event=promotionOptionalId($input['event_id']??'','event');
 $eventCategory=promotionOptionalId($input['event_category_id']??'','event category');
 $mode=(string)($input['application_mode']??'manual');must(in_array($mode,['manual','automatic'],true),'Choose automatic or manual application.');
 $deadlineRaw=trim((string)($input['booking_deadline']??''));
 if($category==='early_bird'){
  must($type==='percentage'&&$value>=5&&$value<=10,'Early Bird discounts must be 5–10% percentages.');
  must($mode==='automatic','Early Bird offers must apply automatically.');
  must($deadlineRaw!=='','Early Bird offers require a booking deadline.');
  $deadline=promotionDate($deadlineRaw,'booking deadline');
  must(strtotime($starts)<strtotime($deadline)&&strtotime($deadline)<=strtotime($ends),'Early Bird deadline must fall after the start and no later than the end of the validity period.');
 }else $deadline=null;
 return [
  'label'=>$label,'description'=>$description,'code'=>$code,'campaign_category'=>$category,'creator_name'=>$creatorName?:null,
  'creator_platform'=>$creatorPlatform?:null,'type'=>$type,'value'=>$value,
  'minimum_spend'=>myr($minimum),'maximum_discount'=>$maximum,'max_uses'=>$maxUses,'per_user_limit'=>$perUser,
  'starts_at'=>$starts,'ends_at'=>$ends,'event_id'=>$event?:null,'event_category_id'=>$eventCategory?:null,
  'application_mode'=>$mode,'booking_deadline'=>$deadline
 ];
}

function promotionRulesEligible(array $promotion,int $eventId,?int $eventCategoryId,int $eligibleSpend,int $now,bool $manual=false): bool {
 if(!(int)($promotion['active']??0)||$eligibleSpend<=0)return false;
 $start=strtotime((string)($promotion['starts_at']??''));$end=strtotime((string)($promotion['ends_at']??''));
 if($start===false||$end===false||$now<$start||$now>=$end)return false;
 if(!empty($promotion['event_id'])&&(int)$promotion['event_id']!==$eventId)return false;
 if(!empty($promotion['event_category_id'])&&($eventCategoryId===null||(int)$promotion['event_category_id']!==$eventCategoryId))return false;
 if($manual&&($promotion['application_mode']??'manual')!=='manual')return false;
 if(($promotion['campaign_category']??'')==='early_bird'&&!earlyBirdDeadlineEligible($promotion,$now))return false;
 return cents($promotion['minimum_spend']??'0')<=$eligibleSpend;
}

function promotionUsesAvailable(array $promotion,int $userId): bool {
 $used=(int)scalar('SELECT COUNT(*) FROM promo_redemptions WHERE promotion_id=?',[$promotion['id']]);
 $personal=$promotion['per_user_limit']!==null?(int)scalar('SELECT COUNT(*) FROM promo_redemptions WHERE promotion_id=? AND user_id=?',[$promotion['id'],$userId]):0;
 return promotionRedemptionAllowed($promotion,$used,$personal);
}

function promotionRedemptionAllowed(array $promotion,int $totalUsed,int $customerUsed): bool {
 if($totalUsed<0||$customerUsed<0||(int)($promotion['max_uses']??0)<1)return false;
 if($totalUsed>=(int)$promotion['max_uses'])return false;
 return $promotion['per_user_limit']===null||(int)$promotion['per_user_limit']<1||$customerUsed<(int)$promotion['per_user_limit'];
}

function promotionAuthorizedUser(): array {
 $u=requireRole('admin','organiser');
 must(in_array('admin',$u['roles'],true)||in_array('organiser',$u['roles'],true),'Promotion management is restricted to Admins and Organizers.');
 return $u;
}

function promotionCanManage(array $promotion,array $u): bool {
 if(in_array('admin',$u['roles'],true))return true;
 return in_array('organiser',$u['roles'],true)&&!empty($promotion['event_id'])&&eventAllowed((int)$promotion['event_id'],'operate');
}

function promotionRequireManage(int $id,array $u): array {
 $promotion=one('SELECT * FROM promotions WHERE id=?',[$id]);
 must((bool)$promotion&&promotionCanManage($promotion,$u),'Promotion access denied.');
 return $promotion;
}

function promotionValidateScope(array $payload,array $u): void {
 if($payload['campaign_category']==='event_specific')must($payload['event_id']!==null,'Event-specific campaigns must target an event.');
 if($payload['event_id']!==null){
  $event=one('SELECT id,category_tag FROM events WHERE id=?',[$payload['event_id']]);must((bool)$event,'Choose an existing event.');
 }else $event=null;
 if($payload['event_category_id']!==null){
  $category=one('SELECT id,name FROM event_categories WHERE id=? AND active=1',[$payload['event_category_id']]);must((bool)$category,'Choose an active event category.');
  if($event)must(strtolower(trim((string)$event['category_tag']))===strtolower(trim((string)$category['name'])),'The selected event does not belong to that category.');
 }
 if(!in_array('admin',$u['roles'],true)){
  must($payload['event_id']!==null,'Organizers must select one of their own events.');
  must(eventAllowed((int)$payload['event_id'],'operate'),'Organizers can manage promotions only for their own events.');
 }
}

function promotionCodeHash(string $code): string {
 return hash_hmac('sha256',strtoupper(trim($code)),secret());
}

function promotionInputFromPost(?array $existing=null): array {
 return promotionValidateCampaign([
  'label'=>req('label',400),'description'=>optional('description',3000),'code'=>optional('code',64),
  'campaign_category'=>req('campaign_category',40),'type'=>req('type',20),'value'=>req('value',32),
  'creator_name'=>optional('creator_name',480),'creator_platform'=>optional('creator_platform',20),
  'minimum_spend'=>optional('minimum_spend',32)?:'0','maximum_discount'=>optional('maximum_discount',32),
  'max_uses'=>req('max_uses',16),'per_user_limit'=>optional('per_user_limit',16),
  'starts_at'=>req('starts_at',32),'ends_at'=>req('ends_at',32),
  'event_id'=>$_POST['event_id']??'0','event_category_id'=>$_POST['event_category_id']??'0',
  'application_mode'=>req('application_mode',20),'booking_deadline'=>optional('booking_deadline',32)
 ],$existing);
}

function promotionSearchFilters(array $input): array {
 $search=is_string($input['search']??null)?trim(substr($input['search'],0,100)):'';
 $status=is_string($input['status']??null)?$input['status']:'';
 if(!in_array($status,['','scheduled','active','expired','deactivated'],true))$status='';
 $category=is_string($input['campaign_category']??null)?$input['campaign_category']:'';
 if(!array_key_exists($category,promotionCategoryOptions()))$category='';
 return ['search'=>$search,'status'=>$status,'category'=>$category];
}

function rewardsHandle(): void {
 $action=(string)($_POST['action']??'');
 $campaignActions=['promo_create','promo_update','promo_disable'];
 $bundleOfferActions=['bundle_offer_create','bundle_offer_disable'];
 if(!in_array($action,array_merge(['reward_program','bundle_create','bundle_disable'],$campaignActions,$bundleOfferActions),true))return;
 if(in_array($action,$bundleOfferActions,true)){
  $u=promotionAuthorizedUser();must(bundleOfferSchemaReady(),'Percentage bundle offers require approval of the bundle schema proposal.');
  if($action==='bundle_offer_create'){
   $offer=bundleOfferValidate(['name'=>req('name',480),'discount_percent'=>req('discount_percent',16),'minimum_quantity'=>req('minimum_quantity',8),'max_uses'=>req('max_uses',16),'starts_at'=>req('starts_at',32),'ends_at'=>req('ends_at',32),'event_id'=>$_POST['event_id']??'0']);
   bundleOfferValidateScope($offer,$u);
   q('INSERT INTO bundle_offers(session_id,event_id,name,price,discount_percent,minimum_quantity,starts_at,ends_at,max_uses,active) VALUES(NULL,?,?,NULL,?,?,?,?,?,1)',[$offer['event_id'],$offer['name'],$offer['discount_percent'],$offer['minimum_quantity'],$offer['starts_at'],$offer['ends_at'],$offer['max_uses']]);
   $id=(int)db()->lastInsertId();audit('bundle_offer_create','bundle_offers',$id);message('Percentage bundle offer created.');go('rewards',['task'=>'bundles']);
  }
  $id=positive('id');$offer=one('SELECT * FROM bundle_offers WHERE id=? AND discount_percent IS NOT NULL',[$id]);
  must((bool)$offer&&bundleOfferCanManage($offer,$u),'Bundle offer access denied.');
  q('UPDATE bundle_offers SET active=0 WHERE id=?',[$id]);audit('bundle_offer_deactivate','bundle_offers',$id);message('Bundle offer deactivated.');go('rewards',['task'=>'bundles']);
 }
 if(in_array($action,$campaignActions,true)){
  $u=promotionAuthorizedUser();
  if($action!=='promo_disable')must(promotionSchemaReady(),'Promotion campaign database update is pending approval.');
  if($action==='promo_create'){
   $payload=promotionInputFromPost();promotionValidateScope($payload,$u);
   if($payload['campaign_category']==='early_bird'){
    must(earlyBirdSchemaReady(),'Early Bird offers require approval of the Early Bird schema proposal.');
    $promoCode=$payload['code']??strtoupper(bin2hex(random_bytes(16)));
    $digest=promotionCodeHash($promoCode);
   }else $digest=promotionCodeHash((string)$payload['code']);
   must(!(bool)scalar('SELECT COUNT(*) FROM promotions WHERE code_hash=?',[$digest]),'That promo code is already in use.');
   if($payload['campaign_category']==='early_bird'){
    q('INSERT INTO promotions(code_hash,label,event_id,type,value,max_uses,starts_at,ends_at,description,campaign_category,creator_name,creator_platform,minimum_spend,maximum_discount,per_user_limit,application_mode,event_category_id,created_by,booking_deadline) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[
     $digest,$payload['label'],$payload['event_id'],$payload['type'],$payload['value'],$payload['max_uses'],$payload['starts_at'],$payload['ends_at'],
     $payload['description'],$payload['campaign_category'],$payload['creator_name'],$payload['creator_platform'],$payload['minimum_spend'],$payload['maximum_discount'],$payload['per_user_limit'],$payload['application_mode'],$payload['event_category_id'],$u['id'],$payload['booking_deadline']
    ]);
   }else{
    q('INSERT INTO promotions(code_hash,label,event_id,type,value,max_uses,starts_at,ends_at,description,campaign_category,creator_name,creator_platform,minimum_spend,maximum_discount,per_user_limit,application_mode,event_category_id,created_by) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[
     $digest,$payload['label'],$payload['event_id'],$payload['type'],$payload['value'],$payload['max_uses'],$payload['starts_at'],$payload['ends_at'],
     $payload['description'],$payload['campaign_category'],$payload['creator_name'],$payload['creator_platform'],$payload['minimum_spend'],$payload['maximum_discount'],$payload['per_user_limit'],$payload['application_mode'],$payload['event_category_id'],$u['id']
    ]);
   }
   $id=(int)db()->lastInsertId();audit('promo_campaign_create','promotions',$id);
   message('Promotion campaign created.');go('rewards',['task'=>'promotions']);
  }
  $id=positive('id');$existing=promotionRequireManage($id,$u);
  if($action==='promo_disable'){
   if(promotionSchemaReady())q('UPDATE promotions SET active=0,updated_at=NOW() WHERE id=?',[$id]);
   else q('UPDATE promotions SET active=0 WHERE id=?',[$id]);
   audit('promo_campaign_deactivate','promotions',$id);
   message('Promotion campaign deactivated.');go('rewards',['task'=>'promotions']);
  }
  must(!(bool)scalar('SELECT COUNT(*) FROM booking_orders WHERE discount_source=? AND discount_ref=?', ['promo',$id]),'This campaign is already referenced by a booking. Create a new campaign to preserve its history.');
  $payload=promotionInputFromPost($existing);promotionValidateScope($payload,$u);
  if($payload['campaign_category']==='early_bird'||($existing['campaign_category']??'')==='early_bird')
   must(earlyBirdSchemaReady(),'Early Bird offers require approval of the Early Bird schema proposal.');
  $digest=$payload['code']!==null?promotionCodeHash($payload['code']):(string)$existing['code_hash'];
  must(!(bool)scalar('SELECT COUNT(*) FROM promotions WHERE code_hash=? AND id<>?',[$digest,$id]),'That promo code is already in use.');
  if($payload['campaign_category']==='early_bird'||($existing['campaign_category']??'')==='early_bird'){
   q('UPDATE promotions SET code_hash=?,label=?,event_id=?,type=?,value=?,max_uses=?,starts_at=?,ends_at=?,description=?,campaign_category=?,creator_name=?,creator_platform=?,minimum_spend=?,maximum_discount=?,per_user_limit=?,application_mode=?,event_category_id=?,booking_deadline=?,updated_at=NOW() WHERE id=?',[
    $digest,$payload['label'],$payload['event_id'],$payload['type'],$payload['value'],$payload['max_uses'],$payload['starts_at'],$payload['ends_at'],
    $payload['description'],$payload['campaign_category'],$payload['creator_name'],$payload['creator_platform'],$payload['minimum_spend'],$payload['maximum_discount'],$payload['per_user_limit'],$payload['application_mode'],$payload['event_category_id'],$payload['booking_deadline'],$id
   ]);
  }else{
   q('UPDATE promotions SET code_hash=?,label=?,event_id=?,type=?,value=?,max_uses=?,starts_at=?,ends_at=?,description=?,campaign_category=?,creator_name=?,creator_platform=?,minimum_spend=?,maximum_discount=?,per_user_limit=?,application_mode=?,event_category_id=?,updated_at=NOW() WHERE id=?',[
    $digest,$payload['label'],$payload['event_id'],$payload['type'],$payload['value'],$payload['max_uses'],$payload['starts_at'],$payload['ends_at'],
    $payload['description'],$payload['campaign_category'],$payload['creator_name'],$payload['creator_platform'],$payload['minimum_spend'],$payload['maximum_discount'],$payload['per_user_limit'],$payload['application_mode'],$payload['event_category_id'],$id
   ]);
  }
  audit('promo_campaign_update','promotions',$id);message('Promotion campaign updated.');go('rewards',['task'=>'promotions']);
 }
 requireRole('admin');
 if($action==='reward_program'){
  $earn=(float)req('points_per_myr');$redeem=(float)req('redeem_myr_per_point');
  must($earn>=0&&$earn<=1000&&$redeem>0&&$redeem<=1,'Invalid points parameters.');
  if(rewardsSchemaReady()){
   $expiryRaw=req('points_expiry_days',8);must(preg_match('/^(0|[1-9][0-9]{0,3})$/D',$expiryRaw)===1&&(int)$expiryRaw<=3650,'Expiry period must be between 0 and 3650 days.');
   q('UPDATE reward_programs SET points_per_myr=?,redeem_myr_per_point=?,points_expiry_days=? WHERE active=1',[$earn,$redeem,(int)$expiryRaw]);
  }else q('UPDATE reward_programs SET points_per_myr=?,redeem_myr_per_point=? WHERE active=1',[$earn,$redeem]);
  audit('rewards_program_update','reward_programs');
 }
 if($action==='bundle_create'){
  $sid=positive('session_id');$name=req('name',120);$price=cents(req('price'));
  $catIds=(array)($_POST['component_cat']??[]);$quantities=(array)($_POST['component_qty']??[]);must(count($catIds)===count($quantities)&&count($catIds)>0,'Bundle needs component ticket categories.');
  tx(function()use($sid,$name,$price,$catIds,$quantities){
   $s=one('SELECT s.*,e.max_per_order,e.sales_start FROM event_sessions s JOIN events e ON e.id=s.event_id WHERE s.id=? FOR UPDATE',[$sid]);must((bool)$s&&(!$s['sales_start']||strtotime($s['sales_start'])>time()),'Bundle must be configured before sales begin.');
   $components=[];$subtotal=0;$qtyTotal=0;
   foreach($catIds as $i=>$catId){$id=(int)$catId;$qty=(int)$quantities[$i];if(!$id&&!$qty)continue;
    must($qty>=1&&$qty<=100&&!isset($components[$id]),'Invalid or duplicate bundle component.');
    $c=one("SELECT * FROM ticket_categories WHERE id=? AND session_id=? AND type='paid' AND status='active'",[$id,$sid]);must((bool)$c,'Bundle component must be an active paid category from the same session.');
    $components[$id]=$qty;$subtotal+=cents($c['price'])*$qty;$qtyTotal+=$qty;
   }
   must($qtyTotal>0&&$qtyTotal<=(int)$s['max_per_order'],'Bundle exceeds per-order limit.');must($price<=$subtotal,'Bundle fixed price cannot exceed sum of its component tickets.');
   q('INSERT INTO bundle_offers(session_id,name,price) VALUES(?,?,?)',[$sid,$name,myr($price)]);$bundle=(int)db()->lastInsertId();
   foreach($components as $cat=>$qty)q('INSERT INTO bundle_components(bundle_id,category_id,qty) VALUES(?,?,?)',[$bundle,$cat,$qty]);audit('bundle_create','bundle_offers',$bundle);
  });
 }
 if($action==='bundle_disable'){$id=positive('id');q('UPDATE bundle_offers SET active=0 WHERE id=?',[$id]);audit('bundle_archive','bundle_offers',$id);}
 message('Rewards configuration saved.');go('rewards',['task'=>match($action){'bundle_create','bundle_disable'=>'bundles',default=>'loyalty'}]);
}

function promotionForm(?array $promotion,array $u): void {
 $isAdmin=in_array('admin',$u['roles'],true);$events=$isAdmin
  ?all('SELECT id,title FROM events ORDER BY title')
  :all('SELECT e.id,e.title FROM events e JOIN event_organisers eo ON eo.event_id=e.id WHERE eo.user_id=? ORDER BY e.title',[$u['id']]);
 $eventOptions=['0'=>'Any event'];foreach($events as $event)$eventOptions[(string)$event['id']]=$event['title'];
 $categories=all('SELECT id,name FROM event_categories WHERE active=1 ORDER BY name');
 $eventCategoryOptions=['0'=>'Any event category'];foreach($categories as $category)$eventCategoryOptions[(string)$category['id']]=$category['name'];
 $task=$promotion?'promo_update':'promo_create';$values=$promotion??[];
 panel($promotion?'Edit campaign':'Create campaign');
 startForm($task,$promotion?['id'=>$promotion['id']]:[]);
 field('label','Campaign name','text',$values['label']??'','maxlength="100" required list="promotion-name-templates" data-promo-name');
 echo '<datalist id="promotion-name-templates"><option value="New Year"><option value="Chinese New Year"><option value="Valentine’s Day"><option value="Hari Raya"><option value="Kaamatan Festival"><option value="Merdeka"><option value="Malaysia Day"><option value="9.9 Sale"><option value="10.10 Sale"><option value="11.11 Sale"><option value="12.12 Sale"><option value="Christmas"><option value="Year-End Sale"><option value="Anniversary"><option value="Weekend Special"><option value="First Booking Offer"><option value="Content Creator Promotion"></datalist>';
 area('description','Description',(string)($values['description']??''));
 $campaignCategoryOptions=promotionCategoryOptions();
 if(!earlyBirdSchemaReady())unset($campaignCategoryOptions['early_bird']);
 choices('campaign_category','Promotion category',$campaignCategoryOptions,$values['campaign_category']??'other');
 if(!earlyBirdSchemaReady())echo '<p class="form-text">'.e(tr('Early Bird offers are unavailable pending approval of the Early Bird schema proposal.')).'</p>';
 $isCreator=($values['campaign_category']??'')==='creator';
 echo '<fieldset class="mb-3" data-creator-fields'.($isCreator?'':' hidden').'><legend class="form-label">Creator details</legend>';
 field('creator_name','Creator name','text',$values['creator_name']??'','maxlength="120" autocomplete="off"');
 choices('creator_platform','Social media platform',[''=>'No platform']+promotionSocialPlatformOptions(),$values['creator_platform']??'');
 echo '</fieldset>';
 $isEarlyBird=($values['campaign_category']??'')==='early_bird';
 field('code','Promo code','text','',$promotion?'maxlength="32" pattern="[A-Za-z0-9_-]{4,32}" placeholder="Leave blank to keep current code"':'maxlength="32" pattern="[A-Za-z0-9_-]{4,32}"'.($isEarlyBird?'':' required'));
 if($promotion)echo '<p class="form-text">The existing code is stored as a secure hash and cannot be revealed. Enter a replacement code or leave this blank.</p>';
 choices('type','Discount type',['percentage'=>'Percentage','fixed'=>'Fixed amount (RM)'],$values['type']??'percentage');
 $isPercentage=($values['type']??'percentage')==='percentage';
 $valueMin=$isPercentage?($isCreator?'3':($isEarlyBird?'5':'1')):'0.01';$valueMax=$isPercentage?($isCreator?'5':'10'):'99999999.99';
 field('value','Discount value','number',$values['value']??'3','min="'.$valueMin.'" max="'.$valueMax.'" step="0.01" required data-promo-value');
 echo '<p class="form-text">Percentage discounts are 1–10%; creator campaigns use 3–5%, and Early Bird offers use 5–10% and apply automatically.</p>';
 field('minimum_spend','Minimum eligible paid spend (RM)','number',$values['minimum_spend']??'0.00','min="0" step="0.01" required');
 field('maximum_discount','Maximum discount (RM), optional','number',$values['maximum_discount']??'','min="0.01" step="0.01"');
 field('max_uses','Total redemption limit','number',$values['max_uses']??100,'min="1" max="1000000" required');
 field('per_user_limit','Per-customer redemption limit, optional','number',$values['per_user_limit']??'','min="1" max="1000000"');
 field('starts_at','Starts at (MYT)','datetime-local',datetimeInput($values['starts_at']??null),'required');
 field('ends_at','Ends at (MYT)','datetime-local',datetimeInput($values['ends_at']??null),'required');
 echo '<fieldset class="mb-3" data-early-bird-fields'.($isEarlyBird?'':' hidden').'><legend class="form-label">Early Bird deadline</legend>';
 field('booking_deadline','Book by (MYT)','datetime-local',datetimeInput($values['booking_deadline']??null),($isEarlyBird?'required ':'').'data-early-bird-deadline');
 echo '<p class="form-text">Eligible bookings must be made before this deadline, which must fall within the campaign validity period.</p></fieldset>';
 choices('event_id','Applicable event',$eventOptions,(string)($values['event_id']??'0'));
 choices('event_category_id','Applicable event category',$eventCategoryOptions,(string)($values['event_category_id']??'0'));
 choices('application_mode','Application',['manual'=>'Manual code entry','automatic'=>'Automatic (best eligible campaign)'],$values['application_mode']??'manual');
 echo '<aside class="promotion-preview mt-3 mb-3" aria-live="polite"><span class="promotion-preview-kicker">'.e(tr('Campaign preview')).'</span><strong data-promotion-preview-name data-placeholder="'.e(tr('Campaign name')).'">'.e($values['label']??tr('Campaign name')).'</strong><span data-promotion-preview-discount data-discount-label="'.e(tr('discount')).'">'.e(($values['type']??'percentage')==='fixed'?'RM '.($values['value']??'3'):(string)($values['value']??'3').'%').' '.e(tr('discount')).'</span><small data-promotion-preview-description data-placeholder="'.e(tr('Your campaign description will appear here.')).'">'.e($values['description']??tr('Your campaign description will appear here.')).'</small></aside>';
 $script=dirname(__DIR__).'/assets/promotion-campaigns.js';echo '<script src="assets/promotion-campaigns.js?v='.e((string)filemtime($script)).'" defer></script>';
 endForm($promotion?'Save campaign':'Create campaign');
 echo '<a class="btn btn-outline-secondary mt-2" href="'.e(url('rewards',['task'=>'promotions'])).'">Cancel</a>';
 endPanel();
}

function promotionLegacyView(array $u,array $filters): void {
 $admin=in_array('admin',$u['roles'],true);
 $where=$admin?'':' WHERE p.event_id IN (SELECT event_id FROM event_organisers WHERE user_id=?)';
 $params=$admin?[]:[$u['id']];
 $rows=all("SELECT p.*,e.title event_title,(SELECT COUNT(*) FROM promo_redemptions pr WHERE pr.promotion_id=p.id) used FROM promotions p LEFT JOIN events e ON e.id=p.event_id$where".esSortOrder('promotions'),$params);
 esSortBar('promotions');
 echo '<div class="alert alert-info" role="status"><strong>'.e(tr('Limited campaign management')).'</strong> '.e(tr('Enhanced campaign details and creation are unavailable pending approval of the promotion schema proposal. Existing promo records remain available.')).'</div>';
 promotionFilterForm($filters,false);
 $rows=array_values(array_filter($rows,fn($p)=>promotionFilterMatches($p,$filters)));
 panel('Existing promo codes');
 tbl(['Campaign','Event','Discount','Redemptions','Validity','Status','Action'],array_map(function($p)use($u){
  $status=promotionStatus($p);$class=['active'=>'success','scheduled'=>'warning','expired'=>'secondary','deactivated'=>'secondary'][$status];
  return [e($p['label']),e($p['event_title']??'Any event'),e($p['type']).' '.e($p['value']),e($p['used']).'/'.e($p['max_uses']),e($p['starts_at']).' – '.e($p['ends_at']),b(ucfirst($status),$class),$p['active']&&promotionCanManage($p,$u)?postButton('promo_disable','Deactivate','btn btn-sm btn-outline-danger',['id'=>$p['id']]):''];
 },$rows));endPanel();
}

function promotionFilterMatches(array $promotion,array $filters): bool {
 if($filters['status']!==''&&promotionStatus($promotion)!==$filters['status'])return false;
 if($filters['category']!==''&&($promotion['campaign_category']??'')!==$filters['category'])return false;
 if($filters['search']!==''){
  $haystack=implode(' ',[(string)($promotion['id']??''),(string)($promotion['code']??''),(string)($promotion['label']??''),(string)($promotion['description']??''),(string)($promotion['event_title']??''),(string)($promotion['event_category_name']??''),(string)($promotion['campaign_category']??''),(string)($promotion['creator_name']??''),(string)($promotion['creator_platform']??'')]);
  if((function_exists('mb_stripos')?mb_stripos($haystack,$filters['search'],0,'UTF-8'):stripos($haystack,$filters['search']))===false)return false;
 }
 return true;
}

function promotionFilterForm(array $filters,bool $categoryFilter=true): void {
 echo '<form method="get" class="promotion-filters row g-2 align-items-end mb-3"><input type="hidden" name="page" value="rewards"><input type="hidden" name="task" value="promotions">';
 echo '<div class="'.($categoryFilter?'col-md-5':'col-md-7').'"><label class="form-label" for="promotion-search">'.e(tr('Search campaigns')).'</label><input id="promotion-search" class="form-control" type="search" name="search" maxlength="100" value="'.e($filters['search']).'" placeholder="'.e(tr('Name, description, event or category')).'"></div>';
 echo '<div class="col-md-'.($categoryFilter?'3':'3').'"><label class="form-label" for="promotion-status">'.e(tr('Status')).'</label><select class="form-select" name="status" id="promotion-status">';
 foreach([''=>'All statuses','scheduled'=>'Scheduled','active'=>'Active','expired'=>'Expired','deactivated'=>'Deactivated'] as $value=>$label)echo '<option value="'.e($value).'"'.($filters['status']===$value?' selected':'').'>'.e(tr($label)).'</option>';
 echo '</select></div>';
 if($categoryFilter){
  echo '<div class="col-md-2"><label class="form-label" for="promotion-category-filter">'.e(tr('Category')).'</label><select class="form-select" name="campaign_category" id="promotion-category-filter"><option value="">'.e(tr('All categories')).'</option>';
  $categories=promotionCategoryOptions();if(!earlyBirdSchemaReady())unset($categories['early_bird']);
  foreach($categories as $value=>$label)echo '<option value="'.e($value).'"'.($filters['category']===$value?' selected':'').'>'.e(tr($label)).'</option>';
  echo '</select></div>';
 }
 echo '<div class="col-md-2 d-flex gap-2"><button class="btn btn-primary">'.e(tr('Filter')).'</button><a class="btn btn-outline-secondary" href="'.e(url('rewards',['task'=>'promotions'])).'">'.e(tr('Clear')).'</a></div></form>';
}

function promotionCampaignList(array $u): void {
 $filters=promotionSearchFilters($_GET);$admin=in_array('admin',$u['roles'],true);
 if(!promotionSchemaReady()){promotionLegacyView($u,$filters);return;}
 $where=$admin?'':' WHERE p.event_id IN (SELECT event_id FROM event_organisers WHERE user_id=?)';
 $params=$admin?[]:[$u['id']];
 $rows=all("SELECT p.*,e.title event_title,ec.name event_category_name,(SELECT COUNT(*) FROM promo_redemptions pr WHERE pr.promotion_id=p.id) used,(SELECT COALESCE(SUM(bo.discount_total),0) FROM promo_redemptions pr JOIN booking_orders bo ON bo.id=pr.order_id WHERE pr.promotion_id=p.id AND bo.status='paid') redeemed_discount FROM promotions p LEFT JOIN events e ON e.id=p.event_id LEFT JOIN event_categories ec ON ec.id=p.event_category_id$where".esSortOrder('promotions'),$params);
 esSortBar('promotions');
 $rows=array_values(array_filter($rows,fn($p)=>promotionFilterMatches($p,$filters)));
 promotionFilterForm($filters);
 echo '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3"><p class="text-muted mb-0">'.e((string)count($rows)).' '.e(tr(count($rows)===1?'campaign found':'campaigns found')).' · '.e(tr('Codes are stored securely and cannot be viewed.')).'</p><a class="btn btn-primary" href="'.e(url('rewards',['task'=>'promo_create'])).'">'.e(tr('Create campaign')).'</a></div>';
 panel('Promotional campaigns');
 if(!$rows)echo '<div class="alert alert-light border mb-0" role="status">'.e(tr('No campaigns match these filters.')).'</div>';
 else{
  echo '<div class="row g-3 promotion-campaign-grid">';
  foreach($rows as $p){
   $status=promotionStatus($p);$class=['active'=>'success','scheduled'=>'warning','expired'=>'secondary','deactivated'=>'secondary'][$status];
   $categoryLabel=promotionCategoryOptions()[$p['campaign_category']??'']??(string)($p['campaign_category']??'Promotion');
   $discount=$p['type']==='percentage'?e($p['value']).'%':money($p['value']);
   $actions='<a class="btn btn-sm btn-outline-primary" href="'.e(url('rewards',['task'=>'promo_edit','id'=>$p['id']])).'">'.e(tr('Edit')).'</a>';
   if((int)$p['active']&&promotionCanManage($p,$u))$actions.=' '.postButton('promo_disable','Deactivate','btn btn-sm btn-outline-danger',['id'=>$p['id']]);
   $scope=($p['event_title']??null)?e($p['event_title']):e(tr('Any event'));
   if(!empty($p['event_category_name']))$scope.=' · '.e($p['event_category_name']);
   $validity='<time datetime="'.e(date('c',strtotime($p['starts_at']))).'">'.e($p['starts_at']).'</time><span>'.e(tr('to')).'</span><time datetime="'.e(date('c',strtotime($p['ends_at']))).'">'.e($p['ends_at']).' '.e(tr('MYT')).'</time>';
   if(($p['campaign_category']??'')==='early_bird'&&!empty($p['booking_deadline']))$validity.='<div class="small text-muted">'.e(tr('Book by')).' '.e($p['booking_deadline']).' '.e(tr('MYT')).'</div>';
   echo '<div class="col-12 col-xl-6"><article class="card promotion-campaign-card h-100"><div class="card-body">';
   echo '<div class="promotion-card-heading"><div><h3 class="h5">'.e($p['label']).'</h3><div class="promotion-card-meta">'.e(tr($categoryLabel)).' · '.e(tr(ucfirst((string)$p['application_mode']))).'</div></div>'.b(ucfirst($status),$class).'</div>';
   if(($p['campaign_category']??'')==='creator')echo '<p class="promotion-card-creator">'.e(tr('Creator')).': '.e($p['creator_name']??'').(!empty($p['creator_platform'])?' · '.e(tr(promotionSocialPlatformOptions()[$p['creator_platform']]??'')):'').'</p>';
   echo '<div class="promotion-card-offer"><strong>'.e($discount).'</strong><span>'.e(tr('discount')).'</span></div>';
   echo '<dl class="promotion-card-details"><div><dt>'.e(tr('Eligible event')).'</dt><dd>'.$scope.'</dd></div><div><dt>'.e(tr('Minimum eligible spend')).'</dt><dd>'.money($p['minimum_spend']).'</dd></div>';
   if($p['maximum_discount']!==null)echo '<div><dt>'.e(tr('Maximum savings')).'</dt><dd>'.money($p['maximum_discount']).'</dd></div>';
   echo '<div><dt>'.e(tr('Validity (MYT)')).'</dt><dd>'.$validity.'</dd></div><div><dt>'.e(tr('Redemptions')).'</dt><dd>'.e($p['used']).' / '.e($p['max_uses']).'</dd></div>';
   if($p['per_user_limit']!==null)echo '<div><dt>'.e(tr('Per-customer limit')).'</dt><dd>'.e($p['per_user_limit']).'</dd></div>';
   echo '<div><dt>'.e(tr('Savings redeemed')).'</dt><dd>'.money($p['redeemed_discount']).'</dd></div></dl><div class="promotion-card-actions">'.$actions.'</div></div></article></div>';
  }
  echo '</div>';
 }
 endPanel();
}

function bundleOfferEventOptions(array $u): array {
 if(in_array('admin',$u['roles'],true))$events=all('SELECT id,title FROM events ORDER BY title');
 else $events=all('SELECT e.id,e.title FROM events e JOIN event_organisers eo ON eo.event_id=e.id WHERE eo.user_id=? ORDER BY e.title',[$u['id']]);
 $options=in_array('admin',$u['roles'],true)?['0'=>'Any eligible event']:[];
 foreach($events as $event)$options[(string)$event['id']]=$event['title'];
 return $options;
}

function bundleOfferForm(array $u): void {
 panel('Create percentage bundle offer');
 if(!bundleOfferSchemaReady()){echo '<p class="alert alert-info" role="status">Percentage bundle offers require approval of the bundle schema proposal. Existing fixed-price bundles remain available to Admins.</p>';endPanel();return;}
 $events=bundleOfferEventOptions($u);
 if(!$events){echo '<p class="alert alert-info" role="status">Assign an event to your Organizer account before creating a bundle offer.</p>';endPanel();return;}
 startForm('bundle_offer_create');
 field('name','Bundle offer name','text','','maxlength="120" required');
 choices('event_id','Eligible event',$events,in_array('admin',$u['roles'],true)?'0':'');
 field('discount_percent','Discount percentage','number','3','min="3" max="8" step="0.01" required');
 field('minimum_quantity','Minimum paid ticket quantity','number',2,'min="2" max="100" step="1" required');
 field('max_uses','Total redemption limit','number',100,'min="1" max="1000000" step="1" required');
 field('starts_at','Starts at (MYT)','datetime-local',datetimeInput(null),'required');
 field('ends_at','Ends at (MYT)','datetime-local',datetimeInput(null),'required');
 echo '<p class="form-text">The best eligible offer is applied automatically at checkout. Offers apply to paid ticket subtotal, preserve inventory controls and cannot stack with another discount.</p>';
 endForm('Create bundle offer');endPanel();
}

function bundleOfferList(array $u): void {
 panel('Percentage bundle offers');
 if(!bundleOfferSchemaReady()){echo '<p class="alert alert-info" role="status">Percentage bundle offers require approval of the bundle schema proposal. Existing fixed-price bundles remain available.</p>';endPanel();return;}
 $admin=in_array('admin',$u['roles'],true);
 $params=$admin?[]:[$u['id']];
 $rows=all("SELECT b.*,e.title event_title,(SELECT COUNT(*) FROM bundle_redemptions r WHERE r.bundle_offer_id=b.id) used FROM bundle_offers b LEFT JOIN events e ON e.id=b.event_id WHERE b.discount_percent IS NOT NULL".($admin?'':' AND b.event_id IN (SELECT event_id FROM event_organisers WHERE user_id=?)').esSortOrder('bundles'),$params);
 esSortBar('bundles');
 if(!$admin)$rows=array_values(array_filter($rows,fn(array $offer):bool=>bundleOfferCanManage($offer,$u)));
 echo '<div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3"><p class="text-muted mb-0">'.e((string)count($rows)).' '.e(tr(count($rows)===1?'bundle offer found':'bundle offers found')).'</p><a class="btn btn-primary" href="'.e(url('rewards',['task'=>'bundle_create'])).'">'.e(tr('Create percentage bundle offer')).'</a></div>';
 if(!$rows)echo '<div class="alert alert-light border mb-0" role="status">'.e(tr('No percentage bundle offers are available for this scope.')).'</div>';
 else{
  echo '<div class="row g-3 bundle-offer-grid">';
  foreach($rows as $offer){
   $status=!(int)$offer['active']?'deactivated':((strtotime($offer['starts_at'])>time())?'scheduled':((strtotime($offer['ends_at'])<=time())?'expired':((int)$offer['used']>=(int)$offer['max_uses']?'exhausted':'active')));
   $class=['active'=>'success','scheduled'=>'warning','expired'=>'secondary','exhausted'=>'danger','deactivated'=>'secondary'][$status];
   $actions=(int)$offer['active']&&bundleOfferCanManage($offer,$u)?postButton('bundle_offer_disable','Deactivate','btn btn-sm btn-outline-danger',['id'=>$offer['id']]):'';
   echo '<div class="col-12 col-xl-6"><article class="card bundle-offer-card h-100"><div class="card-body">';
   echo '<div class="promotion-card-heading"><div><h3 class="h5">'.e($offer['name']).'</h3><div class="promotion-card-meta">'.e($offer['event_title']??tr('Any eligible event')).'</div></div>'.b(ucfirst($status),$class).'</div>';
   echo '<div class="promotion-card-offer"><strong>'.e($offer['discount_percent']).'%</strong><span>'.e(tr('off')).'</span></div>';
   echo '<dl class="promotion-card-details"><div><dt>'.e(tr('Minimum paid tickets')).'</dt><dd>'.e($offer['minimum_quantity']).'</dd></div><div><dt>'.e(tr('Redemptions')).'</dt><dd>'.e($offer['used']).' / '.e($offer['max_uses']).'</dd></div><div><dt>'.e(tr('Validity (MYT)')).'</dt><dd>'.e($offer['starts_at']).'<span>'.e(tr('to')).'</span>'.e($offer['ends_at']).' '.e(tr('MYT')).'</dd></div></dl>';
   echo '<div class="promotion-card-actions">'.$actions.'</div></div></article></div>';
  }
  echo '</div>';
 }
 endPanel();
}

function rewardsView(): void {
 $u=promotionAuthorizedUser();$admin=in_array('admin',$u['roles'],true);
 if(!$admin){
  $task=is_string($_GET['task']??null)?$_GET['task']:'promotions';
  echo '<div class="customer-section-heading"><div><div class="customer-section-kicker">EVENT MANAGEMENT</div><h2>Promotions and bundle offers</h2><p>Manage campaigns and percentage bundle offers for events assigned to your Organizer account.</p></div><a class="btn btn-outline-primary" href="'.e(url('rewards',['task'=>'bundles'])).'">Bundle offers</a></div>';
  if(!in_array($task,['promotions','promo_create','promo_edit','bundles','bundle_create'],true))$task='promotions';
  if($task==='bundles'){bundleOfferList($u);return;}
  if($task==='bundle_create'){bundleOfferForm($u);return;}
  if($task==='promotions')promotionCampaignList($u);
  elseif(!promotionSchemaReady())promotionLegacyView($u,promotionSearchFilters($_GET));
  elseif($task==='promo_create')promotionForm(null,$u);
  else{ $promotion=promotionRequireManage(positiveGet('id'),$u);promotionForm($promotion,$u); }
  return;
 }
 $program=one('SELECT * FROM reward_programs WHERE active=1 ORDER BY id LIMIT 1');
 $task=adminTaskCurrent('rewards');
 if($task==='promotions')promotionCampaignList($u);
 if($task==='promo_create'){
  if(promotionSchemaReady())promotionForm(null,$u);else promotionLegacyView($u,promotionSearchFilters($_GET));
 }
 if($task==='promo_edit'){
  must(promotionSchemaReady(),'Promotion campaign database update is pending approval.');
  $promotion=promotionRequireManage(positiveGet('id'),$u);promotionForm($promotion,$u);
 }
 if($task==='loyalty'){
  panel('Loyalty programme');
  if(!rewardsSchemaReady())echo '<p class="alert alert-info" role="status">Expiry controls and expiry-aware history require approval of the loyalty schema proposal. Existing points remain available under the current programme.</p>';
  startForm('reward_program');field('points_per_myr','Points earned per RM actually paid','number',$program['points_per_myr']??1,'step="0.01" min="0" max="1000"');field('redeem_myr_per_point','MYR discount per redeemed point','number',$program['redeem_myr_per_point']??0.01,'step="0.0001" min="0.0001" max="1"');
  if(rewardsSchemaReady())field('points_expiry_days','Points expire after (days; 0 = never)','number',$program['points_expiry_days']??0,'min="0" max="3650" step="1" required');
  endForm('Save programme');endPanel();
 }
 if($task==='bundles'){
  bundleOfferList($u);
  $bundles=all('SELECT b.*,s.label session_name FROM bundle_offers b JOIN event_sessions s ON s.id=b.session_id ORDER BY b.id DESC');
  panel('Ticket bundles');tbl(['Bundle','Session','Price','Status'],array_map(fn($b)=>[e($b['name']),e($b['session_name']),money($b['price']),$b['active']?postButton('bundle_disable','Archive','btn btn-sm btn-outline-danger',['id'=>$b['id']]):b('Archived')],$bundles));endPanel();
 }
 if($task==='bundle_create'){
  bundleOfferForm($u);
  $sessions=all('SELECT s.id,CONCAT(e.title," / ",s.label) AS label FROM event_sessions s JOIN events e ON e.id=s.event_id');$cats=all("SELECT c.id,CONCAT(c.name,' / session #',c.session_id) AS label FROM ticket_categories c WHERE c.type='paid' AND c.status='active'");
  panel('Create bundle');startForm('bundle_create');choices('session_id','Session',array_column($sessions,'label','id'));field('name','Bundle name');field('price','Fixed bundle ticket subtotal (MYR)','number',30,'step="0.01" min="0"');
  echo '<p class="small text-muted">Pick up to three paid categories from the selected session; enter 0 on unused rows. Each unit counts toward the order quantity limit.</p>';
  for($i=0;$i<3;$i++){choices('component_cat['.$i.']','Component '.($i+1),['0'=>'Unused']+array_column($cats,'label','id'));field('component_qty['.$i.']','Quantity','number',0,'min="0"');}
  endForm('Create bundle');endPanel();
 }
}

function positiveGet(string $field,int $max=1000000): int {
 $value=filter_var($_GET[$field]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>$max]]);
 if($value===false)throw new DomainException("Invalid $field.");
 return (int)$value;
}
