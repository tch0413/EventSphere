<?php
declare(strict_types=1);
// All callers that mutate allocations must already hold venueAllocationLock().
function esHoldConflict(array $ids,string $start,string $end,int $omit=0,bool $lock=true): bool {
 $marks=implode(',',array_fill(0,count($ids),'?'));
 if(!$ids)return false;
 if(one("SELECT h.application_id FROM venue_reservation_holds h JOIN event_applications a ON a.id=h.application_id WHERE h.venue_id IN ($marks) AND h.start_at<? AND h.end_at>? AND h.expires_at>NOW() AND a.status IN ('pending','under_review') AND h.application_id<>? LIMIT 1".($lock?' FOR UPDATE':''),[...$ids,$end,$start,$omit]))return true;
 return (bool)one("SELECT a.id FROM event_applications a LEFT JOIN venue_reservation_holds h ON h.application_id=a.id WHERE a.preferred_venue_id IN ($marks) AND a.preferred_start<? AND a.preferred_end>? AND a.status IN ('pending','under_review') AND h.application_id IS NULL AND a.id<>? LIMIT 1".($lock?' FOR UPDATE':''),[...$ids,$end,$start,$omit]);
}
function esHoldCreate(int $id,int $venue,string $start,string $end): void {
 $hours=max(1,min(72,(int)esOpsPolicy(true)['hold_hours']));
 q('INSERT INTO venue_reservation_holds(application_id,venue_id,start_at,end_at,expires_at) VALUES(?,?,?,?,LEAST(DATE_ADD(NOW(),INTERVAL '.$hours.' HOUR),?)) ON DUPLICATE KEY UPDATE venue_id=VALUES(venue_id),start_at=VALUES(start_at),end_at=VALUES(end_at),expires_at=VALUES(expires_at)',[$id,$venue,$start,$end,$start]);
}
function esHoldRelease(int $id): void {q('DELETE FROM venue_reservation_holds WHERE application_id=?',[$id]);}
function esHoldRows(array $ids,string $start,string $end,int $omit=0): array {
 $marks=implode(',',array_fill(0,count($ids),'?'));
 $held=all("SELECT h.application_id id,h.venue_id,h.start_at,h.end_at,v.name venue_name,'hold' kind,'on_hold' status,1 occupied,'Temporary reservation hold' reason FROM venue_reservation_holds h JOIN event_applications a ON a.id=h.application_id JOIN venues v ON v.id=h.venue_id WHERE h.venue_id IN ($marks) AND h.start_at<? AND h.end_at>? AND h.expires_at>NOW() AND a.status IN ('pending','under_review') AND h.application_id<>? ORDER BY h.start_at LIMIT 501",[...$ids,$end,$start,$omit]);
 $legacy=all("SELECT a.id,a.preferred_venue_id venue_id,a.preferred_start start_at,a.preferred_end end_at,v.name venue_name,'hold' kind,'on_hold' status,1 occupied,'Existing application awaiting review' reason FROM event_applications a LEFT JOIN venue_reservation_holds h ON h.application_id=a.id JOIN venues v ON v.id=a.preferred_venue_id WHERE a.preferred_venue_id IN ($marks) AND a.preferred_start<? AND a.preferred_end>? AND a.status IN ('pending','under_review') AND h.application_id IS NULL AND a.id<>? LIMIT 501",[...$ids,$end,$start,$omit]);return [...$held,...$legacy];
}
function esExpireVenueHolds(): int {
 return tx(function(){venueAllocationLock();$rows=all("SELECT h.application_id,a.applicant_id FROM venue_reservation_holds h JOIN event_applications a ON a.id=h.application_id WHERE h.expires_at<=NOW() AND a.status IN ('pending','under_review') ORDER BY h.expires_at LIMIT 100 FOR UPDATE");foreach($rows as $r){$id=(int)$r['application_id'];q("UPDATE event_applications SET status='revision' WHERE id=?",[$id]);esHoldRelease($id);notify((int)$r['applicant_id'],'Venue hold expired','Your venue request #'.$id.' needs a new availability check. Revise and resubmit your application.');audit('venue_hold_expired','event_applications',$id);}return count($rows);});
}
