<?php
declare(strict_types=1);
/** Single registry; locale packs contain full messages, never word substitutions. */
function esLocaleNames(): array {
 return ['en'=>'English','ms'=>'Bahasa Melayu','zh-CN'=>'简体中文','zh-TW'=>'繁體中文',
 'id'=>'Bahasa Indonesia','fr'=>'Français','de'=>'Deutsch','es'=>'Español','ar'=>'العربية','ja'=>'日本語','ko'=>'한국어'];
}
function esIsInternationalLocale(string $locale): bool {
 return isset(esLocaleNames()[$locale])&&!in_array($locale,['en','ms','zh-CN','zh-TW'],true);
}
function esLocaleDirection(string $locale): string {return $locale==='ar'?'rtl':'ltr';}
function esInternationalCatalog(string $locale): array {
 static $catalogs=[];
 if(!esIsInternationalLocale($locale))return [];
 if(!isset($catalogs[$locale])){
  $path=__DIR__.'/locales/'.$locale.'.json';
  $raw=is_file($path)?file_get_contents($path):false;
  $data=is_string($raw)?json_decode($raw,true):null;
  $catalogs[$locale]=is_array($data)?$data:[];
 }
 return $catalogs[$locale];
}
/** Keep identifiers and placeholders unchanged; callers still escape HTML as before. */
function esTranslationTokens(string $text): array {
 preg_match_all('/\{[a-zA-Z0-9_]+\}|%\d*\$?[sdif]|(?:EventSphere|SICC|MYR|MYT|RM\d+|QR|OTP|MFA)|\d+(?:[.,]\d+)*%?/u',$text,$matches);
 $tokens=$matches[0];sort($tokens,SORT_STRING);return $tokens;
}
function esTranslationValid(string $source,mixed $value): bool {
 return is_string($value)&&trim($value)!==''&&strlen($value)<=max(512,strlen($source)*8)&&preg_match('//u',$value)===1
 &&!preg_match('/[<>\x00-\x1f\x7f]/',$value)&&esTranslationTokens($source)===esTranslationTokens($value);
}
function esInternationalText(string $label,string $locale): string {
 $value=esInternationalCatalog($locale)[$label]??null;
 return esTranslationValid($label,$value)?$value:$label;
}
