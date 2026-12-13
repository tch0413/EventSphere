<?php
declare(strict_types=1);
// In-memory fixtures exercise production routes, validation, and commit functions.
date_default_timezone_set('Asia/Kuching');
require_once dirname(__DIR__).'/modules/Venue.php';
require_once dirname(__DIR__).'/modules/Event.php';
require_once dirname(__DIR__).'/app/ops_availability.php';
require_once dirname(__DIR__).'/app/list_sort.php';
$_SESSION=[];$roles=['admin'];$blocks=[];$audits=[];$locks=0;
$fixture=['id'=>12,'code'=>'L2-KAPALAI-MANUKAN-EEEC34','name'=>'Kapalai & Manukan','level_no'=>1,'capacity'=>60,'parent_id'=>null,'status'=>'active'];
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function tr(string $v):string{return $v;}
function user():array{return ['roles'=>$GLOBALS['roles']];}
function isAdmin():bool{return in_array('admin',$GLOBALS['roles'],true);}
function requireRole(string ...$roles):array{if(!array_intersect($roles,$GLOBALS['roles']))throw new DomainException('Denied');return user();}
function adminTaskCurrent(string $page):string{return $_GET['task']??'list';}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
function datetimeInput(?string $s):string{return $s?str_replace(' ','T',substr($s,0,16)):'';}
function must(bool $ok,string $msg='Not permitted'):void{if(!$ok)throw new DomainException($msg);}
function tx(callable $fn):mixed{return $fn();}
function db():object{return new class{function lastInsertId():string{return (string)count($GLOBALS['blocks']);}};}
function audit(string $action,string $table,int $id,string $note=''):void{$GLOBALS['audits'][]=[$action,$table,$id,$note];}
function all(string $sql,array $p=[]):array{
 global $fixture,$blocks,$locks;
 if(str_contains($sql,'FROM venues ORDER BY')){if(str_contains($sql,'FOR UPDATE'))$locks++;return [$fixture];}
 if(str_contains($sql,'FROM venue_blocks b JOIN'))return array_values(array_map(fn($r)=>$r+['venue_name'=>$fixture['name']],array_filter($blocks,fn($r)=>$r['venue_id']===$p[0]&&$r['start_at']<$p[1]&&$r['end_at']>$p[2]&&(!isset($p[3])||$r['status']===$p[3]))));
 if(str_contains($sql,'FROM event_sessions s JOIN')||str_contains($sql,'venue_reservation_holds'))return [];
 throw new RuntimeException('Unexpected query: '.$sql);
}
function one(string $sql,array $p=[]):?array{
 global $blocks;
 if(str_contains($sql,'SELECT * FROM venue_blocks WHERE id='))return $blocks[$p[0]]??null;
 if(str_contains($sql,'SELECT id FROM venue_blocks')){foreach($blocks as $r)if($r['venue_id']===$p[0]&&$r['status']==='active'&&$r['start_at']<$p[1]&&$r['end_at']>$p[2])return ['id'=>$r['id']];return null;}
 if(str_contains($sql,'FROM event_sessions')||str_contains($sql,'venue_reservation_holds'))return null;
 throw new RuntimeException('Unexpected query: '.$sql);
}
function q(string $sql,array $p=[]):void{
 global $blocks;
 if(str_starts_with($sql,'INSERT INTO venue_blocks')){$id=count($blocks)+1;$blocks[$id]=['id'=>$id,'venue_id'=>$p[0],'start_at'=>$p[1],'end_at'=>$p[2],'reason'=>$p[3],'status'=>'active'];return;}
 if(str_starts_with($sql,"UPDATE venue_blocks SET status='cancelled'")){$blocks[$p[0]]['status']='cancelled';return;}
 throw new RuntimeException('Unexpected write: '.$sql);
}
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo 'PASS '.$label.PHP_EOL;}
function rejects(callable $fn,string $field,string $text):void{try{$fn();}catch(VenueFormError $e){ck(str_contains($e->fields[$field]??'',$text),$text);return;}throw new RuntimeException('Expected rejection: '.$text);}
function renderRoute(array $get):string{$_GET=['page'=>'venue']+$get;ob_start();try{venueView();return (string)ob_get_clean();}catch(Throwable $e){ob_end_clean();throw $e;}}
$a='2090-12-19T09:00';$b='2090-12-19T12:00';
$html=renderRoute(['task'=>'block_form','venue_id'=>'12','period_start'=>$a,'period_end'=>$b]);
ck(str_contains($html,'data-period-form')&&str_contains($html,'value="'.$a.'"')&&str_contains($html,'value="'.$b.'"')&&str_contains($html,'value="12" selected'),'Calendar create button opens prefilled form, not venue details');
$ctx=end($_SESSION['venue_period_forms']);$ctx['values']['reason']='';rejects(fn()=>vaCommit($ctx),'reason','Reason is required.');ck(count($blocks)===0,'Blank create reason saves nothing');
$ctx['values']['reason']='Scheduled maintenance';$id=vaCommit($ctx);ck($id===1&&$blocks[1]['status']==='active'&&$blocks[1]['reason']==='Scheduled maintenance','VM08 valid creation stores active block');
$overlap=$ctx;$overlap['values']['start_at']='2090-12-19T10:00';$overlap['values']['reason']='Equipment inspection';rejects(fn()=>vaCommit($overlap),'start_at','overlaps an active unavailable period');ck(count($blocks)===1,'VM08 overlap saves no duplicate block');
$r=esOpsVenueCalendar(12,'2090-12','2090-12-19T10:00',$b);ck($r['status']==='unavailable'&&str_contains($r['error'],'overlaps an existing unavailable period'),'Live calendar explains VM08 overlap before creation');
$filter=['task'=>'blocks','calendar_view'=>'periods','availability_venue'=>'12','from'=>'2090-12-19','to'=>'2090-12-19'];$html=renderRoute($filter);
ck(str_contains($html,'Recorded unavailable periods')&&str_contains($html,'cancel_block=1')&&str_contains($html,'Active unavailable period')&&str_contains($html,'Scheduled maintenance'),'Records screen displays active block and cancellation button');
$html=renderRoute(['task'=>'block_form','cancel_block'=>'1']);ck(str_contains($html,'Cancellation reason is required.')&&str_contains($html,'Original reason')&&str_contains($html,'Scheduled maintenance')&&str_contains($html,'Review cancellation'),'Cancel button opens form with immutable record details and reason field');
$c=end($_SESSION['venue_period_forms']);rejects(fn()=>vaCommit($c),'reason','Cancellation reason is required.');ck($blocks[1]['status']==='active','VM09 blank cancellation keeps block active');
$c['values']['reason']='Maintenance rescheduled';ck(vaCommit($c)===1&&$blocks[1]['status']==='cancelled'&&count($blocks)===1,'VM09 valid cancellation retains history');
ck(str_contains(end($audits)[3],'Maintenance rescheduled')&&$locks>=3,'Cancellation audit and allocation locking retained');
$html=renderRoute($filter);ck(str_contains($html,'Cancelled unavailable period')&&!str_contains($html,'cancel_block=1'),'Cancelled record has no cancellation action');
rejects(fn()=>vaCommit($c),'_form','changed or was cancelled');ck(vaCheckPeriod($ctx['values'])===['2090-12-19 09:00:00','2090-12-19 12:00:00'],'Cancelled block no longer conflicts with availability');
ck(esOpsVenueCalendar(12,'2090-12',$a,$b)['status']==='available','Live calendar releases cancelled block');
$p=vaPeriodReturnParams($ctx['values']);ck($p===['task'=>'blocks','calendar_view'=>'periods','availability_venue'=>12,'from'=>'2090-12-19','to'=>'2090-12-19'],'Return route retains venue and selected dates');
$roles=['organiser'];try{renderRoute($filter);throw new RuntimeException('Organiser records route accepted');}catch(DomainException){ck(true,'Dedicated records route admin-only');}
try{renderRoute(['task'=>'block_form','venue_id'=>'12','period_start'=>$a,'period_end'=>$b]);throw new RuntimeException('Organiser creation accepted');}catch(DomainException){ck(true,'Create handoff admin-only');}
