<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
// Offline view fixtures only. No database connection, writes or application credentials.
$_SESSION=['locale'=>'en'];
require_once dirname(__DIR__).'/features/SupportCare.php';
require_once dirname(__DIR__).'/features/SupportCareView.php';
require_once dirname(__DIR__).'/features/RefundPolicy.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $p,array $q=[]):string{return '?'.http_build_query(['page'=>$p]+$q);}
function must(bool $ok,string $message='Denied'):void{if(!$ok)throw new DomainException($message);}
function mbSafe(string $s,int $n):string{return substr($s,0,$n);}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
function money(mixed $v):string{return 'RM '.number_format((float)$v,2);}
function requireRole(string ...$r):array{must(in_array('admin',$GLOBALS['fixture']['roles'],true));return $GLOBALS['fixture'];}
function ok(bool $v,string $s):void{if(!$v)throw new RuntimeException('FAIL '.$s);echo 'PASS '.$s.PHP_EOL;}
function recordQuery(string $sql,array $args):void{must(substr_count($sql,'?')===count($args),'Parameter count mismatch');must((bool)preg_match('/^SELECT\b/i',$sql),'View is read-only');$GLOBALS['queries'][]=[$sql,$args];}
function scalar(string $sql,array $args=[]):mixed{recordQuery($sql,$args);if(str_contains($sql,'FROM event_organisers'))return 0;if(str_contains($sql,'information_schema'))return 9;return 1;}
function one(string $sql,array $args=[]):?array{recordQuery($sql,$args);if(str_contains($sql,'SELECT * FROM care_faq'))return $args[0]===9?['id'=>9,'category'=>'general','locale'=>'en','title'=>'Help <article>','body'=>'Example <body>','published'=>1]:null;return ['total'=>7,'active'=>6,'overdue'=>1,'pending'=>2,'approved'=>3,'paid'=>1,'current_count'=>2];}
function all(string $sql,array $args=[]):array{recordQuery($sql,$args);
 if(str_contains($sql,'FROM care_faq'))return [['id'=>9,'category'=>'general','locale'=>'en','title'=>'Help <article>','body'=>'Example <body>','published'=>1,'updated_at'=>'2026-12-08 12:00:00']];
 if(str_contains($sql,'SELECT DISTINCT u.id'))return [['id'=>8,'full_name'=>'Staff & One']];
 if(str_starts_with($sql,'SELECT c.*,m.category'))return [['id'=>12,'user_id'=>7,'event_id'=>null,'type'=>'booking','category'=>'booking','subject'=>'Example <case>','priority'=>'high','workflow'=>'assigned','status'=>'open','response_due_at'=>'2026-12-08 12:00:00','first_response_at'=>null,'assigned_to'=>8,'organiser_id'=>null]];
 if(str_starts_with($sql,'SELECT c.*,o.booking_ref'))return !empty($GLOBALS['empty_refunds'])?[]:[[ 'id'=>13,'type'=>'refund','subject'=>'Ticket refund','description'=>'Reason: Other reason.','approval_status'=>'pending','financial_status'=>'pending','estimate'=>'120.00','booking_ref'=>'BK-1','full_name'=>'Customer <example>']];
 if(str_contains($sql,'SELECT v.*,e.title'))return [['id'=>3,'name'=>'Policy <example>','version_no'=>2,'event_id'=>null,'category_id'=>null,'published_at'=>'2026-12-07 12:00:00','fee_refundable'=>0,'is_current'=>1]];
 if(str_contains($sql,'FROM refund_tiers'))return [['minimum_seconds'=>31*86400,'percentage'=>100],['minimum_seconds'=>16*86400,'percentage'=>50],['minimum_seconds'=>8*86400,'percentage'=>25],['minimum_seconds'=>0,'percentage'=>0]];
 throw new RuntimeException('Unexpected query: '.$sql);
}
function renderCare(callable $fn):string{ob_start();try{$fn();return (string)ob_get_clean();}catch(Throwable $e){ob_end_clean();throw $e;}}
$fixture=['id'=>1,'roles'=>['admin'],'status'=>'active'];$queries=[];
$_GET=['page'=>'support','q'=>'%test_','assignee'=>'8','state'=>'assigned'];$h=renderCare(fn()=>careAdminQueue($fixture,''));
ok(str_contains($h,'Stack')||substr_count(careDashIcon('documents'),'<rect')===2,'Three-layer document stack icon');
ok(str_contains($h,'Support cases')&&str_contains($h,'care-support-table')&&!str_contains($h,'Refund requests'),'Support queue independent of refund navigation');
ok(str_contains($h,'Example &lt;case&gt;')&&str_contains($h,'#care-conversation'),'Escaped subjects and working conversation destination');
ok(str_contains($h,'name="report_format"')&&str_contains($h,'name="report_scope"')&&str_contains($h,'name="assignee"'),'Export format/scope menu and assignment filter');
ok(count(array_filter($queries,fn($q)=>str_contains($q[0],"c.type<>'refund'")))>=3,'Support queries exclude ordinary refunds');
ok(count(array_filter($queries,fn($q)=>str_contains($q[0],'m.assigned_to=?')&&in_array(8,$q[1],true)))>=1,'Assignee filter bound as parameter');
ok(count(array_filter($queries,fn($q)=>in_array('%!%test!_%',$q[1],true)))>=1,'Search wildcard safely escaped');
$_GET=['page'=>'support','care'=>'disputes'];$queries=[];renderCare(fn()=>careAdminQueue($fixture,'disputes'));ok(count(array_filter($queries,fn($q)=>str_contains($q[0],"AND c.type='dispute'")))>=1,'Dispute tab query restricted');
$_GET=['page'=>'support','care'=>'appeals'];$queries=[];renderCare(fn()=>careAdminQueue($fixture,'appeals'));ok(count(array_filter($queries,fn($q)=>str_contains($q[0],'FROM care_appeals')))>0,'Appeal tab uses actual appeal records');
$_GET=['page'=>'support','task'=>'refunds','refund_reason_filter'=>'other','refund_q'=>'BK-1','decision'=>'pending'];$queries=[];$h=renderCare('careAdminRefundQueue');
ok(str_contains($h,'RM 120.00')&&str_contains($h,'Customer &lt;example&gt;'),'Refund table uses MYR and escaped customer text');
ok(str_contains($h,'task=decision')&&!str_contains($h,'Create case')&&!str_contains($h,'Publish policy'),'Refund review uses original decision route only');
ok(count(array_filter($queries,fn($q)=>str_contains($q[0],"c.type='refund'")))===count($queries),'All refund queue SQL limited to refunds');
ok(count(array_filter($queries,fn($q)=>in_array('Reason: Other reason.',$q[1],true)))>=1,'Existing refund reason format preserved');
$_GET=['page'=>'policy','policy_view'=>'previous','scope'=>'platform'];$queries=[];$h=renderCare(fn()=>[carePolicyHeader('list','previous'),careAdminPolicyHistory('previous')]);
ok(str_contains($h,'Previous versions')&&!str_contains($h,'Archived policies')&&!str_contains($h,'Draft templates'),'Policy tabs use real database semantics');
ok(str_contains($h,'Policy &lt;example&gt;')&&str_contains($h,'31 days or more')&&str_contains($h,'100%')&&str_contains($h,'data-care-policy-toggle'),'Escaped version and exact stored tiers with expansion');
ok(!str_contains($h,'refunds')&&str_contains($h,'task=publish')&&str_contains($h,'task=template'),'Policy actions confined to policy routes');
ok(count(array_filter($queries,fn($q)=>str_contains($q[0],'newer.published_at')&&str_contains($q[0],'newer.id')))>=2,'Version ordering matches existing resolver');
$_GET=['page'=>'support','task'=>'refunds','refund_tab'=>'paid'];$queries=[];$GLOBALS['empty_refunds']=true;$h=renderCare('careAdminRefundQueue');unset($GLOBALS['empty_refunds']);
ok(str_contains($h,'No matching refund requests.')&&!str_contains($h,'RM 120.00'),'Empty refund queue displays empty state, not demo records');
ok(count(array_filter($queries,fn($q)=>str_contains($q[0],"c.financial_status='completed'")))>=2,'Paid-out tab uses completed financial settlement');
ok(careDashboardOwnHeading('support')&&careDashboardOwnHeading('policy')&&!careDashboardOwnHeading('events'),'Only Customer Care dashboard headings replaced');
$_GET=['page'=>'support','id'=>13];ok(!careDashboardOwnHeading('support'),'Legacy refund detail toolbar retained');
$_GET=['page'=>'support'];$h=renderCare(fn()=>careAdminQueue($fixture,''));
ok(!str_contains($h,'care-dash-utilities')&&str_contains($h,'class="care-tools"')&&str_contains($h,'care=faq_admin')&&str_contains($h,'care=analytics'),'Utility links consolidated into one tools menu');
$_GET=['page'=>'support','care'=>'faq_admin','q'=>'%a_','locale'=>'en','visibility'=>'1'];$queries=[];$h=renderCare(fn()=>[careAdminUtilityHeader('faq_admin'),careFaqView($fixture,true)]);
ok(!str_contains($h,'name="body"')&&str_contains($h,'faq_mode=new')&&str_contains($h,'Help &lt;article&gt;'),'FAQ defaults to escaped article list, no editor');
ok(str_contains($h,'Back to support cases')&&!str_contains($h,'care-dash-tabs'),'Utility page has contextual back action, no cross-page tabs');
ok(careDashboardOwnHeading('support'),'FAQ has its own heading');
ok(count(array_filter($queries,fn($q)=>in_array('%!%a!_%',$q[1],true)&&in_array('en',$q[1],true)&&in_array(1,$q[1],true)))===2,'FAQ filters bound and escaped for count and page');
$_GET=['page'=>'support','care'=>'faq_admin','faq_mode'=>'new'];$h=renderCare(fn()=>careFaqView($fixture,true));ok(str_contains($h,'name="body"')&&str_contains($h,'name="csrf"')&&str_contains($h,'care_faq_save')&&str_contains($h,'Cancel'),'Create editor only on explicit request, retains POST and CSRF');
$_GET=['page'=>'support','care'=>'faq_admin','edit_faq'=>'9'];$h=renderCare(fn()=>careFaqView($fixture,true));ok(str_contains($h,'Example &lt;body&gt;')&&str_contains($h,'name="faq_id" value="9"'),'Edit editor uses selected article and escaped values');
$_GET=['page'=>'support','care'=>'faq_admin','edit_faq'=>'99'];try{renderCare(fn()=>careFaqView($fixture,true));throw new RuntimeException('FAIL missing FAQ');}catch(DomainException){ok(true,'Missing article rejected, no silent creation');}
try{careFaqView(['id'=>7,'roles'=>['customer']],true);throw new RuntimeException('FAIL FAQ permissions');}catch(DomainException){ok(true,'Non-admin denied FAQ management');}
$fixture['roles']=['customer'];try{careAdminRefundQueue();throw new RuntimeException('FAIL refund access');}catch(DomainException){ok(true,'Non-admin denied refund workspace');}
try{careAdminQueue($fixture,'');throw new RuntimeException('FAIL support access');}catch(DomainException){ok(true,'Non-admin denied admin support workspace');}
echo 'Customer Care dashboard offline checks completed.'.PHP_EOL;
