<?php
declare(strict_types=1);
function vaNewContext(string $action,int $id=0):array {
 $r=$id?one('SELECT * FROM venue_blocks WHERE id=?',[$id]):null;
 if($action==='unblock'&&(!$r||$r['status']!=='active'))vmFail('_form','This unavailable period is missing or already cancelled. Refresh the calendar.');
 $values=$r?['venue_id'=>(string)$r['venue_id'],'start_at'=>datetimeInput($r['start_at']),'end_at'=>datetimeInput($r['end_at']),'reason'=>'']:['venue_id'=>'','start_at'=>'','end_at'=>'','reason'=>''];
 $t=bin2hex(random_bytes(24));$ctx=['action'=>$action,'id'=>$id,'base'=>vmFingerprint($r),'values'=>$values,'original_reason'=>$r['reason']??'','review'=>false,'token'=>$t,'expires'=>time()+1800];
 foreach($_SESSION['venue_period_forms']??[] as $key=>$old)if($old['expires']<time())unset($_SESSION['venue_period_forms'][$key]);
 if(count($_SESSION['venue_period_forms']??[])>=12)array_shift($_SESSION['venue_period_forms']);$_SESSION['venue_period_forms'][$t]=$ctx;return $ctx;
}
function vaCheckCancel(array $ctx,bool $lock=false):array {
 if($lock)lockVenue((int)$ctx['values']['venue_id']);
 $r=one('SELECT * FROM venue_blocks WHERE id=?'.($lock?' FOR UPDATE':''),[$ctx['id']]);
 if(!$r||$r['status']!=='active'||!hash_equals($ctx['base'],vmFingerprint($r)))vmFail('_form','This unavailable period changed or was cancelled. Refresh the calendar before continuing.');return $r;
}
function vaCommit(array $ctx):int {
 return tx(function()use($ctx){$v=$ctx['values'];$errors=vaPeriodErrors($v,$ctx['action']==='unblock');if($errors)throw new VenueFormError($errors);
  if($ctx['action']==='block'){
   vaValidateCalendarBlock($ctx);
   [$a,$b]=vaCheckPeriod($v,true);q('INSERT INTO venue_blocks(venue_id,start_at,end_at,reason) VALUES(?,?,?,?)',[(int)$v['venue_id'],$a,$b,$v['reason']]);$id=(int)db()->lastInsertId();audit('venue_block','venue_blocks',$id,'Reviewed unavailable period.');
  }else{$r=vaCheckCancel($ctx,true);$id=(int)$r['id'];q("UPDATE venue_blocks SET status='cancelled' WHERE id=?",[$id]);audit('unblock','venue_blocks',$id,'Cancellation reason: '.$v['reason']);}
  return $id;
 });
}
function vaHandle(string $action):never {
 requireRole('admin');$ctx=null;$errors=[];
 try{
  $token=is_string($_POST['period_token']??null)?$_POST['period_token']:'';
  if($action==='unblock'&&$token===''&&!isset($_POST['step'])){$id=vmId($_POST['id']??null);if(!$id)vmFail('_form','This unavailable period is missing or already cancelled. Refresh the calendar.');$ctx=vaNewContext('unblock',$id);}
  else{
   $ctx=$_SESSION['venue_period_forms'][$token]??null;
   if(!$ctx||$ctx['action']!==$action||$ctx['expires']<time()||($ctx['id']&&(string)$ctx['id']!==($_POST['id']??''))){$ctx=null;vmFail('_form','This form expired or was already submitted. Check the calendar and open a fresh form.');}
   $step=is_string($_POST['step']??null)?$_POST['step']:'';
   if($step==='edit')$ctx['review']=false;
   elseif($step==='review'){
    $ctx['review']=false;$v=vaPeriodValues($_POST);
    if($action==='unblock')$ctx['values']['reason']=$v['reason'];else $ctx['values']=$v;
    $errors=vaPeriodErrors($ctx['values'],$action==='unblock');if($errors)throw new VenueFormError($errors);
    if($action==='block'){vaValidateCalendarBlock($ctx);vaCheckPeriod($ctx['values']);}else vaCheckCancel($ctx);$ctx['review']=true;
   }elseif($step==='confirm'&&$ctx['review']){
    if(($_POST['confirm']??'')!=='1')vmFail('confirm','Confirm the venue, period and consequences before saving.');
    vaCommit($ctx);unset($_SESSION['venue_period_forms'][$token]);message(vaText($action==='block'?'Unavailable period recorded.':'Unavailable period cancelled; history retained.'));
    go('venue',vaPeriodReturnParams($ctx['values']));
   }else vmFail('_form','Review the form before confirming. No changes were saved.');
  }
 }catch(VenueFormError $e){http_response_code(422);$errors=$e->fields;if($ctx&&array_intersect(array_keys($errors),['venue_id','start_at','end_at','reason']))$ctx['review']=false;}
 catch(Throwable){http_response_code(503);$errors=['_form'=>'The change could not be saved. Your input is retained; retry review or return to the calendar.'];if($ctx)$ctx['review']=false;}
 if($ctx)$_SESSION['venue_period_forms'][$ctx['token']]=$ctx;
 layoutTop('Venue Management');vaPeriodForm($ctx,$errors);layoutBottom();exit;
}
/** A calendar handoff pre-fills the existing protected review form; it never writes a block. */
function vaCalendarBlockValues(array $in): ?array {
 if(!array_key_exists('period_start',$in)&&!array_key_exists('period_end',$in))return null;
 $id=vmId($in['venue_id']??null);$a=vaDate($in['period_start']??null,true);$b=vaDate($in['period_end']??null,true);
 if(!$id||!$a||!$b)vmFail('_form','Invalid date selection.');
 try{eventApplicationPeriod($a->format('Y-m-d H:i:s'),$b->format('Y-m-d H:i:s'));}
 catch(DomainException $e){vmFail('end_at',$e->getMessage());}
 return ['venue_id'=>(string)$id,'start_at'=>$a->format('Y-m-d\TH:i'),'end_at'=>$b->format('Y-m-d\TH:i'),'reason'=>''];
}
function vaValidateCalendarBlock(array $ctx): void {
 if($ctx['action']!=='block'||empty($ctx['calendar_period']))return;
 $v=$ctx['values'];
 try{eventApplicationPeriod($v['start_at'],$v['end_at']);}
 catch(DomainException $e){vmFail('end_at',$e->getMessage());}
}
function vaPeriodView():void {
 requireRole('admin');
 try{
  $id=isset($_GET['cancel_block'])?vmId($_GET['cancel_block']):0;
  if(isset($_GET['cancel_block'])&&!$id)vmFail('_form','This unavailable period is missing or already cancelled. Refresh the calendar.');
  $values=$id?null:vaCalendarBlockValues($_GET);
  $ctx=vaNewContext($id?'unblock':'block',$id);
  if($values!==null){$ctx['values']=$values;$ctx['calendar_period']=true;$_SESSION['venue_period_forms'][$ctx['token']]=$ctx;}
  vaPeriodForm($ctx);
 }
 catch(VenueFormError $e){http_response_code(422);vaPeriodForm(null,$e->fields);}
 catch(Throwable){http_response_code(503);vaPeriodForm(null,['_form'=>'Availability could not be loaded. Retry or contact the administrator; do not assume the venue is free.']);}
}
function vaPeriodForm(?array $ctx,array $errors=[]):void {
 $venues=[];if($ctx)try{$venues=vaRows();}catch(Throwable){http_response_code(503);$errors['_form']='The change could not be saved. Your input is retained; retry review or return to the calendar.';}
 $cancel=$ctx&&$ctx['action']==='unblock';$review=$ctx&&$ctx['review'];$names=array_column($venues,'name','id');
 echo '<section class="ven-editor va-period-editor" id="va-_form" tabindex="-1"><h2>'.e(vaText($review?($cancel?'Review cancellation':'Review unavailable period'):($cancel?'Cancel unavailable period':'Create unavailable period'))).'</h2>';
 $return=venueUrl('venue',vaPeriodReturnParams($ctx['values']??[]));
 echo '<nav class="ven-actions va-period-actions"><a class="btn btn-outline-secondary" href="'.e($return).'">← '.e(vaText('Recorded unavailable periods')).'</a>';
 if(!empty($ctx['values']['venue_id']))echo '<a class="btn btn-outline-secondary" href="'.e(venueUrl('venue',['venue_id'=>(int)$ctx['values']['venue_id'],'vd_start'=>$ctx['values']['start_at'],'vd_end'=>$ctx['values']['end_at']])).'#va-live-availability">'.e(vaText('Back to venue details')).'</a>';
 echo '</nav>';if($errors)vaError($errors);
 if(!$ctx){echo '</section>';return;}$v=$ctx['values'];
 echo '<p>'.e(vaText($cancel?'Cancellation releases this recorded block only. It does not cancel an event or delete history.':'Complete the required fields, review conflicts, then confirm. Setup and teardown time also count as occupied.')).'</p><p>'.e(vaText('Times are Malaysia time (UTC+08:00).')).'</p>';
 echo '<form method="post" action="'.e(venueUrl('venue',['task'=>'block_form'])).'" data-period-form data-confirm-message="'.e(vaText($cancel?'Confirm cancellation of this unavailable period?':'Confirm creation of this unavailable period?')).'">'.csrfInput().'<input type="hidden" name="action" value="'.$ctx['action'].'"><input type="hidden" name="period_token" value="'.e($ctx['token']).'">';if($ctx['id'])echo '<input type="hidden" name="id" value="'.$ctx['id'].'">';
 $labels=['venue_id'=>'Venue','start_at'=>'From','end_at'=>'To','reason'=>$cancel?'Cancellation reason':'Reason'];
 foreach($labels as $f=>$label){$value=$v[$f];$err=$errors[$f]??null;
  if($review||($cancel&&$f!=='reason')){echo '<div id="va-'.$f.'" tabindex="-1"><strong>'.e(vaText($label)).'</strong><p>'.e($f==='venue_id'?($names[$value]??'#'.$value):str_replace('T',' ',$value)).'</p>';if($err)echo '<p class="text-danger">'.e(vaText($err)).'</p>';echo '</div>';continue;}
  $help=match($f){'venue_id'=>'Choose an active venue with an active parent hall.','start_at'=>'Enter a valid start date and time (2000–2199).','end_at'=>'End must be after start. Adjacent periods may share a boundary.',default=>'Enter a clear reason of 1–255 bytes without control characters.'};
  $attr=' id="va-'.$f.'" name="'.$f.'" required aria-describedby="va-'.$f.'-help'.($err||$f==='reason'?' va-'.$f.'-error':'').'"'.($err?' aria-invalid="true"':'');
  echo '<div class="mb-3"><label for="va-'.$f.'">'.e(vaText($label)).' '.e(vaText('(required)')).'</label>';
  if($f==='venue_id'){echo '<select class="form-select"'.$attr.'><option value="">'.e(vaText('Choose an active venue with an active parent hall.')).'</option>';$shown=false;foreach($venues as $r){if($r['status']!=='active')continue;$selected=(string)$r['id']===$value;if($selected)$shown=true;echo '<option value="'.$r['id'].'"'.($selected?' selected':'').'>'.e($r['name']).'</option>';}if(!$shown&&$value!=='')echo '<option value="'.e($value).'" selected>'.e(vaText('Unavailable selection')).' #'.e($value).'</option>';echo '</select>';}
  else echo '<input class="form-control" type="'.($f==='reason'?'text':'datetime-local').'"'.$attr.($f==='reason'?' maxlength="255" data-required-message="'.e(vaText($cancel?'Cancellation reason is required.':'Reason is required.')).'"':' min="2000-01-01T00:00" max="2199-12-31T23:59" step="60"').' value="'.e($value).'">';
  echo '<small id="va-'.$f.'-help">'.e(vaText($help)).'</small>';if($err||$f==='reason')echo '<p class="text-danger va-field-error" id="va-'.$f.'-error" role="alert"'.($err?'':' hidden').'>'.e($err?vaText($err):'').'</p>';echo '</div>';
 }
 if($cancel)echo '<p><strong>'.e(vaText('Original reason')).':</strong> '.e($ctx['original_reason']).'</p>';
 if($review){echo '<div id="va-confirm" tabindex="-1"><label><input type="checkbox" name="confirm" value="1" required> '.e(vaText('Confirm the venue, period and consequences before saving.')).'</label>';if(isset($errors['confirm']))echo '<p class="text-danger">'.e(vaText($errors['confirm'])).'</p>';echo '</div><button name="step" value="confirm" class="btn btn-primary">'.e(vaText($cancel?'Confirm cancellation':'Confirm and save')).'</button> <button name="step" value="edit" formnovalidate class="btn btn-outline-secondary">'.e(vaText('Back to edit')).'</button>';}
 else echo '<button name="step" value="review" class="btn btn-primary">'.e(vaText($cancel?'Review cancellation':'Review details')).'</button>';
 echo ' <a class="btn btn-outline-secondary" href="'.e($return).'">'.e(vaText('Back without saving')).'</a></form></section><script src="assets/venue-availability.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/venue-availability.js')).'" defer></script>';
}
