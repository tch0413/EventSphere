<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
require_once dirname(__DIR__).'/app/core.php';
// Execute every minute through Windows Task Scheduler. No real SMTP is required in the prototype.
function writeOutbox(string $prefix,int $id,string $recipient,string $subject,string $body): void {
 if(cfg('T4Y_EMAIL_FORCE_FAIL')==='1')throw new RuntimeException('Simulated transient mail transport failure');
 if(realpath(dirname(__DIR__).'/storage')!==realpath(dirname(__DIR__)).DIRECTORY_SEPARATOR.'storage')throw new RuntimeException('Private storage path must not be redirected.');
 $folder=dirname(__DIR__).'/storage/email_outbox';if(!is_dir($folder))mkdir($folder,0700,true);
 if(realpath($folder)!==realpath(dirname(__DIR__)).DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'email_outbox')throw new RuntimeException('Private outbox path must not be redirected.');
 $body=authOpenMail($recipient,$subject,$body);
 $text="TO: $recipient\nSUBJECT: $subject\n\n$body\n";
 $file=$folder.'/'.$prefix.'_'.$id.'.txt';
 if(is_link($file) || (file_exists($file) && realpath($file)!==realpath($folder).DIRECTORY_SEPARATOR.basename($file)))throw new RuntimeException('Private delivery file must not be redirected.');
 if(file_put_contents($file,$text,LOCK_EX)===false)throw new RuntimeException('Cannot write private development outbox');
 @chmod($file,0600);
}
function deliveryFailure(string $table,array $r,Throwable $error): void {
 $attempts=(int)$r['attempts']+1;$delays=[60,300,900,3600];$next=$attempts>=5?null:date('Y-m-d H:i:s',time()+($delays[$attempts-1]??3600));
 if($table==='notifications'){
  q('UPDATE notifications SET attempts=?,email_status=?,next_attempt_at=?,last_error=? WHERE id=?',[$attempts,$attempts>=5?'permanent':'failed',$next,'Local delivery failed; review private transport configuration.',$r['id']]);
  if($attempts>=5 && $r['subject']!=='Email delivery permanently failed'){
   foreach(all("SELECT u.id FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='admin' WHERE u.status='active'") as $admin)
    notify((int)$admin['id'],'Email delivery permanently failed','Notification #'.$r['id'].' exhausted 4 retry intervals. Review the Admin delivery monitor.');
  }
 }else q('UPDATE external_mail SET attempts=?,status=?,next_attempt_at=?,last_error=? WHERE id=?',[$attempts,$attempts>=5?'failed':'queued',$next,'Local delivery failed; review private transport configuration.',$r['id']]);
}
try {
 if (($_SERVER['argv'][1] ?? '') === '--check-local-operational') {
  if (!localWorkerInvocation()) throw new RuntimeException('Invalid operational worker invocation.');
  $identity=one('SELECT DATABASE() AS db_name, CURRENT_USER() AS db_account');
  echo 'PASS: Local worker connected to '.$identity['db_name'].' as '.$identity['db_account']."; no job writes performed.\n";
  exit(0);
 }
 require_once dirname(__DIR__).'/modules/Venue.php';
 require_once dirname(__DIR__).'/app/ops_automation.php';
 $changed=0;$venueExpired=0;$opsOk=true;
 try{$changed=esOpsLifecycle();$venueExpired=esExpireVenueHolds();}catch(Throwable $e){$opsOk=false;esOpsWorkerFailure();fwrite(STDERR,"Operations upgrade job failed; continuing existing jobs.\n");}
 echo 'Automatic event lifecycle changes '.$changed."\n";echo 'Expired venue holds '.$venueExpired."\n";
 $expired=q("UPDATE booking_orders SET status='expired' WHERE status IN ('pending','failed') AND hold_expires_at<=NOW()")->rowCount();
 $n=0;
 foreach(all("SELECT n.*,u.email FROM notifications n JOIN users u ON u.id=n.user_id WHERE n.email_status IN ('queued','failed') AND n.next_attempt_at<=NOW() AND n.attempts<5 ORDER BY n.id LIMIT 200") as $r){
  try{writeOutbox('user',(int)$r['id'],$r['email'],$r['subject'],$r['body']);q("UPDATE notifications SET email_status='sent',attempts=attempts+1,next_attempt_at=NULL,last_error=NULL WHERE id=?",[$r['id']]);$n++;}
  catch(Throwable $e){deliveryFailure('notifications',$r,$e);}
 }
 foreach(all("SELECT * FROM external_mail WHERE status='queued' AND next_attempt_at<=NOW() AND attempts<5 ORDER BY id LIMIT 200") as $r){
  try{writeOutbox('external',(int)$r['id'],$r['recipient_email'],$r['subject'],$r['body']);q("UPDATE external_mail SET status='sent',attempts=attempts+1,last_error=NULL WHERE id=?",[$r['id']]);$n++;}
  catch(Throwable $e){deliveryFailure('external_mail',$r,$e);}
 }
 // Idempotent 24-hour booking reminder (no repeated reminders on each job run).
 $reminders=all("SELECT DISTINCT o.id,o.user_id,o.booking_ref,s.start_at FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE o.status='paid' AND s.status='scheduled' AND s.start_at BETWEEN DATE_ADD(NOW(),INTERVAL 23 HOUR) AND DATE_ADD(NOW(),INTERVAL 24 HOUR)");
 foreach($reminders as $r){
  $subject='Session reminder: '.$r['booking_ref'];
  if(!(int)scalar('SELECT COUNT(*) FROM notifications WHERE user_id=? AND subject=?',[$r['user_id'],$subject]))notify((int)$r['user_id'],$subject,'Your SICC event session begins at '.$r['start_at'].' MYT. Check your e-tickets.');
 }
 require_once dirname(__DIR__).'/features/SupportCare.php';
 require_once dirname(__DIR__).'/app/auth.php';
 $careUpdated=careReady()?careSweep():0;
 echo 'Customer Care cases updated '.$careUpdated."\n";
 if($opsOk)esOpsLog('worker',0,'success','Venue holds expired: '.$venueExpired.'; lifecycle changes: '.$changed.'; ticket holds expired: '.$expired);
 q("DELETE FROM automation_executions WHERE operation='worker' AND created_at<DATE_SUB(NOW(),INTERVAL 30 DAY) LIMIT 500");
 echo 'Expired holds '.$expired.', outbox deliveries '.$n.', reminders checked '.count($reminders)."\n";
 if(!$opsOk)exit(1);
} catch(Throwable $e){if(function_exists('esOpsWorkerFailure'))esOpsWorkerFailure();fwrite(STDERR,"Background job failed. Review private transport/database configuration.\n");exit(1);}
