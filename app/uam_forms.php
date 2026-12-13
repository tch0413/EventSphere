<?php
declare(strict_types=1);
require_once __DIR__.'/demo_email_policy.php';
require_once __DIR__.'/security_hardening.php';

/** Shared scoped UAM form handling. No I/O occurs when this file is included. */
class UamFormError extends DomainException {
 public function __construct(public readonly array $fields) {parent::__construct('Check the highlighted fields and try again.');}
}
require_once __DIR__.'/uam_phase02_rules.php';
const UAM_STAFF_DUPLICATE_EMAIL = 'This email address is already registered. Please use another email address.';
const UAM_REGISTRATION_DUPLICATE_EMAIL = 'The email you entered is already registered. Please use another email to register';
function uamPhaseActions(): array {return array_merge(['register','login','forgot','reset','verification_resend','password_change','password_otp_send','password_otp_verify','logout'],uamPhase02Actions());}
function uamRoute(string $action): string {if(in_array($action,uamPhase02Actions(),true))return uamPhase02Admin($action)?'uam':'account';return match($action){'password_change','password_otp_send','password_otp_verify','verification_resend'=>'account',default=>in_array($action,uamPhaseActions(),true)?$action:'login'};}
function uamScopedRequest(string $page): bool {
 $action=$_POST['action']??'';
 return (is_string($action)&&in_array($action,uamPhaseActions(),true)) || in_array($page,['register','login','forgot','reset','verify','logout','uam','account'],true);
}
/** Per-session, action-bound one-use submission nonces; no form values or credentials stored. */
function uamFormToken(string $action): string {
 $tokens=$_SESSION['uam_forms']??[];
 foreach($tokens as $key=>$item)if(($item['expires']??0)<time())unset($tokens[$key]);
 while(count($tokens)>=32)array_shift($tokens);
 $key=bin2hex(random_bytes(24));$tokens[$key]=['action'=>$action,'expires'=>time()+3600];$_SESSION['uam_forms']=$tokens;return $key;
}
function uamCheckEnvelope(string $page): void {
 if(!uamScopedRequest($page))return;
 foreach(['action','csrf','uam_form'] as $key)if(isset($_POST[$key])&&!is_string($_POST[$key]))throw new UamFormError(['_form'=>'This form expired or was already submitted. Review the form below and submit again.']);
 if(isset($_GET['token'])&&!is_string($_GET['token']))throw new UamFormError(['token'=>'This link is invalid, expired or already used. Request a replacement.']);
 if(in_array($page,['account','uam'],true))foreach(['task','tab','selected_user','selected_event','selected_role','edit_category','search','role','status','user_page','event_page','event_search','category_id'] as $key)if(isset($_GET[$key])&&!is_string($_GET[$key]))throw new UamFormError([$key=>'Choose one of the available options.']);
}
function uamConsumeForm(string $action): array {
 $raw=$_POST['uam_form']??null;
 $item=is_string($raw)?($_SESSION['uam_forms'][$raw]??null):null;
 if(!$item || $item['action']!==$action || $item['expires']<time())throw new UamFormError(['_form'=>'This form expired or was already submitted. Review the form below and submit again.']);
 unset($_SESSION['uam_forms'][$raw]); // Consumed before mutation; PHP's session lock serialises same-session submissions.
 return $item;
}
function uamScalar(array $input,string $key,int $max,bool $required,array &$errors,bool $trim=true): string {
 $value=array_key_exists($key,$input)?$input[$key]:'';
 if(!is_string($value)){$errors[$key]='Enter a valid text value.';return '';}
 if(!preg_match('//u',$value)||str_contains($value,"\0")){$errors[$key]='Enter a valid text value.';return '';}
 if($trim)$value=preg_replace('/^\s+|\s+$/u','',$value)??'';
 if($trim&&preg_match('/[\x00-\x1f\x7f]/u',$value)){$errors[$key]='Enter a valid text value.';return '';}
 if($trim&&in_array($key,['full_name','name','region'],true)&&strlen($value)<=$max){
  try{$value=securityPlainText($value);}catch(DomainException){$errors[$key]='Enter a valid text value.';return '';}
 }
 if($required&&preg_match('/^\s*$/u',$value))$errors[$key]='Complete this required field.';
 elseif(strlen($value)>$max)$errors[$key]='This value is too long. Follow the limit shown below.';
 return $value;
}
/** Pure validation, deliberately separate from global req()/field() helpers. Length limits match existing byte limits. */
function uamValidateInput(string $action,array $input): array {
 if(in_array($action,uamPhase02Actions(),true))return uamPhase02Validate($action,$input);
 $errors=[];$out=[];
 $spec=match($action){
  'register'=>['full_name'=>160,'email'=>255,'phone'=>20,'password'=>200,'confirm'=>200],
  'login'=>['login'=>255,'password'=>256], 'forgot'=>['email'=>255],
  'reset'=>['token'=>48,'password'=>200,'confirm'=>200],
  'password_change'=>['current_password'=>256,'new_password'=>200,'confirm_new_password'=>200],
  'password_otp_send'=>['current_password'=>256],
  'password_otp_verify'=>['otp'=>6,'new_password'=>200,'confirm_new_password'=>200],default=>[]};
 foreach($spec as $field=>$max)$out[$field]=uamScalar($input,$field,$max,true,$errors,!in_array($field,['password','confirm','current_password','new_password','confirm_new_password'],true));
 if(isset($out['full_name'])&&preg_match('/[\x00-\x1f\x7f]/u',$out['full_name']))$errors['full_name']='Enter a valid text value.';
 if(isset($out['email'])&&!isset($errors['email'])){
  if(!filter_var($out['email'],FILTER_VALIDATE_EMAIL))$errors['email']='Enter a complete email address, such as name@example.com.';
  else $out['email']=strtolower($out['email']);
 }
 if(isset($out['login'])&&!isset($errors['login'])&&(preg_match('/[<>\s]/u',$out['login']) || (str_contains($out['login'],'@')&&!filter_var($out['login'],FILTER_VALIDATE_EMAIL))))$errors['login']='Enter your email address or the exact Staff ID issued to you.';
 if(isset($out['phone'])&&!isset($errors['phone'])&&(!preg_match('/^[+0-9()\- ]{7,20}$/D',$out['phone'])||!preg_match('/[0-9]/',$out['phone'])))$errors['phone']='Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.';
 $pwKey=in_array($action,['password_change','password_otp_verify'],true)?'new_password':'password';$confirm=in_array($action,['password_change','password_otp_verify'],true)?'confirm_new_password':'confirm';
 if(in_array($action,['register','reset','password_change','password_otp_verify'],true)){
  if(!isset($errors[$pwKey]))try{uamPasswordPolicy($out[$pwKey]);}catch(DomainException){$errors[$pwKey]=strlen($out[$pwKey])>uamPasswordMaxBytes()?'This password is too long.':'Meet all four password requirements.';}
  if(!isset($errors[$confirm])&&!hash_equals($out[$pwKey],$out[$confirm]))$errors[$confirm]='Enter the same new password in both fields.';
 }
 if(isset($out['token'])&&!preg_match('/^[0-9a-f]{48}$/D',$out['token']))$errors['token']='This link is invalid, expired or already used. Request a replacement.';
 if(isset($out['otp'])&&!isset($errors['otp'])&&!preg_match('/^[0-9]{6}$/D',$out['otp']))$errors['otp']='Enter the six digits from your latest code.';
 if($action==='register'){
  $out['account_role']=uamScalar($input,'account_role',20,true,$errors);
  if(!in_array($out['account_role'],['customer','organiser'],true))$errors['account_role']='Choose Customer or Organiser.';
  if($out['account_role']==='organiser')$input=array_replace($input,['age_band'=>'','gender'=>'','occupation'=>'','region'=>'','analytics_consent'=>'','interests'=>[]]);
  foreach(['age_band'=>20,'gender'=>24,'occupation'=>24,'region'=>64,'analytics_consent'=>1] as $key=>$max)$out[$key]=uamScalar($input,$key,$max,false,$errors);
  foreach(['age_band'=>uamAgeBands(),'gender'=>uamGenders(),'occupation'=>uamOccupations()] as $key=>$options)if(!isset($errors[$key])&&!array_key_exists($out[$key],$options))$errors[$key]='Choose one of the available options.';
  if(!in_array($out['analytics_consent'],['','1'],true))$errors['analytics_consent']='Choose one of the available options.';
  $interests=$input['interests']??[];
  if(!is_array($interests)||count($interests)>count(uamInterests()))$errors['interests']='Choose one of the available options.';
  else foreach($interests as $value)if(!is_string($value)||!in_array($value,uamInterests(),true))$errors['interests']='Choose one of the available options.';
  $out['interests']=isset($errors['interests'])?[]:array_values(array_unique($interests));
  if($out['region']!==''&&!preg_match('/^[\p{L}\p{N} .,_\-]{2,64}$/u',$out['region']))$errors['region']='Enter a valid region or leave it blank.';
  if($out['analytics_consent']==='1'&&$out['age_band']==='under18')$errors['analytics_consent']='Analytics consent is not collected for under-18 accounts. Leave the optional analytics checkbox unchecked.';
 }
 if($errors)throw new UamFormError($errors);
 return $out;
}
/** Allowlist safe values for this response only. Never serialize POST into session or logs. */
function uamSafeValues(array $input): array {
 $safe=[];
 foreach(['full_name'=>160,'email'=>255,'phone'=>20,'login'=>255,'age_band'=>20,'gender'=>24,'occupation'=>24,'region'=>64,'analytics_consent'=>1,'account_role'=>20,'new_email'=>255,'name'=>100] as $key=>$max){
  $errors=[];$value=uamScalar($input,$key,$max,false,$errors);if(!$errors)$safe[$key]=$value;
 }
 if(isset($input['interests'])&&is_array($input['interests']))$safe['interests']=array_values(array_filter($input['interests'],fn($v)=>is_string($v)&&in_array($v,uamInterests(),true)));
 return $safe;
}
function uamErrorFields(DomainException $error,string $action): array {
 if($error instanceof UamFormError)return $error->fields;
 $m=$error->getMessage();
 if($action==='login'){
  if($error instanceof LoginThrottled){$seconds=$error->seconds;return ['_form'=>str_replace('{seconds}',(string)$seconds,tr('Too many sign-in attempts. Try again in {seconds} seconds.'))];}
  if(preg_match('/form token|expired|already submitted/i',$m))return ['_form'=>'Please submit the form again.'];
  return ['_form'=>'Sign-in was not completed. Check your details and try again.'];
 }
 if(str_contains($m,'form token'))return ['_form'=>'This form expired or was already submitted. Review the form below and submit again.'];
 if(str_contains($m,'Sign out')||str_contains($m,'already signed'))return ['_form'=>'Sign out before starting another sign-in or recovery flow.'];
 if(str_contains($m,'Current password'))return ['current_password'=>'The current password is incorrect. Re-enter it and try again.'];
 if(str_contains($m,'Incorrect confirmation'))return ['otp'=>'The code is incorrect. Check the latest email and try again.'];
 if(str_contains($m,'Code expired'))return ['otp'=>'The code expired or reached its attempt limit. Request a new code.'];
 if(str_contains($m,'one minute'))return ['_form'=>'Wait one minute before requesting another code.'];
 if(str_contains($m,'ten minutes'))return ['_form'=>'Wait ten minutes before requesting another verification email.'];
 if(str_contains($m,'already verified'))return ['_form'=>'Your email is already verified. Continue to your account.'];
 if($action==='register')return ['email'=>'Registration could not be completed. Check your details, sign in or use password recovery.'];
 if(in_array($action,['reset','verify'],true))return ['token'=>'This link is invalid, expired or already used. Request a replacement.'];
 if(str_contains($m,'Verify your existing'))return ['_form'=>'Verify your email before requesting a password-change code.'];
 return ['_form'=>'The operation could not be completed. Reload this page and try again.'];
}
function uamFieldError(string $action,string $field): ?string {return ($GLOBALS['uam_feedback']['action']??'')===$action?($GLOBALS['uam_feedback']['errors'][$field]??null):null;}
function uamFormOpen(string $action,bool $wizard=false,array $context=[]): void {
 $GLOBALS['uam_current_form']=$action;
 $nonce=uamFormToken($action);$_SESSION['uam_forms'][$nonce]+=$context;
 $params=in_array($action,uamPhase02Actions(),true)?uamPhase02Params($action):(uamRoute($action)==='account'?['tab'=>$action==='verification_resend'?'email':'security']:[]);
 echo '<form method="post" action="'.e(url(uamRoute($action),$params)).'" data-uam-form="'.e($action).'"'.($wizard?' data-uam-wizard':'').'>'.csrfInput().'<input type="hidden" name="action" value="'.e($action).'"><input type="hidden" name="uam_form" value="'.e($nonce).'">';
 $feedback=($GLOBALS['uam_feedback']['action']??'')===$action?($GLOBALS['uam_feedback']??[]):[];
 $errors=$feedback['errors']??[];
 // A duplicate registration email is shown beside the Step 1 field, not in the summary.
 if($action==='register'&&($errors['email']??'')===UAM_REGISTRATION_DUPLICATE_EMAIL)unset($errors['email']);
 if($action==='login' && ($feedback['retry_seconds']??0)>0){
  $seconds=(int)$feedback['retry_seconds'];
  $template=tr('Try again in {seconds} seconds.');
  echo '<div class="alert alert-danger uam-error-summary uam-lock-notice" role="status" tabindex="-1"><strong>'.e(tr('Too many sign-in attempts.')).'</strong><p data-uam-countdown="'.$seconds.'" data-template="'.e($template).'" data-ready="'.e(tr('You can try signing in again.')).'">'.e(str_replace('{seconds}',(string)$seconds,$template)).'</p></div>';
 } elseif($action==='login'&&($feedback['kind']??'')==='expired'){
  echo '<div class="alert alert-danger uam-error-summary" role="alert" tabindex="-1"><strong>'.e(tr('Session expired')).'</strong><p>'.e(tr('Please submit the form again.')).'</p></div>';
 } elseif($action==='login'&&($feedback['kind']??'')==='server'){
  echo '<div class="alert alert-danger uam-error-summary" role="alert" tabindex="-1"><strong>'.e(tr('Sign in unsuccessful')).'</strong><p>'.e(tr('Sign-in is temporarily unavailable. Please try again shortly.')).'</p></div>';
 } elseif($action==='login'&&$errors){
  echo '<div class="alert alert-danger uam-error-summary" role="alert" tabindex="-1"><strong>'.e(tr('Sign in unsuccessful')).'</strong><p>'.e(tr("We couldn't sign you in. Check your details and try again.")).'</p></div>';
 } elseif($errors){echo '<div class="alert alert-danger uam-error-summary" role="alert" tabindex="-1"><strong>'.e(tr('Check the highlighted fields and try again.')).'</strong><ul>';
  foreach($errors as $field=>$message)echo '<li>'.(in_array($field,['_form','token'],true)?e(tr($message)):'<a href="#uam-'.e($action.'-'.$field).'">'.e(tr(uamLabel($field))).': '.e(tr($message)).'</a>').'</li>';
  echo '</ul></div>';
 }
 if($action!=='login')echo '<p class="small text-muted">'.e(tr('Fields marked Required must be completed. Optional fields may be left blank.')).'</p>';
}
function uamLabel(string $field): string {return ['id'=>'Selected account','event_id'=>'Event','staff_category_id'=>'Staff category','new_email'=>'New email address','name'=>'Category name','permissions'=>'Permissions','account_role'=>'Account type','role'=>'Proposed role','status'=>'Proposed status','confirmed'=>'Confirmation','identity_checked'=>'Identity check','full_name'=>'Full name','email'=>'Email address','phone'=>'Phone','login'=>'Email address or Staff ID','password'=>'Password','confirm'=>'Confirm new password','current_password'=>'Current password','new_password'=>'New password','confirm_new_password'=>'Confirm new password','otp'=>'Six-digit email code','age_band'=>'Age range (optional)','gender'=>'Gender (optional)','occupation'=>'Occupation (optional)','region'=>'Region (optional)','analytics_consent'=>'Optional analytics consent','interests'=>'Event interests (optional)'][$field]??$field;}
/** Offline English region suggestions: Malaysian locations first, then ISO 3166-1 countries/territories and Kosovo. */
function uamRegionSuggestions(): array {
 return [
  // Malaysian states, federal territories and local towns.
  'Sabah', 'Sarawak', 'Selangor', 'Johor', 'Kedah',
  'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Penang',
  'Perak', 'Perlis', 'Terengganu', 'Kuala Lumpur', 'Labuan',
  'Putrajaya', 'Kota Kinabalu', 'Sandakan', 'Tawau', 'Penampang',
  'Papar', 'Ranau', 'Semporna', 'Lahad Datu', 'Keningau',
  'Kudat', 'Tuaran', 'Beaufort', 'Kota Belud', 'Tenom',
  'Kunak', 'Kinabatangan', 'Kota Marudu', 'Pitas', 'Beluran',
  'Telupid', 'Tongod', 'Tambunan', 'Sipitang', 'Kuala Penyu',
  'Nabawan', 'Sook', 'Putatan',
  // Worldwide country and territory names (common English display names).
  'Afghanistan', 'Albania', 'Algeria', 'American Samoa', 'Andorra',
  'Angola', 'Anguilla', 'Antarctica', 'Antigua and Barbuda', 'Argentina',
  'Armenia', 'Aruba', 'Australia', 'Austria', 'Azerbaijan',
  'Bahamas', 'Bahrain', 'Bangladesh', 'Barbados', 'Belarus',
  'Belgium', 'Belize', 'Benin', 'Bermuda', 'Bhutan',
  'Bolivia', 'Bosnia and Herzegovina', 'Botswana', 'Bouvet Island', 'Brazil',
  'British Indian Ocean Territory', 'British Virgin Islands', 'Brunei', 'Bulgaria', 'Burkina Faso',
  'Burundi', 'Cambodia', 'Cameroon', 'Canada', 'Cape Verde',
  'Caribbean Netherlands', 'Cayman Islands', 'Central African Republic', 'Chad', 'Chile',
  'China', 'Christmas Island', 'Cocos Keeling Islands', 'Colombia', 'Comoros',
  'Congo - Brazzaville', 'Congo - Kinshasa', 'Cook Islands', 'Costa Rica', 'Croatia',
  'Cuba', 'Curaçao', 'Cyprus', 'Czechia', 'Denmark',
  'Djibouti', 'Dominica', 'Dominican Republic', 'Ecuador', 'Egypt',
  'El Salvador', 'Equatorial Guinea', 'Eritrea', 'Estonia', 'Eswatini',
  'Ethiopia', 'Falkland Islands', 'Faroe Islands', 'Fiji', 'Finland',
  'France', 'French Guiana', 'French Polynesia', 'French Southern Territories', 'Gabon',
  'Gambia', 'Georgia', 'Germany', 'Ghana', 'Gibraltar',
  'Greece', 'Greenland', 'Grenada', 'Guadeloupe', 'Guam',
  'Guatemala', 'Guernsey', 'Guinea', 'Guinea-Bissau', 'Guyana',
  'Haiti', 'Heard and McDonald Islands', 'Honduras', 'Hong Kong SAR China', 'Hungary',
  'Iceland', 'India', 'Indonesia', 'Iran', 'Iraq',
  'Ireland', 'Isle of Man', 'Israel', 'Italy', 'Ivory Coast',
  'Jamaica', 'Japan', 'Jersey', 'Jordan', 'Kazakhstan',
  'Kenya', 'Kiribati', 'Kosovo', 'Kuwait', 'Kyrgyzstan',
  'Laos', 'Latvia', 'Lebanon', 'Lesotho', 'Liberia',
  'Libya', 'Liechtenstein', 'Lithuania', 'Luxembourg', 'Macao SAR China',
  'Madagascar', 'Malawi', 'Malaysia', 'Maldives', 'Mali',
  'Malta', 'Marshall Islands', 'Martinique', 'Mauritania', 'Mauritius',
  'Mayotte', 'Mexico', 'Micronesia', 'Moldova', 'Monaco',
  'Mongolia', 'Montenegro', 'Montserrat', 'Morocco', 'Mozambique',
  'Myanmar', 'Namibia', 'Nauru', 'Nepal', 'Netherlands',
  'New Caledonia', 'New Zealand', 'Nicaragua', 'Niger', 'Nigeria',
  'Niue', 'Norfolk Island', 'North Korea', 'North Macedonia', 'Northern Mariana Islands',
  'Norway', 'Oman', 'Pakistan', 'Palau', 'Palestine',
  'Panama', 'Papua New Guinea', 'Paraguay', 'Peru', 'Philippines',
  'Pitcairn Islands', 'Poland', 'Portugal', 'Puerto Rico', 'Qatar',
  'Romania', 'Russia', 'Rwanda', 'Réunion', 'Samoa',
  'San Marino', 'Saudi Arabia', 'Senegal', 'Serbia', 'Seychelles',
  'Sierra Leone', 'Singapore', 'Sint Maarten', 'Slovakia', 'Slovenia',
  'Solomon Islands', 'Somalia', 'South Africa', 'South Georgia and South Sandwich Islands', 'South Korea',
  'South Sudan', 'Spain', 'Sri Lanka', 'St. Barthélemy', 'St. Helena',
  'St. Kitts and Nevis', 'St. Lucia', 'St. Martin', 'St. Pierre and Miquelon', 'St. Vincent and Grenadines',
  'Sudan', 'Suriname', 'Svalbard and Jan Mayen', 'Sweden', 'Switzerland',
  'Syria', 'São Tomé and Príncipe', 'Taiwan', 'Tajikistan', 'Tanzania',
  'Thailand', 'Timor-Leste', 'Togo', 'Tokelau', 'Tonga',
  'Trinidad and Tobago', 'Tunisia', 'Turkmenistan', 'Turks and Caicos Islands', 'Tuvalu',
  'Türkiye', 'U.S. Outlying Islands', 'U.S. Virgin Islands', 'Uganda', 'Ukraine',
  'United Arab Emirates', 'United Kingdom', 'United States', 'Uruguay', 'Uzbekistan',
  'Vanuatu', 'Vatican City', 'Venezuela', 'Vietnam', 'Wallis and Futuna',
  'Western Sahara', 'Yemen', 'Zambia', 'Zimbabwe', 'Åland Islands'
 ];
}
function uamAnalyticsAgeNote(string $id): void {echo '<p class="small text-muted" id="'.e($id).'-age-note">'.e(tr('If you select Under 18, optional analytics is unavailable. You can still use your account.')).'</p>';}
function uamChecklistLabels(string $field): array {
 return match($field){
  'full_name','name'=>['required-length'=>'Enter 1–{max} characters (fewer for some languages)','plain'=>'No HTML tags or control characters'],
  'phone'=>['phone-length'=>'Enter 7–20 characters','phone-digit'=>'Include at least 1 digit (0–9)','phone-format'=>'Only digits, spaces, +, ( ) and - are allowed'],
  'email','new_email'=>['email-format'=>'Use email format: name@example.com','length'=>'Maximum {max} characters (fewer for some languages)'],
  'confirm','confirm_new_password'=>['password-match'=>'Must match the new password'],
  'otp'=>['otp-format'=>'Enter exactly 6 digits'],
  'region'=>['region-format'=>'Leave blank or enter 2–64 letters, numbers, spaces, . , _ or -','length'=>'Maximum {max} characters (fewer for some languages)'],
  default=>[]};
}
/** Shared presentation-only live checklist; no changes to server validation. */
function uamLiveChecklist(string $id,array $rules,int $max): void {
 echo '<div class="uam-password-guide uam-input-guide" id="'.e($id).'-help" data-uam-input-guide data-input-id="'.e($id).'"><ul>';
 foreach($rules as $rule=>$label)echo '<li data-input-rule="'.e($rule).'"><span class="uam-rule-icon" aria-hidden="true">○</span><span>'.e(str_replace('{max}',(string)$max,tr($label))).'</span><span class="uam-rule-state visually-hidden"></span></li>';
 echo '</ul></div>';
}
function uamInput(string $field,string $type='text',int $max=255,string $help='',bool $required=true): void {
 $action=$GLOBALS['uam_current_form'];$id='uam-'.$action.'-'.$field;$error=uamFieldError($action,$field);$compact=$action==='login';
 $newPassword=($field==='password'&&in_array($action,['register','reset'],true))||($field==='new_password'&&in_array($action,['password_change','password_otp_verify'],true));
 if($newPassword||in_array($field,['confirm','confirm_new_password'],true))$max=min($max,uamPasswordMaxBytes());
 if($newPassword)$help='';
 $values=$GLOBALS['uam_values']??uamSafeValues($_POST);
 $value=in_array($type,['password'],true)||$field==='otp'?'':($values[$field]??'');
 $auto=match($field){'current_password'=>'current-password','password'=>$action==='login'?'current-password':'new-password','confirm','new_password','confirm_new_password'=>'new-password','otp'=>'one-time-code','email'=>'email','phone'=>'tel','full_name'=>'name','login'=>'username',default=>'off'};
 echo '<div class="mb-3">'.($compact&&$field==='password'?'<div class="login-password-row">':'').'<label class="form-label" for="'.e($id).'">'.e(tr($field==='region'?'Region':($compact&&$field==='login'?'Email or Staff ID':uamLabel($field)))).' <span class="uam-required">'.e(tr($required?'Required':'Optional')).'</span></label>'.($compact&&$field==='password'?'<a class="login-forgot-link" href="'.e(url('forgot')).'">'.e(tr('Forgot password?')).'</a></div>':'').'<div class="uam-input-row"><input class="form-control'.($error?' is-invalid':'').'" id="'.e($id).'" name="'.e($field).'" type="'.e($type).'" value="'.e($value).'" maxlength="'.$max.'" data-byte-max="'.$max.'" autocomplete="'.$auto.'"'.($required?' required':'').' aria-describedby="'.e($id).'-help '.e($id).'-error"'.($error?' aria-invalid="true"':'').($newPassword?' data-uam-new-password':'').($field==='otp'?' inputmode="numeric" pattern="[0-9]{6}"':'').($field==='phone'?' inputmode="tel"':'').($field==='region'?' data-uam-region placeholder="'.e(tr('Search or enter your region')).'"':'').($compact&&$field==='login'?' placeholder="'.e(tr('Enter your email or Staff ID')).'"':'').'>';
 if($type==='password')echo '<button type="button" class="btn btn-outline-primary" data-uam-visibility="'.e($id).'" aria-controls="'.e($id).'" aria-pressed="false">'.e(tr('Show password')).'</button>';
 echo '</div>';
 if($field==='region'){
  echo '<div class="uam-region-list" id="'.e($id).'-suggestions" role="listbox" aria-label="'.e(tr('Region')).'" hidden>';
  foreach(uamRegionSuggestions() as $i=>$region)echo '<div class="uam-region-option" role="option" aria-selected="false" id="'.e($id).'-option-'.$i.'" data-uam-region-option>'.e($region).'</div>';
  echo '</div>';
 }
 if($newPassword){
  echo '<div class="uam-password-guide" id="'.e($id).'-help" data-uam-password-guide><strong>'.e(tr('Password requirements')).'</strong><ul>';
  foreach(['length'=>'At least 12 characters','special'=>'At least 1 special character (e.g. ! @ # $)','number'=>'At least 1 number (0–9)','uppercase'=>'At least 1 uppercase letter (A–Z)'] as $rule=>$label){echo '<li data-password-rule="'.e($rule).'"><span class="uam-rule-icon" aria-hidden="true">○</span><span>'.e(tr($label)).'</span><span class="uam-rule-state visually-hidden">'.e(tr('Not met')).'</span></li>';}
  echo '</ul><span class="visually-hidden" data-uam-password-status aria-live="polite"></span></div>';
 }elseif(!$compact&&($rules=uamChecklistLabels($field))){
  uamLiveChecklist($id,$rules,$max);if($field==='name')echo '<small class="form-text">'.e(tr($help)).'</small>';
 }else{
  echo '<small class="form-text" id="'.e($id).'-help">'.e(tr($help)).'</small>';
 }
 echo '<div class="uam-field-error" id="'.e($id).'-error"'.($action==='register'&&$field==='email'?' aria-live="polite"':'').'>'.($error?e(tr($error)):'').'</div></div>';

}
function uamFormClose(string $label,string $cancel='login',array $cancelParams=[]): void {
 echo '<div class="uam-form-actions"><button type="submit" class="btn btn-primary" data-uam-submit>'.e(tr($label)).'</button>'.(($GLOBALS['uam_current_form']??'')==='login'?'':'<a class="btn btn-outline-secondary" data-uam-cancel href="'.e(url($cancel,$cancelParams)).'">'.e(tr(($GLOBALS['uam_current_form']??'')==='register'?'Discard':'Cancel')).'</a>').'</div><p class="uam-progress small" aria-live="polite"></p></form>';
}
function uamPublicForm(string $page): void {
 if($page==='register'){uamRegistrationForm();return;}
 if(in_array($page,['forgot','reset'],true)){
  echo '<p><a class="btn btn-primary" href="'.e(url('forgot')).'">'.e(tr('Request a verification code')).'</a></p>';return;
 }
 uamFormOpen($page);uamInput('login','text',255,'Staff: use your issued Staff ID.');uamInput('password','password',256);uamFormClose('Log in','home');

}
function uamRegistrationForm(): void {
 panel('Create an account');uamFormOpen('register',true);
 echo '<ol class="uam-registration-steps" aria-label="'.e(tr('Registration progress')).'">';foreach(['Personal and contact information','Optional preferences','Review and account security'] as $i=>$label)echo '<li data-uam-step-indicator><span class="uam-step-number">'.($i+1).'</span><span>'.e(tr($label)).'</span></li>';echo '</ol><p data-uam-step-status aria-live="polite"></p><fieldset data-uam-step><legend>'.e(tr('Personal and contact information')).'</legend>';
 $selected=uamSafeValues($_POST)['account_role']?:'customer';$err=uamFieldError('register','account_role');
 $roleOptions=['customer'=>['Customer','Explore events, book tickets and manage your bookings.'],'organiser'=>['Organiser','Request SICC venues, organise events and manage event submissions.']];
 echo '<fieldset class="es-auth-role-options es-register-role" aria-describedby="uam-register-account_role-error"><legend>'.e(tr('Account type')).'</legend>';
 foreach($roleOptions as $role=>[$label,$description]){
  $id=$role==='customer'?'uam-register-account_role':'uam-register-account_role-organiser';
  echo '<label for="'.$id.'"><input id="'.$id.'" required type="radio" name="account_role" value="'.$role.'"'.($selected===$role?' checked':'').($err?' aria-invalid="true"':'').' aria-labelledby="'.$id.'-title" aria-describedby="'.$id.'-description uam-register-account_role-error"><span class="es-register-role-copy"><strong class="es-register-role-title" id="'.$id.'-title">'.e(tr($label)).'</strong><span class="es-register-role-description" id="'.$id.'-description">'.e(tr($description)).'</span></span></label>';
 }
 echo '<div class="uam-field-error es-auth-role-error" id="uam-register-account_role-error">'.e(tr($err??'')).'</div></fieldset>';
 uamInput('full_name','text',160,'Enter your name, up to 160 characters.');uamInput('email','email',255,'Enter a complete email address, such as name@example.com.');uamInput('phone','tel',20,'Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.');echo '</fieldset>';
 echo '<fieldset data-uam-step><legend>'.e(tr('Optional preferences')).'</legend><p data-es-organiser-preferences hidden>'.e(tr('Optional event preferences are available to Customer accounts only.')).'</p><div data-es-customer-preferences><p>'.e(tr('Preferences are optional. They are saved only with your consent.')).'</p>';
 $safe=uamSafeValues($_POST);$action='register';
 foreach(['age_band'=>uamAgeBands(),'gender'=>uamGenders(),'occupation'=>uamOccupations()] as $field=>$options){$id='uam-register-'.$field;$err=uamFieldError($action,$field);echo '<div class="mb-3"><label for="'.$id.'" class="form-label">'.e(tr(uamLabel($field))).'</label><select class="form-select" name="'.$field.'" id="'.$id.'" aria-describedby="'.$id.'-error"'.($err?' aria-invalid="true"':'').'>';
  foreach($options as $value=>$label)echo '<option value="'.e($value).'"'.(($safe[$field]??'')===$value?' selected':'').'>'.e(tr($label)).'</option>';echo '</select><div class="uam-field-error" id="'.$id.'-error">'.e(tr($err??'')).'</div></div>';
 }
 uamInput('region','text',64,'Search, select or enter your region. You may leave it blank.',false);
 echo '<fieldset id="uam-register-interests" tabindex="-1" aria-describedby="uam-register-interests-error"'.(uamFieldError($action,'interests')?' aria-invalid="true"':'').'><legend class="form-label">'.e(tr('Event interests (optional)')).'</legend>';
 foreach(uamInterests() as $interest)echo '<label class="form-check"><input type="checkbox" class="form-check-input" name="interests[]" value="'.e($interest).'"'.(in_array($interest,$safe['interests']??[],true)?' checked':'').'> '.e(tr($interest)).'</label>';
 echo '<div class="uam-field-error" id="uam-register-interests-error">'.e(tr(uamFieldError($action,'interests')??'')).'</div></fieldset><label class="form-check my-3"><input class="form-check-input" id="uam-register-analytics_consent" type="checkbox" name="analytics_consent" value="1"'.(($safe['analytics_consent']??'')==='1'?' checked':'').' aria-describedby="uam-register-analytics_consent-error uam-register-analytics_consent-age-note"'.(uamFieldError($action,'analytics_consent')?' aria-invalid="true"':'').'> '.e(tr('I agree to optional aggregated event-interest analysis. I can withdraw consent in My Account.')).'</label><div class="uam-field-error" id="uam-register-analytics_consent-error">'.e(tr(uamFieldError($action,'analytics_consent')??'')).'</div>';uamAnalyticsAgeNote('uam-register-analytics_consent');echo '</div></fieldset>';
 echo '<fieldset data-uam-step><legend>'.e(tr('Review and account security')).'</legend><p>'.e(tr('Review your details before creating your account. You can go back to correct them.')).'</p><dl data-uam-review></dl>';
 uamInput('password','password',200,'Meet all four password requirements.');uamInput('confirm','password',200,'Enter the same new password in both fields.');echo '</fieldset><div class="uam-form-actions" data-uam-wizard-controls hidden><button class="btn btn-outline-primary" type="button" data-uam-back>'.e(tr('Back')).'</button><button class="btn btn-primary" type="button" data-uam-next>'.e(tr('Next')).'</button></div>';
 uamFormClose('Create an account','home');endPanel();
}
/** Contextual response, no untrusted exception message is displayed. */
function uamRecover(string $page,DomainException $error): bool {
 if(!uamScopedRequest($page))return false;
 if(in_array($_POST['action']??'',uamPhase02Actions(),true)||in_array($page,['uam','account'],true)&&!in_array($_POST['action']??'',['password_change','password_otp_send','password_otp_verify','verification_resend'],true)){
  $recoveryLevel=ob_get_level();ob_start();try{$handled=uamPhase02Recover($page,$error);$html=(string)ob_get_clean();echo $html;return $handled;}
  catch(Throwable $renderError){while(ob_get_level()>$recoveryLevel)ob_end_clean();unset($GLOBALS['uam_values']);uamUnexpected($page,$renderError);return true;}
 }
 $action=is_string($_POST['action']??null)&&in_array($_POST['action'],uamPhaseActions(),true)?$_POST['action']:$page;
 $kind='unsuccessful';
 if($action==='login'){
  if($error instanceof LoginThrottled)$kind='locked';
  else{
   $message=$error instanceof UamFormError?implode(' ',array_filter($error->fields,'is_string')):$error->getMessage();
   if(preg_match('/form token|expired|already submitted/i',$message))$kind='expired';
  }
 }
 $GLOBALS['uam_feedback']=['action'=>$action,'errors'=>uamErrorFields($error,$action),'retry_seconds'=>$action==='login'&&$error instanceof LoginThrottled?$error->seconds:0,'kind'=>$kind];
 $destination=$action==='verify'?'verify':uamRoute($action);
 if(in_array($destination,['account','logout'],true)&&!user()){$destination='login';$GLOBALS['uam_feedback']=['action'=>'login','errors'=>['_form'=>'Your session ended. Sign in again; unsent security fields have been cleared.']];}
 $_GET['page']=$destination;if($destination==='account')$_GET['tab']=$action==='verification_resend'?'email':'security';
 layoutTop($destination==='register'?'Register Account':'Account assistance');
 if(user()&&in_array($destination,['register','login','forgot','reset'],true)){echo '<p>'.e(tr('Sign out before starting another sign-in or recovery flow.')).'</p><a href="'.e(url('logout')).'">'.e(tr('Sign out')).'</a>';}
 elseif($destination==='verify'){
  $guidance=$error instanceof UamFormError?($GLOBALS['uam_feedback']['errors']['token']??'This link is invalid, expired or already used. Request a replacement.'):'This link is invalid, expired or already used. Request a replacement.';
  echo '<div class="alert alert-warning uam-error-summary" role="alert" tabindex="-1">'.e(tr($guidance)).'</div><p>'.e(tr('Sign in to request another verification email from Account.')).'</p><a class="btn btn-primary" href="'.e(url(user()?'account':'login',user()?['tab'=>'email']:[])).'">'.e(tr('Continue')).'</a>';
 }
 elseif(in_array($destination,['account','logout'],true)){
  // A verified account no longer renders the resend form. Preserve its recovery feedback.
  if($action==='verification_resend' && !empty(user()['verified_at'])){
   echo '<div class="alert alert-warning uam-error-summary" role="alert" tabindex="-1">';
   foreach($GLOBALS['uam_feedback']['errors'] as $text)echo '<p>'.e(tr($text)).'</p>';
   echo '</div>';
  }
  uamView($destination);
 }
 // Use the same sign-in/recovery shell on GET and validation failures.
 elseif(in_array($destination,['login','forgot'],true))loginScreensView($destination);
 else uamPublicForm($destination);
 layoutBottom();return true;
}
/** This fallback avoids database-backed page state after an unexpected request failure. */
function uamUnexpected(string $page,?Throwable $error=null): void {
 $details=$error?get_class($error).' code='.$error->getCode().' message='.preg_replace('/[\r\n]+/',' ',$error->getMessage()):'exception details unavailable';
 error_log('[T4Y] UAM request failed; '.$details);
 if(!headers_sent())http_response_code(500);
 if($page==='login'){
  $GLOBALS['uam_feedback']=['action'=>'login','errors'=>['_form'=>'Sign-in is temporarily unavailable. Please try again shortly.'],'retry_seconds'=>0,'kind'=>'server'];
  $GLOBALS['uam_values']=uamSafeValues($_POST);
  layoutTop('Sign in',null,true);loginScreensView('login',false);layoutBottom(null,true);return;
 }
 $reference=strtoupper(bin2hex(random_bytes(6)));
 echo '<!doctype html><html lang="'.e(localeCode()).'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.e(APP_NAME).' · '.e(tr($page==='register'?'Register Account':'Account assistance')).'</title><link rel="stylesheet" href="assets/bootstrap.min.css"><link rel="stylesheet" href="assets/style.css"><link rel="stylesheet" href="assets/uam-auth.css"><link rel="stylesheet" href="assets/role-workspace.css"></head><body><main class="container py-4"><h1>'.e($page==='register'?tr('Register Account'):APP_NAME).'</h1><div class="alert alert-danger" role="alert">'.e(tr('We could not confirm completion. Check your account before repeating this action.')).'<br>'.e(tr('Diagnostic reference')).': '.e($reference).'</div>';
 if(in_array($page,['register','login','forgot','reset'],true))uamPublicForm($page);
 else echo '<a class="btn btn-primary" href="'.e(url('login')).'">'.e(tr('Sign in')).'</a> <a href="'.e(url('account',['tab'=>'security'])).'">'.e(tr('My Account')).'</a>';
 echo '</main>';uamClientAssets();echo '</body></html>';
}
function uamClientAssets(): void {
 $labels=[];foreach(['This password is too long.','Met','Not met','{count} of 4 requirements met.','Show password','Hide password','Processing…','Discard your unsaved changes?','Sign out of this session? Unsaved changes will be discarded.','Complete this required field.','Enter a complete email address, such as name@example.com.','Use 7–20 characters: digits, spaces, +, parentheses or hyphens; include digits.','Meet all four password requirements.','Enter the same new password in both fields.','Enter the six digits from your latest code.','This value is too long. Follow the limit shown below.','Enter a valid text value.','Enter your email address or the exact Staff ID issued to you.','Enter a valid region or leave it blank.','Analytics consent is not collected for under-18 accounts. Leave the optional analytics checkbox unchecked.','Step','of','Not provided','Preferences will not be saved without consent.','Check the highlighted fields and try again.','Choose a valid record from the available results.','Choose at least one valid permission.','Review the information and confirm this operation.','Copied','Copy the selected text manually.','Language changed. Your registration progress is preserved.','Language could not be changed. Your details are still here. Please try again.',UAM_REGISTRATION_DUPLICATE_EMAIL,UAM_STAFF_DUPLICATE_EMAIL,'We couldn’t check your email. Please try again.'] as $label)$labels[$label]=tr($label);
 echo '<script type="application/json" id="uam-client-labels">'.json_encode($labels,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).'</script><script src="assets/uam-auth.js?v='.e((string)filemtime(dirname(__DIR__).'/assets/uam-auth.js')).'" defer></script>';
}
