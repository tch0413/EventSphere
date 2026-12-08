<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
// Offline fixture: read-only SQL capture; no local database connection or credentials.
$_SESSION=['locale'=>'en'];$_GET=[];$queries=[];$fixture=['id'=>1,'roles'=>['admin'],'status'=>'active'];
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $p=[]):string{return '?'.http_build_query(['page'=>$page]+$p);}
function mbSafe(string $s,int $n):string{return substr($s,0,$n);}
function must(bool $v,string $s='Denied'):void{if(!$v)throw new DomainException($s);}
function requireRole(string ...$r):array{global $fixture;must((bool)array_intersect($fixture['roles'],$r));return $fixture;}
function record(string $sql,array $args):void{global $queries;must(substr_count($sql,'?')===count($args),'Parameter mismatch');must((bool)preg_match('/^(SELECT|WITH)\b/i',$sql),'Only read-only SQL allowed');$queries[]=[$sql,$args];}
function scalar(string $sql,array $args=[]):mixed{record($sql,$args);if(str_contains($sql,'information_schema'))return 9;if(str_contains($sql,'FROM event_organisers'))return 0;if(str_contains($sql,'MIN('))return '2026-01-01 00:00:00';return 1;}
function all(string $sql,array $args=[]):array{record($sql,$args);
 if(str_starts_with($sql,'WITH cohort'))return [['event_id'=>7,'title'=>'Test <event>','event_status'=>'completed','sessions'=>2,'orders'=>4,'revenue'=>'1234.50','tickets'=>8,'admissions'=>6,'eligible'=>8,'attended'=>6]];
 if(str_contains($sql,' eligible,'))return [['eligible'=>10,'admitted'=>8]];
 if(str_contains($sql,'DATE_FORMAT'))return [['bucket'=>substr((string)$args[0],0,10),'value'=>str_contains($sql,'SUM(')?120:12]];
 if(str_contains($sql,'SELECT id,title FROM events'))return [['id'=>7,'title'=>'Test <event>']];
 if(str_starts_with($sql,'SELECT c.*,m.category'))return [['id'=>12,'user_id'=>1,'event_id'=>7,'type'=>'booking','category'=>'booking','subject'=>'Test <case>','priority'=>'high','workflow'=>'open','status'=>'open','response_due_at'=>null,'organiser_id'=>null,'assigned_to'=>null]];
 if(str_starts_with($sql,'SELECT c.*,o.booking_ref'))return [['id'=>13,'type'=>'refund','subject'=>'Ticket refund','description'=>'Reason: Other reason.','approval_status'=>'pending','financial_status'=>'pending','estimate'=>'120.00','booking_ref'=>'BK-1','full_name'=>'Test customer']];
 if(str_contains($sql,'SELECT v.*,e.title'))return [['id'=>3,'name'=>'Policy test','version_no'=>2,'event_id'=>7,'category_id'=>null,'published_at'=>'2026-11-02 12:00:00','fee_refundable'=>0,'is_current'=>1]];
 if(str_contains($sql,'FROM refund_tiers'))return [['minimum_seconds'=>31*86400,'percentage'=>100]];
 return [];
}
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/admin_tasks.php';
require_once dirname(__DIR__).'/features/SupportCare.php';
require_once dirname(__DIR__).'/features/SupportCareView.php';
require_once dirname(__DIR__).'/features/RefundPolicy.php';
require_once dirname(__DIR__).'/shared/ReportCentre.php';
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
if(($argv[1]??'')==='--export'){
 $_GET=['report_kind'=>$argv[2]??'events','range'=>'custom','from'=>'2026-11-01','to'=>'2026-11-05','event_id'=>'7','report_format'=>'csv','report_scope'=>'filtered'];
 // All paths exercise actual delivery with CSV; check date/event binding before exit.
 register_shutdown_function(function(){global $queries;foreach($queries as [$sql,$args])if(str_contains($sql,'2026-11')||str_contains($sql,'submitted_at>=?')||str_contains($sql,'published_at>=?')||str_starts_with($sql,'WITH cohort')){if(!in_array('2026-11-01 00:00:00',$args,true)||!in_array(7,$args,true))fwrite(STDERR,"Missing report filter\n");}});
 esReportCentreDownload();
}
try{
 $p=analyticsPeriod(['range'=>'custom','from'=>'2026-11-01','to'=>'2026-11-05']);$previous=esInsightsPreviousPeriod($p);
 check($previous['from']==='2026-10-27'&&$previous['to']==='2026-10-31'&&$previous['end_exclusive']==='2026-11-01'&&count($previous['keys'])===5,'Previous period has equal length, no overlap');
 $leap=esInsightsPreviousPeriod(['from'=>'2024-03-01','end_exclusive'=>'2024-03-03']);check($leap['from']==='2024-02-28'&&$leap['to']==='2024-02-29','Leap-day comparison boundaries');
 $up=esInsightsDelta(120,100,'money');$down=esInsightsDelta(80,100,'count');$flat=esInsightsDelta(0,0,'count');$new=esInsightsDelta(10,0,'count');$missing=esInsightsDelta(null,60,'percent');$rate=esInsightsDelta(69.7,66.3,'percent');
 check($up['percent']===20.0&&$up['difference']===20.0&&$up['direction']==='up','Increase computes percentage and amount');
 check($down['percent']===-20.0&&$down['difference']===-20.0&&$down['direction']==='down','Decrease computes percentage and amount');
 check($flat['percent']===0.0&&$flat['direction']==='flat','Zero versus zero is neutral');
 check($new['percent']===null&&$new['difference']===10.0&&$new['direction']==='up','Nonzero from zero has no invented percentage');
 check($missing['direction']==='na'&&$missing['difference']===null,'No eligible attendance denominator is not comparable');
 check(abs($rate['difference']-3.4)<.0001&&str_contains(esInsightsChangeHtml($rate,'percent'),'+3.4 pp'),'Attendance reports percentage-point difference');
 check(str_contains(esInsightsChangeHtml($up,'money'),'↑')&&str_contains(esInsightsChangeHtml($up,'money'),'+RM 20.00')&&str_contains(esInsightsChangeHtml($down,'count'),'↓')&&str_contains(esInsightsChangeHtml($flat,'count'),'0.0%'),'Indicator markup shows direction and actual difference');
 check(str_contains(esInsightsIcon('attendance'),'m15.5 17 1.7 1.7 3.2-3.5'),'Attendance uses person with tick icon');
 $data=esAnalyticsDataSet($p,7);$queries=[];$comparison=esInsightsComparison($data,$p,7);
 check(count($comparison['changes'])===6&&count($queries)===6,'All six KPI comparisons are calculated');
 foreach($queries as [$sql,$args])check(in_array(7,$args,true)&&in_array('2026-10-27 00:00:00',$args,true)&&in_array('2026-11-01 00:00:00',$args,true),'Prior query is parameterized with same event and exact boundaries');
 check(array_column(adminTaskGroups()['Overview'],2)===['Sales & analytics','Reports'],'Overview has two child destinations');
 $_GET=['tab'=>'finance'];check(adminAnalyticsSection()==='sales','Legacy finance URL opens revenue tab');$_GET=['tab'=>'events'];check(adminAnalyticsSection()==='breakdown','Legacy event URL opens event performance tab');
 $queries=[];$rows=esInsightsEventRows($p,7,'a%_',15);$args=$queries[0][1];check(in_array('%a!%!_%',$args,true)&&in_array(7,$args,true),'Event search escapes wildcard and binds scope');
 check(esInsightsEventExportRows($rows)[0][5]===1234.5&&esInsightsEventExportRows($rows)[0][8]==='75.0%','Event comparison preserves monetary and attendance data');
 esInsightsEventRows(null,7);check(str_contains(end($queries)[0],'events e LEFT JOIN event_sessions'),'All-time event report includes events without sessions');
 $_GET=['report_kind'=>'tickets'];ob_start();esReportCentreView();$h=ob_get_clean();check(substr_count($h,'class="es-report-choice')===7&&str_contains($h,'value="tickets"')&&str_contains($h,'Test &lt;event&gt;')&&!str_contains($h,'<table'),'Report centre has six choices, escaped labels and no automatically rendered table');
 check(preg_match('~<header class="es-report-centre-hero">(.*?)</header>~s',$h,$hero)===1&&!str_contains($hero[1],'<svg')&&str_contains($h,'type="submit"')&&str_contains($h,'Generate report'),'Report banner has no decorative icon; download action retained');
 check(esReportCentrePeriod(['range'=>'all'])===null&&esReportCentrePeriod(['range'=>'custom','from'=>'2026-11-01','to'=>'2026-11-05'])['to']==='2026-11-05','Report date options support all time and validated custom dates');
 $denied=false;try{esReportCentreKind(['report_kind'=>['bad']]);}catch(DomainException){$denied=true;}check($denied,'Invalid report kind rejected');
 $fixture['roles']=['organiser'];$queries=[];$denied=false;try{esReportCentreDownload();}catch(DomainException){$denied=true;}check($denied&&$queries===[],'Non-admin denied before any Report Centre query');
 foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;check(esInsightsText('Report centre')!=='Report centre'&&esInsightsText('No comparable data')!=='No comparable data',"$locale translates report and comparison labels");}
 echo "Insights consolidation offline checks completed.\n";
}catch(Throwable $ex){fwrite(STDERR,'FAIL '.$ex->getMessage()."\n");exit(1);}
