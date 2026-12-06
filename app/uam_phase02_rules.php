<?php
declare(strict_types=1);
require_once __DIR__.'/demo_email_policy.php';
function uamPhase02Actions(): array {return ['profile','email','research_profile','delete_self','staff_create','user_status','role_add','assign_organiser','revoke_organiser','staff_reset','category_staff','category_staff_update'];}
function uamPhase02Admin(string $action): bool {return !in_array($action,['profile','email','research_profile','delete_self'],true);}
function uamPhase02Params(string $action): array {return uamPhase02Admin($action)?['task'=>match($action){'staff_create'=>'create','role_add'=>'roles','assign_organiser'=>'assign','revoke_organiser'=>'revoke','staff_reset'=>'reset','category_staff','category_staff_update'=>'permissions',default=>'list'}]:['tab'=>match($action){'email'=>'email','research_profile'=>'preferences','delete_self'=>'privacy',default=>'profile'}];}
function uamPermissions(): array {return ['view'=>'View assigned events','operate'=>'Operate assigned events','booking'=>'Manage assigned-event bookings','checkin'=>'Check tickets during authorised shifts','finance'=>'Perform authorised event finance operations'];}
function uamP02Fail(string $field,string $message): never {throw new UamFormError([$field=>$message]);}
function uamP02Id(array $input,string $key,bool $optional=false): ?int {
 $raw=$input[$key]??'';
 if($optional&&$raw==='')return null;
 $max=(string)PHP_INT_MAX;
 if(!is_string($raw)||!preg_match('/^[1-9][0-9]*$/D',$raw)||strlen($raw)>strlen($max)||(strlen($raw)===strlen($max)&&strcmp($raw,$max)>0))uamP02Fail($key,'Choose a valid record from the available results.');
 return (int)$raw;
}
function uamP02Permissions(mixed $values): array {
 if(!is_array($values)||!$values||count($values)>5)uamP02Fail('permissions','Choose at least one valid permission.');
 foreach($values as $v)if(!is_string($v)||!array_key_exists($v,uamPermissions()))uamP02Fail('permissions','Choose at least one valid permission.');
 $values=array_values(array_unique($values));sort($values);return $values;
}
function uamPhase02Validate(string $action,array $input): array {
 $errors=[];$out=[];
 $fields=match($action){'profile'=>['full_name'=>160,'phone'=>20,'current_password'=>256],'email'=>['new_email'=>255,'current_password'=>256],'research_profile','delete_self'=>['current_password'=>256],'staff_create'=>['full_name'=>160,'email'=>255,'phone'=>20],'category_staff','category_staff_update'=>['name'=>100],default=>[]};
 if(demoSkipRoutinePassword($action))unset($fields['current_password']);
 foreach($fields as $key=>$max)$out[$key]=uamScalar($input,$key,$max,true,$errors,$key!=='current_password');
 foreach(['email','new_email'] as $key)if(isset($out[$key])&&!isset($errors[$key])){if(!filter_var($out[$key],FILTER_VALIDATE_EMAIL))$errors[$key]='Enter a complete email address, such as name@example.com.';else $out[$key]=strtolower($out[$key]);}
 if(isset($out['phone'])&&!isset($errors['phone'])&&(!preg_match('/^[+0-9()\- ]{7,20}$/D',$out['phone'])||!preg_match('/[0-9]/',$out['phone'])))$errors['phone']='Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.';
 if($errors)throw new UamFormError($errors);
 if(in_array($action,['user_status','role_add','assign_organiser','revoke_organiser','staff_reset','category_staff_update'],true))$out['id']=uamP02Id($input,'id');
 if(in_array($action,['assign_organiser','revoke_organiser'],true))$out['event_id']=uamP02Id($input,'event_id');
 if($action==='staff_create')$out['staff_category_id']=uamP02Id($input,'staff_category_id');
 if($action==='user_status'){if(!is_string($input['status']??null)||!in_array($input['status'],['active','inactive'],true))uamP02Fail('status','Choose an approved account status.');$out['status']=$input['status'];}
 if($action==='role_add'){if(!is_string($input['role']??null)||!in_array($input['role'],['customer','organiser'],true))uamP02Fail('role','Choose Customer or Organiser.');$out['role']=$input['role'];}
 if(in_array($action,['category_staff','category_staff_update'],true))$out['permissions']=uamP02Permissions($input['permissions']??null);
 if($action==='research_profile'){
  foreach(['age_band'=>20,'gender'=>24,'occupation'=>24,'region'=>64,'analytics_consent'=>1] as $key=>$max)$out[$key]=uamScalar($input,$key,$max,false,$errors);
  foreach(['age_band'=>uamAgeBands(),'gender'=>uamGenders(),'occupation'=>uamOccupations()] as $key=>$options)if(!array_key_exists($out[$key],$options))$errors[$key]='Choose one of the available options.';
  if(!in_array($out['analytics_consent'],['','1'],true))$errors['analytics_consent']='Choose one of the available options.';
  $interests=$input['interests']??[];
  if(!is_array($interests)||count($interests)>count(uamInterests()))$errors['interests']='Choose one of the available options.';
  else foreach($interests as $v)if(!is_string($v)||!in_array($v,uamInterests(),true))$errors['interests']='Choose one of the available options.';
  $out['interests']=isset($errors['interests'])?[]:array_values(array_unique($interests));
  if($out['region']!==''&&!preg_match('/^[\p{L}\p{N} .,_\-]{2,64}$/u',$out['region']))$errors['region']='Enter a valid region or leave it blank.';
  if($out['age_band']==='under18'&&$out['analytics_consent']==='1')$errors['analytics_consent']='Analytics consent is not collected for under-18 accounts. Leave the optional analytics checkbox unchecked.';
  if($errors)throw new UamFormError($errors);
 }
 if($action==='category_staff_update'&&($input['review_only']??null)==='1'){$out['review_only']='1';return $out;}
 if(in_array($action,['email','delete_self','staff_create','user_status','role_add','assign_organiser','revoke_organiser','staff_reset','category_staff','category_staff_update'],true)||($action==='research_profile'&&$out['analytics_consent']!== '1')){
  if(($input['confirmed']??null)!=='1')uamP02Fail('confirmed','Review the information and confirm this operation.');$out['confirmed']='1';
 }
 if($action==='staff_reset'&&($input['identity_checked']??null)!=='1')uamP02Fail('identity_checked','Complete the authorised identity check before resetting this staff account.');
 return $out;
}
function uamP02Transition(string $from,string $to,int $target,int $actor): bool {
 if($target===$actor)uamP02Fail('id','You cannot change your own account status.');
 if(!in_array($from,['active','inactive'],true)||!in_array($to,['active','inactive'],true))uamP02Fail('status','Closed accounts cannot be reactivated.');
 return $from!==$to;
}
function uamP02Fingerprint(array $data): string {return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));}
function uamP02AssertReview(array $data): void {
 $expected=$GLOBALS['uam_submission']['review']??'';
 if(!is_string($expected)||!hash_equals($expected,uamP02Fingerprint($data)))uamP02Fail('_form','The record changed or the review is missing. Select it again and review the current information.');
}
function uamP02Query(array $input): array {
 $errors=[];$search=uamScalar($input,'search',80,false,$errors);$role=uamScalar($input,'role',20,false,$errors);$status=uamScalar($input,'status',20,false,$errors);
 if(!in_array($role,['','admin','organiser','staff','customer'],true))$errors['role']='Choose one of the available options.';
 if(!in_array($status,['','active','inactive','anonymized'],true))$errors['status']='Choose one of the available options.';
 if($errors)throw new UamFormError($errors);
 return ['search'=>$search,'role'=>$role,'status'=>$status,'user_page'=>uamP02Id($input,'user_page',true)??1,'category_id'=>uamP02Id($input,'category_id',true)];
}
class UamPermissionReview extends DomainException {public function __construct(public readonly array $proposal){parent::__construct('Review permission changes.');}}
