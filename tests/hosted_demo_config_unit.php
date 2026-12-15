<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/config/database.php';
require_once dirname(__DIR__).'/app/demo_email_policy.php';
require_once dirname(__DIR__).'/app/auth.php';
ob_start();
function hostedCheck(bool $ok,string $label): void {if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function hostedReject(callable $fn,string $label): void {try{$fn();}catch(RuntimeException){hostedCheck(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
function hostedEnv(array $settings): void {foreach($settings as $k=>$v)putenv($k.'='.$v);}
$key=tempnam(sys_get_temp_dir(),'es_hosted_key');
$ca=tempnam(sys_get_temp_dir(),'es_hosted_ca');
try {
    file_put_contents($key,base64_encode(random_bytes(32)));
    $base=['DB_MODE'=>'hosted_demo','DB_HOST'=>'sql123.infinityfree.com','DB_PORT'=>'3306','DB_NAME'=>'if0_12345678_example','DB_USER'=>'if0_12345678','DB_PASSWORD'=>'synthetic-fixture-only','DB_SSL_CA'=>'','APP_KEY_FILE'=>$key,'HOSTED_DEMO_INTERNAL_DB_ACK'=>'1'];
    hostedEnv($base);
    $s=databaseSettings();
    hostedCheck($s['mode']==='hosted_demo'&&$s['name']===$base['DB_NAME']&&strlen(appKey())===32,'Explicit hosted settings with existing key accepted');
    foreach ([['DB_MODE','unknown'],['HOSTED_DEMO_INTERNAL_DB_ACK','0'],['DB_HOST','localhost'],['DB_HOST','sql123.infinityfree.com.example.test'],['DB_HOST','example.test'],['DB_PORT','3307'],['DB_USER','root'],['DB_USER','if0_other'],['DB_NAME','other_db'],['DB_NAME','if0_12345678_'],['DB_NAME','if0_12345678_bad;name'],['DB_PASSWORD',''],['DB_SSL_CA',$ca.'.missing'],['APP_KEY_FILE',$key.'.missing']] as [$field,$value]) {
        hostedEnv($base);putenv($field.'='.$value);
        hostedReject(fn()=>databaseSettings(),'Invalid hosted '.$field.' rejected');
    }
    hostedEnv($base);file_put_contents($key,'invalid');
    hostedReject(fn()=>databaseSettings(),'Invalid application key rejected');
    file_put_contents($key,base64_encode(random_bytes(32)));
    putenv('DB_SSL_CA='.$ca);hostedCheck(databaseSettings()['ca']===$ca,'Explicit readable hosted CA retained for verified TLS');
    hostedEnv($base);putenv('APP_KEY_FILE='.dirname(__DIR__).'/storage/development/app.key');
    hostedReject(fn()=>databaseSettings(),'Development key location refused for hosting');
    hostedEnv($base);
    unset($_SERVER['HTTPS']);
    ini_set('session.save_path',sys_get_temp_dir());
    sessionInit();
    hostedCheck(session_get_cookie_params()['secure']===true,'Hosted session cookie requires HTTPS even behind a proxy');
    session_destroy();
    putenv('T4Y_ALLOW_DEV_DATABASE=1');
    hostedReject(fn()=>connectDatabase(),'Hosted target refused by CLI development database guard');
    hostedReject(fn()=>connectDatabase(false),'Hosted server provisioning refused by CLI guard');
    hostedCheck(!demoEmailPolicyEnabled(['REMOTE_ADDR'=>'127.0.0.1','HTTP_HOST'=>'localhost'],true,'hosted_demo','127.0.0.1','eventsphere_tidb_retry',true),'Hosted mode cannot enable local verification bypass');
    hostedEnv(array_replace($base,['DB_MODE'=>'local','DB_HOST'=>'127.0.0.1','DB_NAME'=>'eventsphere_db','DB_USER'=>'root','DB_PASSWORD'=>'','APP_KEY_FILE'=>'']));
    hostedCheck(databaseSettings()['mode']==='local','Local configuration remains independent of hosted opt-in');
    hostedEnv(array_replace($base,['DB_MODE'=>'shared','DB_NAME'=>'eventsphere_db','DB_USER'=>'fixture_shared']));
    hostedReject(fn()=>databaseSettings(),'Shared mode still requires a CA despite hosted opt-in');
} finally {unlink($key);unlink($ca);ob_end_flush();}
