<?php
declare(strict_types=1);

$_SESSION=['locale'=>'en','login_portal'=>'customer'];
$fixtureUser=null;
function user(): ?array {global $fixtureUser;return $fixtureUser;}
function hasRole(string $role): bool {global $fixtureUser;return $fixtureUser!==null&&in_array($role,$fixtureUser['roles'],true);}
function isAdmin(): bool {return hasRole('admin');}
function staffPermissions(?array $u=null): array {return $u['permissions']??[];}
require_once dirname(__DIR__).'/app/core.php';
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/layout.php';

function backgroundAssert(bool $ok,string $label): void {
 if(!$ok){fwrite(STDERR,"FAIL $label\n");exit(1);}
 echo "PASS $label\n";
}

$excluded=['support','policy','staffhelp','account','notifications','mfa','forgot','reset'];
foreach($excluded as $page){
 $_GET=['page'=>$page];
 ob_start();layoutTop('Test page');layoutBottom();$html=(string)ob_get_clean();
 backgroundAssert(!globalBackgroundRouteEnabled($page),'Route exclusion is registered for '.$page);
 backgroundAssert(!str_contains($html,'es-global-background-enabled'),'No redesigned body background on '.$page);
 backgroundAssert(!str_contains($html,'es-global-background-photo'),'No background component rendered on '.$page);
 backgroundAssert(!str_contains($html,'global-background.css'),'No background stylesheet loaded on '.$page);
}

$scenarios=[
 ['home',null,'customer'],
 ['dashboard',['id'=>1,'full_name'=>'Customer','roles'=>['customer'],'permissions'=>[]],'customer'],
 ['dashboard',['id'=>2,'full_name'=>'Admin','roles'=>['admin'],'permissions'=>[]],'admin'],
 ['events',['id'=>3,'full_name'=>'Organiser','roles'=>['organiser'],'permissions'=>[]],'organiser'],
 ['staff_tasks',['id'=>4,'full_name'=>'Staff','roles'=>['staff'],'permissions'=>[]],'staff'],
 ['login',null,'customer'],
];
foreach($scenarios as [$page,$fixtureUser,$portal]){
 $_SESSION['login_portal']=$portal;$_GET=['page'=>$page];
 ob_start();layoutTop('Test page');layoutBottom();$html=(string)ob_get_clean();
 backgroundAssert(globalBackgroundRouteEnabled($page),'Background route enabled for '.$portal.' '.$page);
 backgroundAssert(str_contains($html,'class="es-global-background"')&&str_contains($html,'es-global-background-enabled'),'Shared background component rendered for '.$portal.' '.$page);
 backgroundAssert(str_contains($html,'assets/global-background.css')&&str_contains($html,'assets/venues/sipadan-i-iii.webp'),'Local background stylesheet and photo linked for '.$portal.' '.$page);
}

$photo=dirname(__DIR__).'/assets/venues/sipadan-i-iii.webp';
backgroundAssert(is_file($photo)&&filesize($photo)<=300000,'Background photograph is a locally stored optimized WebP');
$backgroundMarkup=renderBackgroundMarkupForTest();
backgroundAssert(str_contains($backgroundMarkup,'aria-hidden="true"')&&str_contains($backgroundMarkup,'<svg'),'Decorative background remains hidden from assistive technology');

function renderBackgroundMarkupForTest(): string {
 ob_start();renderGlobalBackground();return (string)ob_get_clean();
}
echo "PASS Global background route and layout smoke test complete.\n";
