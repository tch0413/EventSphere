<?php
declare(strict_types=1);
// Test the real preview/export dispatch without loading DB or account credentials.
if(PHP_SAPI!=='cli')exit;
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $s):string{return $s;}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function layoutTop(string $title):void{echo '<main data-test-layout>';}
function layoutBottom():void{echo '</main>';}
require_once __DIR__.'/../shared/ReportExport.php';
if(($argv[1]??'')==='--fixture'){
 $GLOBALS['esReportCentrePreviewParams']=['report_kind'=>'refunds','report_scope'=>'filtered','report_format'=>'csv','report_summary'=>'1','range'=>'custom','event_id'=>7,'from'=>'2026-01-01','to'=>'2026-01-02'];
 $rows=[];for($i=1;$i<=65;$i++)$rows[]=['Case '.$i.' <tag>',100.50];
 esReportDeliver('Refund_Requests','Refund requests',[['Case',24],['Amount',22,'money']],$rows,'csv','All matching records',true,['Test report filter']);
}
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException('FAIL '.$msg);echo 'PASS '.$msg.PHP_EOL;}
$proc=proc_open([PHP_BINARY,__FILE__,'--fixture'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);
if(!is_resource($proc))throw new RuntimeException('Cannot start PHP fixture.');
$html=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$code=proc_close($proc);
check($code===0&&$err===''&&str_contains($html,'data-test-layout'),'Preview renders HTML instead of a file');
check(str_contains($html,'Showing 50 of 65 records.')&&substr_count($html,'<tbody><tr>')===1&&!str_contains($html,'Case 51 &lt;tag&gt;'),'Preview is limited to 50 rows and reports full count');
check(str_contains($html,'Case 1 &lt;tag&gt;')&&!str_contains($html,'<tag>')&&str_contains($html,'RM 100.50'),'Real projected data is escaped and monetary values formatted');
check(str_contains($html,'report_kind=refunds&amp;report_scope=filtered&amp;report_format=csv')&&str_contains($html,'from=2026-01-01&amp;to=2026-01-02')&&str_contains($html,'config_format=csv'),'Download and Back retain validated filters');
check(str_contains($html,'Data is refreshed when you download.')&&str_contains($html,'CSV contains raw data only'),'Preview scope and CSV limitations are disclosed');
