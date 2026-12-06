<?php
declare(strict_types=1);
/** Explicit private local demonstration mode. Never package the opt-in marker for hosting. */
function demoEmailRequestIsLocal(array $server): bool {
 return in_array($server['REMOTE_ADDR']??'', ['127.0.0.1','::1'],true)
  && in_array(strtolower((string)($server['HTTP_HOST']??'')),['localhost','localhost:80','localhost:443','127.0.0.1','127.0.0.1:80','127.0.0.1:443','[::1]','[::1]:80','[::1]:443'],true)
  && !isset($server['HTTP_FORWARDED']) && !isset($server['HTTP_X_FORWARDED_FOR']) && !isset($server['HTTP_X_FORWARDED_HOST']) && !isset($server['HTTP_X_REAL_IP']) && !isset($server['HTTP_X_FORWARDED_PROTO']);
}
function demoEmailMarker(): bool {return is_file(dirname(__DIR__).'/storage/development/demo_no_email_verification.enabled');}
function demoEmailPolicyEnabled(array $server,bool $marker,string $mode,string $host,string $name,bool $web): bool {
 return $web && $marker && demoEmailRequestIsLocal($server) && $mode==='local' && in_array($host,['127.0.0.1','localhost','::1'],true) && $name==='eventsphere_tidb_retry';
}
function demoEmailMode(): bool {
 if(!demoEmailMarker()||!function_exists('cfg'))return false;
 return demoEmailPolicyEnabled($_SERVER,true,cfg('DB_MODE','local'),cfg('DB_HOST','127.0.0.1'),cfg('DB_NAME',''),PHP_SAPI!=='cli');
}
function emailActionAllowed(array $u): bool {return !empty($u['verified_at']) || demoEmailMode();}
function demoSkipRoutinePassword(string $action): bool {return demoEmailMode() && in_array($action,['profile','research_profile'],true);}
