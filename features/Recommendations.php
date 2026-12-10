<?php
declare(strict_types=1);
function recommendationHandle(): void {
 $a=(string)($_POST['action']??'');if(!in_array($a,['recommend_opt','recommend_preference','recommend_hide','recommend_refresh'],true))return;
 if($a==='recommend_refresh'){$u=requireRole('customer');recommendationAdvanceRefresh((int)$u['id'],recommendationDayKey());go('customer_recommendations');}
 $u=requireVerified();
 if($a==='recommend_opt'){
  $personal=isset($_POST['personalized'])?1:0;$mail=isset($_POST['promo_email'])?1:0;
  q('INSERT INTO user_consents(user_id,personalized,promo_email) VALUES(?,?,?) ON DUPLICATE KEY UPDATE personalized=VALUES(personalized),promo_email=VALUES(promo_email)',[$u['id'],$personal,$mail]);
  audit('recommendation_consent','user_consents',(int)$u['id'],'personalized='.$personal.',promo_email='.$mail);
 }
 if($a==='recommend_preference'){
  $tag=req('category_tag',80);must((bool)scalar("SELECT COUNT(*) FROM events WHERE category_tag=?",[$tag]),'Unknown public category tag.');
  $exists=one('SELECT 1 FROM user_preferences WHERE user_id=? AND category_tag=?',[$u['id'],$tag]);
  if($exists)q('DELETE FROM user_preferences WHERE user_id=? AND category_tag=?',[$u['id'],$tag]);else q('INSERT INTO user_preferences(user_id,category_tag) VALUES(?,?)',[$u['id'],$tag]);
 }
 if($a==='recommend_hide'){$event=positive('event_id');q('INSERT IGNORE INTO recommendation_feedback(user_id,event_id) VALUES(?,?)',[$u['id'],$event]);}
 recommendationForgetSelection((int)$u['id']);
 message('Recommendation preferences updated.');go('dashboard');
}
function recommendationForgetSelection(int $userId): void {
 if(isset($_SESSION['recommendation_selections'])&&is_array($_SESSION['recommendation_selections']))unset($_SESSION['recommendation_selections'][(string)$userId]);
}
function rankedRecommendationEvents(?array $u): array {
 // All candidates must pass public event publication and future-session rules. Generic scores never use individual data.
 $catalog=function_exists('eventCategoryReady')&&eventCategoryReady();
 $categoryFields=$catalog?',ec.id event_category_id,ec.image_mime event_category_image,ec.icon event_category_icon':'';
 $categoryJoin=$catalog?' LEFT JOIN event_categories ec ON '.eventCategoryMatch('e.category_tag').'=ec.name':'';
 $candidates=all("SELECT e.id,e.title,e.description,e.category_tag,e.published_at,e.venue_id,v.name venue_name$categoryFields,
  (SELECT MIN(s.start_at) FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW()) next_start,
  (SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions es ON es.id=o.session_id WHERE es.event_id=e.id AND t.status='valid' AND t.paid_amount>0) popular
  FROM events e JOIN venues v ON v.id=e.venue_id$categoryJoin WHERE e.status='published' AND (e.visible_before_sales=1 OR e.sales_start<=NOW()) AND EXISTS(SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW()) ORDER BY e.id DESC LIMIT 100");
 $consent=$u?one('SELECT personalized FROM user_consents WHERE user_id=?',[$u['id']]):null;$personal=$u && $consent && (int)$consent['personalized']===1;
 $preferences=[];$booked=[];$favorites=[];$hidden=[];
 if($personal){
  $preferences=array_column(all('SELECT category_tag FROM user_preferences WHERE user_id=?',[$u['id']]),'category_tag');
  $booked=array_column(all("SELECT DISTINCT e.category_tag FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.user_id=? AND o.status='paid'",[$u['id']]),'category_tag');
  $favorites=array_map('intval',array_column(all('SELECT event_id FROM favorites WHERE user_id=?',[$u['id']]),'event_id'));
  $hidden=array_map('intval',array_column(all('SELECT event_id FROM recommendation_feedback WHERE user_id=?',[$u['id']]),'event_id'));
 }
 $scored=[];foreach($candidates as $ev){
  if($personal && in_array((int)$ev['id'],$hidden,true))continue;
  $days=max(1,((int)(time()-strtotime($ev['published_at']??'now'))/86400));
  $score=min(4,(int)$ev['popular']/$days);$personalMatch=false;
  $reasons=[];
  if((int)$ev['popular']>0)$reasons[]='Popular with ticket buyers';
  if($personal){
   if(in_array($ev['category_tag'],$preferences,true)){$score+=5;$personalMatch=true;$reasons[]='Matches your category interests';}
   if(in_array($ev['category_tag'],$booked,true)){$score+=3;$personalMatch=true;$reasons[]='Similar to events you booked';}
   if(in_array((int)$ev['id'],$favorites,true)){$score+=4;$personalMatch=true;$reasons[]='You saved this event';}
  }
  if(!$reasons)$reasons[]='Upcoming at SICC';
  $ev['recommendation_reasons']=$reasons;$ev['personalized_match']=$personalMatch;$ev['popularity_score']=min(4,(int)$ev['popular']/$days);
  $ev['score']=$score;$scored[]=$ev;
 }
 usort($scored,fn($a,$b)=>($b['score']<=>$a['score'])?:strcmp($a['next_start'],$b['next_start'])?:((int)$a['id']<=>(int)$b['id']));
 return $scored;
}
function recommendedEvents(?array $u,int $limit=6): array {
 return array_slice(rankedRecommendationEvents($u),0,min(6,max(0,$limit)));
}
function recommendationDayKey(?DateTimeInterface $instant=null): string {
 $zone=new DateTimeZone('Asia/Kuching');
 $date=$instant===null?new DateTimeImmutable('now',$zone):DateTimeImmutable::createFromInterface($instant)->setTimezone($zone);
 return $date->format('Y-m-d');
}
function recommendationDayOffset(string $day,int $generation,int $salt=0): int {
 $zone=new DateTimeZone('Asia/Kuching');
 $date=DateTimeImmutable::createFromFormat('!Y-m-d',$day,$zone);
 if(!$date||$date->format('Y-m-d')!==$day)throw new InvalidArgumentException('Invalid recommendation rotation day.');
 return ((int)$date->format('Y')*366)+(int)$date->format('z')+max(0,$generation)+$salt;
}
function recommendationPickFromPool(array $pool,int $limit,array &$picked,string $role,array $previousIds,int $rotation): void {
 if($limit<1||!$pool)return;
 $pool=array_values($pool);$offset=$rotation%count($pool);
 if($offset)$pool=array_merge(array_slice($pool,$offset),array_slice($pool,0,$offset));
 $previous=array_fill_keys(array_map('intval',$previousIds),true);
 foreach([true,false] as $avoidPrevious){
  foreach([true,false] as $avoidCategory){
   foreach($pool as $event){
    if(count($picked)>=$limit||count($picked)>6)break 3;
    $id=(int)$event['id'];if(isset($picked[$id]))continue;
    if($avoidPrevious&&isset($previous[$id]))continue;
    $category=(string)$event['category_tag'];
    if($avoidCategory&&in_array($category,array_column($picked,'category_tag'),true))continue;
    $event['selection_role']=$role;$picked[$id]=$event;
   }
  }
 }
}
function recommendationSelectEvents(array $ranked,bool $personal,string $day,int $generation=0,array $previousIds=[]): array {
 if(!$ranked)return [];
 $picked=[];$rotation=recommendationDayOffset($day,$generation);
 $popular=array_values(array_filter($ranked,static fn(array $event):bool=>(int)$event['popular']>0));
 if($personal){
  $personalized=array_values(array_filter($ranked,static fn(array $event):bool=>!empty($event['personalized_match'])));
  $genericPopular=array_values(array_filter($popular,static fn(array $event):bool=>empty($event['personalized_match'])));
  $discovery=array_values(array_filter($ranked,static fn(array $event):bool=>empty($event['personalized_match'])&&(int)$event['popular']===0));
  recommendationPickFromPool($personalized,3,$picked,'personalized',$previousIds,$rotation);
  recommendationPickFromPool($genericPopular,5,$picked,'popular',$previousIds,$rotation+1);
  recommendationPickFromPool($discovery,6,$picked,'discovery',$previousIds,$rotation+2);
  if(count($picked)<6)recommendationPickFromPool($popular,6,$picked,'popular',$previousIds,$rotation+3);
  if(count($picked)<6)recommendationPickFromPool($ranked,6,$picked,'discovery',$previousIds,$rotation+4);
 }else{
  $upcoming=array_values(array_filter($ranked,static fn(array $event):bool=>(int)$event['popular']===0));
  recommendationPickFromPool($popular,5,$picked,'popular',$previousIds,$rotation);
  recommendationPickFromPool($upcoming,6,$picked,'upcoming',$previousIds,$rotation+1);
  if(count($picked)<6)recommendationPickFromPool($ranked,6,$picked,'upcoming',$previousIds,$rotation+2);
 }
 $selected=array_values($picked);
 usort($selected,fn($a,$b)=>($b['score']<=>$a['score'])?:strcmp($a['next_start'],$b['next_start'])?:((int)$a['id']<=>(int)$b['id']));
 return array_slice($selected,0,6);
}
function recommendationAdvanceRefresh(int $userId,string $day): void {
 $key=(string)$userId;
 if(!isset($_SESSION['recommendation_selections'])||!is_array($_SESSION['recommendation_selections']))$_SESSION['recommendation_selections']=[];
 $state=$_SESSION['recommendation_selections'][$key]??[];
 if(!is_array($state))$state=[];
 $previous=$state['event_ids']??$state['previous_event_ids']??[];
 $sameDay=($state['day']??null)===$day;
 $state['previous_event_ids']=array_values(array_map('intval',is_array($previous)?$previous:[]));
 $state['generation']=($sameDay?(int)($state['generation']??0):0)+1;
 $state['day']=$day;$state['event_ids']=[];
 $_SESSION['recommendation_selections'][$key]=$state;
}
function recommendationCurrentSelection(array $u,bool $personal,array $ranked,?DateTimeInterface $instant=null): array {
 $userKey=(string)$u['id'];$day=recommendationDayKey($instant);$mode=$personal?'personalized':'generic';
 if(!isset($_SESSION['recommendation_selections'])||!is_array($_SESSION['recommendation_selections']))$_SESSION['recommendation_selections']=[];
 $state=$_SESSION['recommendation_selections'][$userKey]??[];
 if(!is_array($state))$state=[];
 $sameMode=($state['mode']??null)===$mode;$sameDay=($state['day']??null)===$day;
 $generation=$sameMode&&$sameDay?(int)($state['generation']??0):0;
 $previousIds=[];
 if($sameMode){
  $previousIds=$sameDay?($state['previous_event_ids']??[]):($state['event_ids']??[]);
  if(!is_array($previousIds))$previousIds=[];
 }
 $byId=[];foreach($ranked as $event)$byId[(int)$event['id']]=$event;
 $selected=[];
 if($sameMode&&$sameDay&&is_array($state['event_ids']??null)){
  foreach($state['event_ids'] as $id){$id=(int)$id;if(isset($byId[$id])&&!isset($selected[$id]))$selected[$id]=$byId[$id];}
 }
 if(count($selected)<6){
  $avoid=array_values(array_unique(array_merge(array_map('intval',$previousIds),array_keys($selected))));
  foreach(recommendationSelectEvents($ranked,$personal,$day,$generation,$avoid) as $event){
   $id=(int)$event['id'];if(!isset($selected[$id]))$selected[$id]=$event;
   if(count($selected)>=6)break;
  }
 }
 $selected=array_slice(array_values($selected),0,6);
 $_SESSION['recommendation_selections'][$userKey]=[
  'day'=>$day,'generation'=>$generation,'mode'=>$mode,'event_ids'=>array_map(static fn(array $event):int=>(int)$event['id'],$selected),'previous_event_ids'=>[],
 ];
 return $selected;
}
function recommendationView(array $u): void {
 $consent=one('SELECT * FROM user_consents WHERE user_id=?',[$u['id']]);$personal=(int)($consent['personalized']??0)===1;
 $ranked=rankedRecommendationEvents($u);$events=recommendationCurrentSelection($u,$personal,$ranked);
 $saved=array_map('intval',array_column(all('SELECT event_id FROM favorites WHERE user_id=?',[$u['id']]),'event_id'));
 echo '<section class="recommendation-page">';
 echo '<div class="recommendation-hero"><div class="recommendation-hero-content"><span class="recommendation-eyebrow">'.e(tr('SABAH INTERNATIONAL CONVENTION CENTRE')).'</span><h2>'.e(tr('Find your next SICC experience')).'</h2><p>'.e(tr($personal?'Your recommendations reflect the interests and activity you chose to share.':'Explore popular and upcoming events at SICC.')).'</p><span class="recommendation-privacy-note">'.e(tr($personal?'Personalisation is on · You can change this anytime':'Generic recommendations · Personalisation is off')).'</span></div><div class="recommendation-hero-seal" aria-hidden="true">SICC<span>· SABAH</span></div></div>';
 echo '<div class="recommendation-heading"><div><span class="customer-section-kicker">'.e(tr('CURATED FOR YOUR VISIT')).'</span><h2>'.e(tr($personal?'Recommended for you':'Popular & upcoming events')).'</h2><p>'.e(tr('Upcoming events at the Sabah International Convention Centre.')).'</p></div><div class="recommendation-heading-actions"><a class="btn btn-outline-primary recommendation-explore-all" href="'.e(url('customer_events')).'">'.e(tr('Explore all events')).' <span aria-hidden="true">↗</span></a><form method="post" class="recommendation-refresh-form">'.csrfInput().'<input type="hidden" name="action" value="recommend_refresh"><button class="btn btn-outline-primary recommendation-refresh-button" type="submit" aria-label="'.e(tr('Refresh recommendations')).'" title="'.e(tr('Refresh recommendations')).'"><span aria-hidden="true">↻</span></button></form></div></div>';
 if(!$events)echo '<div class="recommendation-empty"><h3>'.e(tr('No recommendations available right now')).'</h3><p>'.e(tr('Explore all upcoming SICC events or check back later.')).'</p></div>';
 else {
  echo '<div class="recommendation-grid">';
  foreach($events as $event){
   $start=strtotime((string)$event['next_start']);
   $date=$start?date('j',$start).' '.tr(date('F',$start)).' '.date('Y',$start):tr('Date to be announced');
   $time=$start?date('g:i A',$start).' '.tr('MYT'):tr('Time to be announced');
   $category=(string)$event['category_tag'];$tone=abs(crc32($category))%6;
   $icon=!empty($event['event_category_icon'])&&function_exists('eventCategoryIcon')?eventCategoryIcon((string)$event['event_category_icon']):'✦';
   $image=!empty($event['event_category_image'])&&!empty($event['event_category_id'])?url('event_category_image',['id'=>(int)$event['event_category_id']]):null;
   echo '<article class="recommendation-card"><div class="recommendation-thumbnail recommendation-art-tone-'.(int)$tone.'">';
   if($image)echo '<img src="'.e($image).'" alt="" loading="lazy">';
   else echo '<span class="recommendation-art-symbol" aria-hidden="true">'.e($icon).'</span><span class="recommendation-card-mark" aria-hidden="true">SICC</span>';
   echo '<span class="recommendation-category">'.e(tr($category)).'</span></div><div class="recommendation-card-body"><h3>'.e($event['title']).'</h3><div class="recommendation-event-meta"><span>'.e($date).'</span><span>'.e($time).'</span></div><p class="recommendation-venue"><span aria-hidden="true">⌖</span> '.e($event['venue_name']).' · '.e(tr('Sabah International Convention Centre')).'</p><div class="recommendation-why"><strong>'.e(tr('Why recommended')).'</strong><div>';
   foreach($event['recommendation_reasons'] as $reason)echo '<span class="recommendation-reason">'.e(tr($reason)).'</span>';
   echo '</div></div><div class="recommendation-card-actions"><a class="btn btn-primary" href="'.e(url('event_details',['event_id'=>$event['id']])).'">'.e(tr('View event')).'</a>';
   echo postButton('customer_favourite',in_array((int)$event['id'],$saved,true)?'Saved':'Save event','btn recommendation-save-button'.(in_array((int)$event['id'],$saved,true)?' is-saved':''),['event_id'=>$event['id'],'return_to'=>'customer_recommendations']);
   if($personal)echo postButton('recommend_hide','Not interested','btn recommendation-hide-button',['event_id'=>$event['id']]);
   echo '</div></div></article>';
  }
  echo '</div>';
 }
 echo '<details class="recommendation-settings"><summary class="recommendation-settings-summary"><span><span class="customer-section-kicker">'.e(tr('YOUR PRIVACY, YOUR CHOICE')).'</span><strong>'.e(tr('Recommendation settings')).'</strong><small>'.e(tr('Manage personalisation separately from optional marketing emails.')).'</small></span><span class="recommendation-settings-chevron" aria-hidden="true">⌄</span></summary><div class="recommendation-settings-content"><div class="recommendation-settings-grid"><div class="recommendation-setting-card"><h3>'.e(tr('Personalised recommendations')).'</h3><p>'.e(tr('Use your category interests, saved events and paid bookings to tailor event ordering.')).'</p>';
 startForm('recommend_opt');echo '<label class="recommendation-setting-toggle"><input type="checkbox" name="personalized" value="1" '.($personal?'checked':'').'><span><strong>'.e(tr('Allow personalisation')).'</strong><small>'.e(tr('Turn this off to see generic popular or upcoming events.')).'</small></span></label><div class="recommendation-setting-divider"></div><label class="recommendation-setting-toggle"><input type="checkbox" name="promo_email" value="1" '.(!empty($consent['promo_email'])?'checked':'').'><span><strong>'.e(tr('Optional promotional emails')).'</strong><small>'.e(tr('This choice is independent of event personalisation.')).'</small></span></label>';endForm('Save consent');
 echo '</div><div class="recommendation-setting-card"><h3>'.e(tr('Category interests')).'</h3><p>'.e(tr('These interests affect recommendations only when personalisation is enabled.')).'</p><div class="recommendation-interest-list">';
 $tags=all("SELECT DISTINCT category_tag FROM events WHERE category_tag!='' ORDER BY category_tag");$prefs=array_column(all('SELECT category_tag FROM user_preferences WHERE user_id=?',[$u['id']]),'category_tag');
 foreach($tags as $tag){$name=(string)$tag['category_tag'];$isSelected=in_array($name,$prefs,true);echo '<div class="recommendation-interest"><span>'.e(tr($name)).'</span>'.postButton('recommend_preference',$isSelected?'Selected':'Add interest','btn recommendation-interest-toggle'.($isSelected?' is-selected':''),['category_tag'=>$name]).'</div>';}
 if(!$tags)echo '<span class="recommendation-no-interests">'.e(tr('No categories available yet')).'</span>';
 echo '</div></div></div></details></section>';
}
