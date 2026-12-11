<?php
declare(strict_types=1);
/** Read-only UI; the existing Event module still authorizes and locks all writes. */
function vdCanRequest(array $roles):bool {
 return in_array('organiser',$roles,true)&&!in_array('admin',$roles,true);
}
function vdAvailabilityInput(array $in,?DateTimeImmutable $now=null):array {
 $now??=new DateTimeImmutable('now',new DateTimeZone('Asia/Kuching'));
 $tomorrow=$now->modify('+1 day')->format('Y-m-d');
 $defaults=['vd_start'=>$tomorrow.'T09:00','vd_end'=>$tomorrow.'T17:00','vd_month'=>substr($tomorrow,0,7),'vd_check'=>''];
 foreach($defaults as $key=>$value){if(isset($in[$key])){if(!is_string($in[$key])||strlen($in[$key])>20)throw new DomainException('Invalid date selection.');$defaults[$key]=$in[$key];}}
 $a=vaDate($defaults['vd_start'],true);$b=vaDate($defaults['vd_end'],true);$month=vaDate($defaults['vd_month'].'-01');
 if(!$a||!$b||!$month||!in_array($defaults['vd_check'],['','1'],true))throw new DomainException('Invalid date selection.');
 return $defaults+['start'=>$a,'end'=>$b,'month'=>$month];
}
function vdOverlaps(array $rows,string $a,string $b):array {
 return array_values(array_filter($rows,fn($r)=>!empty($r['occupied'])&&$r['start_at']<$b&&$r['end_at']>$a));
}
function vdDayState(array $rows,string $day,bool $usable):string {
 if(!$usable)return 'unavailable';
 $next=vaDate($day)->modify('+1 day')->format('Y-m-d').' 00:00:00';
 $busy=vdOverlaps($rows,$day.' 00:00:00',$next);
 if(array_filter($busy,fn($r)=>$r['kind']==='allocated'))return 'booked';
 if($busy)return 'blocked';
 return 'clear';
}
function venueDetailAvailability(array $v,array $context):void {
 $now=new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Kuching'));
 $start=$now->format('Y-m-d').'T09:00';$end=$now->format('Y-m-d').'T17:00';
 try{$f=vdAvailabilityInput($_GET);$start=$f['vd_start'];$end=$f['vd_end'];}catch(DomainException){}
 esOpsCalendarMarkup((int)$v['id'],$start,$end,0,vdCanRequest(user()['roles']??[]));
 if(isAdmin())echo '<a class="btn btn-outline-primary mt-3" href="'.e(venueUrl('venue',['task'=>'block_form','venue_id'=>$v['id']])).'">Create unavailable period</a>';
}
