<?php
declare(strict_types=1);
// Deliberate in-memory stubs. No config.php, PDO, network, or real database is loaded.
date_default_timezone_set('Asia/Kuala_Lumpur');
require_once dirname(__DIR__).'/app/domain.php';
require_once dirname(__DIR__).'/features/RefundPolicy.php';
require_once dirname(__DIR__).'/modules/BookingPayment.php';
function must(bool $yes,string $message='Not permitted'):void{if(!$yes)throw new DomainException($message);}
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function mbSafe(string $v,int $n):string{return substr($v,0,$n);}
function cents(mixed $v):int{return (int)round((float)$v*100);}
function myr(int $v):string{return number_format($v/100,2,'.','');}
function money(mixed $v):string{return 'RM '.number_format((float)$v,2);}
function b(string $v):string{return e($v);}
function url(string $page,array $p=[]):string{return '?'.http_build_query(['page'=>$page]+$p);}
function panel(string $s):void{echo '<section>'.e($s);}
function endPanel():void{echo '</section>';}
function tbl(array $headers,array $rows):void{foreach($rows as $r)echo implode(' | ',$r)."\n";}
function startForm(string $action,array $hidden=[]):void{echo '<form data-action="'.e($action).'" data-ticket="'.e($hidden['ticket_id']??'').'">';}
function endForm(string $s):void{echo e($s).'</form>';}
function scalar(string $sql,array $args=[]):mixed{
 if(str_contains($sql,'SELECT capacity FROM event_sessions')||str_contains($sql,'SELECT quota FROM ticket_categories'))return $GLOBALS['replacementStock']??0;
 if(str_contains($sql,'SELECT COUNT(*) FROM tickets')||str_contains($sql,'SELECT COALESCE(SUM(bi.qty),0)'))return 0;
 if(str_contains($sql,'FROM support_cases'))return 0;
 if(!str_contains($sql,'SELECT percentage FROM refund_tiers'))throw new RuntimeException('Unexpected scalar query');
 foreach([31=>100,16=>50,8=>25,0=>0] as $d=>$r)if($args[1]>=$d*86400)return $r;
 return false;
}
function one(string $sql,array $args=[]):?array{
 if(str_starts_with($sql,'SELECT t.ticket_code,t.paid_amount'))return $args===[42]?['ticket_code'=>'TK001','paid_amount'=>'100.00','fee_paid'=>'5.00','booking_ref'=>'BK001','event_title'=>'SICC <Event>','session_label'=>'Morning','start_at'=>'2027-01-01 10:00:00','venue_name'=>'Demo Hall','category_name'=>'Standard','full_name'=>'Test Customer','payment_id'=>88,'method'=>'fpx','provider'=>'maybank']:null;
 if(str_contains($sql,'FROM payment_transactions'))return $GLOBALS['paymentFixture']??null;
 if(str_contains($sql,'FROM tickets t JOIN'))return $args===[42,7]?$GLOBALS['ticket']:null;
 if(str_contains($sql,'FROM refund_policy_versions'))return $GLOBALS['policy'];
 if(str_contains($sql,'FROM support_cases')){must($args===[7,42],'Owner-scoped support lookup required');return $GLOBALS['case'];}
 throw new RuntimeException('Unexpected query: '.$sql);
}
function all(string $sql,array $args=[]):array{
 if(str_contains($sql,'t.id<>?'))return $GLOBALS['siblingFixtures']??[];
 if(str_contains($sql,'SELECT s.id session_id,c.id category_id FROM events'))return $GLOBALS['replacementCandidates']??[];
 if(!str_contains($sql,'FROM refund_tiers'))throw new RuntimeException('Unexpected all query');
 return array_map(fn($d,$r)=>['minimum_seconds'=>$d*86400,'percentage'=>$r],[31,16,8,0],[100,50,25,0]);
}
function check(bool $v,string $label):void{if(!$v)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label."\n";}
function renderPreview(array $u=['id'=>7,'verified_at'=>'2026-01-01'],bool $single=false):string{ob_start();try{refundPolicyTicketPreview(42,$u,$single);return ob_get_clean();}catch(Throwable $e){ob_end_clean();throw $e;}}
$policy=['id'=>3,'name'=>'Purchased <policy>','version_no'=>2,'fee_refundable'=>0];$case=null;
$ticket=['id'=>42,'order_id'=>9,'order_status'=>'paid','venue_name'=>'Demo Hall','booking_ref'=>'BK001','ticket_code'=>'TK001','category_name'=>'Standard','session_label'=>'Morning','start_at'=>date('Y-m-d H:i:s',time()+32*86400),'event_title'=>'SICC <Event>','event_status'=>'published','session_status'=>'scheduled','postponed_at'=>null,'postpone_window_days'=>14,'status'=>'valid','paid_amount'=>'100.00','fee_paid'=>'5.00','policy_id'=>3,'original_session_start'=>null,'checked_in_at'=>null];
$base=$ticket;
check(refundPolicyHistoryFilters(['q'=>' test ','scope'=>'event'])===['test','event'],'History filters trimmed and allowed');
check(refundPolicyHistoryFilters(['q'=>[],'scope'=>'invalid'])===['',''],'Invalid filter input rejected');
check(refundPolicyScope(['category_id'=>3,'event_id'=>2])==='Ticket category','Category scope');
check(refundPolicyScope(['event_id'=>2])==='Event','Event scope');
check(refundPolicyScope([])==='Platform default','Platform scope');
$h=renderPreview();check(str_contains($h,'RM 100.00')&&str_contains($h,'data-action="refund_create"'),'Existing eligible refund and support form');
check(str_contains($h,'Purchased &lt;policy&gt;')&&str_contains($h,'SICC &lt;Event&gt;'),'Escaped policy and event labels');
check(str_contains($h,'v2')&&str_contains($h,'Policy #3'),'Purchased policy version displayed');
check(str_contains($h,'31 days or more')&&str_contains($h,'0%'),'Existing tiers displayed');
check(!str_contains(renderPreview(['id'=>7,'verified_at'=>null]),'data-action="refund_create"'),'Unverified customer cannot submit from preview');
try{renderPreview(['id'=>8,'verified_at'=>'yes']);throw new RuntimeException('FAIL ownership');}catch(DomainException){check(true,'Other purchaser denied');}
$ticket['checked_in_at']='2026-01-01';$h=renderPreview();check(!str_contains($h,'data-action="refund_create"')&&str_contains($h,'Checked-in tickets'),'Ordinary checked-in ticket blocked');
$ticket['event_status']='cancelled';$h=renderPreview();check(str_contains($h,'RM 105.00')&&str_contains($h,'data-action="refund_create"'),'Cancellation exception includes fees despite check-in');
$ticket=$base;$ticket['start_at']=date('Y-m-d H:i:s',time()+2*86400);$h=renderPreview();check(!str_contains($h,'data-action="refund_create"')&&str_contains($h,'RM 0.00'),'Zero ordinary quote has no submit form');
$ticket['original_session_start']=$base['start_at'];check(str_contains(renderPreview(),'data-action="refund_create"'),'Original session start preserved by engine');
$ticket['original_session_start']=null;$ticket['postponed_at']=date('Y-m-d H:i:s');check(str_contains(renderPreview(),'RM 100.00'),'Postponement exception preserved');
$ticket=$base;$ticket['status']='refunded';check(!str_contains(renderPreview(),'data-action="refund_create"'),'Refunded ticket blocked');
$ticket=$base;$case=['id'=>11,'approval_status'=>'pending','financial_status'=>'pending','estimate'=>'25.00'];$h=renderPreview();check(str_contains($h,'RM 25.00')&&str_contains($h,'View existing refund request')&&!str_contains($h,'data-action="refund_create"'),'Existing request frozen estimate and no duplicate submission');
$case=null;$ticket=$base;$ticket['policy_id']=null;$h=renderPreview();check(str_contains($h,'No purchased ordinary refund policy')&&!str_contains($h,'data-action="refund_create"'),'Missing policy handled');
// Exact boundaries, using the existing engine, with deterministic dates.
$ticket=$base;$at='2026-01-01 00:00:00';foreach([31=>10000,16=>5000,8=>2500,7=>0] as $d=>$expected){$session=['status'=>'scheduled','start_at'=>date('Y-m-d H:i:s',strtotime($at)+$d*86400)];check(refundQuote($ticket,$session,['status'=>'published'],$policy,$at)===$expected,"Existing exact $d day tier");}
$session=['status'=>'scheduled','start_at'=>date('Y-m-d H:i:s',strtotime($at)+31*86400-1)];check(refundQuote($ticket,$session,['status'=>'published'],$policy,$at)===5000,'One second below 31-day boundary');
// Wrong-ticket guidance is optional navigation after a successful existing refund submission.
$case=null;$ticket=$base;$h=renderPreview();
check(str_contains($h,'name="refund_reason"')&&str_contains($h,'value="wrong_ticket"')&&str_contains($h,'Bought the wrong ticket'),'Eligible form offers explicit wrong-ticket reason');
check(!str_contains($h,'Would you like to purchase a new ticket?'),'No premature rebooking prompt in preview');
check(refundRequestDescription('other','  Need to cancel  ')==="Reason: Other reason.\nNeed to cancel",'Other and legacy submissions labelled without losing details');
$wrong=refundRequestDescription('wrong_ticket','I selected the wrong session.');
check($wrong==="Reason: Bought the wrong ticket.\nI selected the wrong session.",'Wrong-ticket reason stored in existing description');
foreach([['invalid','reason'],[['wrong_ticket'],'reason'],['wrong_ticket',[]],['other','  '],['wrong_ticket',str_repeat('x',2500)]] as [$kind,$details]){
 try{refundRequestDescription($kind,$details);throw new RuntimeException('FAIL invalid refund reason accepted');}catch(DomainException){check(true,'Invalid refund reason or description rejected');}
}
function renderRebook(array $case,int $uid):string{ob_start();refundRebookingPrompt($case,$uid);return ob_get_clean();}
$wrongCase=['id'=>11,'type'=>'refund','user_id'=>7,'description'=>$wrong];
$h=renderRebook($wrongCase,7);
check(str_contains($h,'Would you like to purchase a new ticket?')&&str_contains($h,'Yes, browse events')&&str_contains($h,'No, view my refund requests'),'Owner sees optional yes/no rebooking choices');
check(str_contains($h,'href="?page=home"')&&str_contains($h,'href="?page=support"')&&!str_contains($h,'<form'),'Rebooking choices use existing read-only navigation');
check(str_contains($h,'refund is not guaranteed or automatically credited'),'Separate refund and purchase clearly disclosed');
check(renderRebook($wrongCase,8)==='','Other users do not see rebooking prompt');
check(renderRebook(array_replace($wrongCase,['description'=>'Other reason']),7)==='','Other refund reasons do not trigger prompt');
check(renderRebook(array_replace($wrongCase,['type'=>'general']),7)==='','Non-refund support cases do not trigger prompt');
$support=file_get_contents(dirname(__DIR__).'/modules/Support.php');
check(str_contains($support,"go('support',['id'=>\$requestId]);")&&str_contains($support,'refundRebookingPrompt($c,(int)$u[\'id\']);'),'Existing support submission and detail view wired to rebooking prompt');

// Revision 3: eight fixed options, only selection mistakes offer rebooking.
$expected=['wrong_ticket'=>'Bought the wrong ticket','wrong_session'=>'Selected the wrong session or date','wrong_category'=>'Selected the wrong ticket category','duplicate_purchase'=>'Accidental or duplicate purchase','unable_to_attend'=>'Unable to attend the event','personal_emergency'=>'Personal emergency','postponed'=>'Event postponed or rescheduled','other'=>'Other reason'];
check(refundReasonOptions()===$expected,'Exactly eight approved refund reasons');
$h=renderPreview();
foreach($expected as $kind=>$label){
 check(str_contains($h,'<option value="'.$kind.'">'.$label.'</option>'),'Dropdown option '.$kind);
 $description=refundRequestDescription($kind,'Test details');
 check($description==="Reason: ".$label.".\nTest details",'Description retains '.$kind);
 $c=array_replace($wrongCase,['description'=>$description]);
 $should=in_array($kind,['wrong_ticket','wrong_session','wrong_category'],true);
 check(refundReasonOffersRebooking($kind)===$should&&refundCaseRebookingReason($c,7)===($should?$kind:null),'Correct rebooking eligibility for '.$kind);
 check((renderRebook($c,7)!=='')===$should&&renderRebook($c,8)==='','Correct owner-only prompt for '.$kind);
}
check(str_contains(renderRebook(array_replace($wrongCase,['description'=>refundRequestDescription('wrong_session','Date mistake')]),7),'session dates and times'),'Session-specific rebooking guidance');
check(str_contains(renderRebook(array_replace($wrongCase,['description'=>refundRequestDescription('wrong_category','Category mistake')]),7),'ticket categories and prices'),'Category-specific rebooking guidance');
check(renderRebook(array_replace($wrongCase,['description'=>refundRequestDescription('other',"Reason: Bought the wrong ticket.\nExample")]),7)==='','Other text does not activate structured prompt');
check(str_contains($support,"\$_POST['refund_reason']??'other'"),'Legacy submission default retained');

// Revision 4: details optional for predefined reasons, mandatory for Other.
$h=renderPreview();
check(str_contains($h,'Additional details (optional; required for Other reason)')&&str_contains($h,'assets/refund-reason.js'),'Form explains conditional requirement and loads dedicated script');
check(preg_match('/<textarea[^>]*name="description"[^>]*>/', $h,$textarea)===1&&!preg_match('/\srequired(?:\s|>|=)/',$textarea[0]),'Details are not unconditionally required');
foreach($expected as $kind=>$label){
 if($kind==='other')continue;
 foreach(['','  ',null] as $blank){
  $description=refundRequestDescription($kind,$blank);
  check($description==='Reason: '.$label.'.','Blank or omitted details accepted for '.$kind);
  $c=array_replace($wrongCase,['description'=>$description]);
  check(refundCaseRebookingReason($c,7)===(refundReasonOffersRebooking($kind)?$kind:null),'Reason-only record keeps correct rebooking behavior for '.$kind);
 }
}
foreach(['','  ',null,"\n\t"] as $blank){
 try{refundRequestDescription('other',$blank);throw new RuntimeException('FAIL Other without explanation accepted');}catch(DomainException){check(true,'Other requires a nonblank explanation');}
}
check(refundRequestDescription('other','An explanation')==='Reason: Other reason.'."\n".'An explanation','Other with explanation accepted');
check(strlen(refundRequestDescription('wrong_ticket',str_repeat('x',2400)))<=2500,'Maximum allowed details accepted');
try{refundRequestDescription('wrong_ticket',str_repeat('x',2500));throw new RuntimeException('FAIL details length exceeded');}catch(DomainException){check(true,'Details length limit enforced');}
check(renderRebook(array_replace($wrongCase,['description'=>refundRequestDescription('wrong_ticket','')]),7)!=='','Wrong ticket rebooking prompt remains visible without details');
check(renderRebook(array_replace($wrongCase,['description'=>'Reason: Bought the wrong ticket. extra']),7)==='','Malformed reason prefix does not trigger rebooking');

// V5 — original quote is authoritative; no external services or real database.
$ticket=$base;$case=null;$_SESSION=['locale'=>'en'];$_GET=[];
$b=refundBreakdown($ticket,$policy,5000);check($b['ticket_refund']===5000&&$b['fee_refund']===0&&$b['withheld']===5500&&$b['total']===10500,'Ordinary amount breakdown reconciles to existing quote');
$b=refundBreakdown($ticket,array_replace($policy,['fee_refundable'=>1]),5500);check($b['ticket_refund']===5000&&$b['fee_refund']===500&&$b['withheld']===5000,'Refundable fee breakdown reconciles');
$b=refundBreakdown(array_replace($ticket,['event_status'=>'cancelled']),null,10500);check($b['ticket_refund']===10000&&$b['fee_refund']===500&&$b['withheld']===0,'Cancelled refund breakdown includes fees even without policy');
$b=refundBreakdown($ticket,$policy,0);check($b['withheld']===10500,'Zero quote reconciles');
$deadlineTicket=array_replace($base,['start_at'=>'2026-12-31 10:00:00','original_session_start'=>'2027-01-02 10:00:00']);
$deadline=refundDeadlineRows($deadlineTicket,[['minimum_seconds'=>31*86400,'percentage'=>100],['minimum_seconds'=>0,'percentage'=>0]]);
check(count($deadline)===1&&$deadline[0]['deadline']==='2026-12-02 10:00:00','Exact inclusive deadline uses later original start and skips zero-day fallback');
$deadline=refundDeadlineRows(array_replace($deadlineTicket,['original_session_start'=>'2026-12-01 10:00:00']),[['minimum_seconds'=>8*86400,'percentage'=>25]]);check($deadline[0]['deadline']==='2026-12-23 10:00:00','Current session later than original');
foreach([['pending','pending','Pending approval','current',1],['approved','pending','Payout pending','current',3],['approved','completed','Refund completed','done',3],['approved','needs_action','Payout needs attention','stop',3],['rejected','none','Request rejected','stop',1],['none','none','Decision not recorded','current',1]] as [$a,$f,$label,$state,$idx]){
 $stages=refundStatusStages(['approval_status'=>$a,'financial_status'=>$f]);check($stages[$idx]===[$label,$state],"Tracker maps $a / $f without implying payment");
}
$records=[['id'=>11,'type'=>'refund','description'=>refundRequestDescription('wrong_session','Date mistake'),'subject'=>'Ticket refund'],['id'=>12,'type'=>'refund','description'=>refundRequestDescription('other','Example'),'subject'=>'Ticket refund'],['id'=>13,'type'=>'refund','description'=>'Legacy cancellation','subject'=>'Ticket refund'],['id'=>14,'type'=>'general','description'=>'Date mistake','subject'=>'Enquiry']];
check(array_column(refundFilterCases($records,['refund_reason_filter'=>'wrong_session'])[0],'id')===[11],'Reason filter on authorised rows only');
check(array_column(refundFilterCases($records,['refund_reason_filter'=>'legacy'])[0],'id')===[13],'Legacy refunds remain unclassified');
check(array_column(refundFilterCases($records,['refund_q'=>'date mistake'])[0],'id')===[11],'Search only refunds without including general cases');
check(count(refundFilterCases($records,['refund_reason_filter'=>[]])[0])===4,'Malformed filter does not alter unfiltered authorised queue');
$replacementCandidates=[['session_id'=>2,'category_id'=>3]];$replacementStock=4;
check(refundReplacementRoute('wrong_ticket',5)===['home',[]],'General wrong ticket uses existing event browser');
foreach(['wrong_session','wrong_category'] as $k)check(refundReplacementRoute($k,5)===['event_details',['event_id'=>5]],'Available original event for '.$k);
$replacementStock=0;check(refundReplacementRoute('wrong_session',5)===['home',[]],'Sold out original event falls back to event browser');
$replacementCandidates=[];check(refundReplacementRoute('wrong_category',5)===['home',[]],'Unavailable original event falls back');
$h=renderPreview();check(str_contains($h,'name="refund_confirm"')&&str_contains($h,'Refund breakdown')&&str_contains($h,'Ordinary refund tier deadlines'),'Preview renders confirmation, breakdown and exact deadlines');
check(str_contains($support,"(\$_POST['refund_confirm']??null)==='1'"),'Server confirmation validation is wired');
// Exercise the confirmation guard itself with a transaction sentinel.
require_once dirname(__DIR__).'/modules/Support.php';
function requireLogin():array{return requireVerified();}
function requireVerified():array{return ['id'=>7,'verified_at'=>'yes'];}
function positive(string $k):int{return 42;}
function tx(callable $f):mixed{throw new RuntimeException('Unexpected write transaction in test');}
$_POST=['action'=>'refund_create','ticket_id'=>'42','refund_reason'=>'wrong_ticket'];
try{supportHandle();throw new RuntimeException('FAIL no confirmation accepted');}catch(DomainException $e){check(str_contains($e->getMessage(),'Confirm your refund request'),'Missing confirmation rejected before transaction');}
$_POST=[];
foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;$_GET=[];foreach(refundReasonOptions() as $k=>$english)check(tr($english)!==$english,"$locale reason $k translated");$h=renderPreview();check(str_contains($h,e(tr('Confirm refund request')))&&str_contains($h,e(tr('Refund breakdown')))&&str_contains($h,e(tr('Ordinary refund tier deadlines')))&&str_contains($h,e(tr('Additional details (required)'))),"$locale translated preview and client validation labels");check(refundRequestDescription('wrong_ticket',null)==='Reason: Bought the wrong ticket.',"$locale stored reason remains stable");}
$_SESSION['locale']='en';
ob_start();refundCaseSummary(['id'=>11,'type'=>'refund','description'=>refundRequestDescription('wrong_ticket',null),'submitted_at'=>'2026-12-01 10:00:00','estimate'=>'75.00','approval_status'=>'approved','financial_status'=>'needs_action']);$summary=ob_get_clean();check(str_contains($summary,'refund-print-summary')&&str_contains($summary,'Payout needs attention')&&str_contains($summary,'RM 75.00')&&!str_contains($summary,'Refund completed</span><small>Recorded'),'Printable summary distinguishes frozen estimate and failed payout');

// V6 read-only form, validation and status regression checks.
$_SESSION['locale']='en';$ticket=$base;$case=null;$paymentFixture=['method'=>'fpx','amount'=>'205.00','created_at'=>'2026-11-01 10:00:00'];
$siblingFixtures=[array_replace($base,['id'=>43,'ticket_code'=>'TK002','paid_amount'=>'50.00']),array_replace($base,['id'=>44,'ticket_code'=>'TK003','status'=>'refund_pending'])];
$h=renderPreview();check(str_contains($h,'Select tickets to refund')&&str_contains($h,'name="refund_tickets[]" value="42" data-quote="10000" checked')&&str_contains($h,'name="refund_tickets[]" value="43" data-quote="5000"')&&str_contains($h,'value="44" data-quote="0" disabled'),'Same-booking selections show separate amounts and disable pending tickets');
check(str_contains($h,'FPX online banking')&&str_contains($h,'RM 205.00')&&str_contains($h,'Payments and refunds are simulated.'),'Only recorded successful payment summary and simulation notice');
check(str_contains($h,'<summary class="fw-semibold">View refund breakdown</summary>')&&str_contains($h,'<summary class="fw-semibold">View refund deadlines</summary>'),'Progressive disclosure for technical details');
check(!str_contains($h,'Desktop/Mobile'),'Automatic responsive layout has no view choice');
check(refundBatchSelection([],42)===[42],'Legacy single ticket submission preserved');
check(refundBatchSelection(['refund_batch'=>'1','refund_tickets'=>['43','42']],42)===[42,43],'Batch validates and sorts ticket IDs');
foreach([[],['42','42'],['0'],['-1'],['42x'],[['42']],array_fill(0,101,'42'),['id'=>'42']] as $ids){try{refundBatchSelection(['refund_batch'=>'1','refund_tickets'=>$ids],42);throw new RuntimeException('Invalid selection accepted');}catch(DomainException){check(true,'Invalid or duplicate batch selection rejected');}}
refundCheckDisplayedQuote(['refund_batch'=>'1','refund_quote'=>[42=>'7500']],42,7500);check(true,'Matching displayed amount accepted');
foreach([[],[42=>'15000'],[42=>['7500']],[42=>'7500x']] as $q){try{refundCheckDisplayedQuote(['refund_batch'=>'1','refund_quote'=>$q],42,7500);throw new RuntimeException('Changed amount accepted');}catch(RefundQuoteChanged){check(true,'Missing or changed displayed quote requires reconfirmation');}}
$pending=['id'=>100,'ticket_id'=>42,'type'=>'refund','subject'=>'Ticket refund','user_id'=>7,'description'=>refundRequestDescription('wrong_ticket',null),'status'=>'open','approval_status'=>'pending','financial_status'=>'pending','estimate'=>'50.00'];
$wTicket=array_replace($base,['user_id'=>7,'order_status'=>'paid','status'=>'refund_pending','start_at'=>'2027-01-01 10:00:00']);$now='2026-12-01 10:00:00';
check(refundWithdrawalEligible($pending,$wTicket,7,$now,0,0),'Only pending original purchaser ordinary request can withdraw');
foreach([['approval_status'=>'approved'],['approval_status'=>'rejected'],['financial_status'=>'completed'],['financial_status'=>'needs_action'],['subject'=>'Event cancelled'],['subject'=>'Session cancelled'],['status'=>'closed'],['ticket_id'=>43],['user_id'=>8]] as $changes)check(!refundWithdrawalEligible(array_replace($pending,$changes),$wTicket,7,$now,0,0),'Withdrawal blocks case: '.json_encode($changes));
foreach([['event_status'=>'cancelled'],['event_status'=>'archived'],['session_status'=>'cancelled'],['session_status'=>'postponed'],['checked_in_at'=>$now],['status'=>'refunded'],['order_status'=>'cancelled'],['user_id'=>8],['start_at'=>$now]] as $changes)check(!refundWithdrawalEligible($pending,array_replace($wTicket,$changes),7,$now,0,0),'Withdrawal blocks ticket: '.json_encode($changes));
check(!refundWithdrawalEligible($pending,$wTicket,8,$now,0,0)&&!refundWithdrawalEligible($pending,$wTicket,7,$now,1,0)&&!refundWithdrawalEligible($pending,$wTicket,7,$now,0,1),'Wrong owner, any payout attempt or competing case prevents withdrawal');
$withdrawn=array_replace($pending,['subject'=>'Ticket refund (withdrawn)','approval_status'=>'none','financial_status'=>'none','status'=>'closed']);
check(refundIsWithdrawn($withdrawn)&&refundStatusStages($withdrawn)===[['Request submitted','done'],['Request withdrawn','stop']]&&refundCaseRebookingReason($withdrawn,7)===null,'Withdrawal is distinct from rejection and suppresses rebooking');
$summary=refundAnalyticsCounts([$pending,$withdrawn,array_replace($pending,['approval_status'=>'approved','financial_status'=>'completed','case_count'=>2]),array_replace($pending,['description'=>'Unstructured legacy request']),['type'=>'general']]);
check($summary['total']===5&&$summary['pending']===2&&$summary['completed']===2&&$summary['withdrawn']===1&&$summary['reasons']['wrong_ticket']===4&&$summary['reasons']['legacy']===1,'Analytics separates withdrawn, current approval and completed counts, retains unclassified');
foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;foreach(['Select tickets to refund','Total estimated refund','Withdraw refund request','Request withdrawn','Refund payment information','Refund analytics overview'] as $label)check(tr($label)!==$label,"$locale V6 label $label");}
$_SESSION['locale']='en';

$_SESSION['locale']='en';$ticket=$base;$case=null;$h=renderPreview(['id'=>7,'verified_at'=>'yes'],true);check(str_contains($h,'data-action="refund_create_single"')&&str_contains($h,'name="refund_quote[42]"')&&!str_contains($h,'refund_tickets[]')&&!str_contains($h,'TK002')&&str_contains($h,'Demo Hall')&&str_contains($h,'page=customer_tickets'),'Selected ticket preview has its own fixed quote and no sibling selector');
$ticket['order_status']='pending';check(!str_contains(renderPreview(['id'=>7,'verified_at'=>'yes'],true),'data-action="refund_create_single"'),'Unpaid booking cannot show single refund submission');

ob_start();refundCaseSummary(['id'=>101,'ticket_id'=>42,'type'=>'refund','description'=>'Reason: Bought the wrong ticket.','estimate'=>'50.00','approval_status'=>'pending','financial_status'=>'pending']);$detail=ob_get_clean();check(str_contains($detail,'TK001')&&str_contains($detail,'BK001')&&str_contains($detail,'RCP-88')&&str_contains($detail,'Maybank')&&str_contains($detail,'RM 105.00')&&str_contains($detail,'SICC &lt;Event&gt;'),'Authorized case summary renders linked ticket, booking, payment and escaped event details');
