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
check(array_keys($groups)===['Insights','Events','Venue directory','Ticket operations','User account','Customer care','Rewards & offers'],'Sidebar group order');
check($groups['Events']===[['events','requests','Event applications'],['events','list','Event directory'],['event_category','list','Event categories'],['session','list','Event sessions']],'Four event destinations');
check($groups['Venue directory']===[['venue','list','Venue directory']],'Single venue destination');
$html=sidebar('venue');
check(!str_contains($html,'Events &amp; venues')&&!str_contains($html,'Venue layouts')&&!str_contains($html,'Venue availability'),'Old sidebar labels removed');
check(str_contains($html,'class="admin-nav-group admin-nav-events" open'),'Events expandable and open on venue page');
check(str_contains($html,'class="customer-side-link admin-nav-direct active" href="?page=venue&amp;task=list" aria-current="page"'),'Venue is direct active link');
foreach([['task'=>'layouts'],['task'=>'blocks'],['task'=>'layout_form'],['task'=>'block_form'],['edit'=>3],['venue_id'=>3]] as $params){
 check(str_contains(sidebar('venue',$params),'admin-nav-direct active" href="?page=venue&amp;task=list" aria-current="location"'),'Venue remains highlighted: '.http_build_query($params));
}
foreach($groups['Events'] as [$route,$task,$label]){
 $html=sidebar($route,['task'=>$task]);
 check(str_contains($html,'class="customer-side-link active" href="'.e(adminTaskLink($route,$task)).'" aria-current="page"'),'Active event link: '.$label);
 check(!str_contains($html,'admin-nav-direct active'),'Venue inactive on '.$label);
}
$_GET=['page'=>'venue'];
check(array_keys(adminTaskOptions('venue'))===['list','create','layouts','layout_form','blocks','block_form'],'All venue management routes retained');
foreach(['layouts','blocks','layout_form','block_form'] as $task){$_GET=['page'=>'venue','task'=>$task];check(adminTaskCurrent('venue')===$task,'Existing venue task: '.$task);}
check(str_contains(sidebar('dashboard'),'data-nav-search'),'Navigation search retained');
foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;$html=sidebar('venue');check(str_contains($html,e(tr('Events')))&&str_contains($html,e(tr('Venue directory'))),'Translated navigation: '.$locale);}
echo "Offline sidebar tests complete.\n";
