<?php
declare(strict_types=1);
require_once __DIR__.'/venue_manage_i18n.php';
function vmText(string $s):string {return vmTranslation($s,function_exists('localeCode')?localeCode():'en')??venueText($s);}
function vmActions():array {return ['create_venue','update_venue','archive_venue','create_layout','update_layout','archive_layout'];}
function vmLayout(string $a):bool {return str_ends_with($a,'_layout');}
function vmArchive(string $a):bool {return str_starts_with($a,'archive_');}
function vmRow(string $a,int $id):?array {return $id?one('SELECT * FROM '.(vmLayout($a)?'venue_layouts':'venues').' WHERE id=?',[$id]):null;}
function vmFingerprint(?array $r):string {return hash('sha256',json_encode($r,JSON_THROW_ON_ERROR));}
function vmId(mixed $v):int {return is_string($v)&&preg_match('/^[1-9][0-9]{0,17}$/D',$v)?(int)$v:0;}
function vmFields(string $a):array {return vmLayout($a)?['venue_id','name','capacity']:['code','name','level_no','capacity','parent_id','facilities'];}
/** Only scalars enter retained form state. No raw exception or request payload is logged. */
function vmValues(string $a,array $post):array {
 $v=[];foreach(vmFields($a) as $f)$v[$f]=is_string($post[$f]??null)?trim(substr($post[$f],0,8000)):'';
 if(!vmLayout($a))$v['code']=strtoupper($v['code']);return $v;
}
function vmValidate(string $a,array $v):array {
 $e=[];$layout=vmLayout($a);
 foreach(vmFields($a) as $f){$s=$v[$f]??'';if(preg_match('//u',$s)!==1||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$s))$e[$f]='Use valid text without control characters.';}
 foreach(['name','facilities'] as $f)if(isset($v[$f])&&strip_tags($v[$f])!==$v[$f])$e[$f]='HTML or scripts are not permitted.';
 if(($v['name']??'')===''||strlen($v['name'])>($layout?120:160))$e['name']=$layout?'Enter a layout name of 1–120 bytes.':'Enter a venue name of 1–160 bytes.';
 if(!preg_match('/^[1-9][0-9]{0,5}$/D',$v['capacity']??'')||(int)$v['capacity']>100000)$e['capacity']='Enter a whole capacity from 1 to 100000.';
 if($layout){if(!vmId($v['venue_id']??null))$e['venue_id']='Choose an active venue.';}
 else{
  if(!preg_match('/^[A-Z0-9_-]{1,32}$/D',$v['code']??''))$e['code']='Use 1–32 letters, digits, underscores or hyphens.';
  if(!preg_match('/^(0|[1-9][0-9]?)$/D',$v['level_no']??'')||(int)$v['level_no']>30)$e['level_no']='Enter a whole floor number from 0 to 30.';
  if(($v['parent_id']??'')!=='0'&&!vmId($v['parent_id']??null))$e['parent_id']='Choose an active parent hall or None.';
  if(strlen($v['facilities']??'')>1000)$e['facilities']='Keep facilities within 1000 bytes.';
 }return $e;
}
final class VenueFormError extends DomainException {
 public function __construct(public array $fields){parent::__construct('Venue form requires correction.');}
}
function vmFail(string $f,string $s):never {throw new VenueFormError([$f=>$s]);}
function vmDependencies(int $id):int {
 $n=0;foreach(['event_sessions'=>'venue_id','events'=>'venue_id','event_applications'=>'preferred_venue_id','venue_blocks'=>'venue_id'] as $table=>$key)$n+=(int)scalar("SELECT COUNT(*) FROM $table WHERE $key=?",[$id]);return $n;
}
/** Called in the short write transaction. Existing rows lock in stable order, serialising
 * rare administrative hierarchy/capacity edits with the existing allocation mutex. */
function vmCheck(array $ctx,array $v,bool $locking=false):?array {
 $a=$ctx['action'];$id=$ctx['id'];$layout=vmLayout($a);$archive=vmArchive($a);
 if($locking)venueAllocationLock();
 $r=vmRow($a,$id);
 if($id&&(!$r||!hash_equals($ctx['base'],vmFingerprint($r))))vmFail('_form','This record changed or is unavailable. Open a fresh form and compare your retained input before trying again.');
 if($r&&$r['status']==='archived')vmFail('_form','This record is archived. Historical records cannot be edited here.');
 if($archive){
  if($layout){$busy=(int)scalar("SELECT COUNT(*) FROM event_sessions WHERE layout_id=? AND status IN ('scheduled','postponed')",[$id]);}
  else{
   $busy=(int)scalar("SELECT COUNT(*) FROM event_sessions WHERE venue_id=? AND status IN ('scheduled','postponed')",[$id]);
   $busy+=(int)scalar("SELECT COUNT(*) FROM events WHERE venue_id=? AND status NOT IN ('completed','cancelled','archived')",[$id]);
   $busy+=(int)scalar("SELECT COUNT(*) FROM event_applications WHERE preferred_venue_id=? AND status IN ('pending','under_review','revision')",[$id]);
   $busy+=(int)scalar("SELECT COUNT(*) FROM venue_blocks WHERE venue_id=? AND status='active' AND end_at>NOW()",[$id]);
   $busy+=(int)scalar("SELECT COUNT(*) FROM venues WHERE parent_id=? AND status<>'archived'",[$id]);
   $busy+=(int)scalar("SELECT COUNT(*) FROM venue_layouts WHERE venue_id=? AND status='active'",[$id]);
  }
  if($busy)vmFail('_form','Resolve active allocations, requests, blocks, layouts or child venues before archiving. No records were removed.');return $r;
 }
 if($layout){
  $venue=(int)$v['venue_id'];if($r&&$venue!==(int)$r['venue_id'])vmFail('venue_id','A saved layout cannot move to another venue. Create a separate layout.');
  $p=one('SELECT * FROM venues WHERE id=?',[$venue]);
  if(!$p||$p['status']!=='active')vmFail('venue_id','Choose an active venue.');
  if((int)$v['capacity']>(int)$p['capacity'])vmFail('capacity','Layout capacity exceeds the physical venue limit. Reduce it or verify the venue configuration first.');
  if($id&&(int)$v['capacity']<(int)scalar('SELECT COALESCE(MAX(capacity),0) FROM event_sessions WHERE layout_id=?',[$id]))vmFail('capacity','Capacity is below a linked session. Review allocations before reducing this limit.');
  if(scalar('SELECT id FROM venue_layouts WHERE venue_id=? AND name=? AND id<>? LIMIT 1',[$venue,$v['name'],$id]))vmFail('name','This layout name already exists for the venue. Choose another name or edit the existing record.');
 }else{
  if(scalar('SELECT id FROM venues WHERE code=? AND id<>? LIMIT 1',[$v['code'],$id]))vmFail('code','This venue code already exists. Choose another code or edit the existing record.');
  $parent=(int)$v['parent_id'];$cap=(int)$v['capacity'];
  if($parent){
   $p=one('SELECT * FROM venues WHERE id=?',[$parent]);
   if($parent===$id||!$p||$p['status']!=='active'||$p['parent_id'])vmFail('parent_id','Select an active top-level hall. Self-parenting, cycles and nested subdivisions are not supported.');
   if($cap>(int)$p['capacity'])vmFail('capacity','A subdivision cannot exceed its parent hall capacity.');
   if($id&&(int)scalar('SELECT COUNT(*) FROM venues WHERE parent_id=?',[$id]))vmFail('parent_id','A hall with subdivisions cannot become a subdivision.');
  }
  if($id){
   if($parent!==(int)($r['parent_id']??0)&&vmDependencies($id))vmFail('parent_id','This venue has allocation history. Keep its parent unchanged and contact the allocation owner.');
   $limit=max((int)scalar("SELECT COALESCE(MAX(capacity),0) FROM event_sessions WHERE venue_id=? AND status IN ('scheduled','postponed')",[$id]),(int)scalar("SELECT COALESCE(MAX(capacity),0) FROM venue_layouts WHERE venue_id=? AND status='active'",[$id]),(int)scalar('SELECT COALESCE(MAX(capacity),0) FROM venues WHERE parent_id=?',[$id]),(int)scalar("SELECT COALESCE(MAX(expected_attendance),0) FROM event_applications WHERE preferred_venue_id=? AND status IN ('pending','under_review','revision')",[$id]));
   if($cap<$limit)vmFail('capacity','Capacity is below a child venue, active layout, session or pending request. Review these dependencies before reducing it.');
  }
 }return $r;
}
function vmCommit(array $ctx,array $v):int {
 return tx(function()use($ctx,$v){
  vmCheck($ctx,$v,true);$a=$ctx['action'];$id=$ctx['id'];$table=vmLayout($a)?'venue_layouts':'venues';
  if(vmArchive($a))q("UPDATE $table SET status='archived' WHERE id=?",[$id]);
  elseif(vmLayout($a)){
   if($id)q('UPDATE venue_layouts SET name=?,capacity=? WHERE id=?',[$v['name'],(int)$v['capacity'],$id]);
   else {q('INSERT INTO venue_layouts(venue_id,name,capacity) VALUES(?,?,?)',[(int)$v['venue_id'],$v['name'],(int)$v['capacity']]);$id=(int)db()->lastInsertId();}
  }else{
   $args=[$v['code'],$v['name'],(int)$v['level_no'],(int)$v['capacity'],(int)$v['parent_id']?:null,$v['facilities']];
   if($id)q('UPDATE venues SET code=?,name=?,level_no=?,capacity=?,parent_id=?,facilities=? WHERE id=?',[...$args,$id]);
   else {q('INSERT INTO venues(code,name,level_no,capacity,parent_id,facilities) VALUES(?,?,?,?,?,?)',$args);$id=(int)db()->lastInsertId();}
  }
  audit($a,$table,$id,vmArchive($a)?'Archived; historical record retained.':'Reviewed venue management form.');return $id;
 });
}
function vmNewContext(string $a,int $id=0):array {
 $r=vmRow($a,$id);if($id&&!$r)throw new VenueFormError(['_form'=>'This record was not found. Return to the directory and choose another record.']);
 $v=$r??(vmLayout($a)?['venue_id'=>'','name'=>'','capacity'=>'']:['code'=>'','name'=>'','level_no'=>'2','capacity'=>'','parent_id'=>'0','facilities'=>'']);
 if(!$r&&!vmLayout($a)&&isset($_GET['prefill'],$_GET['floor'])&&is_string($_GET['prefill'])&&is_string($_GET['floor'])&&siccRoomAtFloor($_GET['prefill'],(int)$_GET['floor'])){$v['name']=$_GET['prefill'];$v['level_no']=$_GET['floor'];$v['code']=siccProposedCode($v['name'],(int)$v['level_no']);}
 $v['parent_id']=$v['parent_id']??'0';foreach($v as &$x)$x=(string)($x??'');unset($x);
 $token=bin2hex(random_bytes(24));$ctx=['action'=>$a,'id'=>$id,'base'=>vmFingerprint($r),'values'=>$v,'review'=>false,'expires'=>time()+1800,'token'=>$token];
 foreach($_SESSION['venue_forms']??[] as $key=>$old)if($old['expires']<time())unset($_SESSION['venue_forms'][$key]);
 if(count($_SESSION['venue_forms']??[])>=12)array_shift($_SESSION['venue_forms']);
 $_SESSION['venue_forms'][$token]=$ctx;return $ctx;
}
function vmHandle(string $a):never {
 requireRole('admin');$ctx=null;$errors=[];
 try{
  $token=is_string($_POST['venue_token']??null)?$_POST['venue_token']:'';
  // Legacy archive POST links initiate review only; they never perform deletion.
  if(vmArchive($a)&&$token===''&&!isset($_POST['step'])){
   $id=vmId($_POST['id']??null);if(!$id)vmFail('_form','This record was not found. Return to the directory and choose another record.');
   $ctx=vmNewContext($a,$id);$ctx['review']=true;vmCheck($ctx,[]);
  }else{
   $ctx=$_SESSION['venue_forms'][$token]??null;
   if(!$ctx||$ctx['expires']<time()||$ctx['action']!==$a||($ctx['id']&&(string)$ctx['id']!==($_POST['id']??''))){$ctx=null;vmFail('_form','This form expired or was already submitted. Check the directory before opening a fresh form.');}
   $step=is_string($_POST['step']??null)?$_POST['step']:'';
   if($step==='edit')$ctx['review']=false;
   elseif($step==='review'){
    $ctx['review']=false;$ctx['values']=vmValues($a,$_POST);
    $errors=vmValidate($a,$ctx['values']);if($errors)throw new VenueFormError($errors);
    vmCheck($ctx,$ctx['values']);$ctx['review']=true;
   }elseif($step==='confirm'&&$ctx['review']){
    if(($_POST['confirm']??'')!=='1')vmFail('confirm','Confirm that you reviewed these details before saving.');
    vmCommit($ctx,$ctx['values']);unset($_SESSION['venue_forms'][$token]);
    message(vmText(vmArchive($a)?'Record archived. Historical records were retained.':'Venue change saved.'));
    go('venue',['task'=>vmLayout($a)?'layouts':'list']);
   }else vmFail('_form','Review the form before confirming. No changes were saved.');
  }
 }catch(VenueFormError $e){$errors=$e->fields;http_response_code(422);}
 catch(PDOException $e){$duplicate=($e->errorInfo[1]??0)===1062;$errors=[$duplicate?(vmLayout($a)?'name':'code'):'_form'=>$duplicate?'A matching record already exists. Check the directory or choose a different code or name.':'The change could not be saved. Your input is retained; retry review or return to the directory.'];if($ctx)$ctx['review']=false;http_response_code($duplicate?409:503);}
 catch(Throwable){$errors=['_form'=>'The change could not be saved. Your input is retained; retry review or return to the directory.'];http_response_code(503);}
 if($ctx)$_SESSION['venue_forms'][$ctx['token']]=$ctx;
 layoutTop('Venue Management');vmForm($ctx,$errors);layoutBottom();exit;
}
function vmLabels():array {return ['code'=>'Space code','name'=>'Name','level_no'=>'Floor level','capacity'=>'Capacity','parent_id'=>'Parent venue','facilities'=>'Facilities','venue_id'=>'Venue'];}
function vmForm(?array $ctx,array $errors=[]):void {
 $options=[];
 if($ctx){try{$options=all("SELECT id,name,capacity,parent_id,status FROM venues WHERE status='active' ORDER BY name,id");}
 catch(Throwable){http_response_code(503);$errors['_form']='The change could not be saved. Your input is retained; retry review or return to the directory.';}}
 echo '<section class="ven-editor" id="ven-_form" tabindex="-1"><h2>'.e(vmText($ctx&&vmArchive($ctx['action'])?'Archive record':($ctx&&$ctx['review']?'Review and confirm':'Venue and layout details'))).'</h2>';
 if($errors){echo '<div class="alert alert-danger" role="alert" tabindex="-1" id="ven-errors"><strong>'.e(vmText('Check the highlighted fields. Your valid input has been retained.')).'</strong><ul>';foreach($errors as $f=>$msg)echo '<li><a href="#ven-'.e($f).'">'.e(vmText($msg)).'</a></li>';echo '</ul></div>';}
 if(!$ctx){echo '<a href="'.e(venueUrl('venue')).'">'.e(vmText('Back to venue directory')).'</a></section>';return;}
 $a=$ctx['action'];$v=$ctx['values'];$archive=vmArchive($a);$review=$ctx['review'];$layout=vmLayout($a);
 echo '<p>'.e(vmText($archive?'Archiving preserves this record and its history. Permanent deletion is not available here.':'Complete required fields, review the details, then confirm. Nothing is saved until confirmation.')).'</p><p class="ven-note">'.e(vmText(venueCapacityNote())).'</p>';
 echo '<form method="post" action="'.e(venueUrl('venue',['task'=>$layout?'layout_form':'create'])).'" data-venue-form>'.csrfInput().'<input type="hidden" name="action" value="'.e($a).'"><input type="hidden" name="venue_token" value="'.e($ctx['token']).'">';
 if($ctx['id'])echo '<input type="hidden" name="id" value="'.$ctx['id'].'">';
 $names=array_column($options,'name','id');$labels=vmLabels();
 if($review||$archive){
  echo '<dl class="ven-facts">';foreach(vmFields($a) as $f){$value=$v[$f]??'';if(in_array($f,['parent_id','venue_id'],true))$value=$names[$value]??($value==='0'?vmText('None'):$value);echo '<div id="ven-'.$f.'" tabindex="-1"><dt>'.e(vmText($labels[$f])).'</dt><dd>'.nl2br(e($value)).(isset($errors[$f])?'<p class="text-danger">'.e(vmText($errors[$f])).'</p>':'').'</dd></div>';}echo '</dl>';
  echo '<div id="ven-confirm"><label><input type="checkbox" name="confirm" value="1" required aria-describedby="ven-confirm-help"> '.e(vmText('I have reviewed these details and confirm this change.')).'</label><p id="ven-confirm-help">'.e(vmText('Confirm only after checking the operational capacity and existing allocations.')).'</p>';
  if(isset($errors['confirm']))echo '<p class="text-danger">'.e(vmText($errors['confirm'])).'</p>';echo '</div><button name="step" value="confirm" class="btn btn-primary">'.e(vmText($archive?'Confirm archive':'Confirm and save')).'</button> ';
  if(!$archive)echo '<button name="step" value="edit" formnovalidate class="btn btn-outline-secondary">'.e(vmText('Back to edit')).'</button> ';
 }else{
  echo '<div class="ven-form-grid">';foreach(vmFields($a) as $f){$value=$v[$f]??'';$optional=in_array($f,['facilities','parent_id'],true);$error=$errors[$f]??null;$attr=' id="ven-'.$f.'" name="'.$f.'"'.(!$optional?' required':'').' aria-describedby="ven-'.$f.'-help'.($error?' ven-'.$f.'-error':'').'"'.($error?' aria-invalid="true"':'');
   echo '<div><label for="ven-'.$f.'">'.e(vmText($labels[$f])).' '.e(vmText($optional?'(optional)':'(required)')).'</label>';
   if(in_array($f,['parent_id','venue_id'],true)){
    echo '<select class="form-select"'.$attr.'><option value="'.($f==='parent_id'?'0':'').'">'.e(vmText($f==='parent_id'?'None':'Choose an active venue.')).'</option>';
    $shown=false;foreach($options as $o){if($f==='parent_id'&&($o['parent_id']||(int)$o['id']===$ctx['id']))continue;$selected=(string)$o['id']===$value;if($selected)$shown=true;echo '<option value="'.$o['id'].'"'.($selected?' selected':'').'>'.e($o['name']).' ('.(int)$o['capacity'].')</option>';}
    if(!$shown&&$value!==''&&$value!=='0')echo '<option value="'.e($value).'" selected>'.e(vmText('Unavailable selection')).' #'.e($value).'</option>';echo '</select>';
   }elseif($f==='facilities')echo '<textarea class="form-control"'.$attr.' maxlength="1000" rows="4">'.e($value).'</textarea>';
   else { $numeric=in_array($f,['capacity','level_no'],true);$extra=$numeric?' min="'.($f==='capacity'?1:0).'" max="'.($f==='capacity'?100000:30).'" step="1"':(' maxlength="'.($f==='code'?32:($layout?120:160)).'"');if($f==='code')$extra.=' pattern="[A-Za-z0-9_\-]+"';echo '<input class="form-control" type="'.($numeric?'number':'text').'"'.$attr.$extra.' value="'.e($value).'">';}
   $help=match($f){'code'=>'Use 1–32 letters, digits, underscores or hyphens.','capacity'=>'Enter a whole capacity from 1 to 100000.','level_no'=>'Enter a whole floor number from 0 to 30.','parent_id'=>'Select an active top-level hall. Self-parenting, cycles and nested subdivisions are not supported.','venue_id'=>'Choose an active venue.','facilities'=>'Keep facilities within 1000 bytes.',default=>$layout?'Enter a layout name of 1–120 bytes.':'Enter a venue name of 1–160 bytes.'};
   echo '<small id="ven-'.$f.'-help">'.e(vmText($help)).'</small>';if($error)echo '<p class="text-danger" id="ven-'.$f.'-error">'.e(vmText($error)).'</p>';echo '</div>';
  }echo '</div><button name="step" value="review" class="btn btn-primary">'.e(vmText('Review details')).'</button> ';
 }
 echo '<a class="btn btn-outline-secondary" href="'.e(venueUrl('venue',['task'=>$layout?'layouts':'list'])).'">'.e(vmText('Cancel')).'</a></form><script src="assets/venue-manage.js" defer></script></section>';
}
function vmView():void {
 requireRole('admin');try{
  $layout=adminTaskCurrent('venue')==='layout_form';$key=$layout?'edit_layout':'edit';$id=isset($_GET[$key])?vmId($_GET[$key]):0;
  if(isset($_GET[$key])&&!$id)vmFail('_form','This record was not found. Return to the directory and choose another record.');
  $a=($id?'update_':'create_').($layout?'layout':'venue');$ctx=vmNewContext($a,$id);vmForm($ctx);
 }catch(VenueFormError $e){http_response_code(422);vmForm(null,$e->fields);}
 catch(Throwable){http_response_code(503);vmForm(null,['_form'=>'The change could not be saved. Your input is retained; retry review or return to the directory.']);}
}
function vmLayoutsView():void {
 $rows=all('SELECT l.*,v.name venue_name FROM venue_layouts l JOIN venues v ON v.id=l.venue_id ORDER BY l.id DESC');
 echo '<h2>'.e(vmText('Saved venue layouts')).'</h2><p>'.e(vmText(venueCapacityNote())).'</p>';
 if(!$rows)echo '<p role="status">'.e(vmText('No layouts yet. Create a layout after verifying the venue capacity.')).'</p>';
 echo '<div class="ven-table-wrap" role="region" tabindex="0" aria-label="'.e(vmText('Saved venue layouts')).'"><table class="table"><thead><tr>';foreach(['Venue','Name','Capacity','Record status','Action'] as $s)echo '<th scope="col">'.e(vmText($s)).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $r){echo '<tr><th scope="row">'.e($r['venue_name']).'</th><td>'.e($r['name']).'</td><td>'.(int)$r['capacity'].'</td><td>'.e(vmText(ucfirst($r['status']))).'</td><td>';if(isAdmin()&&$r['status']!=='archived')echo '<a href="'.e(venueUrl('venue',['edit_layout'=>$r['id']])).'">'.e(vmText('Edit')).'</a> '.postButton('archive_layout',vmText('Archive'),'btn btn-outline-danger',['id'=>$r['id']]);echo '</td></tr>';}
 echo '</tbody></table></div>';
}
