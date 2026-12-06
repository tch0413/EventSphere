<?php
declare(strict_types=1);
require_once __DIR__.'/demo_email_policy.php';
function uamP02PermissionText(array $values): string {return implode(', ',array_map(fn($p)=>tr(is_string($p)?(uamPermissions()[$p]??'Unknown permission'):'Unknown permission'),$values));}
function uamP02Values(array $defaults=[]): array {
 if(($_SERVER['REQUEST_METHOD']??'GET')!=='POST')return $defaults;
 $safe=uamSafeValues($_POST);
 foreach(['id','event_id','staff_category_id','role','status'] as $key)if(isset($_POST[$key])&&is_scalar($_POST[$key]))$safe[$key]=(string)$_POST[$key];
 foreach(['permissions','interests'] as $key)if(is_array($_POST[$key]??null))$safe[$key]=array_values(array_filter($_POST[$key],fn($v)=>is_string($v)&&in_array($v,$key==='permissions'?array_keys(uamPermissions()):uamInterests(),true)));
 return $safe;
}
function uamP02Hidden(string $key,mixed $value): void {echo '<input type="hidden" name="'.e($key).'" value="'.e($value).'">';}
function uamP02Check(string $key,string $label,bool $required=true): void {
 $action=$GLOBALS['uam_current_form'];$id='uam-'.$action.'-'.$key;$error=uamFieldError($action,$key);
 echo '<label class="form-check my-3" for="'.$id.'"><input class="form-check-input" type="checkbox" id="'.$id.'" name="'.e($key).'" value="1"'.($required?' required':'').' aria-describedby="'.$id.'-error"'.($error?' aria-invalid="true"':'').'> '.e(tr($label)).' '.e(tr($required?'Required':'Optional')).'</label><div class="uam-field-error" id="'.$id.'-error">'.e(tr($error??'')).'</div>';
}
function uamP02Select(string $key,string $label,array $options,mixed $value='',bool $required=true): void {
 $id='uam-'.$GLOBALS['uam_current_form'].'-'.$key;$err=uamFieldError($GLOBALS['uam_current_form'],$key);
 echo '<div class="mb-3"><label class="form-label" for="'.$id.'">'.e(tr($label)).' '.e(tr($required?'Required':'Optional')).'</label><select class="form-select" name="'.e($key).'" id="'.$id.'"'.($required?' required':'').' aria-describedby="'.$id.'-error"'.($err?' aria-invalid="true"':'').'>';
 if($required)echo '<option value="">'.e(tr('Select deliberately')).'</option>';
 foreach($options as $k=>$text)echo '<option value="'.e($k).'"'.((string)$value===(string)$k?' selected':'').'>'.e(tr($text)).'</option>';
 echo '</select><div class="uam-field-error" id="'.$id.'-error">'.e(tr($err??'')).'</div></div>';
}
function uamP02PreferenceFields(array $values): void {
 foreach(['age_band'=>uamAgeBands(),'gender'=>uamGenders(),'occupation'=>uamOccupations()] as $key=>$options)uamP02Select($key,uamLabel($key),$options,$values[$key]??'',false);
 uamInput('region','text',64,'Search, select or enter your region. You may leave it blank.',false);
 echo '<fieldset id="uam-research_profile-interests" tabindex="-1"><legend>'.e(tr('Event interests (optional)')).'</legend>';
 foreach(uamInterests() as $interest)echo '<label class="form-check"><input class="form-check-input" type="checkbox" name="interests[]" value="'.e($interest).'"'.(in_array($interest,$values['interests']??[],true)?' checked':'').'> '.e(tr($interest)).'</label>';
 echo '<div class="uam-field-error">'.e(tr(uamFieldError('research_profile','interests')??'')).'</div></fieldset>';
 echo '<label class="form-check my-3" for="uam-research_profile-analytics_consent"><input type="checkbox" class="form-check-input" id="uam-research_profile-analytics_consent" name="analytics_consent" value="1"'.(!empty($values['analytics_consent'])?' checked':'').' aria-describedby="uam-research_profile-analytics_consent-error uam-research_profile-analytics_consent-age-note"> '.e(tr('I agree to optional aggregated event-interest analysis. I can withdraw consent in My Account.')).'</label><div class="uam-field-error" id="uam-research_profile-analytics_consent-error">'.e(tr(uamFieldError('research_profile','analytics_consent')??'')).'</div>';
 uamAnalyticsAgeNote('uam-research_profile-analytics_consent');
 uamP02Check('confirmed','Confirm withdrawal if analytics consent is unchecked.',false);
}
function uamP02Account(): void {
 $u=requireLogin();
 if(!emailActionAllowed($u)){panel('Verify your email');echo '<p>'.e(tr('Check your email. Replacement links expire after one hour; wait ten minutes between requests.')).'</p>';uamFormOpen('verification_resend');uamFormClose('Resend verification email','logout');endPanel();}
 if((int)$u['force_password_change']===1){uamPasswordChangeForm($u);return;}
 $tabs=['profile'=>'Personal details','security'=>'Password & security','email'=>'Change email'];if(in_array('customer',$u['roles'],true))$tabs['preferences']='Optional preferences';if(!in_array('admin',$u['roles'],true))$tabs['privacy']='Close account';
 $tab=$_GET['tab']??'profile';if(!is_string($tab)||!isset($tabs[$tab]))uamP02Fail('_form','Choose an available account section.');
 echo '<nav class="nav nav-pills gap-2 mb-4" aria-label="'.e(tr('Account sections')).'">';foreach($tabs as $key=>$label)echo '<a class="nav-link'.($key===$tab?' active':'').'" href="'.e(url('account',['tab'=>$key])).'"'.($key===$tab?' aria-current="page"':'').'>'.e(tr($label)).'</a>';echo '</nav>';
 if($tab==='security'){uamPasswordChangeForm($u);return;}
 $action=match($tab){'email'=>'email','preferences'=>'research_profile','privacy'=>'delete_self',default=>'profile'};
 $values=$u;
 if($tab==='preferences'){$values=one('SELECT age_band,gender,region,occupation,interests_json,analytics_consent FROM customer_research_profiles WHERE user_id=?',[$u['id']])??[];$values['interests']=json_decode($values['interests_json']??'[]',true)??[];}
 $GLOBALS['uam_values']=uamP02Values($values);panel($tabs[$tab]);uamFormOpen($action);
 if($tab==='profile'){uamInput('full_name','text',160,'Enter your name, up to 160 characters.');uamInput('phone','tel',20,'Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.');}
 if($tab==='email'){echo '<p>'.e(tr('Current email')).': <strong>'.e($u['email']).'</strong></p><p>'.e(tr(demoEmailMode()?'Your sign-in email will change immediately.':'The current address stays active until the new address is verified. Earlier change links will be replaced.')).'</p>';uamInput('new_email','email',255,'Enter a complete email address, such as name@example.com.');uamP02Check('confirmed',demoEmailMode()?'Confirm the new email.':'Confirm the new email and verification request.');}
 if($tab==='preferences'){echo '<p>'.e(tr('Preferences are optional. They are saved only with your consent.')).'</p>';uamP02PreferenceFields($GLOBALS['uam_values']);}
 if($tab==='privacy'){echo '<p>'.e(tr('Closure disables access and anonymises your name, email and phone. It is not permanent deletion.')).'</p><p>'.e(tr('Bookings, finance, tickets, audit records and other related information may remain. Pending booking holds must be resolved first.')).'</p>';uamP02Check('confirmed','I understand the closure consequences and want to close my account.');}
 if(!demoSkipRoutinePassword($action))uamInput('current_password','password',256,'Enter your existing password.');uamFormClose($tab==='privacy'?'Close account':($tab==='email'?(demoEmailMode()?'Change email':'Request email change'):'Save changes'),'account');endPanel();unset($GLOBALS['uam_values']);
}
function uamP02PageLinks(string $key,int $page,int $pages,array $params): void {
 echo '<nav class="d-flex flex-wrap gap-3 my-3" aria-label="'.e(tr('Pagination')).'">';
 if($page>1)echo '<a href="'.e(url('uam',array_replace($params,[$key=>$page-1]))).'">'.e(tr('Previous')).'</a>';
 echo '<span>'.e(tr('Page')).' '.$page.' / '.$pages.'</span>';
 if($page<$pages)echo '<a href="'.e(url('uam',array_replace($params,[$key=>$page+1]))).'">'.e(tr('Next')).'</a>';echo '</nav>';
}
function uamP02UserResults(string $task='list'): void {
 $filter=uamP02Query($_GET);$where=[];$params=[];
 if($filter['search']!==''){$where[]='(u.full_name LIKE ? OR u.email LIKE ? OR u.staff_id LIKE ?)';$like='%'.$filter['search'].'%';array_push($params,$like,$like,$like);}
 if($filter['role']!==''){$where[]='EXISTS (SELECT 1 FROM user_roles f WHERE f.user_id=u.id AND f.role=?)';$params[]=$filter['role'];}
 if($filter['status']!==''){$where[]='u.status=?';$params[]=$filter['status'];}
 if($filter['category_id']){$where[]='u.staff_category_id=?';$params[]=$filter['category_id'];}
 if(in_array($task,['roles','assign','reset'],true))$where[]="u.status='active'";
 if($task==='reset'){$where[]="EXISTS (SELECT 1 FROM user_roles f WHERE f.user_id=u.id AND f.role='staff')";$where[]="NOT EXISTS (SELECT 1 FROM user_roles f WHERE f.user_id=u.id AND f.role='admin')";}
 $clause=$where?' WHERE '.implode(' AND ',$where):'';$total=(int)scalar('SELECT COUNT(*) FROM users u'.$clause,$params);$pages=max(1,(int)ceil($total/25));$page=min($filter['user_page'],$pages);$offset=($page-1)*25;
 $users=all('SELECT u.id,u.full_name,u.email,u.staff_id,u.status,(SELECT GROUP_CONCAT(r.role ORDER BY r.role) FROM user_roles r WHERE r.user_id=u.id) roles FROM users u'.$clause.' ORDER BY u.id DESC LIMIT 25 OFFSET '.$offset,$params);
 echo '<form method="get" class="row g-2 mb-3">';uamP02Hidden('page','uam');uamP02Hidden('task',$task);
 echo '<div class="col-md-5"><label for="uam-search">'.e(tr('Search user, email or staff ID')).'</label><input class="form-control" id="uam-search" name="search" maxlength="80" value="'.e($filter['search']).'"></div>';
 foreach(['role'=>[''=>'All roles','admin'=>'Administrator','organiser'=>'Organiser','staff'=>'Staff','customer'=>'Customer'],'status'=>[''=>'All statuses','active'=>'Active','inactive'=>'Inactive','anonymized'=>'Anonymized']] as $key=>$options){echo '<div class="col-md-3"><label for="uam-'.$key.'">'.e(tr(ucfirst($key))).'</label><select class="form-select" id="uam-'.$key.'" name="'.$key.'">';foreach($options as $v=>$label)echo '<option value="'.e($v).'"'.($filter[$key]===$v?' selected':'').'>'.e(tr($label)).'</option>';echo '</select></div>';}
 if($filter['category_id'])uamP02Hidden('category_id',$filter['category_id']);echo '<div><button class="btn btn-primary">'.e(tr('Filter users')).'</button> <a class="btn btn-outline-secondary" href="'.e(url('uam',['task'=>$task])).'">'.e(tr('Reset filters')).'</a></div></form><p>'.e(tr('Matching accounts')).': '.$total.' · '.e(tr('Showing')).' '.count($users).'</p>';
 if(!$users)echo '<p class="alert alert-info">'.e(tr('No matching accounts. Change or reset the filters.')).'</p>';
 tbl(['ID','Name','Email / Staff ID','Roles','Status','Action'],array_map(fn($u)=>[e($u['id']),e($u['full_name']),e($u['email']).'<br>'.e($u['staff_id']),e($u['roles']),b($u['status']),'<a class="btn btn-sm btn-outline-primary" href="'.e(url('uam',['task'=>$task,'selected_user'=>$u['id']])).'">'.e(tr($task==='list'?'View details':'Select')).'</a>'],$users));
 uamP02PageLinks('user_page',$page,$pages,array_filter(['task'=>$task,'search'=>$filter['search'],'role'=>$filter['role'],'status'=>$filter['status'],'category_id'=>$filter['category_id']],fn($v)=>$v!==null));
}
function uamP02Identity(array $u,string $action=''): void {echo '<div class="alert alert-light border"'.($action?' id="uam-'.e($action).'-id" tabindex="-1"':'').'><strong>'.e($u['full_name']).'</strong> · '.e($u['email']).'<br>'.e(tr('Status')).': '.e(tr(ucfirst($u['status']))).' · '.e(tr('Roles')).': '.e(implode(', ',array_map(fn($r)=>tr(ucfirst($r)),$u['roles']))).'</div>';}
function uamP02EventResults(int $userId): void {
 $errors=[];$search=uamScalar($_GET,'event_search',80,false,$errors);if($errors)throw new UamFormError($errors);$wanted=uamP02Id($_GET,'event_page',true)??1;
 $where=$search!==''?' WHERE title LIKE ?':'';$params=$search!==''?['%'.$search.'%']:[];$total=(int)scalar('SELECT COUNT(*) FROM events'.$where,$params);$pages=max(1,(int)ceil($total/25));$page=min($wanted,$pages);
 echo '<form method="get">';foreach(['page'=>'uam','task'=>'assign','selected_user'=>$userId] as $k=>$v)uamP02Hidden($k,$v);echo '<label for="uam-event-search">'.e(tr('Search events')).'</label><input class="form-control" id="uam-event-search" name="event_search" maxlength="80" value="'.e($search).'"><button class="btn btn-primary my-2">'.e(tr('Search')).'</button></form><p>'.e(tr('Matching events')).': '.$total.'</p>';
 $rows=all('SELECT id,title,status FROM events'.$where.' ORDER BY id DESC LIMIT 25 OFFSET '.(($page-1)*25),$params);
 tbl(['Event','Status','Action'],array_map(fn($r)=>[e($r['title']),e($r['status']),'<a href="'.e(url('uam',['task'=>'assign','selected_user'=>$userId,'selected_event'=>$r['id']])).'">'.e(tr('Select')).'</a>'],$rows));uamP02PageLinks('event_page',$page,$pages,['task'=>'assign','selected_user'=>$userId,'event_search'=>$search]);
}
function uamP02Assignments(): void {
 $filter=uamP02Query($_GET);$where=$filter['search']!==''?' WHERE (u.full_name LIKE ? OR u.email LIKE ? OR e.title LIKE ?)':'';$p=$where?array_fill(0,3,'%'.$filter['search'].'%'):[];
 $join=' FROM event_organisers eo JOIN users u ON u.id=eo.user_id JOIN events e ON e.id=eo.event_id';$total=(int)scalar('SELECT COUNT(*)'.$join.$where,$p);$pages=max(1,(int)ceil($total/25));$page=min($filter['user_page'],$pages);
 echo '<form method="get">';uamP02Hidden('page','uam');uamP02Hidden('task','revoke');echo '<label for="assignment-search">'.e(tr('Search assignments')).'</label><input id="assignment-search" class="form-control" name="search" maxlength="80" value="'.e($filter['search']).'"><button class="btn btn-primary my-2">'.e(tr('Search')).'</button></form><p>'.e(tr('Existing assignments')).': '.$total.'</p>';
 $rows=all('SELECT eo.user_id,eo.event_id,u.full_name,e.title'.$join.$where.' ORDER BY eo.event_id,eo.user_id LIMIT 25 OFFSET '.(($page-1)*25),$p);
 tbl(['Name','Event','Action'],array_map(fn($r)=>[e($r['full_name']),e($r['title']),'<a href="'.e(url('uam',['task'=>'revoke','selected_user'=>$r['user_id'],'selected_event'=>$r['event_id']])).'">'.e(tr('Review revocation')).'</a>'],$rows));uamP02PageLinks('user_page',$page,$pages,['task'=>'revoke','search'=>$filter['search']]);
}
function uamP02AdminAction(string $task,int $id): void {
 $u=uamP02Target($id);$action=match($task){'roles'=>'role_add','assign'=>'assign_organiser','revoke'=>'revoke_organiser','reset'=>'staff_reset',default=>'user_status'};uamP02Identity($u,$action);
 $in=['id'=>$id];$event=null;
 if($task==='list'){
  echo '<p>'.e(tr('Phone')).': '.e($u['phone']).' · '.e(tr('Staff ID')).': '.e($u['staff_id']??'—').'</p>';
  if($u['status']==='active'){foreach(['roles'=>'Assign account roles','assign'=>'Assign event organisers'] as $t=>$label)echo '<a class="btn btn-outline-primary me-2" href="'.e(url('uam',['task'=>$t,'selected_user'=>$id])).'">'.e(tr($label)).'</a>';}
  if(!in_array($u['status'],['active','inactive'],true)||(int)user()['id']===$id){echo '<p>'.e(tr('No lifecycle action is available for this account.')).'</p>';return;}
  $in['status']=$u['status']==='active'?'inactive':'active';echo '<p id="uam-user_status-status" tabindex="-1">'.e(tr('Proposed status')).': <strong>'.e(tr(ucfirst($in['status']))).'</strong></p>';echo '<p>'.e(tr('Changing status revokes sessions and outstanding authentication challenges.')).'</p>';
 }
 if(in_array($task,['roles','assign','reset'],true)&&$u['status']!=='active')uamP02Fail('id','Select an active account.');
 if($task==='roles'){
  $role=$_GET['selected_role']??'';
  if(!is_string($role)||!in_array($role,['','customer','organiser'],true))uamP02Fail('role','Choose Customer or Organiser.');
  if($role===''){echo '<form method="get">';foreach(['page'=>'uam','task'=>'roles','selected_user'=>$id] as $k=>$v)uamP02Hidden($k,$v);echo '<label for="uam-role-choice">'.e(tr('Proposed role')).'</label><select required class="form-select" id="uam-role-choice" name="selected_role"><option value="">'.e(tr('Select deliberately')).'</option><option value="customer">'.e(tr('Customer')).'</option><option value="organiser">'.e(tr('Organiser')).'</option></select><button class="btn btn-primary my-2">'.e(tr('Review')).'</button></form>';return;}
  $in['role']=$role;echo '<p id="uam-role_add-role" tabindex="-1">'.e(tr('Proposed role')).': <strong>'.e(tr(ucfirst($role))).'</strong>. '.e(tr('New roles revoke the current session and require signing in again.')).'</p>';
 }
 if(in_array($task,['assign','revoke'],true)){
  $eid=uamP02Id($_GET,'selected_event',true);if(!$eid){if($task==='assign')uamP02EventResults($id);else uamP02Assignments();return;}
  $event=one('SELECT * FROM events WHERE id=?',[$eid]);if(!$event)uamP02Fail('event_id','Select an existing event.');$in['event_id']=$eid;
  if($task==='revoke'&&!one('SELECT user_id FROM event_organisers WHERE event_id=? AND user_id=?',[$eid,$id]))uamP02Fail('id','This organiser assignment no longer exists. Select an existing assignment.');
  echo '<div id="uam-'.e($action).'-event_id" tabindex="-1"><strong>'.e(tr('Event')).': '.e($event['title']).'</strong> · '.e($event['status']).'</div><p>'.e(tr($task==='assign'?'This explicitly grants Organiser role if missing and access to this event.':'Only this event assignment is removed. Published events must keep an organiser.')).'</p>';
 }
 if($task==='reset'){
  if(!in_array('staff',$u['roles'],true)||in_array('admin',$u['roles'],true)||$id===(int)user()['id'])uamP02Fail('id','Select an active staff account without Administrator access.');
  echo '<p>'.e(tr('Verify staff identity through the existing authorised procedure before continuing. Reset revokes sessions and requires a new first-login password change.')).'</p>';
 }
 uamFormOpen($action,false,['review'=>uamP02Fingerprint(uamP02TargetState($action,$in,$u,$event))]);foreach($in as $k=>$v)uamP02Hidden($k,$v);
 if($task==='reset')uamP02Check('identity_checked','I completed the authorised staff identity check.');
 uamP02Check('confirmed','I reviewed the selected identity, change and consequences.');uamFormClose('Confirm change','uam');
}
function uamP02StaffCreate(): void {
 $cats=all('SELECT * FROM staff_categories WHERE active=1 ORDER BY name,id');$options=[];$context=[];
 foreach($cats as $cat){$perms=json_decode($cat['permissions_json'],true)??[];$options[$cat['id']]=$cat['name'].' — '.implode(', ',array_map(fn($p)=>tr(uamPermissions()[$p]??'Unknown permission'),$perms));$context[(string)$cat['id']]=uamP02Fingerprint([$cat['name'],$cat['permissions_json'],(int)$cat['active']]);}
 if(!$cats){echo '<p>'.e(tr('Create an active staff category before provisioning staff.')).'</p><a href="'.e(url('uam',['task'=>'permissions'])).'">'.e(tr('Staff permissions')).'</a>';return;}
 $GLOBALS['uam_values']=uamP02Values();panel('Create staff account');uamFormOpen('staff_create',true,['categories'=>$context]);echo '<p data-uam-step-status aria-live="polite"></p><fieldset data-uam-step><legend>'.e(tr('Personal and contact information')).'</legend>';
 uamInput('full_name','text',160,'Enter your name, up to 160 characters.');uamInput('email','email',255,'Enter a complete email address, such as name@example.com.');uamInput('phone','tel',20,'Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.');echo '</fieldset><fieldset data-uam-step><legend>'.e(tr('Staff category and permission review')).'</legend>';
 uamP02Select('staff_category_id','Staff category',$options,$GLOBALS['uam_values']['staff_category_id']??'');echo '<p>'.e(tr('Permissions are shown with each category. Select deliberately; changes are checked again before creation.')).'</p></fieldset><fieldset data-uam-step><legend>'.e(tr('Review')).'</legend><dl data-uam-review></dl><p>'.e(tr('Private credentials will be queued. Staff must change the temporary password at first sign-in.')).'</p>';uamP02Check('confirmed','I reviewed the staff details and category permissions.');echo '</fieldset><div data-uam-wizard-controls class="uam-form-actions" hidden><button type="button" class="btn btn-outline-primary" data-uam-back>'.e(tr('Back')).'</button><button type="button" class="btn btn-primary" data-uam-next>'.e(tr('Next')).'</button></div>';uamFormClose('Create staff','uam');endPanel();unset($GLOBALS['uam_values']);
}
function uamP02PermissionsFields(array $values): void {
 $action=$GLOBALS['uam_current_form'];echo '<fieldset id="uam-'.e($action).'-permissions" tabindex="-1" aria-describedby="uam-'.e($action).'-permissions-error"'.(uamFieldError($action,'permissions')?' aria-invalid="true"':'').'><legend>'.e(tr('Permissions')).' '.e(tr('Required')).'</legend>';
 foreach(uamPermissions() as $key=>$description)echo '<label class="form-check"><input class="form-check-input" type="checkbox" name="permissions[]" value="'.e($key).'"'.(in_array($key,$values,true)?' checked':'').'> '.e(tr($description)).'</label>';
 echo '<div class="uam-field-error" id="uam-'.e($action).'-permissions-error">'.e(tr(uamFieldError($action,'permissions')??'')).'</div></fieldset>';
}
function uamP02Categories(): void {
 $cats=all('SELECT * FROM staff_categories ORDER BY name,id');tbl(['Name','Permissions','Status','Action'],array_map(fn($c)=>[e($c['name']),e(uamP02PermissionText(json_decode($c['permissions_json'],true)??[])),e(tr($c['active']?'Active':'Inactive')),'<a href="'.e(url('uam',['task'=>'permissions','edit_category'=>$c['id']])).'">'.e(tr('Edit')).'</a>'],$cats));
 $id=uamP02Id($_GET,'edit_category',true);$cat=$id?one('SELECT * FROM staff_categories WHERE id=?',[$id]):null;if($id&&!$cat)uamP02Fail('id','Select an existing staff category.');
 $action=$cat?'category_staff_update':'category_staff';$GLOBALS['uam_values']=uamP02Values($cat?['name'=>$cat['name'],'permissions'=>json_decode($cat['permissions_json'],true)??[]]:[]);
 panel($cat?'Edit staff category':'Create staff category');uamFormOpen($action);if($cat){uamP02Hidden('id',$cat['id']);uamP02Hidden('review_only','1');echo '<p>'.e(tr('Current permissions')).': '.e(uamP02PermissionText(json_decode($cat['permissions_json'],true)??[])).'</p>';}
 uamInput('name','text',100,'Use a unique category name.');uamP02PermissionsFields($GLOBALS['uam_values']['permissions']??[]);if(!$cat)uamP02Check('confirmed','I reviewed the category name and permissions.');uamFormClose($cat?'Review permission changes':'Create category','uam');endPanel();unset($GLOBALS['uam_values']);
}
function uamP02PermissionReview(array $in): void {
 requireRole('admin');$cat=one('SELECT * FROM staff_categories WHERE id=?',[$in['id']]);if(!$cat)uamP02Fail('id','Select an existing staff category.');$staff=all('SELECT id FROM users WHERE staff_category_id=? ORDER BY id',[$in['id']]);$before=json_decode($cat['permissions_json'],true)??[];
 panel('Review permission changes');echo '<p>'.e($cat['name']).' → '.e($in['name']).'</p><p>'.e(tr('Permissions added')).': '.e(uamP02PermissionText(array_diff($in['permissions'],$before))).'</p><p>'.e(tr('Permissions removed')).': '.e(uamP02PermissionText(array_diff($before,$in['permissions']))).'</p><p>'.e(tr('Affected staff')).': '.count($staff).' <a href="'.e(url('uam',['task'=>'list','category_id'=>$cat['id']])).'">'.e(tr('View affected staff')).'</a></p><p>'.e(tr('Permissions take effect immediately. Existing category activation status is preserved.')).'</p>';
 uamFormOpen('category_staff_update',false,['review'=>uamP02Fingerprint([uamP02CategoryState($cat,$staff),$in['name'],$in['permissions']])]);foreach(['id','name'] as $key)uamP02Hidden($key,$in[$key]);foreach($in['permissions'] as $p)uamP02Hidden('permissions[]',$p);uamP02Check('confirmed','I reviewed the permission differences and affected staff.');uamFormClose('Confirm change','uam');endPanel();
}
function uamPhase02View(string $page): void {
 if($page==='account'){uamP02Account();return;}requireRole('admin');unset($_SESSION['new_staff']);
 $requested=$_GET['task']??'list';if(!is_string($requested)||!array_key_exists($requested,adminTaskOptions('uam')))uamP02Fail('_form','Choose an available administration section.');$task=adminTaskCurrent('uam');
 if($task==='create'){uamP02StaffCreate();return;}if($task==='permissions'){uamP02Categories();return;}
 $id=uamP02Id($_GET,'selected_user',true);
 if($id){uamP02AdminAction($task,$id);return;}
 if($task==='revoke'){uamP02Assignments();return;}uamP02UserResults($task);
}
function uamPhase02Recover(string $page,DomainException $error): bool {
 unset($GLOBALS['uam_values']);
 foreach($_GET as $key=>$value)if(!is_string($value))unset($_GET[$key]);
 $action=is_string($_POST['action']??null)&&in_array($_POST['action'],uamPhase02Actions(),true)?$_POST['action']:'';
 $u=user();if(!$u){$_GET['page']='login';$GLOBALS['uam_feedback']=['action'=>'login','errors'=>['_form'=>'Your session ended. Sign in again; unsent security fields have been cleared.']];layoutTop('Account assistance');uamPublicForm('login');layoutBottom();return true;}
 if(($page==='uam'||$action!==''&&uamPhase02Admin($action))&&!in_array('admin',$u['roles'],true)){http_response_code(403);layoutTop('Account assistance');echo '<p>'.e(tr('You do not have permission for this page.')).'</p>';layoutBottom();return true;}
 if($error instanceof UamPermissionReview){
  ob_start();try{uamP02PermissionReview($error->proposal);$review=(string)ob_get_clean();}
  catch(DomainException $changed){ob_end_clean();$error=$changed;$review=null;}
  if($review!==null){http_response_code(200);layoutTop('Review permission changes');echo $review;layoutBottom();return true;}
 }
 $GLOBALS['uam_feedback']=['action'=>$action,'errors'=>uamErrorFields($error,$action)];
 if($action!==''){
  $page=uamRoute($action);$_GET=array_merge(['page'=>$page],uamPhase02Params($action));
  foreach(['id'=>'selected_user','event_id'=>'selected_event','role'=>'selected_role'] as $from=>$to)if(isset($_POST[$from])&&is_scalar($_POST[$from]))$_GET[$to]=(string)$_POST[$from];
  if($action==='category_staff_update'){unset($_GET['selected_user']);if(is_scalar($_POST['id']??null))$_GET['edit_category']=(string)$_POST['id'];}
 }
 layoutTop('Account assistance');
 echo '<div class="alert alert-warning uam-error-summary" role="alert" tabindex="-1">';foreach($GLOBALS['uam_feedback']['errors'] as $field=>$msg)echo '<p>'.($field==='_form'?'':e(tr(uamLabel($field))).': ').e(tr($msg)).'</p>';echo '</div>';
 if(!$action){echo '<div class="alert alert-warning" role="alert">'.e(tr('Check the selected filters or records and start again.')).'</div><a class="btn btn-primary" href="'.e(url($page==='uam'?'uam':'account')).'">'.e(tr('Reset selection')).'</a>';}
 else{try{uamPhase02View($page);}catch(DomainException){echo '<div class="alert alert-warning" role="alert">';foreach($GLOBALS['uam_feedback']['errors'] as $msg)echo '<p>'.e(tr($msg)).'</p>';echo '</div><a class="btn btn-primary" href="'.e(url($page,uamPhase02Params($action))).'">'.e(tr('Reset selection')).'</a>';}}
 layoutBottom();return true;
}
