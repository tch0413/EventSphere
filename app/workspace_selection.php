<?php
declare(strict_types=1);

/** Customer/Organiser choice is a post-authentication context, not a new credential or role grant. */
function workspaceAssignedRoles(array $u): array {return $u['assigned_roles']??$u['roles']??[];}
function workspaceDualRole(array $roles): bool {
 return in_array('customer',$roles,true)&&in_array('organiser',$roles,true)&&!array_intersect(['admin','staff'],$roles);
}
function workspaceEffectiveRoles(array $roles,mixed $selected): array {
 if($selected!==null){
  return is_string($selected)&&in_array($selected,['customer','organiser'],true)&&in_array($selected,$roles,true)&&!array_intersect(['admin','staff'],$roles)?[$selected]:[];
 }
 return workspaceDualRole($roles)?[]:$roles;
}
function workspaceChoiceNeeded(array $u): bool {
 return workspaceDualRole(workspaceAssignedRoles($u))&&($_SESSION['es_workspace_role']??null)===null;
}
function workspaceChoiceValid(array $u,mixed $role): bool {
 return workspaceChoiceNeeded($u)&&!(int)($u['force_password_change']??0)&&is_string($role)&&in_array($role,['customer','organiser'],true)&&in_array($role,workspaceAssignedRoles($u),true);
}
function workspaceText(string $label): string {
 static $copy=[
  'Select your workspace'=>['Pilih ruang kerja anda','选择您的工作台','選擇您的工作台'],
  'Your account has access to multiple workspaces.'=>['Akaun anda mempunyai akses kepada beberapa ruang kerja.','您的账户可以访问多个工作台。','您的帳戶可以存取多個工作台。'],
  'Customer'=>['Pelanggan','顾客','顧客'], 'Organiser'=>['Penganjur','主办方','主辦方'],
  'Explore events, book tickets and manage your bookings and rewards.'=>['Terokai acara, tempah tiket dan urus tempahan serta ganjaran anda.','探索活动、预订门票并管理您的订单和奖励。','探索活動、預訂門票並管理您的訂單和獎勵。'],
  'Manage your events, submit event requests and view event performance.'=>['Urus acara anda, hantar permohonan acara dan lihat prestasi acara.','管理您的活动、提交活动申请并查看活动表现。','管理您的活動、提交活動申請並查看活動表現。'],
  'Continue'=>['Teruskan','继续','繼續'], 'Signed in as'=>['Log masuk sebagai','登录身份','登入身分'],
  'Sign out'=>['Log keluar','退出登录','登出'],
  'Choose an available workspace.'=>['Pilih ruang kerja yang tersedia.','请选择可用的工作台。','請選擇可用的工作台。'],
  'Your assigned roles changed. Please sign in again.'=>['Peranan anda telah berubah. Sila log masuk semula.','您的角色已更改，请重新登录。','您的角色已變更，請重新登入。'],
  'To continue your ticket booking, choose Customer.'=>['Untuk meneruskan tempahan tiket, pilih Pelanggan.','要继续订票，请选择顾客。','要繼續訂票，請選擇顧客。'],
  'Sign out and sign in again to change workspaces.'=>['Log keluar dan log masuk semula untuk menukar ruang kerja.','请退出后重新登录以切换工作台。','請登出後重新登入以切換工作台。'],
 ];
 $i=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);
 return $i!==false&&isset($copy[$label])?$copy[$label][$i]:(function_exists('tr')?tr($label):$label);
}
function workspaceView(array $u,string $error=''): void {
 $t=fn(string $s):string=>e(workspaceText($s));$booking=pendingBookingEvent()!==null;
 echo '<!doctype html><html lang="'.e(localeCode()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$t('Select your workspace').' · '.e(APP_NAME).'</title><link rel="icon" type="image/svg+xml" href="assets/brand/eventsphere-mark.svg"><link rel="stylesheet" href="assets/workspace-selection.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/workspace-selection.css')).'">'.esLoadingStyles().'<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&amp;family=Plus+Jakarta+Sans:wght@400;500;600;700;800&amp;display=swap" rel="stylesheet"><link rel="stylesheet" href="assets/ops-typography.css?v=1"></head><body class="es-workspace-choice">';esLoadingMarkup();echo '<main class="ws-card" aria-labelledby="ws-title"><header class="ws-brand"><img src="assets/brand/eventsphere-mark.svg" alt="" width="150" height="70"><div>'.e(APP_NAME).'<span>.</span></div></header><h1 id="ws-title">'.$t('Select your workspace').'</h1><p class="ws-subtitle">'.$t('Your account has access to multiple workspaces.').'</p>';
 if($error!=='')echo '<p class="ws-warning" role="alert">'.$t($error).'</p>';
 if($booking)echo '<p class="ws-warning">'.$t('To continue your ticket booking, choose Customer.').'</p>';
 echo '<form method="post" action="'.e(url('workspace')).'">'.csrfInput().'<input type="hidden" name="action" value="workspace_select"><fieldset><legend class="ws-sr">'.$t('Select your workspace').'</legend>';
 foreach(['customer'=>['Customer','ticket','Explore events, book tickets and manage your bookings and rewards.'],'organiser'=>['Organiser','calendar','Manage your events, submit event requests and view event performance.']] as $role=>[$label,$icon,$description]){
  echo '<label class="ws-option"><input type="radio" name="workspace_role" value="'.e($role).'"'.($role==='customer'?' checked':'').' required><span class="ws-choice-content"><span class="ws-icon">'.esUiIcon($icon).'</span><span class="ws-copy"><strong>'.$t($label).'</strong><span>'.$t($description).'</span></span><span class="ws-radio" aria-hidden="true"></span></span></label>';
 }
 echo '</fieldset><button class="ws-continue" type="submit">'.$t('Continue').' <span aria-hidden="true">→</span></button></form><div class="ws-footer"><span>'.$t('Signed in as').' <strong>'.e((string)$u['email']).'</strong></span><form method="post" action="'.e(url('logout')).'">'.csrfInput().'<input type="hidden" name="action" value="logout"><button class="ws-signout" type="submit">'.$t('Sign out').'</button></form></div><p class="ws-note">'.$t('Sign out and sign in again to change workspaces.').'</p><nav class="ws-languages" aria-label="Language">';
 foreach(['en','ms','zh-CN','zh-TW'] as $lang)echo '<a href="'.e(url('workspace',['lang'=>$lang])).'" lang="'.e($lang).'"'.(localeCode()===$lang?' aria-current="true"':'').'>'.e(localeName($lang)).'</a>';
 echo '</nav></main><script src="assets/experience.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/experience.js')).'"></script></body></html>';
}
/** The booking mutations below include legacy ownership-only handlers; keep them in the customer context. */
function workspaceRequestAllowed(mixed $selected,string $page,string $method,mixed $action): bool {
 if($selected!=='organiser')return true;
 if(str_starts_with($page,'customer_')||$page==='ticket_pdf')return false;
 return $method!=='POST'||!in_array($action,['reserve','select_booking_discount','update_booking','pay','cancel_order','transfer_request','customer_favourite'],true);
}
function workspaceApplyChoice(array $u,mixed $role): void {
 must(workspaceChoiceValid($u,$role),'Choose an available workspace.');
 audit('workspace_selected','users',(int)$u['id'],$role);
 if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);
 $_SESSION['es_workspace_role']=$role;$_SESSION['login_portal']=$role;
 unset($_SESSION['csrf'],$_SESSION['uam_forms']);
}
/** Called before dispatching any page, export or mutation, after the existing auth guard. */
function workspaceRoute(?array $u,string $page,string $method,mixed $action): void {
 if(!$u){if($page==='workspace')go('login');return;}
 $selected=$_SESSION['es_workspace_role']??null;
 if($selected!==null&&workspaceEffectiveRoles(workspaceAssignedRoles($u),$selected)===[]){
  sessionLogout();message(workspaceText('Your assigned roles changed. Please sign in again.'),'warning');go('login');
 }
 // Mandatory password changes are handled by the existing security guard before selection.
 if((int)($u['force_password_change']??0)===1)return;
 if(!workspaceChoiceNeeded($u)){
  if($page==='workspace')go('dashboard');
  must(workspaceRequestAllowed($selected,$page,$method,$action),'Sign out and sign in as Customer to use this function.');
  return;
 }
 // Existing POST/CSRF logout handler remains authoritative.
 if($page==='logout'&&$method==='POST'&&$action==='logout')return;
 if($page!=='workspace')go('workspace');
 if($method==='GET'||$method==='HEAD'){workspaceView($u);exit;}
 if($method!=='POST'||$action!=='workspace_select'){http_response_code(405);header('Allow: GET, HEAD, POST');exit;}
 try{
  verifyCsrf();$role=$_POST['workspace_role']??null;
  // A new role cannot be self-granted; only roles freshly read from the database are selectable.
  workspaceApplyChoice($u,$role);
  // The existing post-login handler retains booking return and password-change precedence.
 }catch(DomainException $error){http_response_code(422);workspaceView($u,$error->getMessage());exit;}
 afterUnifiedLogin();
}
