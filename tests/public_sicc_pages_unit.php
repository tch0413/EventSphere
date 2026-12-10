<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$_SESSION=[];$_GET=[];
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/public_home.php';
require_once dirname(__DIR__).'/app/experience_ui.php';
require_once dirname(__DIR__).'/shared/FloorDirectory.php';
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function user():?array{return null;}
function all(string $sql,array $params=[]):array{return [['name'=>'Mabul','code'=>'MABUL','level_no'=>2,'capacity'=>20,'status'=>'active'],['name'=>'Washroom','code'=>'WASH','level_no'=>2,'capacity'=>20,'status'=>'active'],['name'=>'Madai','code'=>'MADAI','level_no'=>5,'capacity'=>20,'status'=>'inactive']];}
function check(bool $ok,string $label):void{if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function render(callable $fn):string{ob_start();try{$fn();return (string)ob_get_contents();}finally{ob_end_clean();}}
$html=render('homeAboutVenue');check(substr_count($html,'class="sicc-feature-card"')===3,'Three fully clickable photographic cards');
check(str_contains($html,'Different types of events at SICC')&&str_contains($html,'page=public_venues')&&str_contains($html,'page=previous_events'),'Approved text and destinations');
check(str_contains($html,'google.com/maps/search/')&&str_contains($html,'target="_blank" rel="noopener noreferrer"')&&str_contains($html,'88400 Kota Kinabalu'),'Address and map link');
check(str_contains($html,'60,514 m²')&&str_contains($html,'5,000')&&str_contains($html,'2020'),'SICC facts retained');
check(!str_contains($html,'Capacity depends on layout and venue approval.')&&!str_contains($html,'KePKAS'),'Homepage source note removed');
$html=render('siccPublicGallery');check(substr_count($html,'class="sicc-gallery-card"')===10&&!str_contains($html,'sicc-event-track'),'Ten category cards in a grid');
foreach(siccGalleryItems() as $key=>$label)check(is_file(dirname(__DIR__).'/assets/sicc-gallery/'.$key.'.webp')&&str_contains($html,$label),'Gallery asset: '.$label);
check(!str_contains($html,'Illustrative event gallery')&&str_contains($html,'Representative images')&&str_contains($html,'https://siccsabah.com/photo-gallery/')&&!str_contains($html,'Book now'),'Gallery is read-only with concise image disclosure');
check(str_contains($html,'class="sicc-public-back btn"'),'Back to homepage is a button-styled link');
foreach(['conference','convention','exhibition','workshop','concert','culture','corporate','banquet'] as $key){$size=getimagesize(dirname(__DIR__).'/assets/sicc-gallery/'.$key.'.webp');check($size!==false&&$size[0]>=750,'Higher-resolution asset: '.$key);}
$html=render('siccPublicVenues');check(str_contains($html,'Mabul')&&!str_contains($html,'Washroom')&&!str_contains($html,'Madai'),'Public listing includes active eligible venues only');
check(!str_contains($html,'<form')&&str_contains($html,'page=floor'),'No public reservation actions');
$html=render('siccPublicFooter');check(substr_count($html,'<a ')===3&&str_contains($html,'page=refund_policy_info')&&str_contains($html,'page=about_us')&&str_contains($html,'page=contact_us'),'Exactly three footer links');
$html=render(fn()=>siccPublicInfo('refund_policy_info'));check(str_contains($html,'RM50')&&str_contains($html,'Only applicable to events that need to purchase tickets.')&&str_contains($html,'100%')&&str_contains($html,'25%')&&str_contains($html,'0%')&&!str_contains($html,'<form'),'Refund information and example only');
$html=render(fn()=>siccPublicInfo('contact_us'));check(str_contains($html,'sales@siccsabah.com')&&str_contains($html,'+60 88-206 000'),'Official contact information');
foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;check(siccPublicText('Different types of events at SICC')!=='Different types of events at SICC'&&siccPublicText('Refund Policy')!=='Refund Policy','Translations: '.$locale);}
$src=file_get_contents(dirname(__DIR__).'/modules/Event.php');check(str_contains($src,"siccPublicText('Explore SICC')")&&!str_contains($src,'homeEventSection($previous,true)'),'Homepage previous carousel removed');

check(preg_match('/<div class="sicc-hero-actions">[^\n]*?<\/div>/', $src,$hero)===1&&!str_contains($hero[0],'→')&&str_contains($hero[0],'#upcoming-events')&&str_contains($hero[0],'#about-sicc'),'Hero buttons retain destinations without arrows');

$_SESSION['locale']='en';
$html=render(fn()=>siccPublicInfo('refund_policy_info'));
foreach(['1. Eligibility','2. Default refund rates','3. Fees and calculation','4. Cancellation, postponement and rescheduling','5. Request and review process','6. Withdrawal and settlement','14 days','RM55','simulated'] as $term)check(str_contains($html,$term),'Expanded refund information: '.$term);
$html=render(fn()=>siccPublicInfo('about_us'));
foreach(['One platform for SICC events','Customers:','Organisers:','Staff and administrators:','Our purpose','not an official SICC service'] as $term)check(str_contains($html,$term),'Expanded About Us: '.$term);
check(!str_contains($html,'<h1>'),'Public info uses the shared layout heading only');
foreach(['ms','zh-CN','zh-TW'] as $locale){$_SESSION['locale']=$locale;check(siccPublicText('One platform for SICC events')!=='One platform for SICC events'&&siccPublicText('4. Cancellation, postponement and rescheduling')!=='4. Cancellation, postponement and rescheduling'&&tr('Register Account')!=='Register Account','Expanded page labels translated: '.$locale);}
$js=file_get_contents(dirname(__DIR__).'/assets/uam-auth.js');
check(str_contains($js,"form.getAttribute('action')")&&!str_contains($js,'fetch(form.action,'),'Email preflight avoids form action field shadowing');
