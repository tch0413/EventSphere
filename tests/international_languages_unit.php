<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$_SESSION=[];$_GET=[];
require_once __DIR__.'/../app/i18n.php';
require_once __DIR__.'/../app/experience_ui.php';
require_once __DIR__.'/../app/public_home.php';
require_once __DIR__.'/../app/role_workspace.php';
require_once __DIR__.'/../scripts/build_locale_catalog.php';
function checkInternational(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);echo "PASS $message\n";}
checkInternational(count(esLocaleNames())===11,'Eleven language options');
foreach(esLocaleNames() as $locale=>$name){
 $_GET['lang']=$locale;checkInternational(localeCode()===$locale&&localeName()===$name,'Locale selection and persistence: '.$locale);
 if(!esIsInternationalLocale($locale))continue;
 $catalog=esInternationalCatalog($locale);
 checkInternational(count($catalog)>=70,'Starter catalog: '.$locale);
 foreach($catalog as $key=>$value)if(!esTranslationValid($key,$value))throw new RuntimeException('Invalid catalog entry: '.$locale.' '.$key);
 checkInternational(tr('Explore events')!=='Explore events'&&esUiText('Loading')!=='Loading'&&homeCopy('Discover Events')!=='Discover Events'&&roleWorkspaceText('Main menu')!=='Main menu','Shared translation paths: '.$locale);
 checkInternational(tr('Unknown untranslated content')==='Unknown untranslated content'&&str_contains(tr('{app} homepage'),APP_NAME),'Safe English fallback and brand replacement: '.$locale);
}
$_GET['lang']='../../config';checkInternational(localeCode()==='ko','Invalid locale cannot alter session or load arbitrary files');
checkInternational(esLocaleDirection('ar')==='rtl'&&esLocaleDirection('ja')==='ltr','Arabic direction');
checkInternational(!esTranslationValid('Refund 50%','Refund 100%')&&!esTranslationValid('Hello {name}','Bonjour')&&!esTranslationValid('Hello','<script>'),'Reject modified amounts, missing placeholders and markup');
$keys=esCatalogSources(dirname(__DIR__));checkInternational(in_array('Explore events',$keys,true)&&in_array('Choose tickets',$keys,true)&&count($keys)>100,'Expandable static phrase extraction');
