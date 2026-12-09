<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only.');
define('APP_NAME','EventSphere');
$_GET=[];$_POST=[];$_SESSION=[];
$queryLog=[];
$testCategoryCatalog=false;
$testConsent=null;
$testPreferences=[['category_tag'=>'Music']];
$testBooked=[['category_tag'=>'Business']];
$testFavorites=[['event_id'=>103]];
$testHidden=[['event_id'=>104]];
$testTags=[['category_tag'=>'Business'],['category_tag'=>'Music']];
$testEvents=[];
foreach([
 ['id'=>101,'title'=>'Music showcase','category_tag'=>'Music','published_days'=>2,'start_days'=>40,'popular'=>12],
 ['id'=>102,'title'=>'Business forum','category_tag'=>'Business','published_days'=>1,'start_days'=>10,'popular'=>0],
 ['id'=>103,'title'=>'Music workshop','category_tag'=>'Music','published_days'=>5,'start_days'=>20,'popular'=>1],
 ['id'=>104,'title'=>'Music preview','category_tag'=>'Music','published_days'=>3,'start_days'=>30,'popular'=>0],
 ['id'=>105,'title'=>'Arts exhibition one','category_tag'=>'Arts','published_days'=>2,'start_days'=>45,'popular'=>14],
 ['id'=>106,'title'=>'Arts exhibition two','category_tag'=>'Sports','published_days'=>3,'start_days'=>46,'popular'=>8],
 ['id'=>107,'title'=>'Arts exhibition three','category_tag'=>'Arts','published_days'=>4,'start_days'=>47,'popular'=>0],
 ['id'=>108,'title'=>'Arts exhibition four','category_tag'=>'Arts','published_days'=>5,'start_days'=>48,'popular'=>0],
 ['id'=>109,'title'=>'Arts exhibition five','category_tag'=>'Arts','published_days'=>6,'start_days'=>49,'popular'=>0],
] as $fixture){
 $testEvents[]=[
  'id'=>$fixture['id'],'title'=>$fixture['title'],'description'=>'A published SICC event',
  'category_tag'=>$fixture['category_tag'],'published_at'=>date('Y-m-d H:i:s',time()-$fixture['published_days']*86400),
  'venue_id'=>9,'venue_name'=>'Kinabalu Hall',
  'next_start'=>date('Y-m-d H:i:s',time()+$fixture['start_days']*86400),
  'popular'=>$fixture['popular'],
 ];
}
function e(mixed $value):string{return htmlspecialchars((string)($value??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $label):string{return $label;}
function mbSafe(string $value,int $length):string{return substr($value,0,$length);}
function url(string $page,array $params=[]):string{return '?'.http_build_query(array_merge(['page'=>$page],$params));}
function eventCategoryReady():bool{global $testCategoryCatalog;return $testCategoryCatalog;}
function eventCategoryMatch(string $field):string{return $field;}
function one(string $sql,array $params=[]):?array{
 global $queryLog,$testConsent;$queryLog[]=[$sql,$params];
 if(str_contains($sql,'FROM user_consents'))return $testConsent;
 return null;
}
function all(string $sql,array $params=[]):array{
 global $queryLog,$testPreferences,$testBooked,$testFavorites,$testHidden,$testTags,$testEvents;
 $queryLog[]=[$sql,$params];
 if(str_contains($sql,'SELECT e.id,e.title,e.description'))return $testEvents;
 if(str_contains($sql,'SELECT DISTINCT category_tag FROM events'))return $testTags;
 if(str_contains($sql,'SELECT category_tag FROM user_preferences WHERE'))return $testPreferences;
 if(str_contains($sql,'FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e'))return $testBooked;
 if(str_contains($sql,'FROM favorites WHERE user_id=?'))return $testFavorites;
 if(str_contains($sql,'FROM recommendation_feedback WHERE user_id=?'))return $testHidden;
 return [];
}
function postButton(string $action,string $label,string $css='',array $extra=[]):string{
 $html='<form class="d-inline" method="post"><input type="hidden" name="action" value="'.e($action).'">';
 foreach($extra as $key=>$value)$html.='<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
 return $html.'<button class="'.e($css).'">'.e($label).'</button></form>';
}
function startForm(string $action,array $hidden=[]):void{echo '<form method="post"><input type="hidden" name="action" value="'.e($action).'">';}
function endForm(string $label='Save'):void{echo '<button>'.e($label).'</button></form>';}
function csrfInput():string{return '<input type="hidden" name="csrf" value="offline">';}
require_once dirname(__DIR__).'/features/Recommendations.php';
function assertRecommendation(bool $condition,string $message):void{
 if(!$condition){fwrite(STDERR,"FAIL: $message\n");exit(1);}
 echo "PASS: $message\n";
}
function recommendationCardIds(string $html):array{
 preg_match_all('/href="\?page=event_details&amp;event_id=(\d+)"/',$html,$matches);
 return array_map('intval',$matches[1]??[]);
}
$user=['id'=>17];

$testConsent=null;$queryLog=[];
$generic=recommendedEvents($user,100);
$genericMusic=array_values(array_filter($generic,static fn(array $event):bool=>(int)$event['id']===103))[0];
assertRecommendation(in_array('Popular with ticket buyers',$genericMusic['recommendation_reasons'],true),'Generic reasons are based on paid-ticket popularity');
assertRecommendation(count($generic)===6,'The result limit never exceeds six, even when a caller requests more');
assertRecommendation(!in_array('Matches your category interests',$genericMusic['recommendation_reasons'],true),'Without consent, personal interests do not affect or explain recommendations');
assertRecommendation(count(array_filter($queryLog,static fn(array $query):bool=>str_contains($query[0],'FROM user_preferences WHERE')||str_contains($query[0],'FROM recommendation_feedback WHERE')||str_contains($query[0],'FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e')) )===0,'Without consent, personal recommendation signals are not queried');
assertRecommendation(str_contains($queryLog[0][0],"e.status='published'")&&str_contains($queryLog[0][0],'e.visible_before_sales=1 OR e.sales_start<=NOW()')&&str_contains($queryLog[0][0],"s.status='scheduled' AND s.start_at>NOW()"),'Recommendation candidates retain published, visibility and future-session restrictions');

$testConsent=['personalized'=>1,'promo_email'=>0];$queryLog=[];
$personal=recommendedEvents($user,100);
$personalIds=array_map('intval',array_column($personal,'id'));
$music=array_values(array_filter($personal,static fn(array $event):bool=>(int)$event['id']===101))[0];
assertRecommendation(!in_array(104,$personalIds,true),'Personalised recommendations continue to omit hidden events');
assertRecommendation(in_array('Matches your category interests',$music['recommendation_reasons'],true),'Category explanation reflects a matching stored preference');
assertRecommendation(in_array('Similar to events you booked',$music['recommendation_reasons'],true)===false,'Booking explanation is not shown for an unrelated category');
$business=array_values(array_filter($personal,static fn(array $event):bool=>(int)$event['id']===102))[0];
assertRecommendation(in_array('Similar to events you booked',$business['recommendation_reasons'],true),'Booking explanation reflects a matching paid-booking category');
$savedEvent=array_values(array_filter($personal,static fn(array $event):bool=>(int)$event['id']===103))[0];
assertRecommendation(in_array('You saved this event',$savedEvent['recommendation_reasons'],true),'Saved-event explanation reflects an actual favourite signal');
$ranked=rankedRecommendationEvents($user);
$personalSelection=recommendationSelectEvents($ranked,true,'2026-12-10',0);
assertRecommendation(count(array_filter($personalSelection,static fn(array $event):bool=>$event['selection_role']==='personalized'))===3&&count(array_filter($personalSelection,static fn(array $event):bool=>$event['selection_role']==='popular'))===2&&count(array_filter($personalSelection,static fn(array $event):bool=>$event['selection_role']==='discovery'))===1,'Consent-enabled selection targets three personalised, two generic-popular and one discovery event when available');
$genericSelection=recommendationSelectEvents($genericCandidates=rankedRecommendationEvents(null),false,'2026-12-10',0);
assertRecommendation(count($genericSelection)===6&&count(array_filter($genericSelection,static fn(array $event):bool=>$event['selection_role']==='popular'))>=1&&count(array_filter($genericSelection,static fn(array $event):bool=>$event['selection_role']==='upcoming'))>=1,'No-consent selection uses generic popularity, upcoming events and category diversity');
$nextDaySelection=recommendationSelectEvents($genericCandidates,false,'2026-12-11',0,array_column($genericSelection,'id'));
assertRecommendation(array_column($genericSelection,'id')!==array_column($nextDaySelection,'id'),'Date-based rotation changes the daily selection when alternatives exist');
$manualSelection=recommendationSelectEvents($genericCandidates,false,'2026-12-10',1,array_column($genericSelection,'id'));
assertRecommendation(array_column($genericSelection,'id')!==array_column($manualSelection,'id'),'A manual generation selects different eligible events without waiting for the next day');
$zone=new DateTimeZone('Asia/Kuching');
assertRecommendation(recommendationDayKey(new DateTimeImmutable('2026-12-10 23:59:59',$zone))==='2026-12-10'&&recommendationDayKey(new DateTimeImmutable('2026-12-11 00:00:00',$zone))==='2026-12-11','Daily rotation boundary follows Asia/Kuching midnight');
$_SESSION=[];
$beforeMidnight=recommendationCurrentSelection($user,false,$genericCandidates,new DateTimeImmutable('2026-12-10 23:59:59',$zone));
$sameDay=recommendationCurrentSelection($user,false,$genericCandidates,new DateTimeImmutable('2026-12-10 23:59:59',$zone));
$afterMidnight=recommendationCurrentSelection($user,false,$genericCandidates,new DateTimeImmutable('2026-12-11 00:00:00',$zone));
assertRecommendation(array_column($beforeMidnight,'id')===array_column($sameDay,'id')&&array_column($beforeMidnight,'id')!==array_column($afterMidnight,'id'),'Session selection persists before midnight and automatically rotates after midnight');

$testConsent=['personalized'=>0,'promo_email'=>1];$_GET=[];
$testConsent=['personalized'=>0,'promo_email'=>1];$_SESSION=[];
$queryLog=[];ob_start();recommendationView($user);$html=(string)ob_get_clean();
$firstIds=recommendationCardIds($html);
assertRecommendation(str_contains($html,'Generic recommendations · Personalisation is off')&&!str_contains($html,'Matches your category interests'),'Generic page does not display fabricated personalised reasons');
assertRecommendation(str_contains($html,'Why recommended')&&str_contains($html,'Popular with ticket buyers')&&str_contains($html,'View event'),'Cards show evidence-based reasons and event navigation');
assertRecommendation(substr_count($html,'<article class="recommendation-card">')===6,'The rendered page displays no more than six event cards');
assertRecommendation(!str_contains($html,'recommendation-filters')&&!str_contains($html,'customer-event-count')&&!str_contains($html,'recommendation-filter'),'Recommendation category filters and total count are absent');
assertRecommendation(str_contains($html,'href="?page=customer_events"')&&str_contains($html,'Explore all events'),'Explore all events links to the event directory');
assertRecommendation(!str_contains($html,'assets/images/sicc-hero.jpg')&&str_contains($html,'recommendation-art-symbol')&&str_contains($html,'recommendation-art-tone-'),'Fallback cards use differentiated category illustrations instead of repeating the SICC hero');
assertRecommendation(str_contains($html,'name="personalized" value="1" >')&&str_contains($html,'name="promo_email" value="1" checked'),'Personalisation and promotional email consent remain separate controls');
assertRecommendation(str_contains($html,'name="return_to" value="customer_recommendations"'),'Bookmark return navigation is retained');
assertRecommendation(str_contains($html,'<details class="recommendation-settings">')&&!str_contains($html,'<details class="recommendation-settings" open'),'Recommendation settings start collapsed');
assertRecommendation(str_contains($html,'name="action" value="recommend_refresh"')&&str_contains($html,'aria-label="Refresh recommendations"'),'Manual refresh is an accessible CSRF-protected icon button');
ob_start();recommendationView($user);$reloaded=(string)ob_get_clean();
assertRecommendation(recommendationCardIds($reloaded)===$firstIds,'Ordinary reload retains the eligible session selection');
$priorState=$_SESSION['recommendation_selections'][(string)$user['id']];
recommendationAdvanceRefresh((int)$user['id'],recommendationDayKey());
assertRecommendation($_SESSION['recommendation_selections'][(string)$user['id']]['generation']===$priorState['generation']+1&&$_SESSION['recommendation_selections'][(string)$user['id']]['previous_event_ids']===$firstIds,'Manual refresh advances only the session-based selection generation');
ob_start();recommendationView($user);$refreshed=(string)ob_get_clean();
assertRecommendation(recommendationCardIds($refreshed)!==$firstIds,'Manual refresh produces a different eligible selection');
$testCategoryCatalog=true;$testEvents[0]['event_category_id']=12;$testEvents[0]['event_category_image']='image/jpeg';$testEvents[0]['event_category_icon']='music';
$_GET=[];ob_start();recommendationView($user);$catalogHtml=(string)ob_get_clean();
assertRecommendation(str_contains($catalogHtml,'page=event_category_image&amp;id=12'),'Configured category artwork is reused as an event thumbnail');
$testCategoryCatalog=false;

$css=file_get_contents(dirname(__DIR__).'/assets/style.css');
assertRecommendation(is_string($css)&&str_contains($css,'.recommendation-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr))'),'Desktop recommendation layout uses three columns');
assertRecommendation(str_contains($css,'@media(max-width:1199px){.recommendation-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}'),'Tablet recommendation layout uses two columns');
assertRecommendation(str_contains($css,'@media(max-width:650px){.recommendation-grid{grid-template-columns:1fr;'),'Mobile recommendation layout uses one column');
$i18n=file_get_contents(dirname(__DIR__).'/app/i18n.php');
assertRecommendation(is_string($i18n)&&str_contains($i18n,"'Why recommended'=>")&&str_contains($i18n,"'zh-CN'=>")&&str_contains($i18n,"'zh-TW'=>"),'Recommendation interface translations include Simplified and Traditional Chinese');
assertRecommendation(str_contains($i18n,"'Refresh recommendations'=>['ms'=>'Muat semula cadangan'")&&str_contains($i18n,"'zh-CN'=>'刷新推荐'")&&str_contains($i18n,"'zh-TW'=>'重新整理推薦'"),'Refresh control is translated for the supported locales');
$portal=file_get_contents(dirname(__DIR__).'/shared/CustomerPortal.php');
assertRecommendation(is_string($portal)&&str_contains($portal,"'customer_recommendations'"),'Bookmark action retains its recommendation-page return route');
echo "PASS Recommendation offline checks complete.\n";
