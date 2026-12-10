<?php
declare(strict_types=1);
// Build-time only. Never translates a live web page, user record or form submission.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require_once __DIR__.'/../app/international_i18n.php';
/** Extract literal first arguments of UI translation calls and legacy dictionary keys.
 * This deliberately excludes arbitrary HTML, SQL, config files, storage and database content.
 */
function esCatalogSources(string $root): array {
 $functions=['tr','esUiText','roleWorkspaceText','homeCopy','siccPublicText','venueText','vmText','vaText','oeText','oeReportCopy','checkinText','bookingText','bookingManagementText','careTranslate','careText','careDashText','adminAccountLabel','workspaceText','esInsightsText','esAnalyticsText'];
 $keys=[];
 $accept=static function(string $s)use(&$keys):void{if(strlen($s)<=4000&&preg_match('/[A-Za-z]/',$s)&&!preg_match('/[<>\x00-\x1f\x7f]/',$s))$keys[$s]=true;};
 $literal=static function(array $t):string{$s=substr($t[1],1,-1);return $t[1][0]==="'"?str_replace(["\\'","\\\\"],["'","\\"],$s):stripcslashes($s);};
 foreach(['app','shared','modules','features'] as $dir)foreach(glob($root.'/'.$dir.'/*.php')?:[] as $path){
  // No auth configuration, secrets or arbitrary data files are read by the generator.
  if(preg_match('/(?:config|security|delivery|recovery|otp|core|domain|international_i18n)\.php$/i',$path))continue;
  $tokens=array_values(array_filter(token_get_all((string)file_get_contents($path)),static fn($t)=>!is_array($t)||!in_array($t[0],[T_WHITESPACE,T_COMMENT,T_DOC_COMMENT],true)));
  $n=count($tokens);
  $str=static fn($t)=>is_array($t)&&$t[0]===T_CONSTANT_ENCAPSED_STRING;
  for($i=0;$i<$n;$i++){
   $t=$tokens[$i];
   if(is_array($t)&&$t[0]===T_STRING&&in_array($t[1],$functions,true)&&($tokens[$i+1]??null)==='('&&$str($tokens[$i+2]??null)&&in_array($tokens[$i+3]??null,[')',','],true))$accept($literal($tokens[$i+2]));
   // Existing four-language associative dictionaries, or three-language display dictionaries.
   if(!$str($t)||!is_array($tokens[$i+1]??null)||$tokens[$i+1][0]!==T_DOUBLE_ARROW||($tokens[$i+2]??null)!=='['||!$str($tokens[$i+3]??null))continue;
   $first=$literal($tokens[$i+3]);
   if(in_array($first,['en','ms','zh-CN','zh-TW'],true)&&is_array($tokens[$i+4]??null)&&$tokens[$i+4][0]===T_DOUBLE_ARROW){$accept($literal($t));continue;}
   if(($tokens[$i+4]??null)===','&&$str($tokens[$i+5]??null)&&($tokens[$i+6]??null)===','&&$str($tokens[$i+7]??null)&&($tokens[$i+8]??null)===']'&&preg_match('/\p{Han}/u',$literal($tokens[$i+5])))$accept($literal($t));
  }
 }
 // The two legacy UAM catalog formats do not use associative keys.
 foreach(glob($root.'/app/uam*_i18n.php')?:[] as $path){
  foreach(file($path,FILE_IGNORE_NEW_LINES)?:[] as $line){
   if(substr_count($line,'|')===3&&!str_contains($line,'$')&&preg_match('/\p{Han}/u',$line))$accept(explode('|',$line,2)[0]);
   if(preg_match('/^\s*\[\s*([\'\"])(.*?)\1\s*,\s*([\'\"])(.*?)\3\s*,\s*([\'\"])(.*?)\5/u',$line,$m)&&preg_match('/\p{Han}/u',$m[6]))$accept($m[2]);
  }
 }
 foreach(esLocaleNames() as $locale=>$name)foreach(esInternationalCatalog($locale) as $key=>$unused)$accept($key);
 $result=array_keys($keys);sort($result,SORT_STRING);return $result;
}
function esCatalogJson(array $data): string {return json_encode((object)$data,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n";}
function esCatalogMain(array $argv): void {
 $root=dirname(__DIR__);$mode=$argv[1]??'export';$keys=esCatalogSources($root);
 if($mode==='export'){echo esCatalogJson(array_combine($keys,$keys));return;}
 $locale=$argv[2]??'';
 if(!esIsInternationalLocale($locale))throw new RuntimeException('Choose a supported additional locale.');
 $existing=esInternationalCatalog($locale);
 if($mode==='coverage'){echo count(array_intersect($keys,array_keys($existing))).' / '.count($keys)." extracted phrases\n";return;}
 if($mode!=='translate')throw new RuntimeException('Use export, coverage LOCALE or translate LOCALE.');
 if(!extension_loaded('curl'))throw new RuntimeException('PHP cURL extension required.');
 // Explicit CLI opt-in. Fixed loopback only; no app data, credentials or requests sent externally.
 $endpoint='http://127.0.0.1:5000/translate';$missing=array_values(array_diff($keys,array_keys($existing)));$draft=$existing;$skipped=0;
 foreach(array_chunk($missing,25) as $batch){
  $ch=curl_init($endpoint);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROXY=>'',CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>120,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['q'=>$batch,'source'=>'en','target'=>$locale,'format'=>'text'],JSON_THROW_ON_ERROR)]);
  $raw=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
  if(!is_string($raw)||$status!==200)throw new RuntimeException('Local translation service unavailable or language unsupported; no catalog overwritten.');
  $result=json_decode($raw,true)['translatedText']??null;if(!is_array($result)||count($result)!==count($batch))throw new RuntimeException('Unexpected translation response.');
  foreach($batch as $i=>$source){if(esTranslationValid($source,$result[$i]??null))$draft[$source]=$result[$i];else $skipped++;}
 }
 ksort($draft,SORT_STRING);fwrite(STDERR,"Draft only; $skipped entries skipped. Review before replacing the locale pack.\n");echo esCatalogJson($draft);
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){try{esCatalogMain($argv);}catch(Throwable $e){fwrite(STDERR,$e->getMessage()."\n");exit(1);}}
