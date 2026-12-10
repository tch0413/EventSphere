<?php
declare(strict_types=1);
require_once __DIR__.'/demo_email_policy.php';
require_once __DIR__.'/staff_credentials.php';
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
 if((int)$u['force_password_change']===1){uamPasswordChangeForm($u);return;}
 $tabs=['profile'=>'Personal details','security'=>'Password & security','email'=>'Change email'];if(in_array('customer',$u['roles'],true))$tabs['preferences']='Optional preferences';if(!in_array('admin',$u['roles'],true))$tabs['privacy']='Close account';
 if(array_intersect(workspaceAssignedRoles($u),['customer','organiser'])&&!array_intersect(workspaceAssignedRoles($u),['staff','admin']))$tabs['workspaces']='Workspaces';
 $tab=$_GET['tab']??'profile';if(!is_string($tab)||!isset($tabs[$tab]))uamP02Fail('_form','Choose an available account section.');
 echo '<nav class="nav nav-pills gap-2 mb-4 es-account-tabs" aria-label="'.e(tr('Account sections')).'">';foreach($tabs as $key=>$label)echo '<a class="nav-link'.($key===$tab?' active':'').'" href="'.e(url('account',['tab'=>$key])).'"'.($key===$tab?' aria-current="page"':'').'>'.e(tr($label)).'</a>';echo '</nav>';
 if($tab==='workspaces'){
  panel('Workspaces');$roles=workspaceAssignedRoles($u);$available=array_diff_key(['customer'=>'Customer','organiser'=>'Organiser'],array_flip($roles));
  foreach(['customer'=>'Customer','organiser'=>'Organiser'] as $role=>$label)if(in_array($role,$roles,true))echo '<p><strong>'.e(tr($label)).'</strong> · '.e(tr('Active')).'</p>';
  if($available){echo '<p>'.e(tr('Add another workspace using your existing account.')).'</p>';uamFormOpen('workspace_add');uamP02Select('role','Account type',$available);uamInput('current_password','password',256,'Enter your existing password.');uamP02Check('confirmed','I reviewed the selected identity, change and consequences.');uamFormClose('Add workspace','account',['tab'=>'workspaces']);}else echo '<p>'.e(tr('Sign out and sign in again to change workspaces.')).'</p>';endPanel();return;
 }
 if($tab==='security'){uamPasswordChangeForm($u);panel('Multi-Factor Authentication');echo '<p>'.e(tr('Manage your additional sign-in protection.')).'</p><a class="btn btn-outline-primary" href="'.e(url('mfa')).'">'.e(tr('Multi-Factor Authentication')).'</a>';endPanel();externalAuthAccountView($u);return;}
 $action=match($tab){'email'=>'email','preferences'=>'research_profile','privacy'=>'delete_self',default=>'profile'};
 $values=$u;
 if($tab==='preferences'){$values=one('SELECT age_band,gender,region,occupation,interests_json,analytics_consent FROM customer_research_profiles WHERE user_id=?',[$u['id']])??[];$values['interests']=json_decode($values['interests_json']??'[]',true)??[];}
 $GLOBALS['uam_values']=uamP02Values($values);panel($tabs[$tab]);uamFormOpen($action);
 if($tab==='profile'&&roleCodeSchemaReady()){foreach(all('SELECT role,account_code FROM user_roles WHERE user_id=? AND account_code IS NOT NULL ORDER BY role',[$u['id']]) as $roleRef)echo '<p><strong>'.e(tr(ucfirst($roleRef['role']))).'</strong> · '.e($roleRef['account_code']).'</p>';}
 if($tab==='profile'){uamInput('full_name','text',160,'Enter your name, up to 160 characters.');uamInput('phone','tel',20,'Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.');}
 if($tab==='email'){echo '<p>'.e(tr('Current email')).': <strong>'.e($u['email']).'</strong></p><p>'.e(tr(demoEmailMode()?'Your sign-in email will change immediately.':'The current address stays active until the new address is verified. Earlier change links will be replaced.')).'</p>';uamInput('new_email','email',255,'Enter a complete email address, such as name@example.com.');uamP02Check('confirmed',demoEmailMode()?'Confirm the new email.':'Confirm the new email and verification request.');}
 if($tab==='preferences'){echo '<p>'.e(tr('Preferences are optional. They are saved only with your consent.')).'</p>';uamP02PreferenceFields($GLOBALS['uam_values']);}
 if($tab==='privacy'){echo '<p>'.e(tr('Closure disables access and anonymises your name, email and phone. It is not permanent deletion.')).'</p><p>'.e(tr('Bookings, finance, tickets, audit records and other related information may remain. Pending booking holds must be resolved first.')).'</p>';uamP02Check('confirmed','I understand the closure consequences and want to close my account.');}
 if(!demoSkipRoutinePassword($action))uamInput('current_password','password',256,'Enter your existing password.');uamFormClose($tab==='privacy'?'Close account':($tab==='email'?(demoEmailMode()?'Change email':'Request email change'):'Save changes'),'account');
 // Keep replacement-link access without the global verification panel.
 if($tab==='email'&&!emailActionAllowed($u)){echo '<div class="mt-3">';uamFormOpen('verification_resend');echo '<button type="submit" class="btn btn-outline-secondary btn-sm" data-uam-submit>'.e(tr('Resend verification email')).'</button><p class="uam-progress small" aria-live="polite"></p></form></div>';}
 endPanel();unset($GLOBALS['uam_values']);
}
function uamP02PageLinks(string $key,int $page,int $pages,array $params): void {
 echo '<nav class="d-flex flex-wrap gap-3 my-3" aria-label="'.e(tr('Pagination')).'">';
 if($page>1)echo '<a href="'.e(url('uam',array_replace($params,[$key=>$page-1]))).'">'.e(tr('Previous')).'</a>';
 echo '<span>'.e(tr('Page')).' '.$page.' / '.$pages.'</span>';
 if($page<$pages)echo '<a href="'.e(url('uam',array_replace($params,[$key=>$page+1]))).'">'.e(tr('Next')).'</a>';echo '</nav>';
}
function uamP02UserResults(string $task='list'): void {
 $filter=uamP02Query($_GET);$where=[];$params=[];
 $scope=adminAccountScope('uam')??'all';
 // Grant picker lists active organisers; explicit legacy account-role grants remain available via All accounts.
 if($task==='list'&&$scope!=='all')$filter['role']=$scope;
 if($task==='assign'){$filter['role']='organiser';$filter['status']='';$filter['category_id']=null;}
 $codeReady=roleCodeSchemaReady();
 if($filter['search']!==''){$where[]='(u.full_name LIKE ? OR u.email LIKE ? OR u.staff_id LIKE ? OR CAST(u.id AS CHAR)=?'.($codeReady?' OR EXISTS (SELECT 1 FROM user_roles ac WHERE ac.user_id=u.id AND ac.account_code LIKE ?)':'').')';$like='%'.$filter['search'].'%';array_push($params,$like,$like,$like,$filter['search']);if($codeReady)$params[]=$like;}
 if($filter['role']!==''){$where[]='EXISTS (SELECT 1 FROM user_roles f WHERE f.user_id=u.id AND f.role=?)';$params[]=$filter['role'];}
 if($filter['status']!==''){$where[]='u.status=?';$params[]=$filter['status'];}
 if($filter['category_id']){$where[]='u.staff_category_id=?';$params[]=$filter['category_id'];}
 if(in_array($task,['roles','assign'],true))$where[]="u.status='active'";
 $clause=$where?' WHERE '.implode(' AND ',$where):'';$total=(int)scalar('SELECT COUNT(*) FROM users u'.$clause,$params);$pages=max(1,(int)ceil($total/25));$page=min($filter['user_page'],$pages);$offset=($page-1)*25;
 $users=all('SELECT u.id,u.full_name,u.email,u.staff_id,u.status,u.force_password_change,sc.name staff_category,(SELECT GROUP_CONCAT(r.role ORDER BY r.role) FROM user_roles r WHERE r.user_id=u.id) roles'.($codeReady?" ,(SELECT GROUP_CONCAT(CONCAT(ac.role,':',ac.account_code) ORDER BY ac.role) FROM user_roles ac WHERE ac.user_id=u.id) role_codes":'').' FROM users u LEFT JOIN staff_categories sc ON sc.id=u.staff_category_id'.$clause.' ORDER BY u.id DESC LIMIT 25 OFFSET '.$offset,$params);
 $fixed=($task==='list'&&$scope!=='all')||$task==='assign';$hideRoles=$scope==='organiser'&&in_array($task,['list','assign'],true);$staff=$scope==='staff'&&in_array($task,['list'],true);
 echo '<form method="get" class="es-account-filter">';uamP02Hidden('page','uam');uamP02Hidden('task',$task);uamP02Hidden('account_type',$scope);
 echo '<div class="es-account-search"><label class="visually-hidden" for="uam-search">'.e(adminAccountLabel('Search by name, email or ID')).'</label><input class="form-control" id="uam-search" name="search" maxlength="80" placeholder="'.e(adminAccountLabel('Search by name, email or ID')).'" value="'.e($filter['search']).'"></div>';
 $options=$task==='assign'?[]:['status'=>[''=>'All statuses','active'=>'Active','inactive'=>'Inactive','anonymized'=>'Anonymized']];
 if($staff){$options['category_id']=[''=>'All staff categories'];foreach(all('SELECT id,name FROM staff_categories ORDER BY name,id') as $category)$options['category_id'][(string)$category['id']]=$category['name'];}
 elseif(!$fixed)$options['role']=[''=>'All roles','admin'=>'Administrator','organiser'=>'Organiser','staff'=>'Staff','customer'=>'Customer'];
 foreach($options as $key=>$values){$label=$key==='category_id'?'Staff category':ucfirst($key);echo '<div><label class="visually-hidden" for="uam-'.$key.'">'.e(adminAccountLabel($label)).'</label><select class="form-select" id="uam-'.$key.'" name="'.$key.'">';foreach($values as $v=>$name)echo '<option value="'.e($v).'"'.((string)$filter[$key]===(string)$v?' selected':'').'>'.e(adminAccountLabel($name)).'</option>';echo '</select></div>';}
 if(!$staff&&$filter['category_id'])uamP02Hidden('category_id',$filter['category_id']);
 echo '<button class="btn btn-primary">'.e(tr('Search')).'</button><a class="es-account-reset" href="'.e(url('uam',['task'=>$task,'account_type'=>$scope])).'">'.e(tr('Reset filters')).'</a></form>';
 $headers=$hideRoles?['ID','Name','Email','Status','Action']:($staff?['Staff ID','Name','Staff category','Email','Status','Password setup','Action']:['ID','Name',$scope==='all'?'Email / Staff ID':'Email','Roles','Status','Action']);$rows=[];
 foreach($users as $u){$initial=function_exists('mb_substr')?mb_substr(trim($u['full_name']),0,1):substr(trim($u['full_name']),0,1);$name='<span class="es-account-name"><span class="es-account-avatar" aria-hidden="true">'.e(strtoupper($initial)).'</span><span>'.e($u['full_name']).'</span></span>';
 $roles='<span class="es-account-role">'.e(implode(', ',array_map(fn($r)=>tr(ucfirst($r)),explode(',',(string)$u['roles'])))).'</span>';
 $status='<span class="es-account-status es-account-status-'.e($u['status']).'">'.e(tr(ucfirst($u['status']))).'</span>';
 $view='<a class="btn btn-sm btn-outline-primary" href="'.e(url('uam',['task'=>$task,'account_type'=>$scope,'selected_user'=>$u['id']])).'">'.e(tr($task==='list'?'View details':($task==='assign'?'Select organiser':'Select'))).'</a>';
 $email=e($u['email']).($scope==='all'&&!empty($u['staff_id'])?'<br><small>'.e($u['staff_id']).'</small>':'');
 $reference=roleCodeDisplay($u,$scope);$staffReference=roleCodeDisplay($u,'staff');$staffCell=($staffReference===(string)$u['id'])?e($u['staff_id']??'—'):e($staffReference).(!empty($u['staff_id'])&&$staffReference!==$u['staff_id']?'<br><small>'.e(tr('Staff ID')).': '.e($u['staff_id']).'</small>':'');
 $rows[]=$hideRoles?[e($reference),$name,$email,$status,$view]:($staff?[$staffCell,$name,'<span class="es-account-role">'.e($u['staff_category']??'—').'</span>',$email,$status,e(tr(empty($u['force_password_change'])?'No change required':'Change required')),$view]:[e($reference),$name,$email,$roles,$status,$view]);}
 echo '<section class="es-account-table">';tbl($headers,$rows);
 $pageParams=array_filter(['task'=>$task,'account_type'=>$scope,'search'=>$filter['search'],'role'=>$filter['role'],'status'=>$filter['status'],'category_id'=>$filter['category_id']],fn($v)=>$v!==null);
 echo '<div class="es-account-table-footer"><div class="es-account-footer-meta"><span>'.e(tr('Showing')).' '.($total?$offset+1:0).'–'.($offset+count($users)).' / '.$total.'</span>';
 if($task==='list'&&$scope==='staff')echo '<a class="es-account-all-link" href="'.e(url('uam',['task'=>'list','account_type'=>'all'])).'">'.e(adminAccountLabel('All accounts')).'</a>';
 echo '</div>';
 echo '<nav class="es-account-pages" aria-label="'.e(tr('Pagination')).'">';
 $numbers=array_unique(array_merge([1,$pages],range(max(1,$page-2),min($pages,$page+2))));sort($numbers);$last=0;
 if($page>1)echo '<a aria-label="'.e(tr('Previous')).'" href="'.e(url('uam',array_replace($pageParams,['user_page'=>$page-1]))).'">‹</a>';
 foreach($numbers as $n){if($last&&$n>$last+1)echo '<span aria-hidden="true">…</span>';echo $n===$page?'<span class="current" aria-current="page">'.$n.'</span>':'<a href="'.e(url('uam',array_replace($pageParams,['user_page'=>$n]))).'">'.$n.'</a>';$last=$n;}
 if($page<$pages)echo '<a aria-label="'.e(tr('Next')).'" href="'.e(url('uam',array_replace($pageParams,['user_page'=>$page+1]))).'">›</a>';
 echo '</nav></div></section>';
}
function uamP02Identity(array $u,string $action=''): void {echo '<div class="alert alert-light border"'.($action?' id="uam-'.e($action).'-id" tabindex="-1"':'').'><strong>'.e($u['full_name']).'</strong> · '.e($u['email']).'<br>'.e(tr('Status')).': '.e(tr(ucfirst($u['status']))).' · '.e(tr('Roles')).': '.e(implode(', ',array_map(fn($r)=>tr(ucfirst($r)),$u['roles']))).'</div>';}
function uamP02EventResults(int $userId): void {
 $errors=[];$search=uamScalar($_GET,'event_search',80,false,$errors);if($errors)throw new UamFormError($errors);$wanted=uamP02Id($_GET,'event_page',true)??1;
 $where=$search!==''?' WHERE title LIKE ?':'';$params=$search!==''?['%'.$search.'%']:[];$total=(int)scalar('SELECT COUNT(*) FROM events'.$where,$params);$pages=max(1,(int)ceil($total/25));$page=min($wanted,$pages);
 echo '<form method="get" class="es-account-filter">';foreach(['page'=>'uam','task'=>'assign','selected_user'=>$userId] as $k=>$v)uamP02Hidden($k,$v);echo '<div class="es-account-search"><label class="visually-hidden" for="uam-event-search">'.e(tr('Search events')).'</label><input class="form-control" id="uam-event-search" name="event_search" maxlength="80" placeholder="'.e(tr('Search events')).'" value="'.e($search).'"></div><button class="btn btn-primary">'.e(tr('Search')).'</button></form><p>'.e(tr('Matching events')).': '.$total.'</p>';
 $rows=all('SELECT id,title,status FROM events'.$where.' ORDER BY id DESC LIMIT 25 OFFSET '.(($page-1)*25),$params);
 echo '<section class="es-account-table">';tbl(['Event','Status','Action'],array_map(fn($r)=>[e($r['title']),e($r['status']),'<a class="btn btn-sm btn-outline-primary" href="'.e(url('uam',['task'=>'assign','selected_user'=>$userId,'selected_event'=>$r['id']])).'">'.e(tr('Select')).'</a>'],$rows));uamP02PageLinks('event_page',$page,$pages,['task'=>'assign','selected_user'=>$userId,'event_search'=>$search]);echo '</section>';
}
/** Shared compact search/pagination for organiser event records and central permission records. */
function uamP02OrganizerFilter(string $task,string $search,string $assignment=''): void {
 echo '<form method="get" class="es-account-filter">';uamP02Hidden('page','uam');uamP02Hidden('task',$task);
 echo '<div class="es-account-search"><label class="visually-hidden" for="assignment-search">'.e(adminAccountLabel('Search organizer or event')).'</label><input id="assignment-search" class="form-control" name="search" maxlength="80" placeholder="'.e(adminAccountLabel('Search organizer or event')).'" value="'.e($search).'"></div>';
 if($task==='organize'){echo '<div><label class="visually-hidden" for="assignment-filter">'.e(adminAccountLabel('All events')).'</label><select class="form-select" id="assignment-filter" name="assignment">';foreach([''=>'All events','assigned'=>'Assigned events','unassigned'=>'No assigned events'] as $value=>$label)echo '<option value="'.e($value).'"'.($assignment===$value?' selected':'').'>'.e(adminAccountLabel($label)).'</option>';echo '</select></div>';}
 echo '<button class="btn btn-primary">'.e(tr('Search')).'</button><a class="es-account-reset" href="'.e(url('uam',['task'=>$task])).'">'.e(tr('Reset filters')).'</a></form>';
}
function uamP02OrganizerFooter(string $task,int $total,int $page,int $pages,int $count,array $params): void {
 echo '<div class="es-account-table-footer"><span>'.e(tr('Showing')).' '.($total?($page-1)*25+1:0).'–'.(($page-1)*25+$count).' / '.$total.'</span><nav class="es-account-pages" aria-label="'.e(tr('Pagination')).'">';
 $params=['task'=>$task]+$params;$numbers=array_unique(array_merge([1,$pages],range(max(1,$page-2),min($pages,$page+2))));sort($numbers);$last=0;
 if($page>1)echo '<a aria-label="'.e(tr('Previous')).'" href="'.e(url('uam',array_replace($params,['user_page'=>$page-1]))).'">‹</a>';
 foreach($numbers as $n){if($last&&$n>$last+1)echo '<span aria-hidden="true">…</span>';echo $n===$page?'<span class="current" aria-current="page">'.$n.'</span>':'<a href="'.e(url('uam',array_replace($params,['user_page'=>$n]))).'">'.$n.'</a>';$last=$n;}
 if($page<$pages)echo '<a aria-label="'.e(tr('Next')).'" href="'.e(url('uam',array_replace($params,['user_page'=>$page+1]))).'">›</a>';echo '</nav></div>';
}
function uamP02OrganizerName(array $r): string {
 $name=(string)$r['full_name'];$initial=function_exists('mb_substr')?mb_substr(trim($name),0,1):substr(trim($name),0,1);
 return '<span class="es-account-name"><span class="es-account-avatar" aria-hidden="true">'.e(strtoupper($initial)).'</span><span>'.e($name).'</span></span>';
}
/** Organize event is read-only browsing; all mutations go through the central existing handlers. */
function uamP02OrganizerEvents(): void {
 $filter=uamP02Query($_GET);$assignment=$_GET['assignment']??'';
 if(!is_string($assignment)||!in_array($assignment,['','assigned','unassigned'],true))uamP02Fail('_form','Choose one of the available options.');
 $where=["EXISTS (SELECT 1 FROM user_roles f WHERE f.user_id=u.id AND f.role='organiser')"];$params=[];
 if($filter['search']!==''){$where[]='(u.full_name LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR)=? OR e.title LIKE ?)';$like='%'.$filter['search'].'%';$params=[$like,$like,$filter['search'],$like];}
 if($assignment==='assigned')$where[]='eo.event_id IS NOT NULL';if($assignment==='unassigned')$where[]='eo.event_id IS NULL';
 $join=' FROM users u LEFT JOIN event_organisers eo ON eo.user_id=u.id LEFT JOIN events e ON e.id=eo.event_id WHERE '.implode(' AND ',$where);
 $total=(int)scalar('SELECT COUNT(*)'.$join,$params);$pages=max(1,(int)ceil($total/25));$page=min($filter['user_page'],$pages);
 $records=all('SELECT u.id user_id,u.full_name,u.email,eo.event_id,e.title,e.status event_status'.$join.' ORDER BY u.id DESC,eo.event_id DESC LIMIT 25 OFFSET '.(($page-1)*25),$params);
 uamP02OrganizerFilter('organize',$filter['search'],$assignment);$rows=[];
 foreach($records as $r){$link=['task'=>'organize','selected_user'=>$r['user_id']];if($r['event_id']!==null)$link['selected_event']=$r['event_id'];$event=$r['event_id']!==null?'<a class="es-organizer-event" href="'.e(url('events',['id'=>$r['event_id'],'task'=>'details'])).'">'.e($r['title']).'</a>':e(adminAccountLabel('No assigned events'));
  $rows[]=[uamP02OrganizerName($r),e($r['email']),$event,'<a class="btn btn-sm es-organizer-permission" href="'.e(url('uam',$link)).'">'.e(adminAccountLabel('Permission')).'</a>'];}
 echo '<section class="es-account-table es-organizer-table">';tbl(['Organizer','Email','Assigned event','Action'],$rows);uamP02OrganizerFooter('organize',$total,$page,$pages,count($records),['search'=>$filter['search'],'assignment'=>$assignment]);echo '</section>';
}
function uamP02OrganizerEventPermission(int $id): void {
 $u=uamP02Target($id);if(!in_array('organiser',$u['roles'],true))uamP02Fail('id','Select an existing organiser.');
 $eid=uamP02Id($_GET,'selected_event',true);$record=$eid?one('SELECT e.id,e.title,e.status FROM event_organisers eo JOIN events e ON e.id=eo.event_id WHERE eo.user_id=? AND eo.event_id=?',[$id,$eid]):null;
 if($eid&&!$record)uamP02Fail('id','This organiser assignment no longer exists. Select an existing assignment.');
 echo '<section class="es-staff-profile es-organizer-permission-panel"><h2>'.e(adminAccountLabel('Event permission')).'</h2><dl><div><dt>'.e(adminAccountLabel('Organizer')).'</dt><dd>'.e($u['full_name']).'</dd></div><div><dt>'.e(tr('Email')).'</dt><dd>'.e($u['email']).'</dd></div><div><dt>'.e(tr('Assigned event')).'</dt><dd>'.e($record['title']??adminAccountLabel('No event selected')).'</dd></div><div><dt>'.e(tr('Status')).'</dt><dd>'.e($record?adminAccountLabel('Granted'):adminAccountLabel('No event selected')).'</dd></div><div><dt>'.e(adminAccountLabel('Account status')).'</dt><dd>'.e(tr(ucfirst($u['status']))).'</dd></div></dl>';
 echo '<div class="es-staff-actions">';
 if($record){echo '<a class="btn btn-outline-primary" href="'.e(url('events',['id'=>$eid,'task'=>'details'])).'">'.e(tr('View event details')).'</a><a class="btn btn-outline-danger" href="'.e(url('uam',['task'=>'revoke','selected_user'=>$id,'selected_event'=>$eid])).'">'.e(adminAccountLabel('Revoke access')).'</a>';}
 if($u['status']==='active')echo '<a class="btn btn-outline-primary" href="'.e(url('uam',['task'=>'assign','selected_user'=>$id])).'">'.e(adminAccountLabel('Assign event access')).'</a>';
 echo '<a class="btn btn-outline-secondary" href="'.e(url('uam',['task'=>'organize'])).'">'.e(tr('Close')).'</a></div></section>';
}
function uamP02Assignments(): void {
 $filter=uamP02Query($_GET);$where=$filter['search']!==''?' WHERE (u.full_name LIKE ? OR u.email LIKE ? OR e.title LIKE ?)':'';$p=$where?array_fill(0,3,'%'.$filter['search'].'%'):[];
 $join=' FROM event_organisers eo JOIN users u ON u.id=eo.user_id JOIN events e ON e.id=eo.event_id';$total=(int)scalar('SELECT COUNT(*)'.$join.$where,$p);$pages=max(1,(int)ceil($total/25));$page=min($filter['user_page'],$pages);
 uamP02OrganizerFilter('revoke',$filter['search']);
 $records=all('SELECT eo.user_id,eo.event_id,u.full_name,e.title'.$join.$where.' ORDER BY eo.event_id,eo.user_id LIMIT 25 OFFSET '.(($page-1)*25),$p);
 $rows=array_map(fn($r)=>[uamP02OrganizerName($r),e($r['title']),'<a class="btn btn-sm btn-outline-danger" href="'.e(url('uam',['task'=>'revoke','selected_user'=>$r['user_id'],'selected_event'=>$r['event_id']])).'">'.e(adminAccountLabel('Revoke access')).'</a>'],$records);
 echo '<section class="es-account-table es-organizer-table">';tbl(['Organizer','Assigned event','Action'],$rows);uamP02OrganizerFooter('revoke',$total,$page,$pages,count($records),['search'=>$filter['search']]);echo '</section>';
}
function uamP02AdminAction(string $task,int $id): void {
 $u=uamP02Target($id);$action=match($task){'roles'=>'role_add','assign'=>'assign_organiser','revoke'=>'revoke_organiser',default=>'user_status'};
 $scope=adminAccountScope('uam')??'all';
 if($task==='list'){
  echo '<section class="es-staff-profile" id="uam-user_status-id" tabindex="-1"><h2>'.e($u['full_name']).'</h2><dl><div><dt>'.e(tr('Email')).'</dt><dd>'.e($u['email']).'</dd></div><div><dt>'.e(tr('Phone')).'</dt><dd>'.e($u['phone']).'</dd></div><div><dt>'.e(tr('Staff ID')).'</dt><dd>'.e($u['staff_id']??'—').'</dd></div><div><dt>'.e(tr('Status')).'</dt><dd><span class="es-account-status es-account-status-'.e($u['status']).'">'.e(tr(ucfirst($u['status']))).'</span></dd></div><div><dt>'.e(tr('Roles')).'</dt><dd>'.e(implode(', ',array_map(fn($r)=>tr(ucfirst($r)),$u['roles']))).'</dd></div></dl></section>';
 }else uamP02Identity($u,$action);
 $in=['id'=>$id];$event=null;
 if($task==='list'){
  $eligible=in_array($u['status'],['active','inactive'],true)&&(int)user()['id']!==$id;
  $review=($_GET['review_status']??'')==='1'||($GLOBALS['uam_feedback']['action']??'')==='user_status';
  if(!$review){
   echo '<section class="es-staff-action-panel"><h2>'.e(tr('Action')).'</h2><div class="es-staff-actions">';
   if($u['status']==='active'){
    foreach(($scope==='organiser'?['roles'=>'Assign account roles']:['roles'=>'Assign account roles','assign'=>'Assign event organisers']) as $t=>$label)echo '<a class="btn btn-outline-primary" href="'.e(url('uam',['task'=>$t,'selected_user'=>$id,'account_type'=>$scope])).'">'.e(tr($label)).'</a>';

   }
   if($eligible)echo '<a class="btn btn-outline-danger" href="'.e(url('uam',['task'=>'list','account_type'=>$scope,'selected_user'=>$id,'review_status'=>'1'])).'">'.e(tr($u['status']==='active'?'Deactivate account':'Activate account')).'</a>';
   echo '</div></section>';return;
  }
  if(!$eligible){echo '<p>'.e(tr('No lifecycle action is available for this account.')).'</p>';return;}
  $in['status']=$u['status']==='active'?'inactive':'active';echo '<p id="uam-user_status-status" tabindex="-1">'.e(tr('Proposed status')).': <strong>'.e(tr(ucfirst($in['status']))).'</strong></p>';echo '<p>'.e(tr('Changing status revokes sessions and outstanding authentication challenges.')).'</p>';
 }
 if(in_array($task,['roles','assign'],true)&&$u['status']!=='active')uamP02Fail('id','Select an active account.');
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
 echo '<section class="es-staff-action-panel"><h2>'.e(tr('Review')).'</h2>';
 uamFormOpen($action,false,['review'=>uamP02Fingerprint(uamP02TargetState($action,$in,$u,$event))]);foreach($in as $k=>$v)uamP02Hidden($k,$v);
 uamP02Check('confirmed','I reviewed the selected identity, change and consequences.');uamFormClose('Confirm change','uam',$task==='list'?['task'=>'list','account_type'=>$scope,'selected_user'=>$id]:['task'=>$task,'account_type'=>$scope]);echo '</section>';
}
function uamP02StaffCreate(): void {
 $cats=all('SELECT * FROM staff_categories WHERE active=1 ORDER BY name,id');$options=[];$context=[];
 foreach($cats as $cat){$perms=json_decode($cat['permissions_json'],true)??[];$options[$cat['id']]=$cat['name'].' — '.implode(', ',array_map(fn($p)=>tr(uamPermissions()[$p]??'Unknown permission'),$perms));$context[(string)$cat['id']]=uamP02Fingerprint([$cat['name'],$cat['permissions_json'],(int)$cat['active']]);}
 if(!$cats){echo '<p>'.e(tr('Create an active staff category before provisioning staff.')).'</p><a href="'.e(url('uam',['task'=>'permissions'])).'">'.e(tr('Staff permissions')).'</a>';return;}
 $GLOBALS['uam_values']=uamP02Values();panel('Create staff account');uamFormOpen('staff_create',true,['categories'=>$context]);echo '<p data-uam-step-status aria-live="polite"></p><fieldset data-uam-step><legend>'.e(tr('Personal and contact information')).'</legend>';
 uamInput('full_name','text',160,'Enter your name, up to 160 characters.');uamInput('email','email',255,'Enter a complete email address, such as name@example.com.');uamInput('phone','tel',20,'Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.');echo '</fieldset><fieldset data-uam-step><legend>'.e(tr('Staff category and permission review')).'</legend>';
 uamP02Select('staff_category_id','Staff category',$options,$GLOBALS['uam_values']['staff_category_id']??'');echo '<p>'.e(tr('Permissions are shown with each category. Select deliberately; changes are checked again before creation.')).'</p></fieldset><fieldset data-uam-step><legend>'.e(tr('Review')).'</legend><dl data-uam-review></dl><p>'.e(tr('The generated Staff ID and temporary password will be shown once. Staff must change the password at first sign-in.')).'</p>';uamP02Check('confirmed','I reviewed the staff details and category permissions.');echo '</fieldset><div data-uam-wizard-controls class="uam-form-actions" hidden><button type="button" class="btn btn-outline-primary" data-uam-back>'.e(tr('Back')).'</button><button type="button" class="btn btn-primary" data-uam-next>'.e(tr('Next')).'</button></div>';uamFormClose('Create staff','uam',['task'=>'list','account_type'=>'staff']);endPanel();unset($GLOBALS['uam_values']);
}
function uamP02PermissionsFields(array $values): void {
 $action=$GLOBALS['uam_current_form'];echo '<fieldset id="uam-'.e($action).'-permissions" tabindex="-1" aria-describedby="uam-'.e($action).'-permissions-error"'.(uamFieldError($action,'permissions')?' aria-invalid="true"':'').'><legend>'.e(tr('Permissions')).' '.e(tr('Required')).'</legend>';
 foreach(uamPermissions() as $key=>$description)echo '<label class="form-check"><input class="form-check-input" type="checkbox" name="permissions[]" value="'.e($key).'"'.(in_array($key,$values,true)?' checked':'').'> '.e(tr($description)).'</label>';
 echo '<div class="uam-field-error" id="uam-'.e($action).'-permissions-error">'.e(tr(uamFieldError($action,'permissions')??'')).'</div></fieldset>';
}
function uamP02Categories(): void {
 $editing=isset($_GET['edit_category']);$creating=($_GET['create_category']??'')==='1'||($GLOBALS['uam_feedback']['action']??'')==='category_staff';
 if(!$editing&&!$creating){
 $cats=all('SELECT * FROM staff_categories ORDER BY name,id');echo '<section class="es-account-table">';tbl(['Name','Permissions','Status','Action'],array_map(fn($c)=>[e($c['name']),e(uamP02PermissionText(json_decode($c['permissions_json'],true)??[])),e(tr($c['active']?'Active':'Inactive')),'<a href="'.e(url('uam',['task'=>'permissions','edit_category'=>$c['id']])).'">'.e(tr('Edit')).'</a>'],$cats));echo '</section>';return;}
 $id=uamP02Id($_GET,'edit_category',true);$cat=$id?one('SELECT * FROM staff_categories WHERE id=?',[$id]):null;if($id&&!$cat)uamP02Fail('id','Select an existing staff category.');
 $action=$cat?'category_staff_update':'category_staff';$GLOBALS['uam_values']=uamP02Values($cat?['name'=>$cat['name'],'permissions'=>json_decode($cat['permissions_json'],true)??[]]:[]);
 panel($cat?'Edit staff category':'Create staff category');uamFormOpen($action);if($cat){uamP02Hidden('id',$cat['id']);uamP02Hidden('review_only','1');echo '<p>'.e(tr('Current permissions')).': '.e(uamP02PermissionText(json_decode($cat['permissions_json'],true)??[])).'</p>';}
 uamInput('name','text',100,'Use a unique category name.');uamP02PermissionsFields($GLOBALS['uam_values']['permissions']??[]);if(!$cat)uamP02Check('confirmed','I reviewed the category name and permissions.');uamFormClose($cat?'Review permission changes':'Create category','uam',['task'=>'permissions']);endPanel();unset($GLOBALS['uam_values']);
}
function uamP02PermissionReview(array $in): void {
 requireRole('admin');$cat=one('SELECT * FROM staff_categories WHERE id=?',[$in['id']]);if(!$cat)uamP02Fail('id','Select an existing staff category.');$staff=all('SELECT id FROM users WHERE staff_category_id=? ORDER BY id',[$in['id']]);$before=json_decode($cat['permissions_json'],true)??[];
 panel('Review permission changes');echo '<p>'.e($cat['name']).' → '.e($in['name']).'</p><p>'.e(tr('Permissions added')).': '.e(uamP02PermissionText(array_diff($in['permissions'],$before))).'</p><p>'.e(tr('Permissions removed')).': '.e(uamP02PermissionText(array_diff($before,$in['permissions']))).'</p><p>'.e(tr('Affected staff')).': '.count($staff).' <a href="'.e(url('uam',['task'=>'list','account_type'=>'staff','category_id'=>$cat['id']])).'">'.e(tr('View affected staff')).'</a></p><p>'.e(tr('Permissions take effect immediately. Existing category activation status is preserved.')).'</p>';
 uamFormOpen('category_staff_update',false,['review'=>uamP02Fingerprint([uamP02CategoryState($cat,$staff),$in['name'],$in['permissions']])]);foreach(['id','name'] as $key)uamP02Hidden($key,$in[$key]);foreach($in['permissions'] as $p)uamP02Hidden('permissions[]',$p);uamP02Check('confirmed','I reviewed the permission differences and affected staff.');uamFormClose('Confirm change','uam');endPanel();
}
function uamStaffCredentialView(array $credential): void {
 echo '<section class="es-staff-credential card mb-4" data-staff-credential aria-labelledby="staff-credential-title"><div class="card-body"><span class="es-credential-success" aria-hidden="true">✓</span><h2 id="staff-credential-title">'.e(tr($credential['reset']?'Staff password reset completed':'Staff account created')).'</h2><p>'.e(tr('Copy the credentials and share them privately with the staff member. They are shown only once.')).'</p><dl>';
 foreach(['id'=>'Staff ID','password'=>'Temporary password'] as $key=>$label){$id='staff-issued-'.$key;echo '<div><dt>'.e(tr($label)).'</dt><dd><code id="'.$id.'">'.e($credential[$key]).'</code><button class="btn btn-sm btn-outline-primary" type="button" data-staff-copy="'.$id.'">'.e(tr('Copy')).'</button></dd></div>';}
 echo '</dl><p class="small">'.e(tr('A password change is required before the staff workspace can be opened.')).'</p><p aria-live="polite" data-staff-copy-status></p><a class="btn btn-primary" href="'.e(url('uam',['task'=>'list','account_type'=>'staff'])).'">'.e(tr('Done')).'</a></div></section>';
}
function uamPhase02View(string $page): void {
 if($page==='account'){uamP02Account();return;}$actor=requireRole('admin');
 if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'&&($_GET['task']??'list')==='list'&&($_GET['account_type']??'')==='staff'){
  $credential=staffTakeCredentials($actor);if($credential)uamStaffCredentialView($credential);
 }
 $requested=$_GET['task']??'list';if(!is_string($requested)||!array_key_exists($requested,adminTaskOptions('uam')))uamP02Fail('_form','Choose an available administration section.');$task=adminTaskCurrent('uam');
 if($task==='create'){uamP02StaffCreate();return;}if($task==='permissions'){uamP02Categories();return;}
 $id=uamP02Id($_GET,'selected_user',true);
 if($task==='organize'){if($id)uamP02OrganizerEventPermission($id);else uamP02OrganizerEvents();return;}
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
