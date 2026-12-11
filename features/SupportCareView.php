<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/search.php';
require_once __DIR__.'/SupportCareI18n.php';
require_once __DIR__.'/CareDashboard.php';
function careText(string $s): string {return e(careTranslate($s));}
function careLabel(string $s): string {return careTranslate($s);}
function careOptions(array $a): array {return array_map('careTranslate',$a);}
function careForm(string $action,array $hidden=[],bool $upload=false): void {
 echo '<form method="post" action="'.e(careLink()).'"'.($upload?' enctype="multipart/form-data"':'').' class="care-form">'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'">';foreach($hidden as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';
}
function careEnd(string $text): void {echo '<button class="btn care-primary" type="submit">'.careText($text).'</button></form>';}
function careButton(string $action,string $label,array $hidden): void {echo '<form method="post" action="'.e(careLink()).'" class="d-inline">'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'">';foreach($hidden as $k=>$v)echo '<input type="hidden" name="'.e($k).'" value="'.e($v).'">';echo '<button class="btn btn-outline-secondary btn-sm" type="submit">'.careText($label).'</button></form>';}
function careAnchor(string $label,array $params=[],string $class=''): string {return '<a class="'.e($class).'" href="'.e(careLink($params)).'">'.careText($label).'</a>';}
function carePanel(string $title,string $id=''): void {echo '<section class="care-panel"'.($id!==''?' id="'.e($id).'"':'').'><h2>'.careText($title).'</h2>';}
function carePanelEnd(): void {echo '</section>';}
function careNotice(string $s): void {echo '<p class="care-muted">'.careText($s).'</p>';}
function careInputId(): string {static $n=0;return 'care-input-'.(++$n);}
function careField(string $name,string $label,string $type='text',mixed $value='',string $extra=''): void {$id=careInputId();echo '<div class="mb-3"><label class="form-label" for="'.$id.'">'.e($label).'</label><input class="form-control" id="'.$id.'" name="'.e($name).'" type="'.e($type).'" value="'.e($value).'" '.$extra.'></div>';}
function careArea(string $name,string $label,string $value=''): void {$id=careInputId();echo '<div class="mb-3"><label class="form-label" for="'.$id.'">'.e($label).'</label><textarea class="form-control" id="'.$id.'" name="'.e($name).'" rows="4">'.e($value).'</textarea></div>';}
function careChoices(string $name,string $label,array $options,mixed $current=null): void {$id=careInputId();echo '<div class="mb-3"><label class="form-label" for="'.$id.'">'.e($label).'</label><select class="form-select" id="'.$id.'" name="'.e($name).'">';foreach($options as $key=>$v)echo '<option value="'.e($key).'"'.((string)$current===(string)$key?' selected':'').'>'.e($v).'</option>';echo '</select></div>';}
function careFileField(): void {echo '<div class="mb-3"><label class="form-label">'.careText('Evidence (optional)').'<input class="form-control" type="file" name="evidence" accept="image/jpeg,image/png,application/pdf"></label><small class="d-block care-muted">JPEG, PNG, PDF · 2 MB</small></div>';}
function carePill(string $key,array $labels): string {return '<span class="care-pill care-'.e($key).'">'.careText($labels[$key]??$key).'</span>';}
function careNav(array $u,string $view): void {
 $tabs=[''=>'Overview','new'=>'Create request','faq'=>'Help centre','refunds'=>'Refund requests'];
 if(careRole($u,'admin')){unset($tabs['refunds']);$tabs+=['disputes'=>'Disputes','appeals'=>'Appeals','faq_admin'=>'Manage FAQ','settings'=>'SLA settings','analytics'=>'Care analytics'];}
 if(careRole($u,'organiser'))$tabs+=['responses'=>'Dispute responses'];
 echo '<nav class="care-nav" aria-label="'.careText('Customer Care').'">';foreach($tabs as $k=>$v)echo '<a class="'.($k===$view?'active':'').'" '.($k===$view?'aria-current="page"':'').' href="'.e(careLink($k===''?[]:($k==='refunds'&&careRole($u,'admin')?['task'=>'refunds']:['care'=>$k]))).'">'.careText($v).'</a>';echo '</nav>';
}
function careScope(array $u): array {
 $uid=(int)$u['id'];
 if(careRole($u,'admin'))return ['(c.user_id=? OR NOT EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=c.event_id AND eo.user_id=?))',[$uid,$uid]];
 $clauses=['c.user_id=?'];$params=[$uid];
 if(careRole($u,'staff')){$allowed=array_values(array_filter(array_keys(careCategories()),fn($cat)=>careStaffEligible($u,$cat)));if($allowed){$clauses[]="(m.assigned_to=? AND c.type NOT IN ('staff','dispute') AND c.priority<>'urgent' AND m.workflow<>'escalated' AND COALESCE(m.category,c.type) IN (".implode(',',array_fill(0,count($allowed),'?'))."))";$params[]=$uid;array_push($params,...$allowed);}}
 if(careRole($u,'organiser')){$clauses[]="(c.type='dispute' AND m.organiser_id=? AND m.organiser_requested_at IS NOT NULL AND EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=c.event_id AND eo.user_id=?))";$params[]=$uid;$params[]=$uid;}
 return ['('.implode(' OR ',$clauses).')',$params];
}
function careAdminQueue(array $u,string $view,?array $reportFilter=null): void {
 must(careRole($u,'admin'),'Administrator required.');
 if(esReportRequested()){esReportAllScope(['care','q','state','category','priority','assignee','p']);if(esReportOptions()[1]==='all')$view='';}
 [$scope,$params]=careScope($u);$uid=(int)$u['id'];$where=" WHERE c.type<>'refund' AND ".$scope;$state=careQueryText('state');$cat=careQueryText('category');$priority=careQueryText('priority');$search=careQueryText('q');$page=max(1,careQueryInt('p'));$page=min(100000,$page);
 if($view==='disputes'||$view==='appeals'){$where.=" AND c.type='dispute'";if($view==='appeals')$where.=' AND EXISTS(SELECT 1 FROM care_appeals a WHERE a.case_id=c.id)';}
 if($view==='responses'){$where.=' AND m.organiser_id=? AND m.organiser_requested_at IS NOT NULL';$params[]=$uid;}
 $assignee=careQueryText('assignee');
 if($assignee==='unassigned')$where.=' AND m.assigned_to IS NULL';elseif(ctype_digit($assignee)&&$assignee!=='0'){$where.=' AND m.assigned_to=?';$params[]=(int)$assignee;}
 $stateExpr="COALESCE(m.workflow,IF(c.status='in_review','in_progress',c.status))";
 if(isset(careStates()[$state])){$where.=' AND '.$stateExpr.'=?';$params[]=$state;}
 if(isset(careCategories()[$cat])){$where.=' AND COALESCE(m.category,c.type)=?';$params[]=$cat;}
 if(isset(carePriorities()[$priority])){$where.=' AND c.priority=?';$params[]=$priority;}
 // Organiser-only participants cannot search confidential subjects or descriptions.
 if($search!==''){$idMatch=esSearchSql(["CONCAT('#',c.id)"],$search,$params);$params[]=$uid;$params[]=$uid;$privateMatch=esSearchSql(['c.subject','c.description','c.status','(SELECT full_name FROM users WHERE id=c.user_id)','(SELECT booking_ref FROM booking_orders WHERE id=m.booking_id)'],$search,$params);$where.=' AND ('.$idMatch.' OR (NOT (COALESCE(m.organiser_id,0)=? AND c.user_id<>?) AND '.$privateMatch.'))';}
 if($reportFilter!==null&&esReportRequested()){[$period,$eventId]=$reportFilter;if($period){$where.=' AND c.submitted_at>=? AND c.submitted_at<?';array_push($params,$period['from'].' 00:00:00',$period['end_exclusive'].' 00:00:00');}if($eventId){$where.=' AND c.event_id=?';$params[]=$eventId;}}
 $count=(int)scalar('SELECT COUNT(*) FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id'.$where,$params);$pages=max(1,(int)ceil($count/25));$page=min($page,$pages);$offset=($page-1)*25;
 $export=esReportRequested()?esReportOptions():null;if($export&&$export[1]!=='page')esReportLimit($count);
 $rows=all(careSelect().$where.' ORDER BY (m.response_due_at<NOW() AND m.first_response_at IS NULL AND m.workflow NOT IN (\'resolved\',\'closed\',\'archived\')) DESC,c.id DESC'.($export&&$export[1]!=='page'?'':' LIMIT 25 OFFSET '.$offset),$params);
 if($export){$data=[];foreach($rows as $c){if(!careReadAccess($u,$c))continue;$id=(int)$c['id'];$full=careFullAccess($u,$c);$unread=$full?(int)scalar('SELECT COUNT(*) FROM case_messages m WHERE m.case_id=? AND m.user_id<>? AND m.id>COALESCE((SELECT last_message_id FROM care_reads WHERE case_id=? AND user_id=?),0)',[$id,$uid,$id,$uid]):0;$due=$full?$c['response_due_at']:null;$data[]=['#'.$id,$full?$c['subject']:'Organiser response requested',careLabel(careCategories()[careCategory($c)]??careCategory($c)),careLabel(carePriorities()[$c['priority']]??$c['priority']),careLabel(careStates()[careState($c)]??careState($c)),esReportDate($due),$unread];}
 esReportDeliver('Support_Cases','Support cases',[['Case',16],['Subject',55],['Category',25],['Priority',16,'status'],['Status',23,'status'],['Response due',25,'date'],['Unread',13,'integer']],$data,$export[0],esReportScopeLabel($export[1]),$export[2],$reportFilter!==null?esReportCentreScopeNotes(...$reportFilter):[]);}

 $metrics=one("SELECT COUNT(*) total,COALESCE(SUM($stateExpr NOT IN ('resolved','closed','archived')),0) active,COALESCE(SUM($stateExpr IN ('resolved','closed')),0) resolved,COALESCE(SUM(m.response_due_at<NOW() AND m.first_response_at IS NULL AND $stateExpr NOT IN ('resolved','closed','archived')),0) overdue FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id WHERE c.type<>'refund' AND ".$scope,careScope($u)[1]);
 $unreadTotal=(int)scalar("SELECT COUNT(*) FROM case_messages msg JOIN support_cases c ON c.id=msg.case_id LEFT JOIN care_cases m ON m.case_id=c.id LEFT JOIN care_reads r ON r.case_id=c.id AND r.user_id=? WHERE c.type<>'refund' AND msg.user_id<>? AND msg.id>COALESCE(r.last_message_id,0) AND ".$scope,array_merge([$uid,$uid],careScope($u)[1]));
 $tabs=[''=>['All cases',careLink()],'disputes'=>['Disputes',careLink(['care'=>'disputes'])],'appeals'=>['Appeals',careLink(['care'=>'appeals'])]];
 careDashHero('Support cases','Manage enquiries, disputes and ongoing conversations.',$tabs,$view,careDashLink('Create case',careLink(['care'=>'new']),'plus',true).careDashExport('care-support-table','Export page').careDashLink('SLA monitor',careLink(['care'=>'settings']),'timer').careAdminTools());
 careDashMetrics([['documents','Total cases',$metrics['total']??0],['folder','Open cases',$metrics['active']??0],['overdue','Overdue',$metrics['overdue']??0],['mail','Unread replies',$unreadTotal]]);

 echo '<section class="care-panel"><h2>'.careDashText('Search cases').'</h2>';
 echo '<form method="get" class="care-filters"><input type="hidden" name="page" value="support"><input type="hidden" name="care" value="'.e($view).'"><label>'.careText('Search').'<input class="form-control" name="q" value="'.e($search).'" placeholder="'.careText('Case ID or subject').'"></label>';
 foreach(['state'=>['Status',careStates(),$state],'category'=>['Category',careCategories(),$cat],'priority'=>['Priority',carePriorities(),$priority]] as $key=>[$label,$opts,$current]){echo '<label>'.careText($label).'<select class="form-select" name="'.e($key).'"><option value="">'.careText('All').'</option>';foreach($opts as $v=>$name)echo '<option value="'.e($v).'"'.($current===$v?' selected':'').'>'.careText($name).'</option>';echo '</select></label>';}
 $staff=all("SELECT DISTINCT u.id,u.full_name FROM users u JOIN care_cases m ON m.assigned_to=u.id JOIN support_cases c ON c.id=m.case_id WHERE c.type<>'refund' AND ".$scope." ORDER BY u.full_name",careScope($u)[1]);
 careDashSelect('assignee','Assigned to',[''=>careLabel('All'),'unassigned'=>careLabel('Unassigned')]+array_column($staff,'full_name','id'),$assignee);
 echo '<button class="btn care-primary" type="submit">'.careDashIcon('search').' '.careText('Search').'</button></form>';carePanelEnd();
 echo '<section class="care-panel">';
 echo '<div class="table-responsive"><table id="care-support-table" class="table care-table"><thead><tr>';foreach(['Case','Subject','Category','Priority','Status','Response due','Unread','Action'] as $label)echo '<th scope="col"'.($label==='Action'?' class="care-export-ignore"':'').'>'.careText($label).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $c){if(!careReadAccess($u,$c))continue;$id=(int)$c['id'];$full=careFullAccess($u,$c);$unread=$full?(int)scalar('SELECT COUNT(*) FROM case_messages m WHERE m.case_id=? AND m.user_id<>? AND m.id>COALESCE((SELECT last_message_id FROM care_reads WHERE case_id=? AND user_id=?),0)',[$id,$uid,$id,$uid]):0;
  $links=[['View case',careLink(['id'=>$id])]];if($full){$links[]=['Conversation',careLink(['id'=>$id]).'#care-conversation'];if(careManager($u,$c)&&!in_array(careState($c),['resolved','closed','archived'],true))$links[]=['Case actions',careLink(['id'=>$id]).'#care-case-actions'];}
  $due=$full?$c['response_due_at']:null;$overdue=$due&&!$c['first_response_at']&&!in_array(careState($c),['resolved','closed','archived'],true)&&strtotime($due)<time();
  echo '<tr><td>'.careAnchor('#'.$id,['id'=>$id]).'</td><td>'.($full?e($c['subject']):careText('Organiser response requested')).'</td><td>'.'<span class="care-cat">'.careDashIcon(careDashCategoryIcon(careCategory($c))).careText(careCategories()[careCategory($c)]??careCategory($c)).'</span></td><td>'.carePill($c['priority'],carePriorities()).'</td><td>'.carePill(careState($c),careStates()).'</td><td>'.($due?careDashIcon('calendar').' '.e($due):'—').($overdue?'<small class="care-overdue">'.careText('Overdue').'</small>':'').'</td><td>'.($unread?'<strong class="care-unread">'.e($unread).'</strong>':'—').'</td><td class="care-export-ignore">'.careDashActions('Case actions',$links).'</td></tr>';
 }
 if(!$rows)echo '<tr><td colspan="8">'.careText('No records yet.').'</td></tr>';echo '</tbody></table></div><div class="care-pages"><span>'.e($count).' · '.e($page).' / '.e($pages).'</span>';
 $p=['care'=>$view,'q'=>$search,'state'=>$state,'category'=>$cat,'priority'=>$priority,'assignee'=>$assignee];if($page>1)echo careAnchor('Previous',$p+['p'=>$page-1],'btn btn-sm btn-outline-secondary');if($page<$pages)echo careAnchor('Next',$p+['p'=>$page+1],'btn btn-sm btn-outline-secondary');echo '</div>';carePanelEnd();
}
function careQueue(array $u,string $view): void {
 [$scope,$params]=careScope($u);$uid=(int)$u['id'];$where=" WHERE c.type<>'refund' AND ".$scope;$state=careQueryText('state');$cat=careQueryText('category');$priority=careQueryText('priority');$search=careQueryText('q');$page=max(1,careQueryInt('p'));$page=min(100000,$page);
 if($view==='disputes'||$view==='appeals'){$where.=" AND c.type='dispute'";if($view==='appeals')$where.=' AND EXISTS(SELECT 1 FROM care_appeals a WHERE a.case_id=c.id)';}
 if($view==='responses'){$where.=' AND m.organiser_id=? AND m.organiser_requested_at IS NOT NULL';$params[]=$uid;}
 $stateExpr="COALESCE(m.workflow,IF(c.status='in_review','in_progress',c.status))";
 if(isset(careStates()[$state])){$where.=' AND '.$stateExpr.'=?';$params[]=$state;}
 if(isset(careCategories()[$cat])){$where.=' AND COALESCE(m.category,c.type)=?';$params[]=$cat;}
 if(isset(carePriorities()[$priority])){$where.=' AND c.priority=?';$params[]=$priority;}
 // Organiser-only participants cannot search confidential subjects or descriptions.
 if($search!==''){$idMatch=esSearchSql(["CONCAT('#',c.id)"],$search,$params);$params[]=$uid;$params[]=$uid;$privateMatch=esSearchSql(['c.subject','c.description','c.status','(SELECT full_name FROM users WHERE id=c.user_id)','(SELECT booking_ref FROM booking_orders WHERE id=m.booking_id)'],$search,$params);$where.=' AND ('.$idMatch.' OR (NOT (COALESCE(m.organiser_id,0)=? AND c.user_id<>?) AND '.$privateMatch.'))';}
 $count=(int)scalar('SELECT COUNT(*) FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id'.$where,$params);$pages=max(1,(int)ceil($count/25));$page=min($page,$pages);$offset=($page-1)*25;
 $rows=all(careSelect().$where.' ORDER BY (m.response_due_at<NOW() AND m.first_response_at IS NULL AND m.workflow NOT IN (\'resolved\',\'closed\',\'archived\')) DESC,c.id DESC LIMIT 25 OFFSET '.$offset,$params);
 $metrics=one("SELECT COUNT(*) total,COALESCE(SUM($stateExpr NOT IN ('resolved','closed','archived')),0) active,COALESCE(SUM($stateExpr IN ('resolved','closed')),0) resolved,COALESCE(SUM(m.response_due_at<NOW() AND m.first_response_at IS NULL AND $stateExpr NOT IN ('resolved','closed','archived')),0) overdue FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id WHERE c.type<>'refund' AND ".$scope,careScope($u)[1]);
 echo '<div class="care-hero"><div><span class="care-kicker">EVENTSPHERE · CUSTOMER CARE</span><h2>'.careText(careRole($u,'admin')?'Customer Care':(careRole($u,'staff')?'Support workspace':'How can we help?')).'</h2><p>'.careText('Track requests, replies and resolutions in one place.').'</p></div>'.careAnchor('Create request',['care'=>'new'],'btn care-gold').'</div><div class="care-metrics">';
 foreach(['total'=>'Total cases','active'=>'Active cases','resolved'=>'Resolved cases','overdue'=>'Overdue cases'] as $k=>$label)echo '<div class="care-metric"><small>'.careText($label).'</small><strong>'.e($metrics[$k]??0).'</strong></div>';echo '</div>';
 carePanel($view==='disputes'?'Disputes':($view==='appeals'?'Appeals':($view==='responses'?'Dispute responses':'Support cases')));
 echo '<form method="get" class="care-filters"><input type="hidden" name="page" value="support"><input type="hidden" name="care" value="'.e($view).'"><label>'.careText('Search').'<input class="form-control" name="q" value="'.e($search).'" placeholder="'.careText('Case ID or subject').'"></label>';
 foreach(['state'=>['Status',careStates(),$state],'category'=>['Category',careCategories(),$cat],'priority'=>['Priority',carePriorities(),$priority]] as $key=>[$label,$opts,$current]){echo '<label>'.careText($label).'<select class="form-select" name="'.e($key).'"><option value="">'.careText('All').'</option>';foreach($opts as $v=>$name)echo '<option value="'.e($v).'"'.($current===$v?' selected':'').'>'.careText($name).'</option>';echo '</select></label>';}
 echo '<button class="btn care-primary" type="submit">'.careText('Search').'</button></form>';
 echo '<div class="table-responsive"><table class="table care-table"><thead><tr>';foreach(['Case','Subject','Category','Priority','Status','Response due','Unread','Action'] as $label)echo '<th scope="col">'.careText($label).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $c){if(!careReadAccess($u,$c))continue;$id=(int)$c['id'];$full=careFullAccess($u,$c);$unread=$full?(int)scalar('SELECT COUNT(*) FROM case_messages m WHERE m.case_id=? AND m.user_id<>? AND m.id>COALESCE((SELECT last_message_id FROM care_reads WHERE case_id=? AND user_id=?),0)',[$id,$uid,$id,$uid]):0;
  $due=$full?$c['response_due_at']:null;$overdue=$due&&!$c['first_response_at']&&!in_array(careState($c),['resolved','closed','archived'],true)&&strtotime($due)<time();
  echo '<tr><td>#'.e($id).'</td><td>'.($full?e($c['subject']):careText('Organiser response requested')).'</td><td>'.careText(careCategories()[careCategory($c)]??careCategory($c)).'</td><td>'.carePill($c['priority'],carePriorities()).'</td><td>'.carePill(careState($c),careStates()).'</td><td>'.e($due??'—').($overdue?'<small class="care-overdue">'.careText('Overdue').'</small>':'').'</td><td>'.($unread?'<strong class="care-unread">'.e($unread).'</strong>':'—').'</td><td>'.careAnchor('Open',['id'=>$id],'btn btn-sm btn-outline-secondary').'</td></tr>';
 }
 if(!$rows)echo '<tr><td colspan="8">'.careText('No records yet.').'</td></tr>';echo '</tbody></table></div><div class="care-pages"><span>'.e($count).' · '.e($page).' / '.e($pages).'</span>';
 $p=['care'=>$view,'q'=>$search,'state'=>$state,'category'=>$cat,'priority'=>$priority];if($page>1)echo careAnchor('Previous',$p+['p'=>$page-1],'btn btn-sm btn-outline-secondary');if($page<$pages)echo careAnchor('Next',$p+['p'=>$page+1],'btn btn-sm btn-outline-secondary');echo '</div>';carePanelEnd();
}
function careCreateView(array $u): void {
 $category=careQueryText('category');if(!isset(careCategories()[$category]))$category='general';
 carePanel('Create request');careNotice('Choose a category first. Related help articles appear before you submit.');
 echo '<form method="get" class="care-filters"><input type="hidden" name="page" value="support"><input type="hidden" name="care" value="new">';careChoices('category',careLabel('Category'),careOptions(careCategories()),$category);echo '<button class="btn btn-outline-secondary" type="submit">'.careText('Continue').'</button></form>';
 $faqs=all('SELECT id,title,body FROM care_faq WHERE published=1 AND locale=? AND category=? ORDER BY updated_at DESC LIMIT 3',[localeCode(),$category]);if($faqs){echo '<div class="care-suggestions"><strong>'.careText('Suggested articles').'</strong>';foreach($faqs as $f)echo '<details><summary>'.e($f['title']).'</summary><p>'.nl2br(e($f['body'])).'</p></details>';echo '</div>';}
 careNotice('For a normal ticket refund, use My tickets and the existing refund form. Use Refund dispute only when contesting a refund decision.');
 careForm('care_create',['category'=>$category],true);careChoices('urgency',careLabel('Urgency'),careOptions(['normal'=>'Normal','high'=>'High','urgent'=>'Urgent']),'normal');careField('subject',careLabel('Subject'),'text','','required maxlength="160"');careArea('description',careLabel('Description'));
 echo '<details class="care-linked"><summary>'.careText('Link related records (optional)').'</summary>';
 $orders=all('SELECT o.id,o.booking_ref,e.title FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.user_id=? ORDER BY o.id DESC LIMIT 150',[$u['id']]);$opts=[''=>'—'];foreach($orders as $r)$opts[$r['id']]=$r['booking_ref'].' · '.$r['title'];careChoices('booking_id',careLabel('Booking'),$opts);
 $events=all("SELECT id,title FROM events WHERE status IN ('published','ongoing','completed','cancelled','postponed') OR id IN (SELECT event_id FROM event_organisers WHERE user_id=?) ORDER BY id DESC LIMIT 150",[$u['id']]);$opts=[''=>'—'];foreach($events as $r)$opts[$r['id']]=$r['title'].' (#'.$r['id'].')';careChoices('event_id',careLabel('Event'),$opts);
 $tickets=all('SELECT t.id,t.ticket_code FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id WHERE o.user_id=? ORDER BY t.id DESC LIMIT 150',[$u['id']]);$opts=[''=>'—'];foreach($tickets as $r)$opts[$r['id']]=$r['ticket_code'];careChoices('ticket_id',careLabel('Ticket'),$opts);
 $payments=all('SELECT p.id,o.booking_ref,p.status FROM payment_transactions p JOIN booking_orders o ON o.id=p.order_id WHERE o.user_id=? ORDER BY p.id DESC LIMIT 150',[$u['id']]);$opts=[''=>'—'];foreach($payments as $r)$opts[$r['id']]=$r['booking_ref'].' · #'.$r['id'].' · '.$r['status'];careChoices('payment_id',careLabel('Payment'),$opts);echo '</details>';careFileField();careEnd('Submit request');carePanelEnd();
}
function careEvidenceList(array $c,array $u,string $audience): void {
 $id=(int)$c['id'];$params=[$id,$audience];$where='';if($audience==='organiser'&&!careManager($u,$c)){$where=' AND uploader_id=?';$params[]=$u['id'];}
 $rows=all('SELECT id,filename,byte_count,created_at FROM care_attachments WHERE case_id=? AND audience=?'.$where.' ORDER BY id',$params);
 foreach($rows as $f)echo '<div class="care-attachment"><a href="'.e(careLink(['care'=>'download','attachment_id'=>$f['id']])).'">'.e($f['filename']).'</a> <small>'.e(round($f['byte_count']/1024)).' KB</small></div>';
}
function careDetail(array $u,int $id): void {
 $c=careCase($id);must(careReadAccess($u,$c),'Support case not accessible.');$owner=careOwner($u,$c);$manager=careManager($u,$c);$organiser=careOrganiser($u,$c);$state=careState($c);$active=!in_array($state,['resolved','closed','archived'],true);$formal=$c['type']==='dispute';$admin=careRole($u,'admin');
 echo '<div class="care-detail-head"><div><small>CASE #'.e($id).'</small><h2>'.($owner||$manager?e($c['subject']):careText('Dispute response')).'</h2></div>'.carePill($state,careStates()).'</div>';
 if(!$owner&&!$manager){
  must($organiser,'Support case not accessible.');carePanel('Organiser response requested');echo '<p>'.nl2br(e($c['organiser_prompt'])).'</p>';if($c['organiser_response'])echo '<p>'.nl2br(e($c['organiser_response'])).'</p>';careEvidenceList($c,$u,'organiser');
  if($active&&!$c['organiser_responded_at']&&!carePendingDecision($id)){careForm('care_organiser_response',['id'=>$id],true);careArea('body',careLabel('Your response'));careFileField();careEnd('Submit response');}carePanelEnd();return;
 }
 $assignee=$c['assigned_to']?scalar('SELECT full_name FROM users WHERE id=?',[$c['assigned_to']]):null;
 echo '<div class="care-detail-grid"><div>';carePanel('Case details');echo '<p class="care-description">'.nl2br(e($c['description'])).'</p><dl class="care-definition">';
 foreach(['Category'=>careLabel(careCategories()[careCategory($c)]??careCategory($c)),'Priority'=>careLabel(carePriorities()[$c['priority']]??$c['priority']),'Assigned to'=>$manager?($assignee?:careLabel('Unassigned')):($assignee?careLabel('Support team'):careLabel('Unassigned')),'Response due'=>$c['response_due_at']??'—','Booking'=>$c['booking_id']??'—','Event'=>$c['event_id']??'—','Payment'=>$c['payment_id']??'—','Ticket'=>$c['ticket_id']??'—','Submitted'=>$c['submitted_at']] as $label=>$v)echo '<dt>'.careText($label).'</dt><dd>'.e($v).'</dd>';echo '</dl>';careEvidenceList($c,$u,'case');carePanelEnd();
 carePanel('Conversation','care-conversation');$msgs=all('SELECT m.id,m.user_id,m.body,m.created_at,u.full_name FROM case_messages m JOIN users u ON u.id=m.user_id WHERE m.case_id=? ORDER BY m.id DESC LIMIT 100',[$id]);$msgs=array_reverse($msgs);if(count($msgs)===100)careNotice('Showing the latest 100 messages.');
 foreach($msgs as $m)echo '<article class="care-message '.((int)$m['user_id']===(int)$u['id']?'mine':'').'"><div><strong>'.e((int)$m['user_id']===(int)$c['user_id']?careLabel('Requester'):careLabel('Support team')).'</strong><time>'.e($m['created_at']).'</time></div><p>'.nl2br(e($m['body'])).'</p></article>';
 if($msgs)careButton('care_read','Mark conversation read',['id'=>$id,'last_message_id'=>end($msgs)['id']]);
 if($active){careForm('care_reply',['id'=>$id],true);careArea('body',careLabel('Write a reply'));careFileField();careEnd('Send reply');}carePanelEnd();
 if($formal)careDisputeView($c,$u,$owner,$manager,$active);
 if($owner&&in_array($state,['resolved','closed'],true)){carePanel('Rate support');$f=one('SELECT rating,comment FROM care_feedback WHERE case_id=?',[$id]);if($f){echo '<p>'.e($f['rating']).' / 5</p><p>'.nl2br(e($f['comment'])).'</p>';}else{careForm('care_feedback',['id'=>$id]);careChoices('rating',careLabel('Rating'),[5=>'5 ★★★★★',4=>'4 ★★★★',3=>'3 ★★★',2=>'2 ★★',1=>'1 ★'],5);careArea('body',careLabel('Optional feedback'));careEnd('Submit feedback');}carePanelEnd();}
 echo '</div><aside>';
 if($manager&&$active){carePanel('Case actions','care-case-actions');
  if($admin){$eligible=careCandidates(careCategory($c),false,(int)$c['user_id'],(int)($c['event_id']??0));$eligible=array_merge($eligible,careCandidates(careCategory($c),true,(int)$c['user_id'],(int)($c['event_id']??0)));$opts=[''=>careLabel('Automatic assignment')];foreach($eligible as $a)$opts[$a['id']]=$a['full_name'].' · '.$a['workload'];careNotice('Urgent cases and disputes require an administrator. Invalid assignments are rejected.');careForm('care_assign',['id'=>$id]);careChoices('assigned_to',careLabel('Assigned to'),$opts,$c['assigned_to']);careChoices('priority',careLabel('Priority'),careOptions(carePriorities()),$c['priority']);careEnd('Save assignment');}
  foreach(['in_progress','waiting_user','escalated','resolved'] as $next){if($next===$state||($formal&&$next==='resolved')||!careTransition($state,$next,$admin,false))continue;careButton('care_state',careStates()[$next],['id'=>$id,'workflow'=>$next]);}carePanelEnd();
 }
 if($owner){$options=[];if($state==='resolved')$options=$formal?['closed'=>'Confirm resolution']:['closed'=>'Confirm resolution','reopened'=>'Reopen case'];if($state==='waiting_user')$options=['reopened'=>'Reopen case'];if($options){carePanel('Case actions');foreach($options as $next=>$label)careButton('care_state',$label,['id'=>$id,'workflow'=>$next]);carePanelEnd();}}
 carePanel('Activity history');$activities=all('SELECT event_type,detail,created_at FROM care_activity WHERE case_id=? ORDER BY id DESC LIMIT 100',[$id]);echo '<ol class="care-timeline">';foreach($activities as $a){$detail=$manager?$a['detail']:'';echo '<li><strong>'.careText(ucfirst(str_replace('_',' ',$a['event_type']))).'</strong><small>'.e($a['created_at']).'</small>'.($detail!==''?'<p>'.e($detail).'</p>':'').'</li>';}echo '<li><strong>'.careText('Request submitted').'</strong><small>'.e($c['submitted_at']).'</small></li></ol>';carePanelEnd();echo '</aside></div>';
}
function careDisputeView(array $c,array $u,bool $owner,bool $manager,bool $active): void {
 $id=(int)$c['id'];$admin=careRole($u,'admin')&&$manager;$pending=carePendingDecision($id);$last=careLastDecision($id);$appeal=one('SELECT * FROM care_appeals WHERE case_id=?',[$id]);$round=$appeal?2:1;
 carePanel('Dispute review');$latestInfo=one("SELECT explanation,finalized_at FROM care_decisions WHERE case_id=? AND state='final' AND outcome='more_info' ORDER BY id DESC LIMIT 1",[$id]);if($latestInfo&&careState($c)==='waiting_user'){echo '<h3>'.careText('More information required').'</h3><p>'.nl2br(e($latestInfo['explanation'])).'</p>';}if($last){echo '<h3>'.careText(careOutcomes()[$last['outcome']]??$last['outcome']).'</h3><p>'.nl2br(e($last['explanation'])).'</p><small>'.e($last['finalized_at']).'</small>';if($last['linked_refund_id'])echo '<p>'.careAnchor('Linked refund request',['id'=>$last['linked_refund_id']]).'</p>';}
 if($appeal){echo '<h3>'.careText('Appeal').'</h3><p>'.nl2br(e($appeal['reason'])).'</p>';}
 if($owner&&$last&&!$appeal&&(int)$last['round_no']===1&&in_array(careState($c),['resolved','closed'],true)&&(bool)scalar('SELECT NOW()<=DATE_ADD(?,INTERVAL ? DAY)',[$last['finalized_at'],careSetting('appeal_days')])){careForm('care_appeal',['id'=>$id]);careArea('body',careLabel('Appeal reason'));careEnd('Submit appeal');}
 if($pending)careNotice('Decision awaiting independent review.');
 if($admin){
  if($c['organiser_requested_at']){echo '<h3>'.careText('Organiser response').'</h3><p>'.nl2br(e($c['organiser_prompt'])).'</p><p>'.nl2br(e($c['organiser_response']??careLabel('Waiting for response'))).'</p>';careEvidenceList($c,$u,'organiser');}
  elseif($active&&!$pending&&!empty($c['event_id'])){$orgs=all("SELECT u.id,u.full_name FROM event_organisers eo JOIN users u ON u.id=eo.user_id JOIN user_roles r ON r.user_id=u.id AND r.role='organiser' WHERE eo.event_id=? AND u.status='active' AND u.id NOT IN (?,?)",[$c['event_id'],$c['user_id'],$u['id']]);if($orgs){careForm('care_request_organiser',['id'=>$id]);careChoices('organiser_id',careLabel('Organiser'),array_column($orgs,'full_name','id'));careArea('body',careLabel('Request details'));careEnd('Request organiser response');}}
  if($active&&$pending){echo '<h3>'.careText(careOutcomes()[$pending['outcome']]??$pending['outcome']).'</h3><p>'.nl2br(e($pending['explanation'])).'</p>';if($pending['linked_refund_id'])echo '<p>'.careAnchor('Linked refund request',['id'=>$pending['linked_refund_id']]).'</p>';if(careIndependent($u,$pending)&&($round===1||($last&&careIndependent($u,$last)))){careForm('care_review',['id'=>$id]);careChoices('review',careLabel('Review'),careOptions(['confirm'=>'Confirm decision','decline'=>'Decline decision']));careArea('body',careLabel('Review explanation'));careEnd('Record review');}else careNotice('A different authorised administrator must review this decision.');}
  elseif($active&&(!$last||(int)$last['round_no']<$round)&&($round===1||($last&&careIndependent($u,$last)))){careForm('care_decision',['id'=>$id]);careChoices('outcome',careLabel('Decision'),careOptions(careOutcomes()),'more_info');careArea('body',careLabel('Decision explanation'));careField('linked_refund_id',careLabel('Existing refund case ID (optional)'),'number','','min="1"');careNotice('A dispute decision does not issue a payment. Use the existing authorised refund workflow to process funds.');careEnd('Submit decision');}
 }
 carePanelEnd();
}
function careRefundsView(array $u): void {
 carePanel('Refund requests');careNotice('Refund eligibility and financial settlement remain in the existing refund workflow.');echo '<p><a href="'.e(url('customer_tickets')).'">'.careText('My tickets').'</a></p>';
 $params=[(int)$u['id']];$where='c.user_id=?';if(careRole($u,'staff')&&in_array('finance',staffPermissions($u),true)){$where.=" OR c.event_id IN(SELECT event_id FROM staff_shifts WHERE staff_user_id=? AND status='scheduled')";$params[]=$u['id'];}
 $rows=all("SELECT c.* FROM support_cases c WHERE c.type='refund' AND ($where) ORDER BY c.id DESC LIMIT 250",$params);
 tbl(['Case','Status','Decision','Financial payout','View'],array_map(fn($c)=>['#'.e($c['id']).' · '.rf($c['subject']),b($c['status']),b($c['approval_status']),b($c['financial_status']),careAnchor('Open',['id'=>$c['id']])],$rows));carePanelEnd();
}
function careAdminTools(): string {
 $links=['faq'=>'Help centre','faq_admin'=>'Manage FAQ','analytics'=>'Care analytics'];
 $html='<details class="care-tools"><summary class="care-dash-action" title="'.careText('More tools').'">'.careDashIcon('more').'<span>'.careText('More tools').'</span></summary><div class="care-tools-menu">';
 foreach($links as $view=>$label)$html.=careAnchor($label,['care'=>$view]);
 return $html.'</div></details>';
}
function careAdminUtilityHeader(string $view): void {
 $titles=['new'=>['Create case','Enter the details of the support request.'],'faq'=>['Help centre','Browse published help articles.'],'faq_admin'=>['Manage FAQ','Manage help articles and their visibility.'],'settings'=>['SLA monitor','Manage response targets and case maintenance.'],'analytics'=>['Care analytics','Review customer care service performance.']];
 [$title,$description]=$titles[$view];
 careDashHero($title,$description,[],'',careDashLink('Back to support cases',careLink(),'back'));
}
function careAdminFaqView(array $u): void {
 must(careRole($u,'admin'),'Administrator required.');
 $edit=careQueryInt('edit_faq');$create=careQueryText('faq_mode')==='new';
 if($edit||$create){
  $f=$edit?one('SELECT * FROM care_faq WHERE id=?',[$edit]):null;
  if($edit)must((bool)$f,'Article not found.');
  echo '<section class="care-panel care-faq-editor"><div class="care-section-heading"><h2>'.careText($f?'Edit article':'Create article').'</h2>'.careAnchor('Back to articles',['care'=>'faq_admin'],'btn btn-outline-secondary btn-sm').'</div>';
  careForm('care_faq_save',['faq_id'=>$f['id']??'']);
  echo '<div class="care-editor-grid">';
  careChoices('category',careLabel('Category'),careOptions(careCategories()),$f['category']??'general');
  careChoices('locale',careLabel('Language'),['en'=>'English','ms'=>'Bahasa Melayu','zh-CN'=>'简体中文','zh-TW'=>'繁體中文'],$f['locale']??'en');
  echo '</div>';careField('title',careLabel('Title'),'text',$f['title']??'','required maxlength="190"');careArea('body',careLabel('Article'),$f['body']??'');
  careChoices('published',careLabel('Visibility'),careOptions([0=>'Draft',1=>'Published']),$f['published']??0);
  echo '<div class="care-editor-actions">'.careAnchor('Cancel',['care'=>'faq_admin'],'btn btn-outline-secondary').'<button class="btn care-primary" type="submit">'.careText('Save article').'</button></div></form></section>';return;
 }
 $search=careQueryText('q');$cat=careQueryText('category');$locale=careQueryText('locale');$visibility=careQueryText('visibility');
 $languages=['en'=>'English','ms'=>'Bahasa Melayu','zh-CN'=>'简体中文','zh-TW'=>'繁體中文'];$where=[];$args=[];
 if(isset(careCategories()[$cat])){$where[]='category=?';$args[]=$cat;}
 if(isset($languages[$locale])){$where[]='locale=?';$args[]=$locale;}
 if(in_array($visibility,['0','1'],true)){$where[]='published=?';$args[]=(int)$visibility;}
 if($search!=='')$where[]=esSearchSql(['title','body','id'],$search,$args);
 $filter=$where?' WHERE '.implode(' AND ',$where):'';
 $count=(int)scalar('SELECT COUNT(*) FROM care_faq'.$filter,$args);$pages=max(1,(int)ceil($count/25));$page=min($pages,max(1,careQueryInt('p')));$offset=($page-1)*25;
 $rows=all('SELECT id,category,locale,title,published,updated_at FROM care_faq'.$filter.' ORDER BY updated_at DESC,id DESC LIMIT 25 OFFSET '.$offset,$args);
 echo '<section class="care-panel"><div class="care-section-heading"><h2>'.careText('Articles').'</h2>'.careDashLink('Create article',careLink(['care'=>'faq_admin','faq_mode'=>'new']),'plus',true).'</div>';
 echo '<form method="get" class="care-filters"><input type="hidden" name="page" value="support"><input type="hidden" name="care" value="faq_admin"><label>'.careText('Search').'<input class="form-control" name="q" maxlength="120" value="'.e($search).'"></label>';
 careDashSelect('category','Category',[''=>'All']+careCategories(),$cat);careDashSelect('locale','Language',[''=>'All']+$languages,$locale);careDashSelect('visibility','Visibility',[''=>'All','0'=>'Draft','1'=>'Published'],$visibility);
 echo '<button type="submit" class="btn care-primary">'.careDashIcon('search').' '.careText('Search').'</button>'.careAnchor('Clear',['care'=>'faq_admin']).'</form></section>';
 echo '<section class="care-panel"><div class="table-responsive"><table class="table care-table"><thead><tr>';foreach(['Title','Category','Language','Visibility','Action'] as $label)echo '<th scope="col">'.careText($label).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $f){echo '<tr><td><strong>'.e($f['title']).'</strong></td><td>'.careText(careCategories()[$f['category']]??$f['category']).'</td><td>'.e($languages[$f['locale']]??$f['locale']).'</td><td>'.careDashPill($f['published']?'current':'pending',['current'=>'Published','pending'=>'Draft']).'</td><td>'.careAnchor('Edit',['care'=>'faq_admin','edit_faq'=>$f['id']],'btn btn-sm btn-outline-secondary').'</td></tr>';}
 if(!$rows)echo '<tr><td colspan="5" class="care-empty">'.careText('No matching articles.').'</td></tr>';
 echo '</tbody></table></div><div class="care-pages"><span>'.e($count).' · '.e($page).' / '.e($pages).'</span>';
 $params=['care'=>'faq_admin','q'=>$search,'category'=>$cat,'locale'=>$locale,'visibility'=>$visibility];if($page>1)echo careAnchor('Previous',$params+['p'=>$page-1],'btn btn-sm btn-outline-secondary');if($page<$pages)echo careAnchor('Next',$params+['p'=>$page+1],'btn btn-sm btn-outline-secondary');echo '</div></section>';
}
function careFaqView(array $u,bool $manage): void {
 if($manage){careAdminFaqView($u);return;}$qtext=careQueryText('q');$cat=careQueryText('category');$params=[localeCode()];$where=' WHERE published=1 AND locale=?';if(isset(careCategories()[$cat])){$where.=' AND category=?';$params[]=$cat;}if($qtext!=='')$where.=' AND '.esSearchSql(['title','body','id'],$qtext,$params);
 carePanel('Help centre');echo '<form method="get" class="care-filters"><input type="hidden" name="page" value="support"><input type="hidden" name="care" value="faq"><label>'.careText('Search').'<input class="form-control" name="q" value="'.e($qtext).'"></label>';careChoices('category',careLabel('Category'),[''=>careLabel('All')]+careOptions(careCategories()),$cat);echo '<button type="submit" class="btn care-primary">'.careText('Search').'</button></form>';
 foreach(all('SELECT id,category,locale,title,body,published FROM care_faq'.$where.' ORDER BY updated_at DESC LIMIT 100',$params) as $f){echo '<details class="care-faq"><summary>'.e($f['title']).'</summary><p>'.nl2br(e($f['body'])).'</p>';echo '</details>';}
 echo '<p>'.careAnchor('Create request',['care'=>'new'],'btn care-primary').'</p>';carePanelEnd();
}
function careSettingsView(array $u): void {
 must(careRole($u,'admin'),'Administrator required.');carePanel('SLA settings');careNotice('New cases use these first-response targets. Existing deadlines are not extended.');careForm('care_settings');foreach(['sla_low'=>'Low (hours)','sla_normal'=>'Normal (hours)','sla_high'=>'High (hours)','sla_urgent'=>'Urgent (hours)','close_days'=>'Auto-close (days)','appeal_days'=>'Appeal window (days)'] as $k=>$label)careField($k,careLabel($label),'number',careSetting($k),'min="1" max="'.(str_starts_with($k,'sla_')?720:90).'" required');careEnd('Save settings');carePanelEnd();carePanel('Maintenance');careNotice('Adopt existing support cases, escalate overdue cases and close resolved enquiries. The scheduled local worker can run the same maintenance.');careButton('care_sweep','Run maintenance',[]);carePanelEnd();
}
function careAnalyticsView(array $u): void {
 must(careRole($u,'admin'),'Administrator required.');$days=careQueryInt('days');if(!in_array($days,[7,30,90,365],true))$days=30;$where=" c.type<>'refund' AND c.submitted_at>=DATE_SUB(NOW(),INTERVAL ? DAY) AND c.submitted_at<=NOW() AND (c.user_id=? OR NOT EXISTS(SELECT 1 FROM event_organisers eo WHERE eo.event_id=c.event_id AND eo.user_id=?))";$p=[$days,$u['id'],$u['id']];$state="COALESCE(m.workflow,IF(c.status='in_review','in_progress',c.status))";
 $r=one("SELECT COUNT(*) total, SUM($state IN ('resolved','closed')) resolved, AVG(TIMESTAMPDIFF(SECOND,c.submitted_at,m.first_response_at)/3600) response_hours, SUM(m.first_response_at IS NOT NULL AND m.first_response_at<=m.response_due_at) within_sla, SUM(m.first_response_at IS NOT NULL AND m.response_due_at IS NOT NULL) measured, SUM(m.response_due_at<NOW() AND m.first_response_at IS NULL AND $state NOT IN ('resolved','closed','archived')) overdue, AVG(f.rating) rating FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id LEFT JOIN care_feedback f ON f.case_id=c.id WHERE $where",$p);
 carePanel('Care analytics');echo '<p><a href="'.e(url('dashboard',['tab'=>'analytics'])).'">'.careText('Sales & analytics').'</a></p><div class="care-nav">';foreach([7,30,90,365] as $d)echo '<a href="'.e(careLink(['care'=>'analytics','days'=>$d])).'" class="'.($d===$days?'active':'').'">'.e($d).' '.careText('Days').'</a>';echo '</div><div class="care-metrics">';
 $metrics=['Total cases'=>$r['total']??0,'Resolution rate'=>!empty($r['total'])?round(100*(int)$r['resolved']/(int)$r['total'],1).'%':'—','Average response time'=>$r['response_hours']!==null?round((float)$r['response_hours'],1).' h':'—','SLA compliance'=>!empty($r['measured'])?round(100*(int)$r['within_sla']/(int)$r['measured'],1).'%':'—','Overdue cases'=>$r['overdue']??0,'Customer satisfaction'=>$r['rating']!==null?round((float)$r['rating'],1).' / 5':'—'];foreach($metrics as $label=>$v)echo '<div class="care-metric"><small>'.careText($label).'</small><strong>'.e($v).'</strong></div>';echo '</div>';careNotice('Response time and SLA use recorded first replies only; unresolved historic cases may lack response measurements.');
 $cats=all("SELECT COALESCE(m.category,c.type) label,COUNT(*) n FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id WHERE $where GROUP BY label ORDER BY n DESC",$p);$max=max([1,...array_map(fn($x)=>(int)$x['n'],$cats)]);echo '<h3>'.careText('Cases by category').'</h3>';foreach($cats as $r)echo '<div class="care-bar"><span>'.careText(careCategories()[$r['label']]??$r['label']).'</span><progress max="'.e($max).'" value="'.e($r['n']).'">'.e($r['n']).'</progress><strong>'.e($r['n']).'</strong></div>';
 foreach(['Priority'=>'c.priority','Staff workload'=>'COALESCE(u.full_name,\'Unassigned\')','Dispute outcomes'=>'d.outcome'] as $heading=>$group){echo '<h3>'.careText($heading).'</h3>';$join=$heading==='Dispute outcomes'?" JOIN care_decisions d ON d.case_id=c.id AND d.state='final' AND d.outcome<>'more_info' AND NOT EXISTS(SELECT 1 FROM care_decisions d2 WHERE d2.case_id=d.case_id AND d2.state='final' AND d2.outcome<>'more_info' AND d2.id>d.id)":" LEFT JOIN users u ON u.id=m.assigned_to";$extra=$heading==='Staff workload'?" AND $state NOT IN ('resolved','closed','archived')":'';$rows=all("SELECT $group label,COUNT(*) n FROM support_cases c LEFT JOIN care_cases m ON m.case_id=c.id $join WHERE $where $extra GROUP BY label ORDER BY n DESC LIMIT 100",$p);tbl(['Category','Total cases'],array_map(fn($row)=>[careText(careOutcomes()[$row['label']]??carePriorities()[$row['label']]??$row['label']),e($row['n'])],$rows));}carePanelEnd();
}
function careView(): bool {
 $u=requireLogin();$id=careQueryInt('id');$ticket=careQueryInt('ticket_id');$view=careQueryText('care',32);$task=careQueryText('task',32);
 if(isset($_GET['id'])&&!$id)throw new DomainException('Invalid case ID.');if(isset($_GET['ticket_id'])&&!$ticket)throw new DomainException('Invalid ticket ID.');if($ticket)return false;
 if($id){$type=scalar('SELECT type FROM support_cases WHERE id=?',[$id]);if($type==='refund')return false;}
 if(($task==='refunds'||$view==='refunds')&&careRole($u,'admin')){$_GET['task']='refunds';return false;}
 if(!careReady())return false;
 if($view==='download')careDownload(careQueryInt('attachment_id'),$u);
 if($task==='create'&&$view==='')$view='new';if($task==='refunds'&&$view==='')$view='refunds';
 if(in_array($view,['disputes','appeals','faq_admin','settings','analytics'],true))must(careRole($u,'admin'),'Administrator required.');
 if($view==='responses')must(careRole($u,'organiser'),'Organiser required.');
 $adminQueue=careRole($u,'admin')&&!$id&&in_array($view,['','disputes','appeals'],true);
 $adminUtility=careRole($u,'admin')&&!$id&&in_array($view,['new','faq','faq_admin','settings','analytics'],true);
 echo '<div class="care-workspace'.(($adminQueue||$adminUtility)?' care-dash':'').'">';if($adminQueue){careAdminQueue($u,$view);echo '</div>';return true;}
 if($adminUtility)careAdminUtilityHeader($view);elseif(careRole($u,'admin')&&$id)echo '<div>'.careAnchor('Back to support cases',[],'btn btn-outline-secondary').'</div>';else careNav($u,$view);
 if($id)careDetail($u,$id);else match($view){'new'=>careCreateView($u),'faq'=>careFaqView($u,false),'faq_admin'=>careFaqView($u,true),'settings'=>careSettingsView($u),'analytics'=>careAnalyticsView($u),'refunds'=>careRefundsView($u),default=>careQueue($u,$view)};echo '</div>';return true;
}
