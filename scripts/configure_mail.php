<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/app/mailer.php';
// For XAMPP the default is C:\xampp\eventsphere-secrets\mail.php, outside htdocs.
$sender=$argv[1]??'';$password=str_replace(' ','',trim(fgets(STDIN)?:''));
if(!filter_var($sender,FILTER_VALIDATE_EMAIL)||strlen($password)!==16){fwrite(STDERR,"Invalid sender or App Password.\n");exit(1);}
$path=esMailConfigPath();$dir=dirname($path);
if(!is_dir($dir)&&!mkdir($dir,0700,true)){fwrite(STDERR,"Could not create configuration directory.\n");exit(1);}
$real=realpath($dir);$root=realpath(dirname(__DIR__,2));
if(!$real||!$root||str_starts_with(strtolower(str_replace('\\','/',$real).'/'),strtolower(str_replace('\\','/',$root).'/'))){fwrite(STDERR,"Configuration must be outside the web root.\n");exit(1);}
// Exclusive creation: no silent overwrite of an existing configuration.
$old=umask(0077);$f=@fopen($path,'x');umask($old);
if(!$f){fwrite(STDERR,"Configuration already exists or is not writable.\n");exit(1);}
$content="<?php\nreturn ".var_export(['sender'=>$sender,'app_password'=>$password],true).";\n";
$ok=fwrite($f,$content)===strlen($content);fclose($f);unset($password,$content);
if(!$ok){@unlink($path);fwrite(STDERR,"Configuration write failed.\n");exit(1);}
if(DIRECTORY_SEPARATOR!=='\\')chmod($path,0600);
echo "SMTP configuration created outside the web root. Restrict access to your account and the Apache runtime.\n";
