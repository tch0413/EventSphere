<?php
declare(strict_types=1);
/** Shared report writers. Input is an explicit, authorised column/row projection; never arbitrary SQL or HTML. */
function esReportText(mixed $v): string { return $v===null?'':(string)$v; }
function esReportXml(mixed $v): string {
 $s=esReportText($v); $s=preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$s);
 if($s===null)throw new DomainException('Report contains invalid UTF-8.');
 return htmlspecialchars($s,ENT_XML1|ENT_QUOTES,'UTF-8');
}
function esReportHtml(mixed $v): string {return htmlspecialchars(esReportText($v),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esReportColumn(int $n): string { $s='';for(;$n>0;$n=intdiv($n-1,26))$s=chr(65+($n-1)%26).$s;return $s; }
function esReportStamp(): string {return (new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching')))->format('d M Y, H:i:s').' MYT';}
function esReportDate(mixed $v): string {if(!$v)return ''; $d=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',(string)$v,new DateTimeZone('Asia/Kuching'));return $d?$d->format('d M Y, H:i'):(string)$v;}
function esReportPlain(string $label): string {return html_entity_decode(strip_tags($label),ENT_QUOTES|ENT_HTML5,'UTF-8');}
function esReportOptions(): array {
 $format=$_GET['report_format']??'xlsx';$scope=$_GET['report_scope']??'filtered';$summary=$_GET['report_summary']??'1';
 if(!is_string($format)||!in_array($format,['xlsx','pdf','csv'],true)||!is_string($scope)||!in_array($scope,['page','filtered','all'],true)||!is_string($summary)||!in_array($summary,['0','1'],true))throw new DomainException('Invalid export options.');
 return [$format,$scope,$summary==='1'];
}
function esReportRequested(): bool {return isset($_GET['report_format']);}
function esReportAllScope(array $filterKeys): void {[, $scope]=esReportOptions();if($scope==='all')foreach($filterKeys as $key)unset($_GET[$key]);}
function esReportLimit(int $count): void {if($count>20000)throw new DomainException('This export exceeds 20,000 records. Narrow the filters or export the current page. No records have been downloaded.');}
function esReportScopeLabel(string $scope): string {return ['page'=>'Current page','filtered'=>'All matching records','all'=>'All authorised records'][$scope];}
/** No external ZIP package required. Store-only ZIP32, UTF-8 entries, CRCs. */
function esReportZip(array $files): string {
 $body='';$central='';$offset=0;
 foreach($files as $name=>$data){$len=strlen($data);$crc=crc32($data);$nl=strlen($name);$flags=0x800;$date=33;
  $record=pack('VvvvvvVVVvv',0x04034b50,20,$flags,0,0,$date,$crc,$len,$len,$nl,0).$name.$data;
  $central.=pack('VvvvvvvVVVvvvvvVV',0x02014b50,20,20,$flags,0,0,$date,$crc,$len,$len,$nl,0,0,0,0,0,$offset).$name;
  $body.=$record;$offset+=strlen($record);
 }
 return $body.$central.pack('VvvvvVVv',0x06054b50,0,0,count($files),count($files),strlen($central),strlen($body),0);
}
/** Each column: label, width, type (text, integer, money, status). Date fields are preformatted local times; numeric fields are trusted explicit DB projections only. Optional rowOptions maps row indices to section headings or value-column types; ordinary report callers retain the original table layout. */
function esReportXlsx(string $title,array $cols,array $rows,string $scope,bool $summary=true,array $notes=[],array $rowOptions=[]): string {
 $ns='http://schemas.openxmlformats.org/spreadsheetml/2006/main';$rel='http://schemas.openxmlformats.org/officeDocument/2006/relationships';$last=esReportColumn(count($cols));$colCount=count($cols);
 $rowXml=[];$merges=[];$r=1;
 $textCell=function(string $ref,mixed $value,int $style):string{ $s=esReportText($value);if(strlen(iconv('UTF-8','UTF-16LE',$s)?:'')>65534)throw new DomainException('A report cell exceeds the Excel text limit. Choose CSV or PDF.');return '<c r="'.$ref.'" s="'.$style.'" t="inlineStr"><is><t xml:space="preserve">'.esReportXml($s).'</t></is></c>';};
 $banner=function(string $s,int $style,int $height)use(&$r,&$rowXml,&$merges,$last,$textCell,$colCount):void{$cells=$textCell('A'.$r,$s,$style);for($i=2;$i<=$colCount;$i++)$cells.='<c r="'.esReportColumn($i).$r.'" s="'.$style.'"/>';$rowXml[]='<row r="'.$r.'" ht="'.$height.'" customHeight="1">'.$cells.'</row>';if($last!=='A')$merges[]='A'.$r.':'.$last.$r;$r++;};
 $banner('EventSphere  •  SICC',1,29);$banner($title,2,27);$banner('Generated: '.esReportStamp().'  |  Scope: '.$scope,3,22);
 if($summary)$banner('Records exported: '.number_format(count($rows)),4,24);
 foreach($notes as $note)$banner((string)$note,3,30);
 $header=$r;$cells='';foreach($cols as $i=>$c)$cells.=$textCell(esReportColumn($i+1).$r,$c[0],5);$rowXml[]='<row r="'.$r.'" ht="30" customHeight="1">'.$cells.'</row>';$r++;
 foreach($rows as $idx=>$row){if(($rowOptions[$idx]??null)==='section'){$banner((string)$row[0],4,25);continue;}$cells='';$lines=1;foreach($cols as $i=>$c){$v=$row[$i]??null;$ref=esReportColumn($i+1).$r;$type=$i===1&&isset($rowOptions[$idx])?$rowOptions[$idx]:($c[2]??'text');$style=$idx%2?7:6;
  if($v!==null&&$v!==''&&in_array($type,['integer','money'],true)&&is_numeric($v)){$style=$type==='money'?($idx%2?11:10):($idx%2?9:8);$cells.='<c r="'.$ref.'" s="'.$style.'"><v>'.esReportXml($v).'</v></c>';}
  elseif($type==='date'&&$v&&($date=DateTimeImmutable::createFromFormat('!d M Y, H:i',(string)$v,new DateTimeZone('UTC')))){$serial=$date->getTimestamp()/86400+25569;$cells.='<c r="'.$ref.'" s="'.($idx%2?16:15).'"><v>'.number_format($serial,10,'.','').'</v></c>';}
  else {if($type==='status'){$vLower=strtolower(esReportText($v));$style=match(true){in_array($vLower,['urgent','high','rejected','failed','overdue'],true)=>12,in_array($vLower,['normal','pending','pending review','needs action','in progress'],true)=>13,in_array($vLower,['approved','paid out','completed','resolved','closed','low'],true)=>14,default=>$style};}$cells.=$textCell($ref,$v,$style);}
  $str=esReportText($v);$width=max(8,(int)$c[1]-3);$n=0;foreach(explode("\n",$str) as $line)$n+=max(1,(int)ceil(strlen($line)/$width));$lines=max($lines,$n);
 }$rowXml[]='<row r="'.$r.'" ht="'.min(409,max(22,$lines*15+8)).'" customHeight="1">'.$cells.'</row>';$r++;}
 $end=max($header,$r-1);if(!$rows){$banner('No matching records.',3,24);}
 $widths='';foreach($cols as $i=>$c)$widths.='<col min="'.($i+1).'" max="'.($i+1).'" width="'.max(10,min(85,(int)$c[1])).'" customWidth="1"/>';
 $sheet='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="'.$ns.'"><sheetPr><pageSetUpPr fitToPage="1"/></sheetPr><dimension ref="A1:'.$last.max($end,$r-1).'"/><sheetViews><sheetView showGridLines="0" workbookViewId="0"><pane ySplit="'.$header.'" topLeftCell="A'.($header+1).'" activePane="bottomLeft" state="frozen"/><selection pane="bottomLeft" activeCell="A'.($header+1).'" sqref="A'.($header+1).'"/></sheetView></sheetViews><sheetFormatPr defaultRowHeight="20"/><cols>'.$widths.'</cols><sheetData>'.implode('',$rowXml).'</sheetData>'.(!$rowOptions?'<autoFilter ref="A'.$header.':'.$last.$end.'"/>':'').($merges?'<mergeCells count="'.count($merges).'">'.implode('',array_map(fn($x)=>'<mergeCell ref="'.$x.'"/>',$merges)).'</mergeCells>':'').'<printOptions horizontalCentered="1"/><pageMargins left="0.3" right="0.3" top="0.5" bottom="0.5" header="0.2" footer="0.2"/><pageSetup paperSize="9" orientation="landscape" fitToWidth="1" fitToHeight="0"/><headerFooter><oddFooter>EventSphere / SICC&amp;RPage &amp;P of &amp;N</oddFooter></headerFooter></worksheet>';
 $fonts='<font><sz val="11"/><name val="Calibri"/><color rgb="FF20354B"/></font><font><b/><sz val="18"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><font><b/><sz val="14"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FFFFFFFF"/></font><font><b/><sz val="11"/><name val="Calibri"/><color rgb="FF20354B"/></font>';
 $fills='<fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>';foreach(['142B45','F8F1E2','FFFFFF','F0F4F8','FBE2E2','FFF1CF','E3F3E5'] as $color)$fills.='<fill><patternFill patternType="solid"><fgColor rgb="FF'.$color.'"/><bgColor indexed="64"/></patternFill></fill>';
 $xfs='';foreach([[0,0,0],[1,2,0],[2,2,0],[0,3,0],[4,3,0],[3,2,0],[0,4,0],[0,5,0],[0,4,1],[0,5,1],[0,4,164],[0,5,164],[4,6,0],[4,7,0],[4,8,0],[0,4,165],[0,5,165]] as $idx=>[$font,$fill,$num])$xfs.='<xf numFmtId="'.$num.'" fontId="'.$font.'" fillId="'.$fill.'" borderId="'.($idx>=5?1:0).'" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyNumberFormat="1" applyAlignment="1"><alignment vertical="center" wrapText="1"'.($num?' horizontal="right"':'').'/></xf>';
 $styles='<?xml version="1.0" encoding="UTF-8"?><styleSheet xmlns="'.$ns.'"><numFmts count="2"><numFmt numFmtId="164" formatCode="&quot;RM&quot; #,##0.00"/><numFmt numFmtId="165" formatCode="dd mmm yyyy, hh:mm"/></numFmts><fonts count="5">'.$fonts.'</fonts><fills count="9">'.$fills.'</fills><borders count="2"><border><left/><right/><top/><bottom/><diagonal/></border><border><left/><right/><top/><bottom style="thin"><color rgb="FFDCE4EC"/></bottom><diagonal/></border></borders><cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs><cellXfs count="17">'.$xfs.'</cellXfs><cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
 return esReportZip(['[Content_Types].xml'=>'<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>','_rels/.rels'=>'<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>','xl/workbook.xml'=>'<?xml version="1.0"?><workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets><definedNames><definedName name="_xlnm.Print_Titles" localSheetId="0">Report!$'.$header.':$'.$header.'</definedName></definedNames></workbook>','xl/_rels/workbook.xml.rels'=>'<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>','xl/styles.xml'=>$styles,'xl/worksheets/sheet1.xml'=>$sheet]);
}
function esReportCsv(array $cols,array $rows): string {
 $out=fopen('php://temp','w+');fwrite($out,"\xEF\xBB\xBF");$safe=static function($v){$s=esReportText($v);return preg_match('/^[\s\p{Z}\x{FEFF}\x{200B}]*[=+\-@]|^[\t\r\n]/u',$s)?"'".$s:$s;};
 fputcsv($out,array_map($safe,array_column($cols,0)),',','"','',"\r\n");foreach($rows as $row)fputcsv($out,array_map($safe,$row),',','"','',"\r\n");rewind($out);$data=stream_get_contents($out);fclose($out);return $data;
}
function esReportBody(string $title,array $cols,array $rows,string $scope,bool $summary,array $notes): string {
 $h='<div class="brand">EventSphere <span>SICC</span></div><h1>'.esReportHtml($title).'</h1><p class="meta">Generated: '.esReportHtml(esReportStamp()).' · Scope: '.esReportHtml($scope).'</p>';
 if($summary)$h.='<div class="summary">Records exported: '.number_format(count($rows)).'</div>';
 foreach($notes as $note)$h.='<p class="note">'.esReportHtml($note).'</p>';
 $totalWidth=array_sum(array_column($cols,1));$h.='<table><thead><tr>';foreach($cols as $c)$h.='<th style="width:'.number_format(100*$c[1]/max(1,$totalWidth),2,'.','').'%">'.esReportHtml($c[0]).'</th>';$h.='</tr></thead><tbody>';
 foreach($rows as $i=>$row){$h.='<tr'.($i%2?' class="stripe"':'').'>';foreach($cols as $j=>$c){$v=$row[$j]??null;if(($c[2]??'')==='money'&&is_numeric($v))$v='RM '.number_format((float)$v,2);$h.='<td>'.nl2br(esReportHtml($v),false).'</td>';}$h.='</tr>';}
 if(!$rows)$h.='<tr><td colspan="'.count($cols).'">No matching records.</td></tr>';return $h.'</tbody></table>';
}
function esReportCss(): string {return 'body{font-family:DejaVu Sans,Arial,"Microsoft YaHei","Microsoft JhengHei",sans-serif;color:#20354b;font-size:10pt} .brand{background:#142b45;color:white;padding:12px;font-weight:bold;font-size:17pt}.brand span{color:#dfbd79}h1{color:#142b45;font-size:19pt;margin:14px 0 5px}.meta,.note{color:#526476;font-size:9pt}.summary{background:#f8f1e2;padding:10px;margin:10px 0;font-weight:bold}table{width:100%;border-collapse:collapse;table-layout:fixed}th{background:#142b45;color:white;text-align:left}th,td{border-bottom:1px solid #dce4ec;padding:7px;vertical-align:top;overflow-wrap:anywhere;word-wrap:break-word;white-space:pre-wrap}tr.stripe td{background:#f0f4f8}thead{display:table-header-group}tr{break-inside:avoid;page-break-inside:avoid} @page{size:A4 landscape;margin:12mm} @media print{.report-controls{display:none}body{margin:0}*{print-color-adjust:exact;-webkit-print-color-adjust:exact}} @media screen{body{max-width:1200px;margin:24px auto;padding:20px}.report-controls{margin-bottom:15px}}';}
/** Standalone document preview; browser print contains only the report. */
function esReportPrintQuery(): array { $params=[];parse_str((string)($_SERVER['QUERY_STRING']??''),$params);return $params?:$_GET; }
function esReportPrintPreview(string $title,string $body,string $css,string $back,?string $download=null): never {
 while(ob_get_level()>0)ob_end_clean();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store, private');header('X-EventSphere-Printable: 1');
 echo '<!doctype html><html lang="'.e(localeCode()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e($title).'</title><style>'.$css.'</style><script src="assets/report-export.js" defer></script></head><body><div class="report-controls"><strong>'.e(tr('Print preview')).'</strong> <button type="button" data-report-print>'.e(tr('Print / Save as PDF')).'</button> '.($download?'<a href="'.e($download).'">'.e(tr('Download PDF')).'</a> ':'').'<a href="'.e($back).'">'.e(tr('Back')).'</a></div>'.$body.'</body></html>';exit;
}
function esReportSend(string $name,string $type,string $bytes): never {while(ob_get_level()>0)ob_end_clean();header('Cache-Control: no-store, private');header('X-Content-Type-Options: nosniff');header('Content-Type: '.$type);header('Content-Disposition: attachment; filename="'.preg_replace('/[^a-zA-Z0-9_.-]/','_',$name).'"');header('Content-Length: '.strlen($bytes));echo $bytes;exit;}
/** Bounded read-only preview using the exact authorised export projection. */
function esReportCentrePreviewPage(string $title,array $cols,array $rows,string $format,string $scope,bool $summary,array $notes,array $params): never {
 $count=count($rows);$sample=array_slice($rows,0,50);
 $back=$params;$back['config_format']=$format;unset($back['report_format'],$back['report_scope']);
 // Restore report context discarded by the Support/Refund/Policy projection.
 $_GET=['page'=>'report']+$params+['report_preview'=>'1'];
 layoutTop('Report preview');
 echo '<section class="analytics-card es-report-preview-page"><h1>'.e(tr('Report preview')).'</h1><h2>'.e($title).'</h2><p class="es-an-note">'.e(tr('Review the report data before downloading.')).'</p>';
 echo '<dl class="es-report-preview-facts"><div><dt>'.e(tr('Records')).'</dt><dd>'.number_format($count).'</dd></div><div><dt>'.esReportLabel('File format').'</dt><dd>'.e(strtoupper($format)).'</dd></div><div><dt>'.esReportLabel('Include summary').'</dt><dd>'.esReportLabel($summary?'Yes':'No').'</dd></div></dl>';
 foreach($notes as $note)echo '<p class="es-an-note">'.esReportHtml($note).'</p>';
 if($format==='csv'&&$summary)echo '<p class="es-an-note">'.e(tr('CSV contains raw data only; the summary is included in Excel and PDF.')).'</p>';
 echo '<p class="es-an-note">'.e(strtr(tr('Showing {shown} of {total} records.'),['{shown}'=>(string)count($sample),'{total}'=>number_format($count)])).' '.e(tr('The download includes all matching records. Data is refreshed when you download.')).'</p>';
 echo '<div class="table-responsive es-report-preview-table"><table class="table"><thead><tr>';
 foreach($cols as $c)echo '<th scope="col">'.esReportHtml($c[0]).'</th>';
 echo '</tr></thead><tbody>';
 foreach($sample as $row){echo '<tr>';foreach($cols as $i=>$c){$v=$row[$i]??null;if(($c[2]??'')==='money'&&is_numeric($v))$v='RM '.number_format((float)$v,2);echo '<td>'.nl2br(esReportHtml($v),false).'</td>';}echo '</tr>';}
 if(!$sample)echo '<tr><td colspan="'.count($cols).'">'.e(tr('No matching records.')).'</td></tr>';
 echo '</tbody></table></div><div class="es-report-preview-actions"><a class="btn btn-outline-primary" href="'.e(url('report',$back)).'">'.e(tr('Back')).'</a><a class="btn btn-primary" href="'.e(url('report',$params)).'">'.esReportLabel('Download report').'</a></div></section>';
 layoutBottom();exit;
}
function esReportPdfReady(): bool {
 return is_file(__DIR__.'/report-pdf/vendor/autoload.php')&&extension_loaded('mbstring')&&extension_loaded('gd');
}
function esReportDeliver(string $slug,string $title,array $cols,array $rows,string $format,string $scope,bool $summary=true,array $notes=[]): never {
 esReportLimit(count($rows));
 if($format==='pdf'&&count($rows)>5000)throw new DomainException('PDF export is limited to 5,000 rows. Narrow the filters or select Excel/CSV for the full report. No records have been downloaded.');
 if(isset($GLOBALS['esReportCentrePreviewParams']))esReportCentrePreviewPage($title,$cols,$rows,$format,$scope,$summary,$notes,$GLOBALS['esReportCentrePreviewParams']);
 $name='EventSphere_'.$slug.'_'.(new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching')))->format('Y-m-d');
 if($format==='xlsx')esReportSend($name.'.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',esReportXlsx($title,$cols,$rows,$scope,$summary,$notes));
 if($format==='csv')esReportSend($name.'.csv','text/csv; charset=UTF-8',esReportCsv($cols,$rows));
 if($format!=='pdf')throw new DomainException('Unsupported report format.');
 $body=esReportBody($title,$cols,$rows,$scope,$summary,$notes);$css=esReportCss();$autoload=__DIR__.'/report-pdf/vendor/autoload.php';
 $query=esReportPrintQuery();
 if(($query['print_download']??null)!=='1'&&empty($GLOBALS['esReportCentreDirectPdf'])){
  $back=$query;unset($back['report_format'],$back['report_scope'],$back['report_summary'],$back['report_preview'],$back['pdf'],$back['print_download']);
  if(($query['page']??'')==='ticket_pdf')$back=['page'=>isAdmin()?'booking':'customer_tickets'];
  if(($query['page']??'')==='report'&&isset($query['report_kind']))$back['config_format']='pdf';
  $download=$query;$download['print_download']='1';
  esReportPrintPreview($title,$body,$css,'?'.http_build_query($back),is_file($autoload)&&extension_loaded('mbstring')&&extension_loaded('gd')?'?'.http_build_query($download):null);
 }
 if(is_file($autoload)&&extension_loaded('mbstring')&&extension_loaded('gd'))require_once $autoload;
 if(class_exists('Mpdf\\Mpdf')){
  $pdf=new \Mpdf\Mpdf(['mode'=>'utf-8','format'=>'A4-L','autoScriptToLang'=>true,'autoLangToFont'=>true,'useAdobeCJK'=>true]);$pdf->SetTitle($title);$pdf->SetHTMLFooter('<div style="border-top:1px solid #d5b36b;color:#526476;font-size:9pt">EventSphere · SICC <span style="float:right">Page {PAGENO} of {nbpg}</span></div>');$pdf->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML($body,\Mpdf\HTMLParserMode::HTML_BODY);esReportSend($name.'.pdf','application/pdf',$pdf->Output('','S'));
 }
 // Honest, dependency-free fallback: HTML preview, not a fake PDF download.
 while(ob_get_level()>0)ob_end_clean();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store, private');header('X-EventSphere-Printable: 1');echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>'.esReportHtml($title).'</title><style>'.$css.'</style><link rel="stylesheet" href="assets/role-workspace.css"><script src="assets/report-export.js" defer></script></head><body><div class="report-controls"><button type="button" data-report-print>Print / Save as PDF</button> <button type="button" data-report-back>Back</button><p>Direct PDF generation is not installed. Choose Save as PDF in your browser print dialog.</p></div>'.$body.'</body></html>';exit;
}
function esReportLabel(string $s): string {
 $labels=[
 'Export report'=>['Eksport laporan','导出报告','匯出報告'],'File format'=>['Format fail','文件格式','檔案格式'],'Excel workbook (.xlsx)'=>['Buku kerja Excel (.xlsx)','Excel 工作簿 (.xlsx)','Excel 活頁簿 (.xlsx)'],'PDF / print'=>['PDF / cetak','PDF / 打印','PDF / 列印'],'CSV (raw data)'=>['CSV (data mentah)','CSV（原始数据）','CSV（原始資料）'],'Export scope'=>['Skop eksport','导出范围','匯出範圍'],'All matching records'=>['Semua rekod sepadan','所有匹配记录','所有符合紀錄'],'Current page'=>['Halaman semasa','当前页','目前頁面'],'All authorised records'=>['Semua rekod dibenarkan','所有授权记录','所有授權紀錄'],'Include summary'=>['Sertakan ringkasan','包含摘要','包含摘要'],'Yes'=>['Ya','是','是'],'No'=>['Tidak','否','否'],'Download report'=>['Muat turun laporan','下载报告','下載報告']];
 $i=function_exists('localeCode')?(['ms'=>0,'zh-CN'=>1,'zh-TW'=>2][localeCode()]??null):null;return esReportHtml($i!==null&&isset($labels[$s])?$labels[$s][$i]:$s);
}
/** Export selector uses allowlisted scalar query keys only; server recalculates access and records. */
function esReportMenu(string $title,array $route,array $filters): string {
 $h='<details class="care-tools report-tools"><summary class="care-dash-action">'.careDashIcon('download').esReportLabel('Export report').'</summary><form method="get" class="report-form">';
 foreach($route+$filters as $k=>$v)if(is_scalar($v))$h.='<input type="hidden" name="'.esReportHtml($k).'" value="'.esReportHtml($v).'">';
 $h.='<strong>'.esReportHtml($title).'</strong><label>'.esReportLabel('File format').'<select name="report_format" class="form-select"><option value="xlsx">'.esReportLabel('Excel workbook (.xlsx)').'</option><option value="pdf">'.esReportLabel('PDF / print').'</option><option value="csv">'.esReportLabel('CSV (raw data)').'</option></select></label><label>'.esReportLabel('Export scope').'<select name="report_scope" class="form-select"><option value="filtered">'.esReportLabel('All matching records').'</option><option value="page">'.esReportLabel('Current page').'</option><option value="all">'.esReportLabel('All authorised records').'</option></select></label><label>'.esReportLabel('Include summary').'<select name="report_summary" class="form-select"><option value="1">'.esReportLabel('Yes').'</option><option value="0">'.esReportLabel('No').'</option></select></label><button type="submit" class="btn care-primary">'.esReportLabel('Download report').'</button></form></details>';return $h;
}
