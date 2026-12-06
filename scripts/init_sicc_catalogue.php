<?php
declare(strict_types=1);
// Local academic catalogue setup. No user, event, or payment writes.
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once dirname(__DIR__).'/shared/FloorDirectory.php';
function catalogueAssert(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
function cataloguePlan(): array {
    $rows=[]; $excluded=[]; $codes=[];
    foreach (siccFloorDirectory() as $level=>$names) {
        foreach ($names as $name) {
            $r=siccVenueRecord($name,(int)$level);
            $code=siccProposedCode($name,(int)$level);
            catalogueAssert(!isset($codes[$code]), 'Duplicate directory code.');
            $codes[$code]=true;
            $cap=(int)($r['estimate'][0]??0);
            $v=['code'=>$code,'name'=>$name,'level_no'=>(int)$level,'capacity'=>$cap,'status'=>'active'];
            if (!venueSeedAllowed($v)) { $excluded[]=$name; continue; }
            $v['parent_name']=in_array($name,['Kinabalu I','Kinabalu II','Kinabalu III'],true)&&$level===5?'Kinabalu I-III':null;
            $v['facilities']='Academic demonstration capacity based on lower planning estimate; NOT SICC-approved. '.$r['description'];
            $rows[]=$v;
        }
    }
    catalogueAssert(count($rows)===24 && count($excluded)===16,'Unexpected catalogue or eligibility changes.');
    usort($rows,fn($a,$b)=>(int)($a['parent_name']!==null)<=>(int)($b['parent_name']!==null));
    $names=array_column($rows,null,'name');
    foreach($rows as $v) if($v['parent_name']!==null) catalogueAssert(isset($names[$v['parent_name']]) && $names[$v['parent_name']]['capacity'] >= $v['capacity'],'Invalid combined hall capacity.');
    return [$rows,$excluded];
}
function catalogueMain(array $argv): void {
    $mode=$argv[1]??'--plan';
    catalogueAssert(count($argv)===2 && in_array($mode,['--plan','--apply-demo'],true),'Use --plan or --apply-demo.');
    [$rows,$excluded]=cataloguePlan();
    foreach($rows as $v) printf("Level %d | %s | demo capacity %d%s\n",$v['level_no'],$v['name'],$v['capacity'],$v['parent_name']?' | parent: '.$v['parent_name']:'');
    echo "Directory only: ".implode('; ',$excluded)."\n";
    echo "24 operational venues; 24 demonstration layouts; 16 directory-only spaces.\n";
    if($mode==='--plan'){echo "PLAN ONLY: no database connection or writes.\n";return;}
    $root=dirname(__DIR__);
    require_once $root.'/config/database.php';
    $s=databaseSettings();
    catalogueAssert($s['mode']==='local' && $s['host']==='127.0.0.1' && $s['port']===3306 && $s['name']==='eventsphere_tidb_retry' && $s['user']==='eventsphere_app' && $s['password']!=='' && $s['ca']==='', 'Unexpected database settings.');
    catalogueAssert(is_file($root.'/config/development.lock'),'Restore development lock; stop Apache and workers first.');
    catalogueAssert(getenv('T4Y_ALLOW_DEV_DATABASE')!=='1','Clear development opt-in.');
    $pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=eventsphere_tidb_retry;charset=utf8mb4',$s['user'],$s['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
    catalogueAssert($pdo->query('SELECT DATABASE()')->fetchColumn()==='eventsphere_tidb_retry' && $pdo->query('SELECT CURRENT_USER()')->fetchColumn()==='eventsphere_app@127.0.0.1','Connected target mismatch.');
    catalogueAssert((int)$pdo->query("SELECT GET_LOCK('eventsphere_synthetic_volume_2024_2027',0)")->fetchColumn()===1,'Another seed process is active.');
    try {
        $pdo->beginTransaction();
        catalogueAssert((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('venues','venue_layouts') AND ENGINE='InnoDB'")->fetchColumn()===2,'Venue tables must use InnoDB.');
        foreach(['venues','venue_layouts','venue_blocks','event_applications','events','event_sessions'] as $t) catalogueAssert((int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn()===0,'Existing venue/event data detected; refusing to initialise.');
        $before=(int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        $ids=[];
        $insert=$pdo->prepare('INSERT INTO venues(code,name,level_no,capacity,parent_id,facilities,status) VALUES (?,?,?,?,?,?,?)');
        $layout=$pdo->prepare('INSERT INTO venue_layouts(venue_id,name,capacity,status) VALUES (?,?,?,?)');
        foreach($rows as $v){
            $parent=$v['parent_name']===null?null:($ids[$v['parent_name']]??throw new RuntimeException('Missing parent.'));
            $insert->execute([$v['code'],$v['name'],$v['level_no'],$v['capacity'],$parent,$v['facilities'],'active']);
            $id=(int)$pdo->lastInsertId();$ids[$v['name']]=$id;
            $layout->execute([$id,'Academic demonstration layout',$v['capacity'],'active']);
        }
        catalogueAssert((int)$pdo->query('SELECT COUNT(*) FROM venues')->fetchColumn()===24,'Venue count mismatch.');
        catalogueAssert((int)$pdo->query('SELECT COUNT(*) FROM venue_layouts')->fetchColumn()===24,'Layout count mismatch.');
        catalogueAssert((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===$before,'User count changed.');
        $pdo->commit();echo "PASS: 24 demo venues and 24 demo layouts created; existing user count $before unchanged.\n";
    } finally {
        if($pdo->inTransaction())$pdo->rollBack();
        $pdo->query("SELECT RELEASE_LOCK('eventsphere_synthetic_volume_2024_2027')");
    }
}
try { catalogueMain($argv); } catch(Throwable $e){fwrite(STDERR,'STOPPED: '.($e instanceof PDOException?'Database operation failed; check configuration and schema.':$e->getMessage()).PHP_EOL);exit(1);}
