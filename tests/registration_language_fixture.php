<?php
declare(strict_types=1);
// Offline rendering fixture only. Never serve it through Apache.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/app/uam_phase2.php';
require_once dirname(__DIR__).'/app/uam_forms.php';
require_once dirname(__DIR__).'/app/i18n.php';
function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]): string {return '?'.http_build_query(['page'=>$page]+$params);}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
function panel(string $heading):void {echo '<section class="card"><h2>'.e(tr($heading)).'</h2>';}
function endPanel():void {echo '</section>';}
$_GET=[];$_POST=[];$_SESSION=['locale'=>$argv[1]??'en'];
$lang=localeCode();
echo '<!doctype html><html lang="'.e($lang).'"><head><title>'.e(tr('Register')).'</title></head><body><header class="site-header"><button id="languageSelector">'.e(localeName()).'</button>';
foreach(['en','ms','zh-CN','zh-TW'] as $code)echo '<a class="language-option" href="'.e(url('register',['lang'=>$code])).'">'.e(localeName($code)).'</a>';
echo '</header><main id="main-content"><h1>'.e(tr('Register')).'</h1>';uamRegistrationForm();echo '</main><footer class="site-footer">'.e(tr('SICC events only')).'</footer>';uamClientAssets();echo '</body></html>';
