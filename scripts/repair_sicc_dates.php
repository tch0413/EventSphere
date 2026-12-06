<?php
declare(strict_types=1);
// V2: preserve genuine refund policies; add labelled historical snapshots only when needed.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
const FIX_DAY='2026-12-05';
const FIX_TAG='[Synthetic 2024-2027]';
const FIX_SUFFIX='@es-volume-2024-2027.invalid';
function fixAssert(bool $ok,string $why):void { if(!$ok) throw new RuntimeException($why); }
function fixDate(int $t):string {return date('Y-m-d H:i:s',$t);}
function fixTime(string $v):int { $t=strtotime($v);fixAssert($t!==false,'Invalid date');return $t; }
function fixPick(string $ref,int $lo,int $hi):int {
 fixAssert($hi>=$lo,'No valid pre-import sales window for '.$ref);
 // Stable per-order variation across the available interval, no global RNG or current-day clamp.
 $n=hexdec(substr(hash('sha256','es-date-repair-v1:'.$ref),0,7));
 return $lo+($n%($hi-$lo+1));
}
function fixOrderDate(array $o,?string $policy):string {
 $start=fixTime($o['start_at']);
 $lo=max(fixTime('2024-01-01 00:00:00'),$start-120*86400,fixTime($o['customer_created']),fixTime($o['organiser_created']),$policy===null?0:fixTime($policy));
 $hi=min(fixTime(FIX_DAY.' 00:00:00')-1,fixTime($o['sales_end']),$start-3600,fixTime($o['created_at'])-1);
 return fixDate(fixPick($o['booking_ref'],$lo,$hi));
}
function fixPolicyChoice(array $o,?string $policyDate,?int $policyId):array {
 $new=fixOrderDate($o,null);
 fixAssert(($policyDate===null)===($policyId===null),'Missing policy metadata');
 $snapshot=$policyId!==null&&$new<$policyDate;
 return [$new,$snapshot?'snapshot:'.$policyId:$policyId];
}
function fixRows(PDO $db,string $sql,array $p=[]):array { $st=$db->prepare($sql);$st->execute($p);return $st->fetchAll(PDO::FETCH_ASSOC); }
function fixSynthetic(string $email):bool {return str_ends_with($email,FIX_SUFFIX);}
function fixIdList(array $ids):string {fixAssert((bool)$ids,'Empty ID list');return implode(',',array_map(fn($id)=>(string)(int)$id,$ids));}
function fixBuild(PDO $db):array {
 $orders=fixRows($db,"SELECT o.*,u.email,u.created_at customer_created,s.event_id,s.start_at,e.sales_start,e.sales_end,e.published_at,e.created_at event_created,e.application_id,e.title,e.status event_status,e.organiser_id,g.email organiser_email,g.created_at organiser_created,a.created_at application_created,a.title application_title,a.applicant_id,a.status application_status FROM booking_orders o JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN users g ON g.id=e.organiser_id JOIN event_applications a ON a.id=e.application_id WHERE o.booking_ref LIKE 'T4Y-SYN-%' AND u.email LIKE '%@es-volume-2024-2027.invalid' AND o.created_at >= '2026-12-05' AND o.created_at < '2026-12-06' AND s.start_at >= '2026-12-06' ORDER BY o.id");
 fixAssert(count($orders)===319,'Expected 319 original affected orders; found '.count($orders).'. Stop for review (possibly already corrected).');
 $eids=array_values(array_unique(array_column($orders,'event_id')));fixAssert(count($eids)===83,'Expected 83 affected events.');
 $elist=fixIdList($eids);$olist=fixIdList(array_column($orders,'id'));
 // Reject any later genuine bookings on these events; changing event publication would affect them.
 fixAssert(!fixRows($db,"SELECT o.id FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN users u ON u.id=o.user_id WHERE s.event_id IN ($elist) AND (o.booking_ref NOT LIKE 'T4Y-SYN-%' OR u.email NOT LIKE '%@es-volume-2024-2027.invalid') LIMIT 1"),'Non-seed booking found on an affected event.');
 fixAssert(!fixRows($db,"SELECT id FROM promo_redemptions WHERE order_id IN ($olist) LIMIT 1"),'Promotion activity found.');
 fixAssert(!fixRows($db,"SELECT id FROM staff_tasks WHERE event_id IN ($elist) LIMIT 1"),'New staff task activity found.');
 $changes=[];$events=[];$counts=[];$dates=[];$oldCases=[];$snapshots=[];
 $add=function(string $table,int $id,array $old,array $new)use(&$changes,&$counts):void{
  if($old===$new)return;
  $key=$table.':'.$id;fixAssert(!isset($changes[$key]),'Duplicate planned change '.$key);
  $changes[$key]=[$table,$id,$old,$new];$counts[$table]=($counts[$table]??0)+1;
 };
 foreach($orders as $o){
  $id=(int)$o['id'];$eid=(int)$o['event_id'];$old=$o['created_at'];$paid=$o['status']==='paid';
  fixAssert(fixSynthetic($o['email'])&&fixSynthetic($o['organiser_email'])&&str_starts_with($o['title'],FIX_TAG)&&$o['title']===$o['application_title']&&$o['event_status']==='published'&&$o['application_status']==='approved'&&(int)$o['applicant_id']===(int)$o['organiser_id'],'Event identity/status mismatch '.$eid);
  fixAssert(preg_match('/^T4Y-SYN-(\d{7})$/D',$o['booking_ref'],$m)===1,'Unexpected booking reference');$seq=(int)$m[1];
  fixAssert(in_array($o['status'],['paid','cancelled','failed','expired'],true)&&($paid?$o['paid_at']===$old:$o['paid_at']===null)&&$o['hold_expires_at']===fixDate(fixTime($old)+300),'Unexpected order state '.$id);
  $items=fixRows($db,'SELECT bi.*,rp.published_at policy_date FROM booking_items bi LEFT JOIN refund_policy_versions rp ON rp.id=bi.policy_id WHERE bi.order_id=?',[$id]);
  fixAssert(count($items)===1,'Unexpected item count '.$id);$item=$items[0];
  fixAssert($item['policy_id']===null||$item['policy_date']!==null,'Missing policy');
  [$new,$policyRef]=fixPolicyChoice($o,$item['policy_date'],$item['policy_id']===null?null:(int)$item['policy_id']);
  if(is_string($policyRef)){
   $pid=(int)$item['policy_id'];
   if(!isset($snapshots[$pid])){
    $policy=fixRows($db,'SELECT * FROM refund_policy_versions WHERE id=?',[$pid]);
    fixAssert(count($policy)===1&&$policy[0]['event_id']===null&&$policy[0]['category_id']===null,'Expected original platform policy.');
    $policy=$policy[0];$name=FIX_TAG.' Historical policy snapshot #'.$pid;
    fixAssert(!fixRows($db,'SELECT id FROM refund_policy_versions WHERE name=?',[$name]),'Historical snapshot already exists. Stop for review.');
    $tiers=fixRows($db,'SELECT minimum_seconds,percentage FROM refund_tiers WHERE policy_id=? ORDER BY minimum_seconds',[$pid]);
    $snapshots[$pid]=['source'=>$policy,'name'=>$name,'published_at'=>$new,'tiers'=>$tiers];
   }else $snapshots[$pid]['published_at']=min($snapshots[$pid]['published_at'],$new);
   $add('booking_items',(int)$item['id'],['policy_id'=>$item['policy_id']],['policy_id'=>$policyRef]);
  }
  $dates[substr($new,0,10)]=($dates[substr($new,0,10)]??0)+($paid?1:0);
  $newStatus=$o['status']==='failed'?'expired':$o['status'];
  $add('booking_orders',$id,['created_at'=>$old,'paid_at'=>$o['paid_at'],'hold_expires_at'=>$o['hold_expires_at'],'status'=>$o['status']],['created_at'=>$new,'paid_at'=>$paid?$new:null,'hold_expires_at'=>fixDate(fixTime($new)+300),'status'=>$newStatus]);
  $payments=fixRows($db,'SELECT * FROM payment_transactions WHERE order_id=?',[$id]);
  fixAssert(count($payments)===($o['status']==='cancelled'?0:1),'Unexpected payment count '.$id);
  foreach($payments as $p){fixAssert($p['attempt_key']==='es-volume-'.$seq&&$p['created_at']===$old&&$p['status']===($paid?'success':'failed'),'Unexpected payment '.$id);$add('payment_transactions',(int)$p['id'],['created_at'=>$old],['created_at'=>$new]);}
  $tickets=fixRows($db,'SELECT t.*, (SELECT COUNT(*) FROM checkins c WHERE c.ticket_id=t.id) check_count,(SELECT COUNT(*) FROM ticket_transfers x WHERE x.ticket_id=t.id) transfer_count,(SELECT COUNT(*) FROM guest_ticket_access x WHERE x.ticket_id=t.id) guest_count,(SELECT COUNT(*) FROM refund_transactions x WHERE x.ticket_id=t.id) refund_count,(SELECT COUNT(*) FROM support_cases x WHERE x.ticket_id=t.id) case_count FROM tickets t WHERE t.booking_item_id=?',[$item['id']]);
  fixAssert(count($tickets)===($paid?(int)$item['qty']:0),'Unexpected ticket count '.$id);
  foreach($tickets as $t){fixAssert(str_starts_with($t['ticket_code'],sprintf('TK-SYN-%07d-',$seq))&&$t['holder_email']===$o['email']&&$t['issued_at']===$old&&$t['status']==='valid'&&$t['checked_in_at']===null&&!(int)$t['check_count']&&!(int)$t['transfer_count']&&!(int)$t['guest_count']&&!(int)$t['refund_count']&&!(int)$t['case_count']&&$t['policy_id']===$item['policy_id'],'Ticket has non-seed activity '.$id);$add('tickets',(int)$t['id'],['issued_at'=>$old,'policy_id'=>$t['policy_id']],['issued_at'=>$new,'policy_id'=>is_string($policyRef)?$policyRef:$t['policy_id']]);}
  $rewards=fixRows($db,'SELECT * FROM reward_ledger WHERE order_id=?',[$id]);fixAssert(count($rewards)<=1,'Unexpected reward count '.$id);
  foreach($rewards as $r){fixAssert($paid&&$r['entry_type']==='earn'&&$r['reference_key']==='earn-'.$id&&$r['created_at']===$old&&(int)$r['user_id']===(int)$o['user_id'],'Unexpected reward '.$id);$add('reward_ledger',(int)$r['id'],['created_at'=>$old],['created_at'=>$new]);}
  $audits=fixRows($db,"SELECT * FROM audit_logs WHERE entity='booking_orders' AND entity_id=?",[$id]);
  fixAssert(count($audits)===1,'Unexpected booking audit count '.$id);
  $a=$audits[0];fixAssert($a['details']===FIX_TAG.' simulated order'&&$a['created_at']===$old&&(int)$a['actor_id']===(int)$o['user_id']&&$a['action']===($paid?'booking_paid':($o['status']==='cancelled'?'booking_cancel_unpaid':'payment_failed')),'Unexpected booking audit '.$id);
  $add('audit_logs',(int)$a['id'],['created_at'=>$old],['created_at'=>$new]);
  // Seed cases are identifiable by exact user, event, original order time + 60s, and fixed content.
  $caseOld=fixDate(fixTime($old)+60);$caseNew=fixDate(fixTime($new)+60);
  $cases=$paid&&$seq%19===0?fixRows($db,"SELECT * FROM support_cases WHERE user_id=? AND event_id=? AND submitted_at=? AND subject LIKE '[Synthetic 2024-2027] %'",[$o['user_id'],$eid,$caseOld]):[];
  fixAssert(count($cases)<=1,'Ambiguous support case '.$id);
  foreach($cases as $c){$cid=(int)$c['id'];fixAssert($paid&&$seq%19===0&&!isset($oldCases[$cid])&&$c['description']==='Fictional enquiry for academic workflow testing.'&&$c['status']==='open'&&$c['ticket_id']===null&&$c['approval_status']==='none'&&$c['financial_status']==='none','Unexpected support case '.$cid);$oldCases[$cid]=true;
   $msgs=fixRows($db,'SELECT * FROM case_messages WHERE case_id=?',[$cid]);fixAssert(count($msgs)===1&&$msgs[0]['created_at']===$caseOld&&$msgs[0]['body']==='Synthetic follow-up: please confirm the event information.'&&(int)$msgs[0]['user_id']===(int)$o['user_id'],'Support case modified '.$cid);
   $add('support_cases',$cid,['submitted_at'=>$caseOld],['submitted_at'=>$caseNew]);$add('case_messages',(int)$msgs[0]['id'],['created_at'=>$caseOld],['created_at'=>$caseNew]);
  }
  if(!isset($events[$eid]))$events[$eid]=['row'=>$o,'earliest'=>$new];else $events[$eid]['earliest']=min($events[$eid]['earliest'],$new);
 }
 // Catch seed cases not matched due to altered timestamps or a rare duplicate order-time collision.
 foreach(fixRows($db,"SELECT id FROM support_cases WHERE event_id IN ($elist) AND subject LIKE '[Synthetic 2024-2027] %' AND submitted_at >= '2026-12-05' AND submitted_at < '2026-12-06 00:01:00'") as $c)fixAssert(isset($oldCases[(int)$c['id']]),'Unmatched import-day support case '.$c['id']);
 foreach($events as $eid=>$v){$o=$v['row'];$earliest=$v['earliest'];
  fixAssert($o['sales_start']!==null&&$o['published_at']!==null&&$o['event_created']===$o['application_created']&&$o['published_at']===$o['event_created'],'Unexpected event date state '.$eid);
  $sales=min($o['sales_start'],$earliest);
  $made=min($o['event_created'],fixDate(max(fixTime($o['organiser_created']),fixTime('2024-01-01 00:00:00'),fixTime($sales)-7*86400)));
  fixAssert($made<=$sales&&$made>=$o['organiser_created'],'Cannot backdate event '.$eid);
  $add('events',$eid,['created_at'=>$o['event_created'],'published_at'=>$o['published_at'],'sales_start'=>$o['sales_start']],['created_at'=>$made,'published_at'=>$made,'sales_start'=>$sales]);
  fixAssert(!fixRows($db,"SELECT id FROM audit_logs WHERE entity='event_applications' AND entity_id=? LIMIT 1",[$o['application_id']]),'Application has later audit activity '.$eid);
  $add('event_applications',(int)$o['application_id'],['created_at'=>$o['application_created']],['created_at'=>$made]);
  foreach(fixRows($db,"SELECT * FROM audit_logs WHERE entity='events' AND entity_id=?",[$eid]) as $a){fixAssert($a['action']==='synthetic_dataset_review'&&$a['details']===FIX_TAG.' historical dataset review'&&$a['actor_id']===null&&$a['created_at']===$o['event_created'],'New event audit activity '.$eid);$add('audit_logs',(int)$a['id'],['created_at'=>$o['event_created']],['created_at'=>$made]);}
 }
 ksort($dates);ksort($counts);$dates=array_filter($dates);
 fixAssert(count($dates)>=20,'Distribution remains too concentrated.');
 ksort($snapshots); $meta=0;$summary=[];foreach($snapshots as $pid=>$snap){$meta+=1+count($snap['tiers']);$summary[]=['source_policy_id'=>$pid,'name'=>$snap['name'],'historical_effective_at'=>$snap['published_at'],'tier_count'=>count($snap['tiers'])];} return ['orders'=>count($orders),'events'=>count($events),'rows_updated'=>$counts,'additional_policy_metadata_rows'=>$meta,'historical_policy_snapshots'=>$summary,'redistributed_paid_by_day'=>$dates,'plan_sha256'=>hash('sha256',json_encode([$changes,$snapshots],JSON_THROW_ON_ERROR)),'changes'=>$changes,'snapshots'=>$snapshots];
}
function fixApply(PDO $db,array $changes,array $snapshots):void {
 $ids=[];
 $defaultBefore=fixRows($db,'SELECT id FROM refund_policy_versions WHERE event_id IS NULL AND category_id IS NULL ORDER BY published_at DESC,id DESC LIMIT 1');
 foreach($snapshots as $pid=>$snap){
  $p=$snap['source'];
  // Older global version cannot supersede its newer original in resolvePolicy().
  fixAssert($snap['published_at']<$p['published_at'],'Snapshot must precede its original.');
  $st=$db->prepare('INSERT INTO refund_policy_versions(name,template_id,event_id,category_id,version_no,fee_refundable,published_at,created_by) VALUES (?,NULL,NULL,NULL,?,?,?,?)');
  $st->execute([$snap['name'],$p['version_no'],$p['fee_refundable'],$snap['published_at'],$p['created_by']]);
  $id=(int)$db->lastInsertId();fixAssert($id>0,'Snapshot insert failed.');$ids['snapshot:'.$pid]=$id;
  $st=$db->prepare('INSERT INTO refund_tiers(policy_id,minimum_seconds,percentage) VALUES (?,?,?)');
  foreach($snap['tiers'] as $tier)$st->execute([$id,$tier['minimum_seconds'],$tier['percentage']]);
  fixAssert(fixRows($db,'SELECT minimum_seconds,percentage FROM refund_tiers WHERE policy_id=? ORDER BY minimum_seconds',[$id])===$snap['tiers'],'Snapshot tier mismatch.');
  fixAssert(fixRows($db,'SELECT * FROM refund_policy_versions WHERE id=?',[$pid])===[$p],'Original policy changed.');
  fixAssert(fixRows($db,'SELECT minimum_seconds,percentage FROM refund_tiers WHERE policy_id=? ORDER BY minimum_seconds',[$pid])===$snap['tiers'],'Original policy tiers changed.');
 }

 fixAssert(fixRows($db,'SELECT id FROM refund_policy_versions WHERE event_id IS NULL AND category_id IS NULL ORDER BY published_at DESC,id DESC LIMIT 1')===$defaultBefore,'Current default policy changed.');
 foreach($changes as [$table,$id,$old,$new]){
  foreach($new as $c=>$v)if(is_string($v)&&str_starts_with($v,'snapshot:')){fixAssert($c==='policy_id'&&isset($ids[$v]),'Invalid snapshot reference');$new[$c]=$ids[$v];}
  $sets=implode(',',array_map(fn($c)=>"`$c`=?",array_keys($new)));$where=implode(' AND ',array_map(fn($c)=>"`$c` <=> ?",array_keys($old)));
  $st=$db->prepare("UPDATE `$table` SET $sets WHERE id=? AND $where");$st->execute([...array_values($new),$id,...array_values($old)]);
  fixAssert($st->rowCount()===1,'Row changed concurrently: '.$table.' '.$id);
 }
}
function fixMain(array $argv):void {
 require_once dirname(__DIR__).'/config/database.php';
 date_default_timezone_set('Asia/Kuching');$mode=$argv[1]??'';
 fixAssert(in_array($mode,['--plan','--apply'],true)&&count($argv)===($mode==='--apply'?3:2),'Use --plan or --apply PLAN_SHA256');
 fixAssert(is_file(dirname(__DIR__).'/config/development.lock'),'Restore development lock and stop both Apache servers.');
 $s=databaseSettings();fixAssert($s['mode']==='local'&&$s['host']==='127.0.0.1'&&$s['port']===3306&&$s['name']==='eventsphere_tidb_retry'&&$s['user']==='eventsphere_app'&&$s['password']!==''&&$s['ca']===''&&getenv('T4Y_ALLOW_DEV_DATABASE')!=='1','Unexpected database settings.');
 $db=new PDO('mysql:host=127.0.0.1;port=3306;dbname=eventsphere_tidb_retry;charset=utf8mb4',$s['user'],$s['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
 $db->exec("SET time_zone='+08:00'");fixAssert($db->query('SELECT DATABASE()')->fetchColumn()==='eventsphere_tidb_retry'&&$db->query('SELECT CURRENT_USER()')->fetchColumn()==='eventsphere_app@127.0.0.1','Wrong database/account.');
 fixAssert((int)$db->query("SELECT GET_LOCK('eventsphere_synthetic_volume_2024_2027',0)")->fetchColumn()===1,'Another data operation is running.');
 try{
  $db->beginTransaction();
  $eng=fixRows($db,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'");fixAssert(count($eng)===50&&!array_filter($eng,fn($r)=>strtoupper($r['ENGINE'])!=='INNODB'),'Unexpected table engines.');
  $journal=fixRows($db,'SELECT version,status,checksum FROM schema_migrations');$root=dirname(__DIR__);$expected=['0000_baseline.sql'=>$root.'/database/schema.sql'];foreach(glob($root.'/database/migrations/*.sql') as $f)$expected[basename($f)]=$f;fixAssert(count($journal)===count($expected),'Schema journal mismatch.');foreach($journal as $j){$f=$expected[$j['version']]??null;fixAssert($f&&$j['status']==='applied'&&hash('sha256',str_replace("\r\n","\n",file_get_contents($f)))===strtolower($j['checksum']),'Migration checksum mismatch.');}
  $userCount=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();fixAssert($userCount===1705,'Unexpected user count.');
  $plan=fixBuild($db);$changes=$plan['changes'];$snapshots=$plan['snapshots'];unset($plan['changes'],$plan['snapshots']);
  $plan['daily_paid_before']=fixRows($db,"SELECT DATE(paid_at) day,COUNT(*) n FROM booking_orders WHERE booking_ref LIKE 'T4Y-SYN-%' AND status='paid' AND paid_at >= '2026-11-06' AND paid_at < '2026-12-06' GROUP BY DATE(paid_at) ORDER BY day");
  // Compute projected 30-day chart counts without writing data.
  $projected=array_column($plan['daily_paid_before'],'n','day');
  foreach($changes as [$table,$id,$old,$new]) if($table==='booking_orders'&&$old['status']==='paid'){
   $day=substr($old['paid_at'],0,10);if(isset($projected[$day]))$projected[$day]=(int)$projected[$day]-1;
   $day=substr($new['paid_at'],0,10);if($day>='2026-11-06'&&$day<='2026-12-05')$projected[$day]=(int)($projected[$day]??0)+1;
  }
  ksort($projected);$plan['projected_daily_paid_after']=$projected;
  echo json_encode($plan,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
  if($mode==='--plan'){$db->rollBack();echo "PLAN ONLY: no rows written.\n";return;}
  fixAssert(getenv('T4Y_SYNTHETIC_DATE_REPAIR')==='APPROVE_DATE_REPAIR'&&hash_equals($plan['plan_sha256'],strtolower($argv[2])),'Explicit approval or plan hash mismatch.');
  $before=fixRows($db,"SELECT COUNT(*) n,SUM(grand_total) total FROM booking_orders WHERE status='paid'");
  fixApply($db,$changes,$snapshots);
  fixAssert(fixRows($db,"SELECT COUNT(*) n,SUM(grand_total) total FROM booking_orders WHERE status='paid'")===$before,'Paid totals changed.');
  fixAssert((int)$db->query("SELECT COUNT(*) FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE o.booking_ref LIKE 'T4Y-SYN-%' AND o.created_at >= '2026-12-05' AND o.created_at < '2026-12-06' AND s.start_at >= '2026-12-06'")->fetchColumn()===0,'Import-day affected orders remain.');
  fixAssert((int)$db->query("SELECT COUNT(*) FROM booking_orders o JOIN users u ON u.id=o.user_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.booking_ref LIKE 'T4Y-SYN-%' AND (o.created_at<u.created_at OR o.created_at<e.sales_start OR o.created_at>e.sales_end OR o.created_at<e.published_at OR o.created_at>=s.start_at)")->fetchColumn()===0,'Synthetic order chronology mismatch.');
  fixAssert((int)$db->query("SELECT COUNT(*) FROM booking_orders o JOIN booking_items bi ON bi.order_id=o.id JOIN refund_policy_versions rp ON rp.id=bi.policy_id WHERE o.booking_ref LIKE 'T4Y-SYN-%' AND o.created_at<rp.published_at")->fetchColumn()===0,'Synthetic policy chronology mismatch.');
  $after=fixRows($db,"SELECT DATE(paid_at) day,COUNT(*) n FROM booking_orders WHERE booking_ref LIKE 'T4Y-SYN-%' AND status='paid' AND paid_at >= '2026-11-06' AND paid_at < '2026-12-06' GROUP BY DATE(paid_at) ORDER BY day");
  $months=fixRows($db,"SELECT DATE_FORMAT(paid_at,'%Y-%m') month,COUNT(*) paid_orders,SUM(grand_total) revenue FROM booking_orders WHERE booking_ref LIKE 'T4Y-SYN-%' AND status='paid' GROUP BY DATE_FORMAT(paid_at,'%Y-%m') ORDER BY month");
  $db->commit();echo "PASS: date repair committed. Activity rows preserved; only labelled historical policy metadata added.\n";echo json_encode(['daily_paid_after'=>$after,'monthly_paid'=>$months],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
 }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}finally{$db->query("SELECT RELEASE_LOCK('eventsphere_synthetic_volume_2024_2027')");}
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){try{fixMain($argv);}catch(Throwable $e){fwrite(STDERR,'REPAIR STOPPED: '.($e instanceof PDOException?'Database rejected operation; SQLSTATE '.$e->getCode():$e->getMessage()).PHP_EOL);exit(1);}}
