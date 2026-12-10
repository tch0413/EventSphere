<?php
declare(strict_types=1);
require __DIR__.'/uam_password_countdown_unit.php';
require_once dirname(__DIR__).'/app/uam_phase02_rules.php';
$GLOBALS['uam_feedback']=[];
foreach(['register','research_profile'] as $action){
 $GLOBALS['uam_current_form']=$action;
 $GLOBALS['uam_values']=['region'=>'Kota Kinabalu'];
 ob_start();uamInput('region','text',64,'Search, select or enter your region. You may leave it blank.',false);$html=ob_get_clean();
 verify(str_contains($html,'data-uam-region placeholder=')&&str_contains($html,'<div class="uam-region-list" id="uam-'.$action.'-region-suggestions" role="listbox"')&&!str_contains($html,'<datalist'),$action.' inline region list connected');
 verify(str_contains($html,'value="Kota Kinabalu"')&&str_contains($html,'>Sabah</div>')&&!str_contains($html,'Maximum UTF-8'),$action.' suggestions and concise guidance');
}
verify(count(uamRegionSuggestions())===count(array_unique(uamRegionSuggestions())),'Unique region suggestions');
verify(uamResearchInput(['analytics_consent'=>'1','age_band'=>'18-24','region'=>'Singapore'])['region']==='Singapore','Custom region accepted');
verify(!uamResearchInput(['age_band'=>'under18','region'=>'Sabah'])['consent'],'Under-18 no-consent registration allowed');
try{uamResearchInput(['analytics_consent'=>'1','age_band'=>'under18']);verify(false,'Under-18 opt-in rejected');}catch(DomainException){verify(true,'Under-18 opt-in rejected');}
foreach(['ms','zh-CN','zh-TW'] as $locale)foreach(['Region','Search or enter your region','Search, select or enter your region. You may leave it blank.','If you select Under 18, optional analytics is unavailable. You can still use your account.'] as $label)verify(uamTranslation($label,$locale)!==null,$locale.' '.$label);

$js=file_get_contents(dirname(__DIR__).'/assets/uam-auth.js');
$css=file_get_contents(dirname(__DIR__).'/assets/uam-auth.css');
verify(str_contains($js,"footer.append(left,right)")&&str_contains($js,'right.append(next,submitButton)'), 'Wizard footer groups Next and final submit on right');
verify(str_contains($css,'.uam-wizard-primary{margin-inline-start:auto;justify-content:flex-end}'), 'Primary action aligned to right');
verify(str_contains($css,'.uam-region-list{display:block;width:100%;max-height:13rem;overflow-y:auto'), 'Region list is bounded and below input');

$regions=uamRegionSuggestions();
verify(count($regions)===293,'Worldwide and Malaysian suggestion count');
foreach(['Malaysia','United Kingdom','United States','United Arab Emirates','Singapore','Japan','China','India','Australia','Brazil','South Africa','Canada','New Zealand','Indonesia','Ivory Coast','Kosovo','Sook'] as $name)verify(in_array($name,$regions,true),'Region available: '.$name);
$register=['account_role'=>'customer','full_name'=>'Example User','email'=>'sample@example.test','phone'=>'0123456789','password'=>'Abcdefghij1!','confirm'=>'Abcdefghij1!','age_band'=>'18-24','analytics_consent'=>'1'];
foreach($regions as $name){
 verify(uamValidateInput('register',$register+['region'=>$name])['region']===$name && uamResearchInput(['analytics_consent'=>'1','age_band'=>'18-24','region'=>$name])['region']===$name,'Region accepted by both server validators: '.$name);
}
