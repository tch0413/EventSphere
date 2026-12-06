<?php
declare(strict_types=1);
/** Academic local venue policy. Directory visibility is independent of allocation eligibility. */
function venueSpaceKey(string $name): string {
    $name=strtolower(str_replace(['é','É','è','È','ê','Ê','–','—'],['e','e','e','e','e','e','-','-'],$name));
    return trim(preg_replace('/[^a-z0-9]+/', ' ', $name));
}
function venueSpaceAllowed(array $v): bool {
    foreach (['name','code'] as $field) {
        $key=venueSpaceKey((string)($v[$field]??''));
        if (preg_match('/\b(vvip|vip|lounge|foyer|lobby|cafe|cafeteria|restaurant|car porch|carporch|carpark|car park|parking|porte cochere|port cochere|drop off|dropoff|promenade|business centre|business center|toilet|restroom|washroom|corridor|lift|elevator|escalator|prayer room|surau|kitchen|storage|service room|loading bay|office)\b/', $key)) return false;
        if (preg_match('/^(danum|imbak i|imbak ii|imbak 1|imbak 2|silam)( |$)/', $key)) return false;
    }
    return trim((string)($v['name']??''))!=='';
}
function venueRequestable(array $v): bool {
    return venueSpaceAllowed($v) && ($v['status']??'')==='active' && (int)($v['capacity']??0)>0;
}
function venueEligibleChoices(array $rows): array {
    $map=array_column($rows,null,'id');
    return array_values(array_filter($rows,static function(array $v)use($map):bool{
        if(!venueRequestable($v))return false;
        if(empty($v['parent_id']))return true;
        $p=$map[(int)$v['parent_id']]??null;
        return $p && venueRequestable($p) && empty($p['parent_id']);
    }));
}
/** Read actual configured venue, not provisional directory estimates. */
function venueBookingAllowed(int $id): bool {
    $v=one('SELECT id,name,code,status,capacity,parent_id FROM venues WHERE id=?',[$id]);
    if (!$v || !venueRequestable($v)) return false;
    if (!empty($v['parent_id'])) {
        $parent=one('SELECT id,name,code,status,capacity,parent_id FROM venues WHERE id=?',[(int)$v['parent_id']]);
        if (!$parent || !venueRequestable($parent) || !empty($parent['parent_id'])) return false;
    }
    return true;
}
function venueSessionBookingAllowed(int $id): bool {
    $s=one('SELECT s.venue_id,e.venue_id assigned_venue_id FROM event_sessions s JOIN events e ON e.id=s.event_id WHERE s.id=?',[$id]);
    return $s && (int)$s['venue_id']===(int)$s['assigned_venue_id'] && venueBookingAllowed((int)$s['venue_id']);
}
function venueBookingMessage(): string {
    $message='This space is not available for event booking. Choose another event venue.';
    return function_exists('tr')?tr($message):$message;
}
/** Conservative allowlist for synthetic data only; never assume an unknown space is a hall. */
function venueSeedAllowed(array $v): bool {
    if (!venueRequestable($v)) return false;
    $names=[2=>['kinabatangan i','kinabatangan ii','kinabatangan iii','kinabatangan i iii','kinabatangan 1','kinabatangan 2','kinabatangan 3','kinabatangan 1 3','kapalai manukan','kapalai','manukan','mabul','mataking','balambangan'],3=>['jesselton square open plaza','jesselton square','sayat sayat'],4=>['sipadan i iii','sipadan 1 3','sipadan i','sipadan ii','sipadan iii','sipadan 1','sipadan 2','sipadan 3','sipadan','performing arts hall'],5=>['kadamaian','mesilau','dinawan','madai','sepilok','selingan','monsopiad','klias','mantanani','rafflesia','kianbalu i','kinabalu i','kinabalu ii','kinabalu iii','kinabalu i iii','kinabalu 1','kinabalu 2','kinabalu 3','kinabalu 1 3']];
    return in_array(venueSpaceKey((string)$v['name']),$names[(int)$v['level_no']]??[],true);
}
