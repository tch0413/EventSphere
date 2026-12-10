<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=['login_portal'=>'organiser','locale'=>'en'];
$event=['id'=>7,'title'=>'Culinary <Convention>','description'=>'Historical event','status'=>'completed','venue_name'=>'Mantanani','category_tag'=>'Convention','first_start'=>'2024-03-08 09:00:00'];
$upcoming=['id'=>8,'title'=>'Future workshop','description'=>'Future event','status'=>'published','venue_name'=>'Mabul','category_tag'=>'Workshop','first_start'=>'2090-03-08 09:00:00'];
$assigned=true;$admin=false;$role='organiser';$queries=[];$updates=0;$notices=[];$lockedId=7;
function localeCode():string{return 'en';}function tr(string $s):string{return $s;}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $p,array $params=[]):string{return '?'.http_build_query(['page'=>$p]+$params);}
function b(string $s,string $class='secondary'):string{return '<span>'.e($s).'</span>';}
function mbSafe(string $s,int $n):string{return substr($s,0,$n);}
function money(mixed $v):string{return 'RM '.number_format((float)$v,2);}
function esUiIcon(string $s):string{return '';}
function panel(string $s):void{echo '<section><h2>'.e($s).'</h2>';}function endPanel():void{echo '</section>';}
function tbl(array $headers,array $rows):void{foreach($rows as $r)echo implode(' ',$r);}
function requireLogin():array{global $role;return ['id'=>42,'roles'=>[$role]];}
function requireRole(string ...$roles):array{must(in_array(requireLogin()['roles'][0],$roles,true),'Forbidden');return requireLogin();}
function hasRole(string $r):bool{return in_array($r,requireLogin()['roles'],true);}function isAdmin():bool{global $admin;return $admin;}
function must(bool $ok,string $msg='Invalid'):void{if(!$ok)throw new DomainException($msg);}
function eventAllowed(int $id,string $mode='view'):bool{return true;}
function positive(string $key):int{return (int)$_POST[$key];}function req(string $key,int $max=100):string{return $_POST[$key];}
function tx(callable $fn):mixed{return $fn();}
function notify(int $id,string $subject,string $body):void{global $notices;$notices[]=[$id,$subject,$body];}
function eventCategoryPostedTag(?string $previous=null):string{return $_POST['category_tag']??$previous;}
function audit(string $action,string $entity,int $id=0,string $detail=''):void{}
function message(string $text,string $type='success'):void{}
function go(string $page,array $params=[]):never{throw new LogicException('redirect');}function q(string $sql,array $params=[]):void{global $updates;$updates++;}
function scalar(string $sql,array $args=[]):int{global $queries;$queries[]=[$sql,$args];return 2;}
function one(string $sql,array $args=[]):?array{global $queries,$event,$upcoming,$assigned,$lockedId;$queries[]=[$sql,$args];
 if(str_contains($sql,'confirmed,COALESCE'))return ['confirmed'=>5,'gross'=>'125.00'];
 if(str_contains($sql,'eligible_checkins'))return ['issued'=>14,'eligible'=>12,'eligible_checkins'=>9,'checkins'=>10,'avg_paid'=>'8.50'];
 if(str_contains($sql,'eo.user_id=?'))return $assigned&&$args[1]===42?($args[0]===7?$event:($args[0]===8?$upcoming:null)):null;
 if(str_contains($sql,'FOR UPDATE'))return $lockedId===8?$upcoming:$event;
 throw new RuntimeException('Unexpected query: '.$sql);
}
function all(string $sql,array $args=[]):array{global $queries,$event,$upcoming;$queries[]=[$sql,$args];
 if(str_contains($sql,'SELECT DISTINCT u.id FROM users'))return [['id'=>12],['id'=>20]];
 if(str_contains($sql,'GROUP BY tc.name'))return [['category'=>'General','tickets'=>14]];
 if(str_contains($sql,'GROUP BY DATE'))return [['day'=>'2024-03-01','bookings'=>2],['day'=>'2024-03-08','bookings'=>3]];
 if(str_contains($sql,'WHERE EXISTS'))return [$event,$upcoming];
 if(str_contains($sql,'event_sessions WHERE event_id=?'))return [['status'=>'scheduled','start_at'=>$args[0]===8?'2090-03-08 09:00:00':'2024-03-08 09:00:00']];
 throw new RuntimeException('Unexpected query: '.$sql);
}
require_once dirname(__DIR__).'/modules/Event.php';
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
function denied(callable $f,string $label):void{try{$f();}catch(DomainException){ck(true,$label);return;}ck(false,$label);}
function render(callable $f):string{ob_start();$f();return (string)ob_get_clean();}
$now='2026-12-10 12:00:00';$future=[['status'=>'scheduled','start_at'=>'2090-03-08 09:00:00']];$past=[['status'=>'scheduled','start_at'=>'2024-03-08 09:00:00']];
foreach(['draft','published','postponed'] as $status)ck(oeEditable(['status'=>$status],$future,$now),"Upcoming $status editable");
foreach(['completed','ongoing','cancelled','archived'] as $status)ck(!oeEditable(['status'=>$status],$future,$now),"$status is read-only");
ck(!oeEditable(['status'=>'published'],$past,$now)&&!oeEditable(['status'=>'draft'],[],$now)&&!oeEditable(['status'=>'published'],array_merge($future,$past),$now),'Past or missing scheduled sessions cannot be edited');
ck(oeInt(['7'])===0&&oeInt('-7')===0&&oeInt('7')===7,'Malformed IDs rejected');
$_GET=[];$h=render(fn()=>oeDirectory(requireLogin()));ck(!str_contains($h,'<button')&&!str_contains($h,'btn ')&&!str_contains($h,'type="radio"')&&str_contains($h,'data-oe-row')&&str_contains($h,'page=events&amp;id=7')&&str_contains($h,'page=events&amp;id=8'),'Button-free event list links directly to details');
$_GET=['selected'=>'99'];$h=render(fn()=>oeDirectory(requireLogin()));ck(!str_contains($h,'id=99'),'Forged selection does not appear');
$h=render(fn()=>oeExportControl(7));ck(str_contains($h,'Export report')&&str_contains($h,'id=7')&&str_contains($h,'report_preview=xlsx')&&str_contains($h,'report_preview=pdf')&&str_contains($h,'report_preview=csv')&&!str_contains($h,'report_format=')&&!str_contains($h,'Preview report'),'Export control scoped to selected event');
$assigned=false;denied(fn()=>oeAssignedEvent(7,true),'Unassigned event denied');$assigned=true;denied(fn()=>oeAssignedEvent(8,true),'Noncompleted performance denied');$role='customer';denied(fn()=>oeAssignedEvent(7,true),'Customer denied performance');$role='organiser';
$d=oePerformanceData(oeAssignedEvent(7,true));ck($d['confirmed']===5&&$d['issued']===14&&$d['checkins']===10&&(float)$d['rate']===75.0&&$d['gross']==='125.00','Real data projection and eligible attendance ratio');
$h=render(fn()=>oePerformanceView(7));ck(str_contains($h,'RM 125.00')&&str_contains($h,'75.0%')&&str_contains($h,'report_preview=xlsx')&&!str_contains($h,'vs. last')&&!str_contains($h,'+12%'),'Performance renders values and scoped export without comparison badges');
$groups=oeReportGroups($event,$d);
ck(count($groups)===6&&$groups['Performance overview'][0][1]===5&&$groups['Cumulative confirmed bookings'][1][1]===5,'Grouped report uses recorded values and cumulative totals');
foreach(['xlsx','pdf','csv'] as $fmt){$_GET=['report_preview'=>$fmt];$preview=render(fn()=>oePerformanceView(7));ck(str_contains($preview,'data-oe-report-preview')&&str_contains($preview,'report_format='.$fmt)&&str_contains($preview,'organiser_performance=1')&&str_contains($preview,'event_id=7'),'Format preview is authorised and download is a separate confirmation: '.$fmt);}
$_GET=['report_preview'=>['xlsx']];denied(fn()=>oePerformanceView(7),'Malformed preview rejected');$_GET=[];
$csv=oeReportCsvBytes($groups);ck(str_contains($csv,'125.00')&&str_contains($csv,'75.0%')&&str_contains($csv,'Metric definitions'),'CSV preserves raw values and grouped headings');
$book=oeReportXlsxBytes($event,$groups);ck(str_contains($book,'mergeCell ref=')&&!str_contains($book,'<autoFilter')&&str_contains($book,'<v>125.00</v>'),'Grouped spreadsheet has merged headings and numeric money');
$body=oeReportBody($event,$groups);ck(str_contains($body,'Culinary &lt;Convention&gt;')&&!str_contains($body,'<Convention>')&&str_contains($body,'RM 125.00'),'PDF layout uses escaped data and formatted metrics');
ck(!str_contains(file_get_contents(dirname(__DIR__).'/modules/Event.php'),'oeExportControl($id)'),'Event details do not expose export control');
$h=render(fn()=>oeReadOnly($event));ck(!str_contains($h,'<input')&&!str_contains($h,'<textarea')&&!str_contains($h,'Save changes'),'Completed details are display-only');
$_POST=['action'=>'event_update','id'=>7,'title'=>'Changed','description'=>'Changed'];denied(fn()=>eventHandle(),'Direct completed-event POST denied');ck($updates===0,'Rejected POST makes no database writes');
$notices=[];ck(!oeNotifyDetailsChanged($upcoming,$upcoming['title'],$upcoming['description'],$upcoming['category_tag'])&&$notices===[],'Unchanged details do not notify');
$lockedId=8;$_POST=['action'=>'event_update','id'=>8,'title'=>'Updated workshop','description'=>'Future event','category_tag'=>'Workshop'];
try{eventHandle();ck(false,'Successful save redirects');}catch(LogicException $ex){ck($ex->getMessage()==='redirect','Successful save redirects');}
ck($updates===1&&array_column($notices,0)===[12,20]&&str_contains($notices[0][2],'Event title'),'Successful organiser save queues affected customer and admin notices');
$recQuery=array_values(array_filter($queries,fn($q)=>str_contains($q[0],'SELECT DISTINCT u.id FROM users')))[0];ck($recQuery[1]===[8,8]&&str_contains($recQuery[0],"r.role='admin'")&&str_contains($recQuery[0],"r.role='customer'")&&str_contains($recQuery[0],"u.status='active'")&&str_contains($recQuery[0],"o.status='paid'"),'Recipient query scopes customers to selected event and active admins');
$queries=[];foreach(['completed','published'] as $st){$event['status']=$st;try{oeAssignedEvent(7,true);}catch(DomainException){}}ck(count($queries)===2&&$queries[0][1]===[7,42],'Assignment guard uses signed-in user ID');
echo "Organiser event workspace offline tests completed.\n";
