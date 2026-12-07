<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['login_portal'=>'admin','locale'=>'en'];
$fixture=['id'=>1,'full_name'=>'Test Admin','roles'=>['admin']];
$queries=[];
function user():?array {global $fixture;return $fixture;}
function requireLogin():array{return user()??throw new DomainException('Login required');}
function hasRole(string $role):bool{return in_array($role,user()['roles']??[],true);}
function isAdmin():bool{return hasRole('admin');}
function loginPortalForPage(string $page):?string{return null;}
function requireRole(string ...$roles):array{foreach($roles as $role)if(hasRole($role))return requireLogin();throw new DomainException('Forbidden');}
function scalar(string $sql,array $params=[]):mixed{return str_contains($sql,"FROM users WHERE status='active'")?3:0;}
function all(string $sql,array $params=[]):array{global $queries;$queries[]=[$sql,$params];return [];}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function mbSafe(string $s,int $n):string{return substr($s,0,$n);}
function must(bool $ok,string $msg='Invalid'):void{if(!$ok)throw new DomainException($msg);}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
function postButton(string $action,string $label,string $css='btn btn-primary',array $extra=[]):string{
 $out='<form class="d-inline" method="post">'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'">';
 foreach($extra as $key=>$value)$out.='<input type="hidden" name="'.e($key).'" value="'.e($value).'">';
 return $out.'<button class="'.e($css).'" type="submit">'.e(tr($label)).'</button></form>';
}
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/layout.php';
require_once dirname(__DIR__).'/shared/Dashboard.php';
require_once dirname(__DIR__).'/modules/Event.php';
require_once dirname(__DIR__).'/modules/UserAccount.php';
function verify(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException($msg);echo "PASS $msg\n";}
function render(string $page,array $params=[],?callable $body=null):string{$_GET=['page'=>$page]+$params;ob_start();layoutTop('Test');if($body)$body();layoutBottom();return (string)ob_get_clean();}
function linksInHeader(string $html):array{preg_match('~<div class="collapse navbar-collapse[^>]*id="mainNavigation">(.*?)</nav>~s',$html,$nav);preg_match_all('~<a class="nav-link(?: active)?" href="([^"]+)"[^>]*>([^<]+)</a>~',$nav[1]??'',$m);return array_map('html_entity_decode',$m[1]);}
foreach(['dashboard','home','floor','event_details','events','uam','booking','account','mfa','notifications','report','analytics'] as $page){
 $html=render($page);
 verify(linksInHeader($html)===['?page=dashboard','?page=home','?page=floor'],"Consistent admin header on $page");
 verify(!str_contains($html,'id="spaceNavigation"')&&!str_contains($html,'id="managementNavigation"'),"Legacy menus absent on $page");
}
$html=render('dashboard',[],fn()=>dashboardView());
preg_match_all('~<a class="card h-100 admin-metric-link" href="([^"]+)">(.*?)</a>~s',$html,$m);
$destinations=array_map('html_entity_decode',$m[1]);
verify($destinations===['?page=events&task=list','?page=events&application_status=awaiting_review&task=requests','?page=booking&task=list','?page=uam&status=active&task=list'],'All four overview cards link to correct feature and filter');
verify(str_contains($m[2][3],'<div class="stat">3</div>'),'Active user count remains live query result inside link');
verify(substr_count($html,'admin-quick-action')===5,'Five quick actions retain their own link styles');
$queries=[];$html=render('events',['task'=>'requests','application_status'=>'awaiting_review'],fn()=>eventView());
verify(str_contains($queries[0][0],"WHERE a.status IN ('pending','under_review')"),'Pending applications query matches dashboard count');
verify(str_contains($html,'value="awaiting_review" selected'),'Pending filter is visibly selected');
verify(str_contains($html,'application_status=awaiting_review&amp;lang=ms'),'Language links preserve application filter');
$queries=[];render('events',['task'=>'requests'],fn()=>eventView());verify(!str_contains($queries[0][0],'WHERE a.status'),'All applications remain available');
$queries=[];render('events',['task'=>'requests','application_status'=>['bad']],fn()=>eventView());verify(!str_contains($queries[0][0],'WHERE a.status'),'Malformed application filter safely falls back');
$queries=[];$html=render('uam',['task'=>'list','status'=>'active'],fn()=>uamView('uam'));
verify(str_contains($queries[0][0],'u.status=?')&&$queries[0][1]===['active'],'Active user card reaches parameterized active account filter');
verify(str_contains($html,'value="active" selected'),'Active status visibly selected');
$fixture=null;$html=render('home');verify(!in_array('?page=dashboard',linksInHeader($html),true),'Guest header does not expose dashboard');
$fixture=['id'=>7,'full_name'=>'Customer','roles'=>['customer']];$_SESSION['login_portal']='customer';$html=render('home');verify(str_contains($html,'id="customerSidebar"')&&!str_contains($html,'id="adminSidebar"'),'Customer navigation preserved');
$fixture=['id'=>8,'full_name'=>'Organizer','roles'=>['organiser']];$_SESSION['login_portal']='organiser';$html=render('home');
verify(substr_count($html,'href="?page=rewards"')===1&&str_contains($html,'Promotional campaigns'),'Organizer Rewards navigation appears once under Management');
