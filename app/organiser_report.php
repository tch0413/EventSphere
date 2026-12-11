<?php
declare(strict_types=1);
/** Format-specific organiser reporting. Access and data selection are performed by oeAssignedEvent/oePerformanceData. */
function oeReportFormat(mixed $format): string {
 if(!is_string($format)||!in_array($format,['xlsx','pdf','csv'],true))throw new DomainException('Invalid report format.');
 return $format;
}
function oeReportCopy(string $s): string {
 $labels=[
 'Export as Excel (.xlsx)'=>['Eksport sebagai Excel (.xlsx)','导出 Excel (.xlsx)','匯出 Excel (.xlsx)'],
 'Export as PDF (.pdf)'=>['Eksport sebagai PDF (.pdf)','导出 PDF (.pdf)','匯出 PDF (.pdf)'],
 'Export as CSV (.csv)'=>['Eksport sebagai CSV (.csv)','导出 CSV (.csv)','匯出 CSV (.csv)'],
 'Preview Excel report'=>['Pratonton laporan Excel','预览 Excel 报告','預覽 Excel 報告'],
 'Preview PDF report'=>['Pratonton laporan PDF','预览 PDF 报告','預覽 PDF 報告'],
 'Preview CSV report'=>['Pratonton laporan CSV','预览 CSV 报告','預覽 CSV 報告'],
 'Download Excel (.xlsx)'=>['Muat turun Excel (.xlsx)','下载 Excel (.xlsx)','下載 Excel (.xlsx)'],
 'Download PDF (.pdf)'=>['Muat turun PDF (.pdf)','下载 PDF (.pdf)','下載 PDF (.pdf)'],
 'Download CSV (.csv)'=>['Muat turun CSV (.csv)','下载 CSV (.csv)','下載 CSV (.csv)'],
 'Review the report before downloading.'=>['Semak laporan sebelum memuat turun.','下载前查看报告。','下載前查看報告。'],
 'Spreadsheet layout preview'=>['Pratonton susun atur hamparan','电子表格布局预览','試算表版面預覽'],
 'PDF layout preview; pagination may differ.'=>['Pratonton susun atur PDF; penomboran halaman mungkin berbeza.','PDF 布局预览；分页可能不同。','PDF 版面預覽；分頁可能不同。'],
 'CSV plain text preview'=>['Pratonton teks CSV','CSV 纯文本预览','CSV 純文字預覽'],
 'Print / Save as PDF'=>['Cetak / Simpan sebagai PDF','打印 / 保存为 PDF','列印 / 儲存為 PDF'],
 'Direct PDF generation is not installed. Use the browser print dialog to save as PDF.'=>['Penjana PDF belum dipasang. Gunakan dialog cetak pelayar untuk menyimpan sebagai PDF.','未安装 PDF 生成器。请通过浏览器打印对话框保存为 PDF。','未安裝 PDF 產生器。請透過瀏覽器列印對話框儲存為 PDF。'],
 'Event information'=>['Maklumat acara','活动信息','活動資訊'],
 'Metric definitions'=>['Takrif metrik','指标定义','指標定義'],
 'Metric / date'=>['Metrik / tarikh','指标 / 日期','指標 / 日期'],
 'Value'=>['Nilai','数值','數值'],
 'First session'=>['Sesi pertama','首场活动','首場活動'],
 'Confirmed bookings by paid date'=>['Tempahan disahkan mengikut tarikh bayaran','按付款日期统计已确认预订','按付款日期統計已確認預訂'],
 'Selected completed event'=>['Acara selesai terpilih','所选已完成活动','所選已完成活動'],
 'Event performance report'=>['Laporan prestasi acara','活动表现报告','活動表現報告'],
 'Generated'=>['Dijana','生成时间','產生時間'],
 ];
 $i=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);
 return $i!==false&&isset($labels[$s])?$labels[$s][$i]:oeText($s);
}
function oeReportTitle(array $ev): string {return oeReportCopy('Event performance report').' — '.$ev['title'];}
function oeReportGroups(array $ev,array $d): array {
 $g=[
  'Event information'=>[['Event title',$ev['title'],'text'],['Venue',$ev['venue_name'],'text'],['Status',$ev['status'],'text'],['First session',oeDate($ev['first_start']??null),'text']],
  'Performance overview'=>[['Confirmed bookings',$d['confirmed'],'integer'],['Tickets issued',$d['issued'],'integer'],['Recorded check-ins',$d['checkins'],'integer'],['Gross booking receipts',$d['gross'],'money'],['Average paid ticket amount',$d['avg_paid'],'money'],['Attendance rate',$d['rate']===null?null:number_format($d['rate'],1,'.','').'%','text']],
  'Tickets by category'=>[], 'Confirmed bookings by paid date'=>[], 'Cumulative confirmed bookings'=>[],
  'Metric definitions'=>[['Gross booking receipts','Before refunds, including fees. Not organiser profit.','definition'],['Average paid ticket amount','Paid ticket amount after discounts, excluding fees.','definition'],['Attendance rate','Check-ins divided by eligible issued tickets; excludes unrecorded attendance.','definition'],['Event performance','Only recorded ticket activity is shown.','definition']],
 ];
 foreach($d['categories'] as $r)$g['Tickets by category'][]=[$r['category'],(int)$r['tickets'],'integer'];
 $running=0;foreach($d['days'] as $r){$running+=(int)$r['bookings'];$g['Confirmed bookings by paid date'][]=[$r['day'],(int)$r['bookings'],'integer'];$g['Cumulative confirmed bookings'][]=[$r['day'],$running,'integer'];}
 if(!$g['Tickets by category'])$g['Tickets by category'][]=['No tickets issued.','','text'];
 foreach(['Confirmed bookings by paid date','Cumulative confirmed bookings'] as $k)if(!$g[$k])$g[$k][]=['No dated bookings recorded.','','text'];
 return $g;
}
function oeReportDisplay(mixed $value,string $type): string {
 if($value===null)return oeText('Not available');
 if($type==='money')return money($value);
 if($type==='definition')return oeText((string)$value);
 return (string)$value;
}
function oeReportLabelForRow(string $section,string $label,string $type): string {
 // Category names and date labels are stored data, not translation keys.
 if($section==='Tickets by category'&&$type==='integer')return $label;
 return oeReportCopy($label);
}
function oeReportProjection(array $groups,string $format): array {
 $rows=[];$options=[];
 foreach($groups as $section=>$items){$options[count($rows)]='section';$rows[]=[oeReportCopy($section),''];
  foreach($items as [$label,$value,$type]){
   $label=oeReportLabelForRow($section,$label,$type);
   if($format==='csv'&&$type==='money')$label.=' (MYR)';
   $options[count($rows)]=$value!==null&&in_array($type,['money','integer'],true)?$type:'text';
   $rows[]=[$label,$value===null?oeText('Not available'):($type==='definition'?oeText($value):$value)];
  }
 }
 return [$rows,$options];
}
function oeReportColumns(): array {return [[oeReportCopy('Metric / date'),42],[oeReportCopy('Value'),82]];}
function oeReportCsvBytes(array $groups): string {[$rows]=oeReportProjection($groups,'csv');return esReportCsv(oeReportColumns(),$rows);}
function oeReportXlsxBytes(array $ev,array $groups): string {
 [$rows,$options]=oeReportProjection($groups,'xlsx');
 return esReportXlsx(oeReportTitle($ev),oeReportColumns(),$rows,oeReportCopy('Selected completed event'),false,[],$options);
}
/** Shared grouped visual template for HTML preview and the PDF writer. */
function oeReportBody(array $ev,array $groups,bool $sheet=false): string {
 $h='<div class="oe-r-brand">EventSphere <span>• SICC</span></div><h2 class="oe-r-title">'.esReportHtml(oeReportTitle($ev)).'</h2><p class="oe-r-meta">'.esReportHtml(oeReportCopy('Selected completed event')).' · '.esReportHtml(oeReportCopy('Generated')).': '.esReportHtml(esReportStamp()).'</p>';
 $h.='<table class="oe-r-table">'.($sheet?'<colgroup><col style="width:38px"><col style="width:34%"><col></colgroup>':'<colgroup><col style="width:34%"><col style="width:66%"></colgroup>').'<thead><tr>'.($sheet?'<th class="oe-r-rownum">#</th>':'').'<th>'.esReportHtml(oeReportCopy('Metric / date')).'</th><th>'.esReportHtml(oeReportCopy('Value')).'</th></tr></thead><tbody>';$i=4;
 foreach($groups as $section=>$items){$h.='<tr class="oe-r-section">'.($sheet?'<td class="oe-r-rownum">'.(++$i).'</td>':'').'<th colspan="2">'.esReportHtml(oeReportCopy($section)).'</th></tr>';
  foreach($items as $j=>[$label,$value,$type]){$h.='<tr class="'.($j%2?'oe-r-stripe':'').'">'.($sheet?'<td class="oe-r-rownum">'.(++$i).'</td>':'').'<td>'.esReportHtml(oeReportLabelForRow($section,$label,$type)).'</td><td class="'.(in_array($type,['integer','money'],true)&&$value!==null?'oe-r-number':'').'">'.esReportHtml(oeReportDisplay($value,$type)).'</td></tr>';}
 }
 return $h.'</tbody></table>';
}
function oeReportPdfCss(): string {return 'body{font-family:DejaVu Sans,Arial,sans-serif;color:#20354b;font-size:10pt}.oe-r-brand{background:#142b45;color:#fff;font-size:17pt;font-weight:bold;padding:12px}.oe-r-brand span{color:#dfbd79}.oe-r-title{font-size:15pt;color:#142b45;margin:12px 0 6px}.oe-r-meta{color:#526476;font-size:9pt;margin:0 0 12px}.oe-r-table{width:100%;border-collapse:collapse;table-layout:fixed}.oe-r-table th,.oe-r-table td{padding:7px 9px;border-bottom:1px solid #dce4ec;vertical-align:top;overflow-wrap:anywhere;word-wrap:break-word}.oe-r-table thead th{background:#142b45;color:white;text-align:left}.oe-r-section th{background:#f8f1e2;color:#20354b;text-align:left;font-weight:bold}.oe-r-stripe td{background:#f0f4f8}.oe-r-number{text-align:right;font-weight:bold}thead{display:table-header-group}tr{page-break-inside:avoid}.oe-r-section{page-break-after:avoid}@page{size:A4;margin:14mm}@media print{.report-controls{display:none}*{print-color-adjust:exact;-webkit-print-color-adjust:exact}}';}
function oeReportPdfAvailable(): bool {return class_exists('Mpdf\\Mpdf',false)||is_file(dirname(__DIR__).'/shared/report-pdf/vendor/autoload.php');}
function oeExportControl(int $id): void {
 echo '<details class="oe-export"><summary class="btn btn-primary">'.esReportLabel('Export report').' <span aria-hidden="true">▾</span></summary><nav class="oe-export-menu" aria-label="'.esReportLabel('Export report').'">';
 foreach(['xlsx'=>'Export as Excel (.xlsx)','pdf'=>'Export as PDF (.pdf)','csv'=>'Export as CSV (.csv)'] as $format=>$label)echo '<a href="'.e(url('events',['id'=>$id,'performance'=>1,'report_preview'=>$format])).'">'.e(oeReportCopy($label)).'</a>';
 echo '</nav></details>';
}
function oeReportPreview(array $ev,array $d,string $format): void {
 $format=oeReportFormat($format);$groups=oeReportGroups($ev,$d);[$rows]=oeReportProjection($groups,$format);esReportLimit(count($rows));
 if($format==='pdf'&&count($rows)>5000)throw new DomainException('PDF export is limited to 5,000 rows. Choose Excel or CSV.');
 $id=(int)$ev['id'];$back=url('events',['id'=>$id,'performance'=>1]);$download=url('report',['event_id'=>$id,'organiser_performance'=>1,'report_scope'=>'filtered','report_format'=>$format]);
 $titles=['xlsx'=>'Preview Excel report','pdf'=>'Preview PDF report','csv'=>'Preview CSV report'];$actions=['xlsx'=>'Download Excel (.xlsx)','pdf'=>'Download PDF (.pdf)','csv'=>'Download CSV (.csv)'];
 $fallback=$format==='pdf'&&!oeReportPdfAvailable();
 echo '<dialog open class="oe-report-dialog" data-oe-report-preview aria-labelledby="oe-report-heading"><header><div><h2 id="oe-report-heading">'.e(oeReportCopy($titles[$format])).'</h2><p>'.e(oeReportCopy('Review the report before downloading.')).'</p></div><a data-oe-preview-cancel class="oe-preview-close" href="'.e($back).'" aria-label="'.e(tr('Cancel')).'">×</a></header><div class="oe-preview-scroll">';
 if($format==='csv'){echo '<p class="small text-muted">'.e(oeReportCopy('CSV plain text preview')).'</p><pre class="oe-preview-csv">'.e(substr(oeReportCsvBytes($groups),3)).'</pre>';}
 else{echo '<p class="small text-muted">'.e(oeReportCopy($format==='xlsx'?'Spreadsheet layout preview':'PDF layout preview; pagination may differ.')).'</p><div class="oe-preview-document '.($format==='xlsx'?'oe-preview-sheet':'oe-preview-paper').'">'.oeReportBody($ev,$groups,$format==='xlsx').'</div>';}
 if($fallback)echo '<p class="small text-muted">'.e(oeReportCopy('Direct PDF generation is not installed. Use the browser print dialog to save as PDF.')).'</p>';
 echo '</div><footer><a class="btn btn-outline-primary" href="'.e($back).'">'.e(tr('Cancel')).'</a><a class="btn btn-primary" href="'.e($download).'">'.e(oeReportCopy($format==='pdf'?'Print / Save as PDF':$actions[$format])).'</a></footer></dialog>';
}
function oeReportDownload(array $ev,array $d,string $format): never {
 $format=oeReportFormat($format);$groups=oeReportGroups($ev,$d);[$rows]=oeReportProjection($groups,$format);esReportLimit(count($rows));
 $name='EventSphere_Event_Performance_'.(int)$ev['id'].'_'.(new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching')))->format('Y-m-d');
 if($format==='xlsx')esReportSend($name.'.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',oeReportXlsxBytes($ev,$groups));
 if($format==='csv')esReportSend($name.'.csv','text/csv; charset=UTF-8',oeReportCsvBytes($groups));
 if(count($rows)>5000)throw new DomainException('PDF export is limited to 5,000 rows. Choose Excel or CSV.');
 $body=oeReportBody($ev,$groups);$css=oeReportPdfCss();$autoload=dirname(__DIR__).'/shared/report-pdf/vendor/autoload.php';
 $query=esReportPrintQuery();if(($query['print_download']??null)!=='1'){$download=$query;$download['print_download']='1';esReportPrintPreview(oeReportTitle($ev),$body,$css,url('events',['id'=>(int)$ev['id'],'performance'=>1,'report_preview'=>'pdf']),is_file($autoload)&&extension_loaded('mbstring')&&extension_loaded('gd')?'?'.http_build_query($download):null);}
 if(is_file($autoload)&&extension_loaded('mbstring')&&extension_loaded('gd'))require_once $autoload;
 if(class_exists('Mpdf\\Mpdf')){
  $pdf=new \Mpdf\Mpdf(['mode'=>'utf-8','format'=>'A4','autoScriptToLang'=>true,'autoLangToFont'=>true,'useAdobeCJK'=>true]);$pdf->SetTitle(oeReportTitle($ev));$pdf->SetHTMLFooter('<div style="border-top:1px solid #d5b36b;color:#526476;font-size:9pt">EventSphere · SICC <span style="float:right">{PAGENO} / {nbpg}</span></div>');$pdf->WriteHTML($css,\Mpdf\HTMLParserMode::HEADER_CSS);$pdf->WriteHTML($body,\Mpdf\HTMLParserMode::HTML_BODY);esReportSend($name.'.pdf','application/pdf',$pdf->Output('','S'));
 }
 while(ob_get_level()>0)ob_end_clean();header('Content-Type: text/html; charset=UTF-8');header('Cache-Control: no-store, private');header('X-EventSphere-Printable: 1');echo '<!doctype html><html><head><meta charset="utf-8"><title>'.esReportHtml(oeReportTitle($ev)).'</title><style>'.$css.'</style><script src="assets/report-export.js" defer></script></head><body><div class="report-controls"><button type="button" data-report-print>'.e(oeReportCopy('Print / Save as PDF')).'</button> <a href="'.e(url('events',['id'=>(int)$ev['id'],'performance'=>1,'report_preview'=>'pdf'])).'">'.e(tr('Back')).'</a><p>'.e(oeReportCopy('Direct PDF generation is not installed. Use the browser print dialog to save as PDF.')).'</p></div>'.$body.'</body></html>';exit;
}
