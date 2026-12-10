<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=[];$_GET=[];
require_once dirname(__DIR__).'/app/i18n.php';
$fixture=['id'=>1,'venue_id'=>2,'venue_name'=>'Mabul','title'=>'Future workshop','description'=>'Example <script>not executable</script>','category_tag'=>'Workshop','status'=>'published','sales_start'=>'2026-12-01 00:00:00','sales_end'=>'2027-01-01 00:00:00','next_session'=>'2027-01-02 09:00:00'];
$queries=[];$isPastVisible=true;$signedIn=false;
function all(string $sql,array $params=[]):array {global $fixture,$queries,$isPastVisible;$queries[]=[$sql,$params];if(str_contains($sql,'MAX(s.start_at)'))return $isPastVisible?[array_replace($fixture,['id'=>2,'title'=>'Previous convention','status'=>'completed','next_session'=>'2026-11-08 09:00:00'])]:[];return [$fixture,array_replace($fixture,['id'=>3,'venue_id'=>3,'title'=>'Unbookable room'])];}
function one(string $sql,array $params=[]):?array {return ['id'=>$params[0],'name'=>$params[0]===2?'Mabul':'VIP Lounge','code'=>'VENUE','capacity'=>20,'status'=>'active','parent_id'=>null];}
function e(mixed $v):string{return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function mbSafe(string $s,int $n):string{return substr($s,0,$n);}
function user():?array {global $signedIn;return $signedIn?['id'=>9,'roles'=>['customer']]:null;}
function eventIsOnSale(array $s):bool{return true;}
function postButton(string $action,string $label,string $class,array $params):string{return '<button>'.e($label).'</button>';}
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
require_once dirname(__DIR__).'/app/public_home.php';
require_once dirname(__DIR__).'/app/experience_ui.php';
require_once dirname(__DIR__).'/shared/EventDetails.php';
function checkHome(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function renderHome(callable $fn):string{ob_start();try{$fn();return (string)ob_get_contents();}finally{ob_end_clean();}}
$future=homeUpcomingEvents();$past=homePreviousEvents();
checkHome(count($future)===1&&$future[0]['id']===1,'Upcoming listing preserves bookable venue filter');
checkHome(substr_count($queries[0][0],'s.start_at>NOW()')===2&&str_contains($queries[0][0],"e.status='published'"),'Upcoming query selects actual future session start times and published events');
checkHome(str_contains($queries[1][0],"e.published_at IS NOT NULL")&&str_contains($queries[1][0],"c.type IN ('paid','free')")&&str_contains($queries[1][0],'f.end_at>NOW()')&&str_contains($queries[1][0],'LIMIT 40'),'Historical query restricts scope and excludes events with future or unfinished sessions');
$html=renderHome(fn()=>homeEventSection($future,false));checkHome(str_contains($html,'id="upcoming-events"')&&str_contains($html,'Book now')&&!str_contains($html,'data-carousel-next')&&str_contains($html,'tabindex="0"'),'Upcoming list uses native keyboard-accessible scrolling and existing booking link');
$signedIn=true;$html=renderHome(fn()=>homeEventSection($past,true));checkHome(str_contains($html,'id="previous-events"')&&str_contains($html,'history=1')&&!str_contains($html,'Book now')&&!str_contains($html,'Save event'),'Past cards have read-only links, no booking or save actions');
$html=renderHome(fn()=>homeEventSection([],true));checkHome(str_contains($html,'No previous events yet'),'Historical empty state');
$html=renderHome(fn()=>homeAboutVenue());checkHome(str_contains($html,'sicc-about-highlights')&&str_contains($html,'lobby.webp')&&str_contains($html,'Reference image only'),'About venue uses existing reference photo and descriptive highlights');
$_GET=['event_id'=>'2','history'=>'1'];$html=renderHome(fn()=>eventDetailsView());checkHome(str_contains($html,'Previous convention')&&str_contains($html,'Bookings are no longer available')&&!str_contains($html,'Book now'),'Historical detail page is read-only');
checkHome(end($queries)[1]===[2],'Historical lookup is parameterised and scoped');
$isPastVisible=false;try{renderHome(fn()=>eventDetailsView());throw new RuntimeException('Hidden event was exposed');}catch(DomainException){echo "PASS Non-public historical event cannot be opened directly\n";}
foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;unset($_GET['lang']);checkHome(homeCopy('Previous Events at SICC')!=='Previous Events at SICC','Historical heading translated for '.$locale);}
foreach(['eventsphere-mark.svg','eventsphere-mark-dark.svg'] as $file){$path=dirname(__DIR__).'/assets/brand/'.$file;checkHome(is_file($path)&&!str_contains(file_get_contents($path),'SICC events only'),'Approved mark exists without tagline: '.$file);}
