<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['locale'=>'en','login_portal'=>'admin'];
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/layout.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function sidebar(string $page,array $params=[]):string{$_GET=['page'=>$page]+$params;ob_start();adminSidebar($page);return (string)ob_get_clean();}
$groups=adminTaskGroups();
check(array_keys($groups)===['Overview','Events','Venue directory','Ticket operations','User account','Customer care','Rewards & offers'],'Sidebar group order');
check($groups['Overview']===[['dashboard','analytics','Sales & analytics'],['report','','Reports']],'Overview has exactly two child links');
foreach([['dashboard',[],true,'?page=dashboard'],['dashboard',['tab'=>'analytics'],false,'?page=dashboard&amp;tab=analytics'],['analytics',[],false,'?page=dashboard&amp;tab=analytics'],['report',[],false,'?page=report'],['dashboard',['tab'=>'finance'],false,'?page=dashboard&amp;tab=analytics'],['dashboard',['tab'=>'events'],false,'?page=dashboard&amp;tab=analytics']] as [$page,$params,$mainActive,$activeHref]){
 $html=sidebar($page,$params);
 preg_match('~<div class="admin-overview-shell[^"]*">.*?</details></div>~s',$html,$match);
 $section=$match[0]??'';
 check(str_contains($section,'<details class="admin-nav-group admin-overview-group" open>')&&substr_count($section,'<a ')===3&&substr_count($section,'>Overview</a>')===1&&!str_contains($section,'Insights'),'Single Overview heading and two children: '.$page.' '.http_build_query($params));
 check(preg_match('~<summary[^>]*>.*?</summary>~s',$section,$summary)===1&&!str_contains($summary[0],'<a ')&&str_contains($summary[0],'admin-overview-chevron'),'Independent native disclosure: '.$page.' '.http_build_query($params));
 check(str_contains($section,'class="admin-overview-link es-nav-group-label" href="?page=dashboard"'.($mainActive?' aria-current="page"':'').'>')&&substr_count($section,'aria-current="page"')===1&&str_contains($section,'href="'.$activeHref.'" aria-current="page"'),'Dashboard link and current destination: '.$page.' '.http_build_query($params));
}
check($groups['Events']===[['events','requests','Event applications'],['events','list','Event directory'],['event_category','list','Event categories'],['session','list','Event sessions']],'Four event destinations');
check($groups['Venue directory']===[['venue','list','Venue directory']],'Single venue destination');
$html=sidebar('venue');
check(!str_contains($html,'Events &amp; venues')&&!str_contains($html,'Venue layouts')&&!str_contains($html,'Venue availability'),'Old sidebar labels removed');
check(str_contains($html,'<details class="admin-nav-group admin-nav-events">'),'Events remains collapsed on venue directory');
check(str_contains($html,'class="customer-side-link admin-nav-direct active" href="?page=venue&amp;task=list" aria-current="page"'),'Venue is direct active link');
foreach([['task'=>'layouts'],['task'=>'blocks'],['task'=>'layout_form'],['task'=>'block_form'],['edit'=>3],['venue_id'=>3]] as $params){
 $html=sidebar('venue',$params);
 check(str_contains($html,'admin-nav-direct active" href="?page=venue&amp;task=list" aria-current="location"'),'Venue remains highlighted: '.http_build_query($params));
 check(str_contains($html,'<details class="admin-nav-group admin-nav-events">'),'Events remains collapsed on venue route: '.http_build_query($params));
}
foreach($groups['Events'] as [$route,$task,$label]){
 $html=sidebar($route,['task'=>$task]);
 check(str_contains($html,'class="customer-side-link active" href="'.e(adminTaskLink($route,$task)).'" aria-current="page"'),'Active event link: '.$label);
 check(!str_contains($html,'admin-nav-direct active'),'Venue inactive on '.$label);
 check(str_contains($html,'<details class="admin-nav-group admin-nav-events" open>'),'Events expands on its own destination: '.$label);
}
$_GET=['page'=>'venue'];
check(array_keys(adminTaskOptions('venue'))===['list','create','layouts','layout_form','blocks','block_form'],'All venue management routes retained');
foreach(['layouts','blocks','layout_form','block_form'] as $task){$_GET=['page'=>'venue','task'=>$task];check(adminTaskCurrent('venue')===$task,'Existing venue task: '.$task);}
check(str_contains(sidebar('dashboard'),'data-nav-search'),'Navigation search retained');
foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;$html=sidebar('venue');check(str_contains($html,e(tr('Events')))&&str_contains($html,e(tr('Venue directory'))),'Translated navigation: '.$locale);}
echo "Offline sidebar tests complete.\n";
