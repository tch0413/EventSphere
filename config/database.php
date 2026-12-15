<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/config.php';
require_once __DIR__.'/development.php';

function databaseSettings(): array {
    $mode = cfg('DB_MODE','local');
    $host = cfg('DB_HOST','127.0.0.1');
    $port = cfg('DB_PORT','3306');
    $name = cfg('DB_NAME','eventsphere_db');
    $user = cfg('DB_USER',$mode==='local'?'root':'');
    $pass = cfg('DB_PASSWORD','');
    $ca = cfg('DB_SSL_CA','');
    if (!in_array($mode,['local','shared','hosted_demo'],true)) throw new RuntimeException('DB_MODE must be local, shared or hosted_demo.');
    if (!preg_match('/^[A-Za-z0-9.:-]+$/D',$host) || !ctype_digit($port) || (int)$port<1 || (int)$port>65535 || !preg_match('/^[A-Za-z0-9_]{1,64}$/D',$name)) {
        throw new RuntimeException('Invalid database host, port or name.');
    }
    if ($user==='') throw new RuntimeException('DB_USER is required.');
    if ($mode==='local' && !in_array(strtolower($host),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Remote databases require an explicit shared or hosted_demo mode.');
    if ($mode==='shared') {
        if (in_array(strtolower($host),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Set the shared database server hostname.');
        if ($name!=='eventsphere_db') throw new RuntimeException('Shared DB_NAME must be eventsphere_db.');
        if (strtolower($user)==='root' || $pass==='') throw new RuntimeException('Shared mode requires a named, password-protected database account.');
        if ($ca==='' || !is_file($ca) || !is_readable($ca)) throw new RuntimeException('Shared mode requires a readable DB_SSL_CA certificate.');
        appKey(); // fail closed if shared key is missing
    }
    if ($mode==='hosted_demo') {
        // Explicit opt-in for InfinityFree's account-internal MySQL service only.
        if (!preg_match('/^sql[0-9]+\.infinityfree\.com$/D',$host)
            || $port!=='3306' || !preg_match('/^if0_[0-9]+$/D',$user)
            || !str_starts_with($name,$user.'_') || $name===$user.'_'
            || trim($pass)==='' || cfg('HOSTED_DEMO_INTERNAL_DB_ACK','')!=='1') {
            throw new RuntimeException('Invalid private hosted demo database configuration.');
        }
        if ($ca!=='' && (!is_file($ca) || !is_readable($ca))) {
            throw new RuntimeException('Hosted demo DB_SSL_CA must be a readable certificate file.');
        }
        $keyPath=strtolower(str_replace('\\','/',appKeyPath()));
        $resolvedKey=realpath(appKeyPath());
        if (str_contains($keyPath,'/storage/development/')
            || ($resolvedKey!==false && str_contains(strtolower(str_replace('\\','/',$resolvedKey)),'/storage/development/'))) {
            throw new RuntimeException('Hosted demo must not use a development application key.');
        }
        appKey(); // Preserve the existing private signing/encryption key; never generate one here.
    }
    return ['mode'=>$mode,'host'=>$host,'port'=>(int)$port,'name'=>$name,'user'=>$user,'password'=>$pass,'ca'=>$ca];
}

function appKeyPath(): string {
    $path=cfg('APP_KEY_FILE','');
    if ($path==='') {
        if (cfg('DB_MODE','local')==='shared') throw new RuntimeException('Set APP_KEY_FILE to the shared private key file.');
        return dirname(__DIR__).'/storage/app.key';
    }
    return $path;
}
function appKey(): string {
    $path=appKeyPath();
    if (!is_readable($path)) throw new RuntimeException('Missing application key. See shared database setup.');
    $key=base64_decode(trim((string)file_get_contents($path)),true);
    if ($key===false || strlen($key)!==32) throw new RuntimeException('Invalid application key.');
    return $key;
}
function connectDatabase(bool $selectDatabase=true): PDO {
    if (defined('T4Y_OFFLINE_CHECK') && T4Y_OFFLINE_CHECK) throw new RuntimeException('Database connections are disabled during offline checks.');
    if (PHP_SAPI!=='cli' && is_file(__DIR__.'/development.lock')) throw new RuntimeException('Development web database access is disabled pending authorised setup.');
    if (PHP_SAPI==='cli') {
        if (localWorkerInvocation()) requireLocalWorkerAccess($selectDatabase);
        else requireDevelopmentDatabaseAccess();
    }
    $s=databaseSettings();
    if (!extension_loaded('pdo_mysql')) throw new RuntimeException('pdo_mysql extension is required.');
    if (!$selectDatabase && $s['mode']!=='local') throw new RuntimeException('Nonlocal databases must be provisioned by their administrator.');
    $dsn='mysql:host='.$s['host'].';port='.$s['port'].($selectDatabase?';dbname='.$s['name']:'').';charset=utf8mb4';
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false, PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false];
    // Shared always requires verified TLS; hosted demo uses it when a trusted CA is configured.
    $verifyTls=$s['mode']==='shared' || ($s['mode']==='hosted_demo' && $s['ca']!=='');
    if ($verifyTls) {
        $options[PDO::MYSQL_ATTR_SSL_CA]=$s['ca'];
        $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]=true;
    }
    $pdo=new PDO($dsn,$s['user'],$s['password'],$options);
    if ($verifyTls) {
        $tls=$pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM);
        if (!$tls || empty($tls[1])) throw new RuntimeException('Database connection is not encrypted.');
    }
    $pdo->exec("SET time_zone = '+08:00'");
    return $pdo;
}
