<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/shared/ReportExport.php';
/** Shared presentation for the three admin Customer Care workspaces. */
function careDashIcon(string $key): string {
 $icons=[
 'documents'=>'<rect x="3" y="2" width="12" height="16" rx="2" fill="#fbf5e8"/><rect x="6" y="5" width="12" height="16" rx="2" fill="#fbf5e8"/><path fill="#fbf5e8" d="M11 8h6l4 4v9a1 1 0 0 1-1 1h-9a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1Z"/><path d="M17 8v4h4M13 15h5m-5 3h5"/>',
 'folder'=>'<path d="M3 18V5a2 2 0 0 1 2-2h5l3 3h6a2 2 0 0 1 2 2v2M3 18l3-8h16l-3 9H5a2 2 0 0 1-2-1Z"/>',
 'overdue'=>'<circle cx="10" cy="10" r="8"/><path d="M10 5v5l3 2m4 0 5 9H12l5-9Zm0 3v2m0 2h.01"/>',
 'mail'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 7 9-7"/>',
 'plus'=>'<path d="M12 5v14M5 12h14"/>', 'download'=>'<path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>',
 'timer'=>'<circle cx="12" cy="13" r="8"/><path d="M12 9v4l3 2M9 2h6m4 4 2-2"/>',
 'receipt'=>'<path d="M5 3h14v18l-3-2-4 2-4-2-3 2V3Zm3 5h8m-8 4h8m-8 4h5"/>',
 'pending'=>'<rect x="4" y="5" width="13" height="16" rx="2"/><rect x="8" y="2" width="6" height="5" rx="1"/><circle cx="17" cy="16" r="5" fill="#fbf5e8"/><path d="M17 13v3l2 1"/>',
 'check'=>'<circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>',
 'wallet'=>'<path d="M20 7V5H5a2 2 0 0 0 0 4h16v11H5a2 2 0 0 1-2-2V7m18 5h-6a2 2 0 0 0 0 4h6m-5-2h.01"/>',
 'shield'=>'<path d="M12 2 4 5v6c0 5 3 8 8 11 5-3 8-6 8-11V5l-8-3Zm-4 9 3 3 5-6"/>',
 'template'=>'<path d="M13 3H5v18h14v-8M13 3v6h6m-6-6 6 6M8 13h4m-4 4h3m4 1 6-6 2 2-6 6-3 1 1-3Z"/>',
 'layers'=>'<path d="m12 3 10 5-10 5L2 8l10-5ZM2 12l10 5 10-5M2 16l10 5 10-5"/>',
 'history'=>'<path d="M3 12a9 9 0 1 0 3-7L3 8m0-5v5h5m4-1v5l4 2"/>',
 'search'=>'<circle cx="10" cy="10" r="6"/><path d="m15 15 6 6"/>', 'filter'=>'<path d="M3 4h18l-7 8v7l-4 2v-9L3 4Z"/>',
 'publish'=>'<path d="M13 3H5v18h14V9l-6-6Zm0 0v6h6m-11 6 2 2 5-5"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-9 3v3l2 1"/>',
 'payment'=>'<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 10h18m-14 5h4"/>',
 'ticket'=>'<path d="M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4V6Zm9 1v2m0 3v2m0 3v1"/>',
 'scale'=>'<path d="M12 3v18M6 21h12M3 7h18M6 7l-4 8h8L6 7Zm12 0-4 8h8l-4-8Z"/>',
 'user'=>'<circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/>',
 'message'=>'<path d="M4 4h16v12H9l-5 4V4Zm4 5h8m-8 3h6"/>',
 'tool'=>'<path d="m14 5 5-2-2 5 4 4-5 2-9 8-4-4 8-9-1-5 4 1Z"/>',
 'headset'=>'<path d="M3 13v-1a9 9 0 0 1 18 0v5a4 4 0 0 1-4 4h-4M3 13h3v6H4a1 1 0 0 1-1-1v-5Zm18 0h-3v6h2a1 1 0 0 0 1-1v-5Z"/>',
 'eye'=>'<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
 'back'=>'<path d="m12 5-7 7 7 7M5 12h14"/>',
 'more'=>'<circle cx="5" cy="12" r="1"/><circle cx="12" cy="12" r="1"/><circle cx="19" cy="12" r="1"/>' ];
 return '<svg class="care-icon" focusable="false" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">'.($icons[$key]??$icons['documents']).'</svg>';
}
function careDashText(string $s): string {
 $dict=[
 'All cases'=>['Semua kes','全部案件','全部案件'],'Create case'=>['Cipta kes','创建案件','建立案件'],'Export page'=>['Eksport halaman','导出本页','匯出本頁'],'SLA monitor'=>['Pantau SLA','服务时限监控','服務時限監控'],'Open cases'=>['Kes terbuka','未结案件','未結案件'],'Unread replies'=>['Respons belum dibaca','未读回复','未讀回覆'],'Search cases'=>['Cari kes','搜索案件','搜尋案件'],'View case'=>['Lihat kes','查看案件','檢視案件'],'Manage enquiries, disputes and ongoing conversations.'=>['Urus pertanyaan, pertikaian dan perbualan yang sedang berlangsung.','管理咨询、争议及进行中的对话。','管理諮詢、爭議及進行中的對話。'],
 'Review refund submissions, decisions and payout progress.'=>['Semak permohonan, keputusan dan kemajuan bayaran balik.','审核退款申请、决定及支付进度。','審核退款申請、決定及付款進度。'],'Queue'=>['Barisan','队列','佇列'],'Pending only'=>['Menunggu sahaja','仅待处理','僅待處理'],'Total refund cases'=>['Jumlah kes bayaran balik','退款案件总数','退款案件總數'],'Pending review'=>['Menunggu semakan','待审核','待審核'],'Paid out'=>['Telah dibayar','已退款','已退款'],'Case ID, booking ID or customer'=>['ID kes, ID tempahan atau pelanggan','案件编号、订单编号或客户','案件編號、訂單編號或客戶'],'All decisions'=>['Semua keputusan','全部决定','全部決定'],'Payout status'=>['Status pembayaran','退款支付状态','退款付款狀態'],'All payout statuses'=>['Semua status pembayaran','全部支付状态','全部付款狀態'],'Requested amount'=>['Jumlah diminta','申请金额','申請金額'],'Payout'=>['Pembayaran','退款支付','退款付款'],'View request'=>['Lihat permohonan','查看申请','檢視申請'],'Review refund'=>['Semak bayaran balik','审核退款','審核退款'],'Refund actions'=>['Tindakan bayaran balik','退款操作','退款操作'],'No matching refund requests.'=>['Tiada permohonan bayaran balik sepadan.','没有匹配的退款申请。','沒有符合的退款申請。'],
 'Manage refund rules, templates and published policy versions.'=>['Urus peraturan, templat dan versi polisi bayaran balik.','管理退款规则、模板及已发布的政策版本。','管理退款規則、範本及已發布的政策版本。'],'Templates'=>['Templat','模板','範本'],'Previous versions'=>['Versi terdahulu','历史版本','歷史版本'],'Previous version'=>['Versi terdahulu','历史版本','歷史版本'],'Current policies'=>['Polisi semasa','当前政策','目前政策'],'Published versions'=>['Versi diterbitkan','已发布版本','已發布版本'],'Current'=>['Semasa','当前','目前'],'Search policies'=>['Cari polisi','搜索政策','搜尋政策'],'All statuses'=>['Semua status','全部状态','全部狀態'],'Refund tiers'=>['Kadar bayaran balik','退款级别','退款級別'],
 ];$i=['ms'=>0,'zh-CN'=>1,'zh-TW'=>2][localeCode()]??null;
 return $i!==null&&isset($dict[$s])?e($dict[$s][$i]):(function_exists('careText')?careText($s):e(tr($s)));
}
function careDashPill(string $key,array $labels): string {return '<span class="care-pill care-'.e($key).'">'.careDashText($labels[$key]??$key).'</span>';}
function careDashLink(string $label,string $href,string $icon='',bool $primary=false): string {return '<a class="care-dash-action'.($primary?' primary':'').'" href="'.e($href).'">'.($icon!==''?careDashIcon($icon):'').careDashText($label).'</a>';}
function careDashExport(string $table,string $label): string {
 $refund=$table==='care-refund-table';$keys=$refund?['refund_tab','refund_q','refund_reason_filter','decision','payout','p']:['care','q','state','category','priority','assignee','p'];
 return esReportMenu($refund?'Refund requests':'Support cases',$refund?['page'=>'support','task'=>'refunds']:['page'=>'support','task'=>'list'],array_intersect_key($_GET,array_flip($keys)));
}
function careDashHero(string $title,string $subtitle,array $tabs,string $active,string $actions=''): void {
 echo '<header class="care-dash-hero"><div class="care-dash-head"><div><span class="care-kicker">EVENTSPHERE · '.careDashText('Customer Care').'</span><h1>'.careDashText($title).'</h1><p>'.careDashText($subtitle).'</p></div><div class="care-dash-actions">'.$actions.'</div></div>';
 if($tabs){echo '<nav class="care-dash-tabs" aria-label="'.careDashText('Related actions').'">';foreach($tabs as $key=>[$label,$href])echo '<a href="'.e($href).'"'.($key===$active?' class="active" aria-current="page"':'').'>'.careDashText($label).'</a>';echo '</nav>';}echo '</header>';
}
function careDashMetrics(array $items): void {echo '<div class="care-metrics care-dash-metrics">';foreach($items as [$icon,$label,$value])echo '<div class="care-metric"><span class="care-dash-icon">'.careDashIcon($icon).'</span><div><small>'.careDashText($label).'</small><strong>'.e($value).'</strong></div></div>';echo '</div>';}
function careDashSelect(string $name,string $label,array $opts,string $current): void {echo '<label>'.careDashText($label).'<select class="form-select" name="'.e($name).'">';foreach($opts as $key=>$value)echo '<option value="'.e($key).'"'.((string)$key===$current?' selected':'').'>'.careDashText($value).'</option>';echo '</select></label>';}
function careDashActions(string $label,array $links): string {$s='<details class="care-dash-menu"><summary aria-label="'.e($label).'" title="'.e($label).'">'.careDashIcon('more').'</summary><div>';foreach($links as [$name,$href])$s.='<a href="'.e($href).'">'.careDashText($name).'</a>';return $s.'</div></details>';}
function careDashCategoryIcon(string $cat): string {return match($cat){'booking','event_change'=>'calendar','ticket'=>'ticket','payment'=>'payment','dispute','refund_dispute','organiser_dispute'=>'scale','staff'=>'user','technical'=>'tool',default=>'message'};}

/** Admin refund queue only. Existing refund detail and POST handlers remain authoritative. */
function careAdminRefundQueue(?array $reportFilter=null): void {
 requireRole('admin');
 if(esReportRequested())esReportAllScope(['refund_tab','refund_q','refund_reason_filter','decision','payout','p']);
 $tab=careQueryText('refund_tab');if(!in_array($tab,['approved','paid'],true))$tab='';
 $search=careQueryText('refund_q',160);$reason=careQueryText('refund_reason_filter');$decision=careQueryText('decision');$payout=careQueryText('payout');
 $decisions=['pending'=>'Pending review','approved'=>'Approved','rejected'=>'Rejected','none'=>'No decision'];
 $payouts=['pending'=>'Pending','completed'=>'Paid out','needs_action'=>'Needs action','none'=>'Not applicable'];
 $base=" FROM support_cases c LEFT JOIN tickets t ON t.id=c.ticket_id LEFT JOIN booking_items bi ON bi.id=t.booking_item_id LEFT JOIN booking_orders o ON o.id=bi.order_id LEFT JOIN users u ON u.id=c.user_id WHERE c.type='refund'";
 $where='';$args=[];
 if($tab==='approved')$where.=" AND c.approval_status='approved'";
 if($tab==='paid')$where.=" AND c.approval_status='approved' AND c.financial_status='completed'";
 if(isset($decisions[$decision])){$where.=' AND c.approval_status=?';$args[]=$decision;}
 if(isset($payouts[$payout])){$where.=' AND c.financial_status=?';$args[]=$payout;}
 if($search!==''){$like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$search).'%';$where.=" AND (CAST(c.id AS CHAR)=? OR o.booking_ref LIKE ? ESCAPE '!' OR u.full_name LIKE ? ESCAPE '!' OR c.subject LIKE ? ESCAPE '!' OR c.description LIKE ? ESCAPE '!')";array_push($args,ltrim($search,'#'),$like,$like,$like,$like);}
 $reasons=refundReasonOptions();
 // Match the original reason parser: exact prefix or prefix followed by a newline.
 if(isset($reasons[$reason])||$reason==='legacy'){
  $labels=$reason==='legacy'?$reasons:[$reason=>$reasons[$reason]];$parts=[];
  foreach($labels as $label){$prefix='Reason: '.$label.'.';$parts[]='(BINARY c.description=BINARY ? OR BINARY LEFT(c.description,CHAR_LENGTH(?))=BINARY ?)';array_push($args,$prefix,$prefix."\n",$prefix."\n");}
  $where.=' AND '.($reason==='legacy'?'NOT ':'').'('.implode(' OR ',$parts).')';
 }
 if($reportFilter!==null&&esReportRequested()){[$period,$eventId]=$reportFilter;if($period){$where.=' AND c.submitted_at>=? AND c.submitted_at<?';array_push($args,$period['from'].' 00:00:00',$period['end_exclusive'].' 00:00:00');}if($eventId){$where.=' AND c.event_id=?';$args[]=$eventId;}}
 $count=(int)scalar('SELECT COUNT(*)'.$base.$where,$args);$pages=max(1,(int)ceil($count/25));$page=min($pages,max(1,careQueryInt('p')));$offset=($page-1)*25;
 $export=esReportRequested()?esReportOptions():null;
 if($export&&$export[1]!=='page')esReportLimit($count);
 $rows=all('SELECT c.*,o.booking_ref,u.full_name'.$base.$where.' ORDER BY c.id DESC'.($export&&$export[1]!=='page'?'':' LIMIT 25 OFFSET '.$offset),$args);
 if($export){$data=[];foreach($rows as $c){$kind=refundCaseReason($c);$withdrawn=refundIsWithdrawn($c);$data[]=['#'.$c['id'],$c['booking_ref']??'', $c['full_name']??'', $kind?$reasons[$kind]:'Unclassified / legacy',$c['estimate'],$withdrawn?'Request withdrawn':($decisions[$c['approval_status']]??$c['approval_status']),$withdrawn?'':($payouts[$c['financial_status']]??$c['financial_status'])];}
  esReportDeliver('Refund_Requests','Refund requests',[['Case',16],['Booking',22],['Customer',34],['Refund reason',38],['Requested amount',23,'money'],['Decision',24,'status'],['Payout',22,'status']],$data,$export[0],esReportScopeLabel($export[1]),$export[2],array_merge(['Requested amount is the frozen estimate, not a payout confirmation.'],$reportFilter!==null?esReportCentreScopeNotes(...$reportFilter):[]));}

 $metrics=one("SELECT COUNT(*) total,COALESCE(SUM(c.approval_status='pending'),0) pending,COALESCE(SUM(c.approval_status='approved'),0) approved,COALESCE(SUM(c.approval_status='approved' AND c.financial_status='completed'),0) paid FROM support_cases c WHERE c.type='refund'");
 $link=fn(array $p=[])=>url('support',['task'=>'refunds']+$p);
 echo '<div class="care-workspace care-dash">';
 careDashHero('Refund requests','Review refund submissions, decisions and payout progress.',[''=>['Queue',$link()],'approved'=>['Approved',$link(['refund_tab'=>'approved'])],'paid'=>['Paid out',$link(['refund_tab'=>'paid'])]],$tab,careDashExport('care-refund-table','Export page').careDashLink('Pending only',$link(['decision'=>'pending']),'filter',true));
 careDashMetrics([['receipt','Total refund cases',$metrics['total']??0],['pending','Pending review',$metrics['pending']??0],['check','Approved',$metrics['approved']??0],['wallet','Paid out',$metrics['paid']??0]]);
 carePanel('Search refund requests');echo '<form method="get" class="care-filters"><input type="hidden" name="page" value="support"><input type="hidden" name="task" value="refunds"><input type="hidden" name="refund_tab" value="'.e($tab).'"><label>'.careDashText('Search').'<input class="form-control" name="refund_q" maxlength="160" value="'.e($search).'" placeholder="'.careDashText('Case ID, booking ID or customer').'"></label>';
 careDashSelect('refund_reason_filter','Refund reason',[''=>'All refund reasons']+$reasons+['legacy'=>'Unclassified / legacy'],$reason);
 careDashSelect('decision','Decision',[''=>'All decisions']+$decisions,$decision);careDashSelect('payout','Payout status',[''=>'All payout statuses']+$payouts,$payout);
 echo '<button class="btn care-primary" type="submit">'.careDashIcon('search').' '.careDashText('Search').'</button><a href="'.e($link()).'">'.careDashText('Clear').'</a></form>';carePanelEnd();
 echo '<section class="care-panel"><div class="table-responsive"><table id="care-refund-table" class="table care-table"><thead><tr>';foreach(['Case','Booking','Customer','Refund reason','Requested amount','Decision','Payout','Action'] as $h)echo '<th scope="col"'.($h==='Action'?' class="care-export-ignore"':'').'>'.careDashText($h).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $c){$id=(int)$c['id'];$kind=refundCaseReason($c);$withdrawn=refundIsWithdrawn($c);$detail=url('support',['id'=>$id]);$links=[['View request',$detail]];if(!$withdrawn&&($c['approval_status']==='pending'||$c['financial_status']==='needs_action'))$links[]=['Review refund',url('support',['id'=>$id,'task'=>'decision'])];
 echo '<tr><td><a href="'.e($detail).'">#'.e($id).'</a></td><td>'.e($c['booking_ref']??'—').'</td><td>'.e($c['full_name']??'—').'</td><td>'.careDashText($kind?$reasons[$kind]:'Unclassified / legacy').'</td><td>'.($c['estimate']===null?'—':e(money($c['estimate']))).'</td><td>'.($withdrawn?careDashText('Request withdrawn'):careDashPill($c['approval_status'],$decisions)).'</td><td>'.($withdrawn?'—':careDashPill($c['financial_status'],$payouts)).'</td><td class="care-export-ignore">'.careDashActions('Refund actions',$links).'</td></tr>';}
 if(!$rows)echo '<tr><td colspan="8" class="care-empty">'.careDashText('No matching refund requests.').'</td></tr>';
 echo '</tbody></table></div><div class="care-pages"><span>'.e($count).' · '.e($page).' / '.e($pages).'</span>';
 $p=['refund_tab'=>$tab,'refund_q'=>$search,'refund_reason_filter'=>$reason,'decision'=>$decision,'payout'=>$payout];if($page>1)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e($link($p+['p'=>$page-1])).'">'.careDashText('Previous').'</a>';if($page<$pages)echo '<a class="btn btn-sm btn-outline-secondary" href="'.e($link($p+['p'=>$page+1])).'">'.careDashText('Next').'</a>';echo '</div></section></div>';
}

/** Current means the most recently published version for the same policy scope. */
function carePolicyCurrentSql(): string {
 return 'NOT EXISTS(SELECT 1 FROM refund_policy_versions newer WHERE newer.category_id <=> v.category_id AND (v.category_id IS NOT NULL OR newer.event_id <=> v.event_id) AND (newer.published_at>v.published_at OR (newer.published_at=v.published_at AND newer.id>v.id)))';
}
function carePolicyHeader(string $task,string $view): void {
 $current=carePolicyCurrentSql();$metrics=one("SELECT COUNT(*) total,COALESCE(SUM($current),0) current_count FROM refund_policy_versions v");
 $templates=(int)scalar('SELECT COUNT(*) FROM refund_policy_templates');
 $link=fn(array $p=[])=>url('policy',$p+['task'=>'list']);
 careDashHero('Refund policies','Manage refund rules, templates and published policy versions.',['published'=>['Published',$link()],'templates'=>['Templates',url('policy',['task'=>'template'])],'previous'=>['Previous versions',$link(['policy_view'=>'previous'])]],$task==='template'?'templates':($task==='publish'?'':$view),careDashLink('Create policy template',url('policy',['task'=>'template']),'plus',true).careDashLink('Publish policy',url('policy',['task'=>'publish']),'publish'));
 careDashMetrics([['shield','Current policies',$metrics['current_count']??0],['template','Templates',$templates],['layers','Published versions',$metrics['total']??0],['history','Previous versions',(int)($metrics['total']??0)-(int)($metrics['current_count']??0)]]);
}
function careAdminPolicyHistory(string $view,?array $reportFilter=null): void {
 requireRole('admin');
 if(esReportRequested()){esReportAllScope(['q','scope','policy_state','policy_view','p']);if(esReportOptions()[1]==='all')$view='published';}
 [$search,$scope]=refundPolicyHistoryFilters($_GET);$state=careQueryText('policy_state');if(!in_array($state,['current','previous'],true))$state='';if($view==='previous')$state='previous';
 $current=carePolicyCurrentSql();$base=' FROM refund_policy_versions v LEFT JOIN events e ON e.id=v.event_id LEFT JOIN ticket_categories c ON c.id=v.category_id LEFT JOIN refund_policy_templates t ON t.id=v.template_id';
 $where=[];$args=[];
 if($search!==''){$like='%'.str_replace(['!','%','_'],['!!','!%','!_'],$search).'%';$where[]="(v.name LIKE ? ESCAPE '!' OR e.title LIKE ? ESCAPE '!' OR c.name LIKE ? ESCAPE '!' OR t.name LIKE ? ESCAPE '!')";$args=array_fill(0,4,$like);}
 if($scope==='platform')$where[]='v.event_id IS NULL AND v.category_id IS NULL';if($scope==='event')$where[]='v.event_id IS NOT NULL AND v.category_id IS NULL';if($scope==='category')$where[]='v.category_id IS NOT NULL';
 if($state==='current')$where[]=$current;if($state==='previous')$where[]='NOT ('.$current.')';
 if($reportFilter!==null&&esReportRequested()){[$period,$eventId]=$reportFilter;if($period){$where[]='v.published_at>=? AND v.published_at<?';array_push($args,$period['from'].' 00:00:00',$period['end_exclusive'].' 00:00:00');}if($eventId){$where[]='v.event_id=?';$args[]=$eventId;}}
 $filter=$where?' WHERE '.implode(' AND ',$where):'';
 $count=(int)scalar('SELECT COUNT(*)'.$base.$filter,$args);$pages=max(1,(int)ceil($count/25));$page=min($pages,max(1,careQueryInt('p')));$offset=($page-1)*25;
 $export=esReportRequested()?esReportOptions():null;if($export&&$export[1]!=='page')esReportLimit($count);
 $rows=all('SELECT v.*,e.title event_title,c.name category_name,t.name template_name,('.$current.') is_current'.$base.$filter.' ORDER BY v.published_at DESC,v.id DESC'.($export&&$export[1]!=='page'?'':' LIMIT 25 OFFSET '.$offset),$args);
 if($export){$data=[];foreach($rows as $v){$tiers=[];foreach(all('SELECT minimum_seconds,percentage FROM refund_tiers WHERE policy_id=? ORDER BY minimum_seconds DESC',[$v['id']]) as $tier){$seconds=(int)$tier['minimum_seconds'];$tiers[]=($seconds%86400===0?($seconds/86400).' days':$seconds.' seconds').' or more: '.$tier['percentage'].'%';}$data[]=[$v['name'],'v'.$v['version_no'],refundPolicyScope($v),$v['is_current']?'Current':'Previous version',$v['event_title']??'',$v['category_name']??'',implode("\n",$tiers),$v['fee_refundable']?'Refundable':'Not refundable',esReportDate($v['published_at'])];}
 esReportDeliver('Refund_Policies','Published refund policies',[['Policy name',40],['Version',12],['Scope',23],['Status',22],['Event',32],['Ticket category',28],['Refund tiers',45],['Ordinary fees',22],['Published at',24,'date']],$data,$export[0],esReportScopeLabel($export[1]),$export[2],array_merge(['Published versions are immutable; a new version applies to future purchases only.'],$reportFilter!==null?esReportCentreScopeNotes(...$reportFilter):[]));}
 echo '<div class="care-section-heading">'.esReportMenu('Published refund policies',['page'=>'policy','task'=>'list'],array_intersect_key($_GET,array_flip(['policy_view','policy_state','scope','q','p']))).'</div>';

 carePanel('Search policies');echo '<form method="get" class="care-filters"><input type="hidden" name="page" value="policy"><input type="hidden" name="task" value="list"><input type="hidden" name="policy_view" value="'.e($view).'"><label>'.careDashText('Search').'<input class="form-control" name="q" maxlength="160" value="'.e($search).'" placeholder="'.careDashText('Policy name, event or ticket type').'"></label>';
 careDashSelect('scope','Scope',[''=>'All scopes','platform'=>'Platform default','event'=>'Event','category'=>'Ticket category'],$scope);if($view!=='previous')careDashSelect('policy_state','Status',[''=>'All statuses','current'=>'Current','previous'=>'Previous version'],$state);
 echo '<button class="btn care-primary" type="submit">'.careDashIcon('filter').' '.careDashText('Filter').'</button><a href="'.e(url('policy',['task'=>'list','policy_view'=>$view])).'">'.careDashText('Clear').'</a></form>';carePanelEnd();
 carePanel($view==='previous'?'Previous versions':'Published policy history');careNotice('Published versions are immutable; a new version applies to future purchases only.');careNotice('Scope precedence: ticket category → event → platform default.');
 echo '<div class="table-responsive"><table class="table care-table care-policy-table"><thead><tr>';foreach(['Policy name','Version','Scope','Status','Refund tiers','Action'] as $h)echo '<th scope="col">'.careDashText($h).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $v){$isCurrent=(bool)$v['is_current'];$tiers=all('SELECT minimum_seconds,percentage FROM refund_tiers WHERE policy_id=? ORDER BY minimum_seconds DESC',[$v['id']]);
 $id='care-policy-'.(int)$v['id'];$summary=[];foreach($tiers as $tier){$seconds=(int)$tier['minimum_seconds'];$label=$seconds%86400===0?($seconds/86400).' '.tr('days or more'):$seconds.' '.tr('seconds or more');$rate=rtrim(rtrim(number_format((float)$tier['percentage'],2,'.',''),'0'),'.');$summary[]=e($label).' · '.e($rate).'%';}
 echo '<tr><td><strong>'.e($v['name']).'</strong></td><td>v'.e($v['version_no']).'</td><td>'.careDashText(refundPolicyScope($v)).'</td><td>'.careDashPill($isCurrent?'current':'previous',['current'=>'Current','previous'=>'Previous version']).'</td><td class="care-policy-summary">'.($summary?implode('<br>',$summary):'—').'</td><td><button type="button" class="btn btn-sm btn-outline-secondary care-policy-toggle" data-care-policy-toggle="'.e($id).'" aria-controls="'.e($id).'" aria-expanded="false">'.careDashIcon('eye').' '.careDashText('View').'</button></td></tr><tr id="'.e($id).'" class="care-policy-detail" hidden><td colspan="6"><div class="care-dash-policy-body"><p class="care-muted">#'.e($v['id']).' · '.careDashText('Published').' '.e($v['published_at']).' MYT</p><dl class="row"><dt class="col-sm-4">'.careDashText('Event').'</dt><dd class="col-sm-8">'.(isset($v['event_title'])?e($v['event_title']):careDashText('All events')).'</dd><dt class="col-sm-4">'.careDashText('Ticket category').'</dt><dd class="col-sm-8">'.(isset($v['category_name'])?e($v['category_name']):careDashText('All ticket types in scope')).'</dd><dt class="col-sm-4">'.careDashText('Template').'</dt><dd class="col-sm-8">'.e($v['template_name']??'—').'</dd><dt class="col-sm-4">'.careDashText('Additional fees on ordinary requests').'</dt><dd class="col-sm-8">'.careDashText($v['fee_refundable']?'Refundable':'Not refundable').'</dd></dl><h3>'.careDashText('Refund tiers').'</h3><div class="care-dash-tier-grid">';
 // Threshold labels deliberately show exact stored values, not rounded calendar-day assumptions.
 foreach($tiers as $tier){$seconds=(int)$tier['minimum_seconds'];$label=$seconds%86400===0?($seconds/86400).' '.tr('days or more'):$seconds.' '.tr('seconds or more');$rate=rtrim(rtrim(number_format((float)$tier['percentage'],2,'.',''),'0'),'.');echo '<div class="care-dash-tier"><small>'.careDashIcon('calendar').' '.e($label).'</small><strong>'.e($rate).'%</strong></div>';}
 if(!$tiers)echo '<p>'.careDashText('No records yet.').'</p>';echo '</div></div></td></tr>';}
 if(!$rows)echo '<tr><td colspan="6" class="care-empty">'.careDashText('No matching published policies.').'</td></tr>';echo '</tbody></table></div>';
 echo '<div class="care-pages"><span>'.e($count).' · '.e($page).' / '.e($pages).'</span>';$p=['task'=>'list','policy_view'=>$view,'policy_state'=>$state,'scope'=>$scope,'q'=>$search];if($page>1)echo careDashLink('Previous',url('policy',$p+['p'=>$page-1]));if($page<$pages)echo careDashLink('Next',url('policy',$p+['p'=>$page+1]));echo '</div>';carePanelEnd();
}

/** Keep shell headings and legacy cross-page tabs out of the three dedicated dashboards. */
function careDashboardOwnHeading(string $page): bool {
 if($page==='policy')return true;
 if($page!=='support'||isset($_GET['id'])||isset($_GET['ticket_id']))return false;
 $view=careQueryText('care',32);$task=careQueryText('task',32);
 if($task==='refunds'||$view==='refunds')return true;
 return in_array($view,['','disputes','appeals','new','faq','faq_admin','settings','analytics'],true)&&careReady();
}
