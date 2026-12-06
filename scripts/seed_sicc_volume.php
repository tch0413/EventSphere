<?php
declare(strict_types=1);
// Separate, explicitly authorised local academic data loader. Never calls the normal
// development connector, never changes its isolation gate, and never sends mail.
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/app/venue_booking_policy.php';
const ES_SEED_TARGET=100000;
const ES_SEED_SUFFIX='@es-volume-2024-2027.invalid';
const ES_SEED_TAG='[Synthetic 2024-2027]';
function esSeedAssert(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
function esSeedDate(int $t):string{return date('Y-m-d H:i:s',$t);}
function esSeedPick(array $a):mixed{return $a[mt_rand(0,count($a)-1)];}
final class EsSeedSink {
 public array $counts=[]; private array $statements=[]; private int $seq=0;
 public function __construct(private ?PDO $pdo=null,private mixed $observer=null){}
 public function count():int{return array_sum($this->counts);}
 public function put(string $table,array $row):int{
  $this->counts[$table]=($this->counts[$table]??0)+1;
  esSeedAssert($this->count()<=ES_SEED_TARGET,'Record target exceeded.');
  if(!$this->pdo){$id=++$this->seq;if($this->observer)($this->observer)($table,$row,$id);return $id;}
  $cols=implode(',',array_map(fn($x)=>'`'.$x.'`',array_keys($row)));
  $sql='INSERT INTO `'.$table.'` ('.$cols.') VALUES ('.implode(',',array_fill(0,count($row),'?')).')';
  $st=$this->statements[$sql]??= $this->pdo->prepare($sql);$st->execute(array_values($row));
  return (int)$this->pdo->lastInsertId();
 }
 public function password():string{return $this->pdo?password_hash(bin2hex(random_bytes(24)),PASSWORD_BCRYPT,['cost'=>10]):'dry-run-only';}
}
/** Known SICC event spaces only; respect configured capacity, parent and active status. */
function esSeedVenues(array $rows):array{
 $map=array_column($rows,null,'id');$out=[];
 foreach($rows as $v){if(!venueSeedAllowed($v))continue;$parent=(int)($v['parent_id']??0);$root=$parent?($map[$parent]??null):$v;
  if(!$root||!venueRequestable($root)||($parent&&!empty($root['parent_id'])))continue;
  $v['capacity']=min((int)$v['capacity'],(int)$root['capacity'],1600);if($v['capacity']<1)continue;
  // Use the entire hall family conservatively, even for independently usable siblings.
  $rootId=(int)$root['id'];$v['related']=[$rootId];foreach($rows as $r)if((int)($r['parent_id']??0)===$rootId)$v['related'][]=(int)$r['id'];
  // Combined hall aliases may not yet be linked in older imports. Be conservative.
  foreach(['kinabatangan','kinabalu','kianbalu','sipadan'] as $family){
   $name=str_replace('kianbalu','kinabalu',venueSpaceKey((string)$v['name']));
   if(!str_starts_with($name,$family))continue;
   foreach($rows as $r){$other=str_replace('kianbalu','kinabalu',venueSpaceKey((string)$r['name']));if(str_starts_with($other,$family))$v['related'][]=(int)$r['id'];}
  }
  $v['related']=array_values(array_unique($v['related']));$out[]=$v;
 }return $out;
}
function esSeedFree(array $v,int $a,int $b,array $periods):bool{
 foreach($periods as $r)if(in_array((int)$r['venue_id'],$v['related'],true)&&strtotime($r['start_at'])<$b&&strtotime($r['end_at'])>$a)return false;
 return true;
}
function esSeedPlan(EsSeedSink $sink,array $input,int $now):array{
 mt_srand(20241205);date_default_timezone_set('Asia/Kuching');
 $first=strtotime('2024-01-01 00:00:00');$last=strtotime('2027-02-01 23:59:59');$now=min($now,$last);
 esSeedAssert($now>=strtotime('2024-02-01'),'System date is outside the supported demonstration range.');
 $venues=esSeedVenues($input['venues']);esSeedAssert((bool)$venues,'No active recognised SICC event venues. Review venue names and capacities before seeding.');
 $cats=array_values($input['categories']);esSeedAssert((bool)$cats,'No active event categories.');
 $staffCats=array_values($input['staff_categories']);esSeedAssert((bool)$staffCats,'No active staff categories.');
 $checkCats=array_values(array_filter($staffCats,fn($r)=>in_array('checkin',json_decode($r['permissions_json'],true)?:[],true)));
 $names=['Aina','Amir','Daniel','Farah','Hana','Irfan','Jia Wei','Kai Lin','Liyana','Marcus','Nadia','Nurul','Rafiq','Sara','Wei Ming','Yasmin','Zara','Adrian','Alicia','Elena','Maya','Noah','Rina','Samuel','Sofia'];
 $family=['Rahman','Lim','Tan','Lee','Wong','Chin','Hassan','Ismail','Abdullah','Santos','Ling','Goh','Liew','Jamal','Joseph','Chong','Karim','Ibrahim','Lau','Ng'];
 $middle=['',' A.',' B.',' C.',' D.',' E.',' F.',' G.'];
 $users=['customer'=>[],'organiser'=>[],'staff'=>[]];$checkStaff=[];$serial=0;
 foreach(['customer'=>1500,'organiser'=>150,'staff'=>50] as $role=>$n){
  for($i=0;$i<$n;$i++){
   $serial++;$full=$names[$serial%count($names)].$middle[intdiv($serial,500)%count($middle)].' '.$family[intdiv($serial,count($names))%count($family)];
   // Early customer pool; remaining customers join across the historical range.
   $created=$role==='customer'&&$i>=300?$first+mt_rand(0,max(0,$now-$first-86400)):$first+mt_rand(0,3600);
   $email=sprintf('%s.%04d', $role,$i+1).ES_SEED_SUFFIX;
   $cat=$role==='staff'?($i===0&&$checkCats?$checkCats[0]:$staffCats[$i%count($staffCats)]):null;
   $id=$sink->put('users',['full_name'=>$full,'email'=>$email,'phone'=>sprintf('+000%09d',$serial),'password_hash'=>$sink->password(),'staff_id'=>$role==='staff'?sprintf('SYN-ST-%03d',$i+1):null,'staff_category_id'=>$cat['id']??null,'verified_at'=>esSeedDate($created),'status'=>'active','force_password_change'=>0,'created_at'=>esSeedDate($created)]);
   $sink->put('user_roles',['user_id'=>$id,'role'=>$role]);
   $u=['id'=>$id,'email'=>$email,'created'=>$created,'phone'=>sprintf('+000%09d',$serial)];$users[$role][]=$u;
   if($role==='staff'&&in_array('checkin',json_decode($cat['permissions_json'],true)?:[],true))$checkStaff[]=$u;
   if($role==='customer'){
    $interests=['Technology','Business','Education','Music','Art & culture','Food','Community','Sports'];$interest=esSeedPick($interests);
    $sink->put('user_consents',['user_id'=>$id,'personalized'=>($i%3!==0?1:0),'promo_email'=>0,'updated_at'=>esSeedDate($created)]);
    $sink->put('user_preferences',['user_id'=>$id,'category_tag'=>esSeedPick($cats)]);
    if($i%4!==0)$sink->put('customer_research_profiles',['user_id'=>$id,'age_band'=>esSeedPick(['18-24','25-34','35-44','45-54','55plus']),'gender'=>esSeedPick(['woman','man','nonbinary','unspecified']),'region'=>esSeedPick(['Kota Kinabalu','Sandakan','Tawau','Kuching','Miri','Kuala Lumpur','Penang','Johor Bahru']),'occupation'=>esSeedPick(['student','employed','self_employed','retired','other']),'interests_json'=>json_encode([$interest]),'analytics_consent'=>1,'updated_at'=>esSeedDate($created)]);
   }
  }
 }
 usort($users['customer'],fn($a,$b)=>$a['created']<=>$b['created']);
 $themes=['Technology','Innovation','Education','Culture','Community','Creative Arts','Business','Tourism','Sustainability','Design','Food Heritage','Digital Skills','Professional Development','Enterprise','Research','Wellness','Youth Leadership','Photography','Engineering','Music'];
 $formats=['Forum','Showcase','Workshop','Seminar','Conference','Exhibition','Convention','Networking Session','Talk','Symposium'];
 $events=[];$seq=0;$periods=$input['periods'];$blocked=0;$types=['completed'=>0,'published'=>0,'ongoing'=>0,'draft'=>0,'cancelled'=>0];
 // Two non-overlapping slots daily. No simultaneous synthetic sessions, even across hall families.
 for($day=$first+86400;$day<=$last;$day+=86400){foreach([9,14] as $hour){
  $start=$day+$hour*3600;$end=$start+10800;if($end>$last)continue;
  $candidates=$venues;$offset=mt_rand(0,count($candidates)-1);$v=null;
  for($k=0;$k<count($candidates);$k++){$try=$candidates[($offset+$k)%count($candidates)];if(esSeedFree($try,$start-1800,$end+1800,$periods)){$v=$try;break;}}
  if(!$v){$blocked++;continue;}$seq++;
  $org=$users['organiser'][($seq-1)%150];$category=esSeedPick($cats);$title=ES_SEED_TAG.' '.esSeedPick($themes).' '.esSeedPick($formats).' '.date('M Y',$start).' #'.sprintf('%04d',$seq);
  $desc='Fictional academic demonstration programme. No real SICC event, payment or attendance is represented.';
  // Open sales 45–120 days in advance, with an earlier application. Never clamp a future opening to the import time.
  $saleStart=max($first+7200,$start-mt_rand(45,120)*86400);
  $made=max($first+3600,$saleStart-mt_rand(3,14)*86400);
  $made=min($now,$made);$saleEnd=$start-3600;
  $capacity=min((int)$v['capacity'],mt_rand(40,240));$capacity=max(1,$capacity);
  $appState=$seq%23===0?'rejected':($seq%19===0&&$start>$now?'pending':'approved');
  $aid=$sink->put('event_applications',['applicant_id'=>$org['id'],'title'=>$title,'description'=>$desc,'category_tag'=>$category,'contact_phone'=>$org['phone'],'expected_attendance'=>$capacity,'preferred_venue_id'=>$v['id'],'preferred_start'=>esSeedDate($start),'preferred_end'=>esSeedDate($end),'staffing_plan'=>'Synthetic staffing plan; registration and event operations.','remarks'=>'Academic dataset only.','status'=>$appState,'created_at'=>esSeedDate($made)]);
  if($appState!=='approved')continue;
  // Existing implementation requires ticket categories for publication. Represent no-ticket proposals as drafts.
  $status=$seq%13===0?'draft':($seq%29===0?'cancelled':($end<$now?'completed':($start<=$now?'ongoing':'published')));$types[$status]++;
  $eid=$sink->put('events',['application_id'=>$aid,'organiser_id'=>$org['id'],'venue_id'=>$v['id'],'title'=>$title,'description'=>$desc,'category_tag'=>$category,'status'=>$status,'sales_start'=>$status==='draft'?null:esSeedDate($saleStart),'sales_end'=>$status==='draft'?null:esSeedDate($saleEnd),'published_at'=>in_array($status,['draft','cancelled'],true)?null:esSeedDate($made),'visible_before_sales'=>1,'max_per_order'=>4,'hold_minutes'=>5,'fee_per_ticket'=>0,'transfers_enabled'=>0,'created_at'=>esSeedDate($made)]);
  $sink->put('event_organisers',['event_id'=>$eid,'user_id'=>$org['id'],'primary_contact'=>1]);
  if($status==='draft')continue;
  $sid=$sink->put('event_sessions',['event_id'=>$eid,'venue_id'=>$v['id'],'label'=>$hour===9?'Morning programme':'Afternoon programme','start_at'=>esSeedDate($start),'end_at'=>esSeedDate($end),'capacity'=>$capacity,'setup_minutes'=>30,'teardown_minutes'=>30,'status'=>$status==='cancelled'?'cancelled':'scheduled']);
  if($status==='cancelled')continue;
  $staff=$checkStaff?$checkStaff[($seq-1)%count($checkStaff)]:$users['staff'][($seq-1)%50];
  $sink->put('staff_shifts',['staff_user_id'=>$staff['id'],'event_id'=>$eid,'session_id'=>$sid,'start_at'=>esSeedDate($start-1800),'end_at'=>esSeedDate($end+1800),'status'=>'scheduled']);
  $price=$seq%5===0?0:esSeedPick([15,25,35,50,65,80,120,180,250]);
  $tid=$sink->put('ticket_categories',['session_id'=>$sid,'name'=>$price?'Standard admission':'Free registration','description'=>'Synthetic academic allocation','type'=>$price?'paid':'free','price'=>$price,'quota'=>$capacity,'status'=>'active']);
  if($saleEnd>$saleStart&&$saleStart<=$now)$events[]=['eid'=>$eid,'sid'=>$sid,'cat'=>$tid,'capacity'=>$capacity,'remaining'=>$capacity,'start'=>$start,'end'=>$end,'saleStart'=>$saleStart,'saleEnd'=>$saleEnd,'price'=>$price,'staff'=>$staff['id'],'check'=>!!$checkStaff,'org'=>$org['id'],'made'=>$made];
 }}
 esSeedAssert((bool)$events,'No eligible sales sessions available.');
 $program=$input['program']??null;$policies=$input['policies']??[];$seq=0;$round=0;$paidCount=0;
 $providers=[['fpx','maybank'],['fpx','cimb'],['card','visa'],['card','mastercard'],['ewallet','tng'],['ewallet','grabpay'],['duitnow_qr',null]];
 // Each round distributes sales across dates, venues and categories, while respecting inventory.
 while($sink->count()<ES_SEED_TARGET-15){$progress=false;$round++;
  foreach($events as &$ev){
   if($sink->count()>=ES_SEED_TARGET-15)break;if($ev['remaining']<=0)continue;
   $cutoff=$ev['start']>$now?strtotime(date('Y-m-d',$now).' 00:00:00')-1:$now;
   $maxAt=min($cutoff,$ev['saleEnd']);if($maxAt<$ev['saleStart'])continue;
   $at=mt_rand($ev['saleStart'],$maxAt);$eligible=0;while($eligible<count($users['customer'])&&$users['customer'][$eligible]['created']<=$at)$eligible++;if(!$eligible)continue;
   $u=$users['customer'][mt_rand(0,$eligible-1)];$seq++;
   $qty=min($ev['remaining'],mt_rand(1,4));$price=$ev['price'];$total=$qty*$price;
   $paid=$seq%13!==0&&$seq%17!==0;$state=$paid?'paid':(($seq%13===0||$price===0)?'cancelled':'failed');
   $paymentAt=$at; $hold=$at+300; if(!$paid&&$state==='failed'&&$hold<=$now)$state='expired';
   $policy=null;foreach($policies as $p)if(strtotime($p['published_at'])<=$at){$policy=$p['id'];break;}
   $points=$paid&&$program&&$price>0?(int)floor($total*(float)$program['points_per_myr']):0;
   $check=$paid&&$ev['check']&&$ev['end']<$now&&$seq%5!==0;
   $support=$paid&&$seq%19===0&&$at+60<=$now;
   $needed=3+($paid||$state!=='cancelled'?1:0)+($paid?$qty:0)+($check?$qty:0)+($points>0?1:0)+($support?2:0);
   if($sink->count()+$needed>ES_SEED_TARGET-15)continue;
   $ref='T4Y-SYN-'.sprintf('%07d',$seq);$oid=$sink->put('booking_orders',['booking_ref'=>$ref,'user_id'=>$u['id'],'session_id'=>$ev['sid'],'status'=>$state,'subtotal'=>$total,'discount_total'=>0,'fee_total'=>0,'grand_total'=>$total,'hold_expires_at'=>esSeedDate($hold),'paid_at'=>$paid?esSeedDate($paymentAt):null,'created_at'=>esSeedDate($at)]);
   $item=$sink->put('booking_items',['order_id'=>$oid,'category_id'=>$ev['cat'],'qty'=>$qty,'unit_price'=>$price,'unit_discount'=>0,'unit_fee'=>0,'policy_id'=>$policy]);
   if($paid||$state!=='cancelled'){[$method,$provider]=$price?esSeedPick($providers):['free',null];$sink->put('payment_transactions',['order_id'=>$oid,'attempt_key'=>'es-volume-'.$seq,'method'=>$method,'provider'=>$provider,'status'=>$paid?'success':'failed','amount'=>$total,'created_at'=>esSeedDate($paymentAt)]);}
   if($paid){$paidCount++;$ev['remaining']-=$qty;
    for($j=0;$j<$qty;$j++){$checkAt=$check?$ev['start']+mt_rand(0,1800):null;$tk=$sink->put('tickets',['booking_item_id'=>$item,'ticket_code'=>sprintf('TK-SYN-%07d-%d',$seq,$j+1),'token_nonce'=>bin2hex(random_bytes(16)),'holder_email'=>$u['email'],'status'=>'valid','paid_amount'=>$price,'fee_paid'=>0,'discount_amount'=>0,'policy_id'=>$policy,'original_session_start'=>esSeedDate($ev['start']),'checked_in_at'=>$checkAt?esSeedDate($checkAt):null,'issued_at'=>esSeedDate($paymentAt)]);
     if($checkAt)$sink->put('checkins',['ticket_id'=>$tk,'staff_id'=>$ev['staff'],'checked_in_at'=>esSeedDate($checkAt)]);
    }
    if($points>0)$sink->put('reward_ledger',['user_id'=>$u['id'],'order_id'=>$oid,'points_delta'=>$points,'entry_type'=>'earn','reference_key'=>'earn-'.$oid,'created_at'=>esSeedDate($at)]);
    if($support){$type=esSeedPick(['general','booking','ticket','payment']);$case=$sink->put('support_cases',['user_id'=>$u['id'],'event_id'=>$ev['eid'],'type'=>$type,'subject'=>ES_SEED_TAG.' '.ucfirst($type).' enquiry','description'=>'Fictional enquiry for academic workflow testing.','priority'=>esSeedPick(['low','normal','high']),'status'=>'open','submitted_at'=>esSeedDate($at+60)]);$sink->put('case_messages',['case_id'=>$case,'user_id'=>$u['id'],'body'=>'Synthetic follow-up: please confirm the event information.','created_at'=>esSeedDate($at+60)]);}
   }elseif($state==='failed')$ev['remaining']-=$qty; // still held for the five-minute checkout window
   $sink->put('audit_logs',['actor_id'=>$u['id'],'action'=>$paid?'booking_paid':($state==='cancelled'?'booking_cancel_unpaid':'payment_failed'),'entity'=>'booking_orders','entity_id'=>$oid,'details'=>ES_SEED_TAG.' simulated order','created_at'=>esSeedDate($at)]);
   $progress=true;
  }unset($ev);
  if(!$progress){esSeedAssert($sink->count()>=ES_SEED_TARGET-30,'Insufficient eligible inventory for 100,000 records; no partial dataset is committed.');break;}
  esSeedAssert($round<20000,'Planning iteration limit reached.');
 }
 // Finish the exact row target with distinct synthetic event review audit records.
 $remaining=ES_SEED_TARGET-$sink->count();esSeedAssert($remaining<=count($events),'Insufficient data for exact target.');
 for($i=0;$i<$remaining;$i++){$ev=$events[$i];$sink->put('audit_logs',['actor_id'=>null,'action'=>'synthetic_dataset_review','entity'=>'events','entity_id'=>$ev['eid'],'details'=>ES_SEED_TAG.' historical dataset review','created_at'=>esSeedDate($ev['made'])]);}
 esSeedAssert($sink->count()===ES_SEED_TARGET,'Unexpected total row count.');
 return ['new_rows'=>$sink->count(),'accounts'=>['customer'=>1500,'organiser'=>150,'staff'=>50],'venue_count'=>count($venues),'venues'=>array_map(fn($v)=>$v['name'].' (capacity '.$v['capacity'].')',$venues),'excluded_venues'=>array_values(array_map(fn($v)=>$v['name'],array_filter($input['venues'],fn($v)=>!in_array($v['id'],array_column($venues,'id'),true)))),'skipped_occupied_slots'=>$blocked,'event_statuses'=>$types,'paid_orders'=>$paidCount,'tables'=>$sink->counts];
}
function esSeedInput(PDO $db):array{
 $fetch=fn($sql)=>$db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
 return ['venues'=>$fetch('SELECT id,code,name,level_no,capacity,parent_id,status FROM venues ORDER BY id'),
 'periods'=>array_merge($fetch("SELECT venue_id,start_at,end_at FROM venue_blocks WHERE status='active'"),$fetch("SELECT venue_id,DATE_SUB(start_at,INTERVAL setup_minutes MINUTE) start_at,DATE_ADD(end_at,INTERVAL teardown_minutes MINUTE) end_at FROM event_sessions WHERE status IN ('scheduled','postponed')")),
 'categories'=>array_column($fetch('SELECT name FROM event_categories WHERE active=1 ORDER BY id'),'name'),
 'staff_categories'=>$fetch('SELECT id,permissions_json FROM staff_categories WHERE active=1 ORDER BY id'),
 'program'=>$fetch('SELECT points_per_myr FROM reward_programs WHERE active=1 ORDER BY id LIMIT 1')[0]??null,
 'policies'=>$fetch('SELECT id,published_at FROM refund_policy_versions WHERE event_id IS NULL AND category_id IS NULL ORDER BY published_at DESC,id DESC')];
}
function esSeedMain(array $argv):void{
 require_once dirname(__DIR__).'/config/database.php';
 $mode=$argv[1]??'--plan';esSeedAssert(in_array($mode,['--plan','--apply'],true)&&count($argv)===2,'Use --plan or --apply only.');
 $s=databaseSettings();esSeedAssert($s['mode']==='local'&&$s['host']==='127.0.0.1'&&$s['port']===3306&&$s['name']==='eventsphere_tidb_retry'&&$s['user']==='eventsphere_app'&&$s['password']!==''&&$s['ca']==='','Refusing unexpected database target.');
 esSeedAssert(is_file(dirname(__DIR__).'/config/development.lock'),'Restore the T4Y development lock and stop both Apache servers before running.');
 esSeedAssert(getenv('T4Y_ALLOW_DEV_DATABASE')!=='1','Clear development database opt-in first.');
 // Strict target check; no root, shared or test database. The normal connector and all existing guards are unchanged.
 $pdo=new PDO('mysql:host=127.0.0.1;port=3306;dbname=eventsphere_tidb_retry;charset=utf8mb4',$s['user'],$s['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false]);
 $pdo->exec("SET time_zone='+08:00'");esSeedAssert($pdo->query('SELECT DATABASE()')->fetchColumn()==='eventsphere_tidb_retry'&&$pdo->query('SELECT CURRENT_USER()')->fetchColumn()==='eventsphere_app@127.0.0.1','Connected database/account mismatch.');
 $lock=$pdo->query("SELECT GET_LOCK('eventsphere_synthetic_volume_2024_2027',0)")->fetchColumn();esSeedAssert((int)$lock===1,'Another seed process is active.');
 try{
  $pdo->beginTransaction();
  $n=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE email LIKE '%@es-volume-2024-2027.invalid'")->fetchColumn();esSeedAssert($n===0,'Synthetic dataset already present; duplicate import refused.');
  $n=(int)$pdo->query("SELECT COUNT(*) FROM booking_orders WHERE booking_ref LIKE 'T4Y-SYN-%'")->fetchColumn();esSeedAssert($n===0,'Synthetic booking references already present; duplicate import refused.');
  $engines=$pdo->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll(PDO::FETCH_ASSOC);
  esSeedAssert(count($engines)===50&&count(array_filter($engines,fn($r)=>strtoupper((string)$r['ENGINE'])!=='INNODB'))===0,'Expected 50 transactional InnoDB tables.');
  $journal=$pdo->query("SELECT version,status,checksum FROM schema_migrations ORDER BY version")->fetchAll(PDO::FETCH_ASSOC);
  $root=dirname(__DIR__);$expected=['0000_baseline.sql'=>$root.'/database/schema.sql'];foreach(glob($root.'/database/migrations/*.sql') as $f)$expected[basename($f)]=$f;
  esSeedAssert(count($journal)===count($expected),'Migration journal count mismatch.');foreach($journal as $r){$f=$expected[$r['version']]??null;esSeedAssert($f&&$r['status']==='applied'&&hash('sha256',str_replace("\r\n","\n",file_get_contents($f)))===strtolower($r['checksum']),'Migration checksum mismatch.');}
  $input=esSeedInput($pdo);$now=time();$plan=esSeedPlan(new EsSeedSink(),$input,$now);echo json_encode($plan,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
  if($mode==='--plan'){$pdo->rollBack();echo "PLAN ONLY: no database records written.\n";return;}
  esSeedAssert(getenv('T4Y_SYNTHETIC_IMPORT')==='APPROVE_100000','Explicit import opt-in missing.');
  $before=[];foreach($plan['tables'] as $table=>$count)$before[$table]=(int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn();
  $actual=esSeedPlan(new EsSeedSink($pdo),$input,$now);esSeedAssert($actual===$plan,'Actual record distribution differs from plan.');
  foreach($plan['tables'] as $table=>$count)esSeedAssert((int)$pdo->query('SELECT COUNT(*) FROM `'.$table.'`')->fetchColumn()===$before[$table]+$count,'Record delta mismatch: '.$table);
  $roles=$pdo->query("SELECT r.role,COUNT(*) n FROM user_roles r JOIN users u ON u.id=r.user_id WHERE u.email LIKE '%@es-volume-2024-2027.invalid' GROUP BY r.role")->fetchAll(PDO::FETCH_KEY_PAIR);
  foreach($plan['accounts'] as $role=>$count)esSeedAssert((int)($roles[$role]??0)===$count,'Role count mismatch: '.$role);
  $pdo->commit();echo "PASS: 100000 new rows committed; 1700 synthetic users added. Original users not updated.\n";
 }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}finally{$pdo->query("SELECT RELEASE_LOCK('eventsphere_synthetic_volume_2024_2027')");}
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')===__FILE__){try{esSeedMain($argv);}catch(Throwable $e){fwrite(STDERR,'IMPORT STOPPED: '.($e instanceof PDOException?'Database rejected an operation; transaction rolled back. SQLSTATE '.$e->getCode():$e->getMessage()).PHP_EOL);exit(1);}}
