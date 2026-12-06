<?php
require dirname(__DIR__).'/config/development.php';
$s=['mode'=>'local','host'=>'127.0.0.1','port'=>3306,'name'=>'example_operational','user'=>'example_app','password'=>'synthetic-only','ca'=>''];
$p=['T4Y_LOCAL_WORKER_ENABLED'=>'1','T4Y_LOCAL_WORKER_DB_NAME'=>'example_operational','T4Y_LOCAL_WORKER_DB_USER'=>'example_app','DB_MODE'=>'local','DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306','DB_NAME'=>'example_operational','DB_USER'=>'example_app','DB_PASSWORD'=>'synthetic-only'];
function check(string $name, callable $fn, bool $allowed): void {
    $accepted=true; try {$fn();} catch (RuntimeException $e) {$accepted=false;}
    if ($accepted!==$allowed) {fwrite(STDERR,"FAIL $name\n"); exit(1);} echo "PASS $name\n";
}
check('exact enabled local target',fn()=>validateLocalWorkerSettings($s,$p,false,true,''),true);
check('locked workspace',fn()=>validateLocalWorkerSettings($s,$p,true,true,''),false);
check('server-level connection',fn()=>validateLocalWorkerSettings($s,$p,false,false,''),false);
check('development opt-in',fn()=>validateLocalWorkerSettings($s,$p,false,true,'1'),false);
foreach (['mode'=>'shared','host'=>'localhost','port'=>3307,'ca'=>'some-ca','name'=>'different_database','user'=>'root','password'=>''] as $key=>$value) {
    check("invalid $key",fn()=>validateLocalWorkerSettings(array_replace($s,[$key=>$value]),$p,false,true,''),false);
}
foreach (['T4Y_LOCAL_WORKER_ENABLED'=>'0','T4Y_LOCAL_WORKER_DB_NAME'=>'wrong','T4Y_LOCAL_WORKER_DB_USER'=>'wrong','DB_PASSWORD'=>'different'] as $key=>$value) {
    check("mismatched $key",fn()=>validateLocalWorkerSettings($s,array_replace($p,[$key=>$value]),false,true,''),false);
}
check('test database cannot become worker target',fn()=>validateLocalWorkerSettings(array_replace($s,['name'=>'t4y_codex_test']),array_replace($p,['DB_NAME'=>'t4y_codex_test','T4Y_LOCAL_WORKER_DB_NAME'=>'t4y_codex_test']),false,true,''),false);
check('other script is not jobs entry point',function(){if(!localWorkerInvocation())throw new RuntimeException('not job');},false);
