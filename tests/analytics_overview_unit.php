<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
// Read-only fixture: exercise rendering and parameter scope without touching the user's database.
$_SESSION=['locale'=>'en'];$_GET=[];$queries=[];$role='admin';
function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $p=[]): string {return '?'.http_build_query(['page'=>$page]+$p);}
function requireRole(string ...$roles): array {global $role;if(!in_array($role,$roles,true))throw new DomainException('Forbidden');return ['roles'=>[$role]];}
function scalar(string $sql,array $params=[]): mixed{return 1;}
function all(string $sql,array $params=[]): array {
 global $queries;$queries[]=[$sql,$params];
 if(str_contains($sql,'reason_prefix'))return [['type'=>'refund','approval_status'=>'pending','financial_status'=>'none','subject'=>'','description'=>'','case_count'=>2]];
 if(str_contains($sql,' eligible,'))return [['eligible'=>10,'admitted'=>8]];
 if(str_contains($sql,'MAX(EXISTS'))return [['label'=>'With ticket categories','value'=>1],['label'=>'With ticket categories','value'=>1],['label'=>'No active ticket categories','value'=>1]];
 if(str_contains($sql,'SELECT c.type label'))return [['label'=>'paid','value'=>75],['label'=>'free','value'=>20],['label'=>'complimentary','value'=>5]];
 if(str_contains($sql,'SELECT c.name label'))return [['label'=>'General','value'=>50],['label'=>'VIP <script>','value'=>25]];
 if(str_contains($sql,'CONCAT(e.title'))return [['label'=>'Sample event #1','value'=>12]];
 if(str_contains($sql,'o.status label'))return [['label'=>'paid','value'=>4],['label'=>'expired','value'=>1]];
 if(str_contains($sql,'DATE_FORMAT'))return [['bucket'=>'2026-11-01','value'=>12]];
 return [];
}
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/features/RefundPolicy.php';
require_once dirname(__DIR__).'/shared/AdminAnalytics.php';
function checkOverview(bool $ok,string $message): void {if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
try{
 $p=analyticsPeriod(['range'=>'custom','from'=>'2026-11-01','to'=>'2026-11-05']);
 $data=esAnalyticsDataSet($p,7);
 checkOverview(array_sum($data['ticket_types'])===100.0,'Full paid/free/complimentary ticket distribution');
 checkOverview(array_sum($data['ticket_categories'])===75.0,'Paid-ticket categories have a separate denominator');
 checkOverview($data['event_config']['With ticket categories']===2.0&&array_sum($data['event_config'])===3.0,'Event configuration counts each event once and aggregates duplicate labels');
 checkOverview($data['attendance']['Eligible tickets']===10&&$data['attendance']['Checked in']===8,'Attendance uses a single eligible cohort');
 checkOverview(esAnalyticsPercent(8,10)==='80.0%'&&esAnalyticsPercent(0,0)==='—','Attendance percentage handles zero denominator');
 checkOverview(array_sum(esAnalyticsRefundStatuses($data['refunds']))===2,'Refund status breakdown is complete');
 foreach($queries as [$sql,$params]){checkOverview(substr_count($sql,'?')===count($params)&&in_array(7,$params,true),'Bound date/event filters: '.substr($sql,0,32));}
 $mix=esAnalyticsTopMix(['A'=>30,'B'=>20,'C'=>10,'D'=>9,'E'=>8,'F'=>7,'G'=>6,'H'=>5]);
 checkOverview(count($mix)===6&&array_sum($mix)===95,'Other categories retain full distribution total');
 $d=esAnalyticsDonut(['VIP <script>'=>25,'General'=>75]);
 checkOverview(str_contains($d,'25 (25.0%)')&&str_contains($d,'75 (75.0%)')&&str_contains($d,'&lt;script&gt;')&&!str_contains($d,'<script>'),'Donut tooltips show exact counts, shares and escaped text');
 checkOverview(substr_count($d,'class="es-an-slice"')===2&&str_contains($d,'tabindex="0"'),'Donut uses separately focusable arc paths');
 checkOverview(str_contains(esAnalyticsDonut(['A'=>100]),'A 65 65 0 1 1 90 155'),'Single category renders a complete circle');
 checkOverview(!str_contains(esAnalyticsDonut(['A'=>0]),'<svg'),'Zero distribution renders a compact empty state');
 $line=analyticsSvg(['2026-11-01'=>12,'2026-11-02'=>5],'money');$bars=analyticsSvg(['2026-11-01'=>12,'2026-11-02'=>5],'count',false,'bar');
 checkOverview(str_contains($line,'es-an-line')&&str_contains($line,'RM 12.00')&&str_contains($bars,'es-an-col')&&!str_contains($bars,'es-an-line'),'Revenue uses line charts and counts use columns');
 checkOverview(str_contains(analyticsBarSvg(['Full name <tag>'=>12],'count'),'Full name &lt;tag&gt; · 12'),'Ranked bars expose full labels and exact values');
 ob_start();esAnalyticsRenderOverview($data,$p,7,'overview');$html=ob_get_clean();
 checkOverview(substr_count($html,'class="es-an-metric"')===6&&str_contains($html,'80.0%')&&str_contains($html,'es-an-donut'),'Six KPIs and diverse chart types render');
 checkOverview(str_contains($html,'Open-admission headcount is not recorded')&&str_contains($html,'Event views are not recorded'),'Unsupported metrics explicitly disclosed');
 $rows=esAnalyticsExportRows($data);checkOverview(count($rows)>25&&in_array(['Attendance rate','Attendance rate',80.0,'%'],$rows,true),'Export data includes raw metric rows and cohort rate');
 $role='customer';$queries=[];$denied=false;try{adminAnalyticsOverview();}catch(DomainException $ex){$denied=true;}
 checkOverview($denied&&count($queries)===0,'Non-admin denied before analytics data query');
 foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;checkOverview(esAnalyticsText('Ticket mix')!=='Ticket mix',"$locale localizes new analytics navigation");}
 $css=file_get_contents(dirname(__DIR__).'/assets/analytics-overview.css');$js=file_get_contents(dirname(__DIR__).'/assets/analytics-overview.js');
 checkOverview(str_contains($css,'prefers-reduced-motion')&&str_contains($js,'motion.matches')&&str_contains($js,'IntersectionObserver')&&str_contains($js,'anStarted'),'Startup animations are one-time and respect reduced motion');
 echo "Animated analytics overview checks completed.\n";
}catch(Throwable $ex){fwrite(STDERR,'FAIL '.$ex->getMessage()."\n");exit(1);}
