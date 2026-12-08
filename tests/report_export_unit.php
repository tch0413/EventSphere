<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/shared/ReportExport.php';
function reportCheck(bool $v,string $label):void{if(!$v)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
$cols=[['Subject',55],['Requested amount',23,'money'],['Priority',16,'status'],['Response due',25,'date']];
$rows=[['=1+2',120.25,'High','08 Dec 2026, 21:00'],['中文 測試 / Bayaran balik',0,'Low',null],['<script> & "quoted"',null,'Normal',null]];
$book=esReportXlsx('Support cases',$cols,$rows,'All matching records');
reportCheck(str_starts_with($book,"PK\x03\x04"),'Real ZIP-based XLSX');
reportCheck(str_contains($book,'<pane ySplit="5"')&&str_contains($book,'<autoFilter ref="A5:D8"'),'Frozen report headings and full table filter');
reportCheck(str_contains($book,'width="55"')&&str_contains($book,'wrapText="1"'),'Wide columns and wrapped text');
reportCheck(str_contains($book,'t="inlineStr"><is><t xml:space="preserve">=1+2')&&!str_contains($book,'<f>'),'Untrusted spreadsheet text cannot become a formula');
reportCheck(str_contains($book,'<v>120.25</v>')&&str_contains($book,'formatCode="&quot;RM&quot; #,##0.00"'),'Refund amount is numeric with MYR format');
reportCheck(str_contains($book,'r="D6" s="15"><v>')&&str_contains($book,'dd mmm yyyy, hh:mm'),'Date cells are numeric and chronologically sortable');
reportCheck(str_contains($book,'中文 測試 / Bayaran balik')&&str_contains($book,'&lt;script&gt; &amp; &quot;quoted&quot;'),'Unicode and escaped XML content preserved');
$csv=esReportCsv($cols,$rows);reportCheck(str_starts_with($csv,"\xEF\xBB\xBF")&&str_contains($csv,"'=1+2")&&str_contains($csv,'中文 測試'),'UTF-8 CSV and formula injection protection');
$body=esReportBody('Test',$cols,$rows,'Current page',true,[]);reportCheck(!str_contains($body,'<script>')&&str_contains($body,'&lt;script&gt;')&&str_contains($body,'RM 120.25'),'Print report escapes input and formats amounts');
reportCheck(str_contains(esReportXlsx('Empty',$cols,[],'Current page'),'No matching records.')&&str_contains(esReportBody('Empty',$cols,[],'Current page',false,[]),'No matching records.'),'Empty reports show no synthetic records');
$many=[];for($i=1;$i<=1200;$i++)$many[]=['Case '.$i,$i,'Low',null];$manyBook=esReportXlsx('All records',$cols,$many,'All matching records');reportCheck(str_contains($manyBook,'Case 1200')&&str_contains($manyBook,'A5:D1205'),'Large workbook retains final record and filter range');
reportCheck(str_contains(esReportBody('All records',$cols,$many,'All matching records',true,[]),'Case 1200'),'Print document retains final record');
$_GET=['report_format'=>'xlsx','report_scope'=>'all','report_summary'=>'0','q'=>'ABC','state'=>'open','page'=>'support'];reportCheck(esReportOptions()===['xlsx','all',false],'Report options validated');esReportAllScope(['q','state']);reportCheck(!isset($_GET['q'],$_GET['state'])&&$_GET['page']==='support','All-record scope only clears explicit filters');
$_GET=['report_format'=>['xlsx']];try{esReportOptions();throw new RuntimeException('FAIL malformed format');}catch(DomainException){reportCheck(true,'Malformed format rejected');}
try{esReportLimit(20001);throw new RuntimeException('FAIL export limit');}catch(DomainException){reportCheck(true,'Oversized exports rejected explicitly, never silently truncated');}
echo 'EventSphere report export offline tests completed.'.PHP_EOL;
