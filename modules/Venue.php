<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/venue_directory.php';
require_once dirname(__DIR__).'/app/venue_booking_policy.php';
require_once dirname(__DIR__).'/app/venue_manage.php';
require_once dirname(__DIR__).'/app/venue_availability.php';
require_once dirname(__DIR__).'/app/venue_periods.php';
require_once dirname(__DIR__).'/app/ops_holds.php';
/** All allocation writers acquire the same venue rows first, in primary-key order.
 * The SICC directory is small; this conservative mutex also serializes hierarchy edits.
 * Independently usable siblings may still commit overlapping periods in sequence. */
function venueAllocationLock(): array {
 return all('SELECT id,code,name,level_no,capacity,parent_id,status FROM venues ORDER BY id FOR UPDATE');
}
function venueAllocationHierarchy(int $venueId,bool $write=true): array {
 return vaHierarchy(venueAllocationLock(),$venueId,$write);
}
function venueRelated(int $venueId): array {
 return venueAllocationHierarchy($venueId,false)['related'];
}
function venueAllocationLimits(int $venueId,int $capacity,?int $layout=null): void {
 $h=venueAllocationHierarchy($venueId);
 must(venueRequestable($h['venue'])&&venueRequestable($h['root']),venueBookingMessage());
 must($capacity>0&&$capacity<=(int)$h['venue']['capacity']&&$capacity<=(int)$h['root']['capacity'],'Venue capacity or status changed. Reload the form and review its capacity.');
 if($layout){$l=one('SELECT venue_id,capacity,status FROM venue_layouts WHERE id=? FOR UPDATE',[$layout]);must($l&&(int)$l['venue_id']===$venueId&&$l['status']==='active'&&$capacity<=(int)$l['capacity'],'Layout capacity or status changed. Reload the form and choose an active layout.');}
}
function lockVenue(int $venueId): void {
 $rows=venueAllocationLock();
 must(in_array($venueId,array_map('intval',array_column($rows,'id')),true),'Unknown SICC venue.');
 // Compatibility with the existing Session capacity guard and its regression probes.
 if(in_array($_POST['action']??'', ['session_create','session_update'],true)&&(int)($_POST['venue_id']??0)===$venueId){
  venueAllocationLimits($venueId,(int)($_POST['capacity']??0),(int)($_POST['layout_id']??0));
 }
}
/** Current locking reads, including when the caller already has a repeatable-read snapshot. */
function venueFree(int $venueId,string $start,string $end,?int $omitSession=null,?int $omitEvent=null): bool {
 $h=venueAllocationHierarchy($venueId);
 if(!venueRequestable($h['venue'])||!venueRequestable($h['root']))return false;
 $ids=$h['related'];$marks=implode(',',array_fill(0,count($ids),'?'));
 $params=array_merge($ids,[$end,$start]);
 if(esHoldConflict($ids,$start,$end))return false;
 if(one("SELECT id FROM venue_blocks WHERE venue_id IN ($marks) AND status='active' AND start_at<? AND end_at>? LIMIT 1 FOR UPDATE",$params))return false;
 $sql="SELECT id FROM event_sessions WHERE venue_id IN ($marks) AND status IN ('scheduled','postponed') AND DATE_SUB(start_at,INTERVAL setup_minutes MINUTE)<? AND DATE_ADD(end_at,INTERVAL teardown_minutes MINUTE)>?";
 if($omitSession){$sql.=' AND id<>?';$params[]=$omitSession;}
 if($omitEvent){$sql.=' AND event_id<>?';$params[]=$omitEvent;}
 return !one($sql.' LIMIT 1 FOR UPDATE',$params);
}
function venueHandle(): void {
 if($_SERVER['REQUEST_METHOD']!=='POST')return;
 $action=(string)($_POST['action']??'');
 if(!in_array($action,['create_venue','update_venue','archive_venue','create_layout','update_layout','archive_layout','block','unblock'],true))return;
 requireRole('admin');
 if(in_array($action,vmActions(),true))vmHandle($action);
 vaHandle($action);
}
function venueView(): void {
 if(!venueDirectoryAccess())return;
 // The calendar handoff includes venue_id; explicit admin form routing must win.
 if(($_GET['task']??'')==='block_form'){vaPeriodView();return;}
 if(isset($_GET['venue_id'])){venueDetailView();return;}
 if(adminTaskCurrent('venue')==='list'){venueDirectoryView();return;}
 if(in_array(adminTaskCurrent('venue'),['create','layout_form'],true)){vmView();return;}
 if(adminTaskCurrent('venue')==='layouts'){vmLayoutsView();return;}
 if(adminTaskCurrent('venue')==='blocks'){
  if(($_GET['calendar_view']??'')==='hierarchy')vaHierarchyView();elseif(($_GET['calendar_view']??'')==='periods')vaRecordedView();else vaCalendarView();return;
 }
 if(adminTaskCurrent('venue')==='block_form'){vaPeriodView();return;}
}