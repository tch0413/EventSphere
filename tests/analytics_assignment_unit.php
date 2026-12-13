<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
ob_start(); // Keep CLI fixture output buffered so HTTP status assertions remain testable.
$_SESSION=['locale'=>'en'];$_GET=[];$role='admin';$queries=[];
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $p=[]):string{return '?'.http_build_query(['page'=>$page]+$p);}
function requireLogin():array{global $role;return ['roles'=>[$role]];}
function requireRole(string ...$roles):array{global $role;if(!in_array($role,$roles,true))throw new DomainException('Forbidden');return requireLogin();}
function isAdmin():bool{global $role;return $role==='admin';}
function adminDashboardTab():string{return 'analytics';}
function esSortOrder(string $key):string{return ' ORDER BY c.title';}
function esSortBar(string $key):void{}
function scalar(string $sql,array $args=[]):mixed{global $queries;$queries[]=[$sql,$args];if(str_contains($sql,'COUNT(DISTINCT e.id)'))return in_array('Education',$args,true)||in_array('education',$args,true)?1:0;return 0;}
function all(string $sql,array $args=[]):array{
 global $queries;$queries[]=[$sql,$args];
 if(str_starts_with($sql,'WITH cohort')&&(in_array('Education',$args,true)||in_array('education',$args,true)))return [['event_id'=>7,'title'=>'Education Expo','event_status'=>'completed','sessions'=>1,'orders'=>0,'revenue'=>0,'tickets'=>0,'admissions'=>0,'eligible'=>0,'attended'=>0]];
 return [];
}
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/features/RefundPolicy.php';
require_once dirname(__DIR__).'/shared/ReportCentre.php';
require_once dirname(__DIR__).'/shared/Dashboard.php';
function checkAo(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function aoReject(callable $f,string $message):bool{try{$f();}catch(DomainException $e){return str_contains($e->getMessage(),$message);}return false;}
function aoRender(callable $f):string{ob_start();try{$f();return ob_get_contents();}finally{ob_end_clean();}}
try{
 $today=new DateTimeImmutable('today',new DateTimeZone(APP_TZ));
 $from=$today->modify('-31 days')->format('Y-m-d');$to=$today->modify('-2 days')->format('Y-m-d');
 $p=analyticsPeriod(['range'=>'custom','from'=>$from,'to'=>$to]);
 $_GET=['tab'=>'analytics','range'=>'30d'];
 $html=aoRender('adminAnalyticsOverview');
 checkAo(str_contains($html,'Executive overview')&&substr_count($html,'class="es-an-metric"')===6,'AO-01 overview renders six KPIs');
 $_GET=['tab'=>'analytics','range'=>'custom','from'=>'2020-01-01','to'=>'2020-01-31'];
 $html=aoRender('adminAnalyticsOverview');
 checkAo(str_contains($html,'No records in this period.')&&!str_contains($html,'NaN'),'AO-01 empty period shows explicit no-data state');
 $_GET=['tab'=>'analytics','range'=>'custom','from'=>$from,'to'=>$to];
 $html=aoRender('adminAnalyticsOverview');
 checkAo(str_contains($html,$from.' – '.$to),'AO-02 selected date range shown');
 $_GET=['tab'=>'analytics','range'=>'custom','from'=>$to,'to'=>$from];
 $queries=[];$html=aoRender('adminAnalyticsOverview');
 checkAo(str_contains($html,'End date must be on or after the start date.')&&str_contains($html,'value="'.$to.'"')&&!str_contains($html,'class="es-an-metric"'),'AO-02 reversed period rejected without rendering unrelated metrics');
 checkAo(count($queries)===1&&str_contains($queries[0][0],'SELECT id,title FROM events'),'AO-02 invalid date performs no metrics query');
 foreach(['Education','education','XYZ999'] as $q){
  $data=esInsightsEventPage($p,0,['event_q'=>$q]);
  $html=aoRender(fn()=>esInsightsRenderEventPage($data,$p,0));
  checkAo(str_contains($html,$q==='XYZ999'?'No matching records.':'Education Expo'),'AO-03 '.$q.' search result');
 }
 $queries=[];esInsightsEventPage($p,0,['event_q'=>'Education']);
 checkAo(str_contains($queries[0][0],'LOCATE(LOWER(?)')&&in_array('Education',$queries[0][1],true),'AO-03 case-insensitive bound SQL');
 checkAo(esInsightsDelta(120,100,'money')['percent']===20.0&&esInsightsDelta(0,0,'count')['percent']===0.0&&esInsightsDelta(10,0,'count')['percent']===null,'AO-04 valid and zero-denominator comparisons');
 $_GET=['report_kind'=>'revenue','range'=>'custom','from'=>$to,'to'=>$from,'report_format'=>'pdf','report_scope'=>'filtered','direct_download'=>'1'];
 $queries=[];checkAo(aoReject('esReportCentreDownload','End date must be on or after the start date.')&&$queries===[],'AO-05 invalid report rejected before projection');
 $html=aoRender(fn()=>esReportCentreView('End date must be on or after the start date.'));
 checkAo(str_contains($html,'name="direct_download"')&&str_contains($html,'Download report')&&str_contains($html,'name="report_preview"')&&str_contains($html,'End date must be on or after the start date.'),'AO-05 direct download and optional preview with inline recovery');
 if(!esReportPdfReady()){
  $_GET['from']=$from;$_GET['to']=$to;
  checkAo(aoReject('esReportCentreDownload','PDF download requires the PDF renderer'),'AO-05 missing PDF dependency explicitly reported');
 }
 $role='customer';$queries=[];
 checkAo(aoReject('dashboardView','You do not have permission')&&http_response_code()===403&&$queries===[],'AO-06 customer denied before analytics queries');
 echo "Analytics assignment offline checks completed.\n";
}catch(Throwable $e){fwrite(STDERR,'FAIL '.$e->getMessage()."\n");exit(1);}
