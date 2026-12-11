<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/search.php';
require_once dirname(__DIR__).'/app/role_workspace.php';
require_once dirname(__DIR__).'/app/demo_email_policy.php';
require_once dirname(__DIR__).'/app/venue_booking_policy.php';
require_once dirname(__DIR__).'/app/event_images.php';
require_once dirname(__DIR__).'/features/RewardLedger.php';
require_once dirname(__DIR__).'/app/experience_ui.php';
require_once __DIR__.'/CustomerTickets.php';
/** Own the customer card bookmark action; do not alter Event Management's CRUD handler. */
function customerPortalHandle(): void {
    if (!posted('customer_favourite')) return;
    $u = requireRole('customer');
    must(emailActionAllowed($u), 'Verify your email before saving events.');
    $eventId = positive('event_id');
    must((bool)scalar("SELECT COUNT(*) FROM events e WHERE e.id=? AND e.status='published' AND (e.visible_before_sales=1 OR e.sales_start<=NOW()) AND EXISTS(SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW())",[$eventId]), 'Event is no longer available.');
    tx(function() use($u,$eventId): void {
        $existing=one('SELECT event_id FROM favorites WHERE user_id=? AND event_id=?',[$u['id'],$eventId]);
        if($existing)q('DELETE FROM favorites WHERE user_id=? AND event_id=?',[$u['id'],$eventId]);
        else q('INSERT IGNORE INTO favorites(user_id,event_id) VALUES(?,?)',[$u['id'],$eventId]);
    });
    if(function_exists('recommendationForgetSelection'))recommendationForgetSelection((int)$u['id']);
    $return=(string)($_POST['return_to']??'customer_events');
    if(!in_array($return,['dashboard','customer_events','customer_favorites','customer_recommendations'],true))$return='customer_events';
    go($return);
}
/** Customer-only screens. All queries scope personal records to the authenticated user. */
function customerPortalView(string $page): void {
    $u = requireRole('customer');
    switch ($page) {
        case 'dashboard':
            $upcoming = (int)scalar("SELECT COUNT(DISTINCT o.id) FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id WHERE o.user_id=? AND o.status='paid' AND s.start_at>NOW()", [$u['id']]);
            $tickets = (int)scalar("SELECT COUNT(*) FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN booking_orders o ON o.id=bi.order_id WHERE o.user_id=? AND o.status='paid' AND t.status='valid'", [$u['id']]);
            $favourites = (int)scalar('SELECT COUNT(*) FROM favorites WHERE user_id=?', [$u['id']]);
            $points = rewardsBalance((int)$u['id']);
            $first = trim(explode(' ', trim((string)$u['full_name']))[0] ?? '');
            echo '<section class="customer-welcome"><div><div class="customer-welcome-kicker">'.e(tr('YOUR SICC EXPERIENCE')).'</div><h1>'.e(tr('Welcome back')).($first!==''?', '.e($first):'').'<span class="customer-welcome-dot">.</span></h1>';
            echo '<p>'.e(tr('Discover upcoming SICC events, reserve tickets and keep everything in one place.')).'</p><a class="btn btn-light" href="'.e(url('customer_events')).'">'.e(tr('Explore events')).' <span aria-hidden="true">↗</span></a></div><div class="customer-welcome-decoration" aria-hidden="true">'.e(APP_NAME).'</div></section>';
            echo '<div class="customer-stats"><a class="customer-stat" href="'.e(url('customer_bookings')).'"><span>'.esUiIcon('calendar').' '.e(tr('Upcoming bookings')).'</span><strong>'.e($upcoming).'</strong><small>'.e(tr('View bookings')).' ↗</small></a>';
            echo '<a class="customer-stat" href="'.e(url('customer_tickets')).'"><span>'.esUiIcon('ticket').' '.e(tr('Valid tickets')).'</span><strong>'.e($tickets).'</strong><small>'.e(tr('View my tickets')).' ↗</small></a>';
            echo '<a class="customer-stat" href="'.e(url('customer_favorites')).'"><span>'.esUiIcon('heart').' '.e(tr('Saved events')).'</span><strong>'.e($favourites).'</strong><small>'.e(tr('View saved events')).' ↗</small></a><a class="customer-stat" href="'.e(url('customer_rewards')).'"><span>'.esUiIcon('gift').' '.e(tr('Rewards')).'</span><strong>'.e($points).'</strong><small>'.e(tr('View rewards')).' ↗</small></a></div>';
            echo '<div class="role-customer-overview"><section class="card role-panel"><h2>'.e(tr('Upcoming bookings')).'</h2><p>'.e(tr($upcoming?'View your confirmed bookings.':'No upcoming bookings yet')).'</p><a class="btn btn-outline-primary" href="'.e(url($upcoming?'customer_bookings':'customer_events')).'">'.e(tr($upcoming?'View bookings':'Explore events')).'</a></section></div>';
            customerEventsView(true, $u); break;
        case 'customer_events': customerEventsView(false, $u); break;
        case 'customer_bookings': customerBookingsView($u); break;
        case 'customer_tickets': customerTicketsView($u); break;
        case 'customer_favorites': customerFavoritesView($u); break;
        case 'customer_rewards': customerRewardsView($u); break;
        case 'customer_recommendations': recommendationView($u); break;
        default: throw new DomainException('Unknown customer page.');
    }
}
/** Only SICC published events with a future scheduled session are discoverable. */
function customerVisibleEvents(string $search='',string $category='',bool $sortable=false): array {
    $catalog=eventCategoryReady();
    $tag=$catalog?"COALESCE(ec.name,e.category_tag) AS category_tag, ec.id AS event_category_id, ec.icon AS event_category_icon, ec.image_mime AS event_category_image":"e.category_tag";
    $join=$catalog?" LEFT JOIN event_categories ec ON ".eventCategoryMatch("e.category_tag")."=ec.name":"";
    $args=[];$filter='';
    if($search!=='')$filter.=' AND '.esSearchSql(['e.title','e.id','e.description','e.category_tag','v.name','v.code'],$search,$args);
    if($category!==''){$filter.=' AND '.($catalog?'COALESCE(ec.name,e.category_tag)':'e.category_tag').'=?';$args[]=$category;}
    return all("SELECT e.id,e.title,e.description,$tag,e.venue_id,v.name AS venue_name,v.level_no AS venue_level,
       (SELECT MIN(s.start_at) FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW()) AS next_session,
       (SELECT MIN(c.price) FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id
         WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW() AND c.status='active' AND c.type!='complimentary') AS starting_price,
       (SELECT MAX(c.price) FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id
         WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW() AND c.status='active' AND c.type!='complimentary') AS highest_price,
       (SELECT GROUP_CONCAT(DISTINCT c.name ORDER BY c.name SEPARATOR ', ') FROM ticket_categories c JOIN event_sessions s ON s.id=c.session_id
         WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW() AND c.status='active' AND c.type!='complimentary') AS category_names
       FROM events e JOIN venues v ON v.id=e.venue_id$join
       WHERE e.status='published' AND (e.visible_before_sales=1 OR e.sales_start<=NOW())
         AND EXISTS (SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW())
        $filter".($sortable?esSortOrder('customer_events'):" ORDER BY next_session ASC, e.id DESC")." LIMIT 200",$args);
}
/** Render an accessible card with the real configured venue and category pricing. */
function customerEventCard(array $ev, bool $isSaved=false): void {
    [$title,$description]=eventText((int)$ev['id'],(string)$ev['title'],(string)$ev['description']);
    $start=$ev['next_session']?strtotime((string)$ev['next_session']):false;
    $date=$start?date('d M Y',$start):'TBA';
    $time=$start?date('g:i A',$start):'TBA';
    $min=$ev['starting_price']??null;
    $max=$ev['highest_price']??$min;
    if($min===null)$price=tr('Ticket options coming soon');
    elseif((float)$min===0.0 && (float)$max>0)$price=tr('Free').' – '.money($max);
    elseif((float)$max===0.0)$price=tr('Free admission');
    elseif($max!==null && cents((string)$min)!==cents((string)$max))$price=money($min).' – '.money($max);
    else $price=money($min);
    $catList=trim((string)($ev['category_names']??''));
    $venueLabel=(string)$ev['venue_name'].' · '.tr('Level').' '.(int)($ev['venue_level']??0);
    $categoryVisual='';
    if(!empty($ev['event_category_id'])){
        if(!empty($ev['event_category_image']))$categoryVisual='<img src="'.e(url('event_category_image',['id'=>(int)$ev['event_category_id']])).'" width="24" height="24" class="rounded object-fit-cover me-1" alt="" loading="lazy">';
        $categoryVisual.='<span aria-hidden="true">'.e(eventCategoryIcon((string)($ev['event_category_icon']??'tag'))).' </span>';
    }
    echo '<article class="customer-event-card" data-ops-event="'.(int)$ev['id'].'"><div class="customer-event-cover has-event-image">'.eventImageMarkup($ev).'<span class="customer-event-tag">'.$categoryVisual.e($ev['category_tag']).'</span></div>';
    echo '<div class="customer-event-content"><p class="customer-event-date">'.e($date).' <span class="event-date-dot"></span> '.e($time).' MYT</p><h3><a class="customer-event-title-link" href="'.e(url('event_details',['event_id'=>$ev['id']])).'">'.e($title).'</a></h3><small class="text-muted">'.e(tr('Event ID')).': #'.e($ev['id']).'</small><p class="customer-event-desc">'.e(mbSafe($description,135)).'</p>';
    echo '<p class="customer-event-venue"><span aria-hidden="true">⌖</span> '.e($venueLabel).' · SICC</p>';
    echo '<div class="customer-event-categories"><strong>'.e(tr('Ticket categories')).'</strong><span>'.e($catList!==''?$catList:tr('Ticket options coming soon')).'</span></div>';
    echo '<div class="customer-event-price"><span>'.e(tr('Ticket price')).'</span><strong>'.e($price).'</strong></div>';
    echo '<p class="ops-status" data-ops-status>Checking availability…</p><div class="customer-event-actions"><a class="btn btn-outline-primary" href="'.e(url('event_details',['event_id'=>$ev['id']])).'">'.e(tr('View details')).'</a>';
    echo '<a data-ops-book '.($min!==null&&venueBookingAllowed((int)$ev['venue_id'])?'':'hidden ').'class="btn btn-primary" href="'.e(url('booking',['event_id'=>$ev['id']])).'">'.e(tr('Book now')).' ↗</a>';
    echo postButton('customer_favourite',$isSaved?'♥':'♡','btn customer-favorite-button'.($isSaved?' is-saved':''),['event_id'=>$ev['id'],'return_to'=>in_array(($_GET['page']??''),['dashboard','customer_events','customer_favorites'],true)?(string)$_GET['page']:'customer_events']);
    echo '</div></div></article>';
}
function customerEventsView(bool $dashboard, array $u): void {
    $events = customerVisibleEvents();
    $search = isset($_GET['search']) && is_string($_GET['search']) ? trim(mbSafe($_GET['search'],90)) : '';
    $category = isset($_GET['category']) && is_string($_GET['category']) ? trim(mbSafe($_GET['category'],80)) : '';
    $categories = array_values(array_unique(array_map(static fn(array $x): string=>(string)$x['category_tag'], $events)));
    sort($categories, SORT_NATURAL | SORT_FLAG_CASE);
    if ($category !== '' && !in_array($category, $categories, true)) $category='';
    $filtered=($search!==''||$category!==''||(!$dashboard&&esSortValue('customer_events')!==''))?customerVisibleEvents($search,$category,!$dashboard):$events;
    $saved = array_map('intval', array_column(all('SELECT event_id FROM favorites WHERE user_id=?',[$u['id']]),'event_id'));
    // Dashboard offers a small recommendation preview; the full directory retains its search and filters.
    $recommended=false;
    if($dashboard&&$search===''&&$category===''&&function_exists('recommendedEvents')){
        $ids=array_map('intval',array_column(recommendedEvents($u,6),'id'));
        $rank=array_flip($ids);
        if($rank){usort($filtered,fn($a,$b)=>($rank[(int)$a['id']]??PHP_INT_MAX)<=>($rank[(int)$b['id']]??PHP_INT_MAX));$recommended=isset($filtered[0])&&isset($rank[(int)$filtered[0]['id']]);}
    }
    $previewLimit=3;
    echo '<section class="customer-discovery" id="customer-events"><div class="customer-section-heading"><div><div class="customer-section-kicker">'.e(tr('EXPLORE AT SICC')).'</div><h2>'.e($recommended?roleWorkspaceText('Recommended events'):($dashboard?tr('Events you can explore'):tr('Discover events'))).'</h2><p>'.e(tr('Browse published events happening at the Sabah International Convention Centre.')).'</p></div><span class="customer-event-count">'.count($filtered).' '.e(tr(count($filtered)===1?'Event':'Events')).'</span></div>';
    echo '<form class="customer-discovery-filters" method="get" action=""><input type="hidden" name="page" value="'.($dashboard?'dashboard':'customer_events').'">';
    echo '<label class="visually-hidden" for="eventSearch">'.e(tr('Search events')).'</label><div class="customer-searchbox"><span aria-hidden="true">⌕</span><input id="eventSearch" type="search" name="search" value="'.e($search).'" maxlength="90" placeholder="'.e(tr('Search events, venues or interests')).'"></div>';
    echo '<label class="visually-hidden" for="eventCategory">'.e(tr('Event category')).'</label><select id="eventCategory" name="category"><option value="">'.e(tr('All categories')).'</option>';
    foreach($categories as $cat) echo '<option value="'.e($cat).'"'.($category===$cat?' selected':'').'>'.e($cat).'</option>';
    echo '</select><button type="submit" class="btn btn-primary">'.e(tr('Find events')).'</button>';
    if($search!==''||$category!=='')echo '<a class="customer-reset-search" href="'.e(url($dashboard?'dashboard':'customer_events')).'">'.e(tr('Clear')).'</a>';
    echo '</form>';
    if(!$dashboard)esSortBar('customer_events');
    if(!$filtered)echo '<div class="customer-empty-state"><div class="customer-empty-icon" aria-hidden="true">✦</div><h3>'.e(tr('No matching events right now')).'</h3><p>'.e(tr('Try another search, or check back for newly published SICC events.')).'</p><a href="'.e(url($dashboard?'dashboard':'customer_events')).'" class="btn btn-outline-primary">'.e(tr('View all events')).'</a></div>';
    else {echo '<div class="customer-event-grid">';foreach($dashboard?array_slice($recommended?array_values(array_filter($filtered,fn($ev)=>isset($rank[(int)$ev['id']]))):$filtered,0,$previewLimit):$filtered as $ev)customerEventCard($ev,in_array((int)$ev['id'],$saved,true));echo '</div>';}
    if($dashboard&&($recommended||count($filtered)>$previewLimit))echo '<a class="btn btn-outline-primary mt-3" href="'.e(url('customer_events',array_filter(['search'=>$search,'category'=>$category],fn($v)=>$v!==''))).'">'.e(tr('View all events')).' →</a>';
    echo '</section>';
}
function customerBookingsView(array $u): void {
    $filters=bookingHistoryFilters((int)$u['id'],$_GET);
    $orders = all('SELECT o.id,o.booking_ref,o.status,o.grand_total,o.paid_at,o.hold_expires_at,s.label,s.start_at,e.title FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id'.$filters['where'].esSortOrder('booking_history').' LIMIT 100',$filters['params']);
 esSortBar('booking_history');
    echo '<section class="customer-section-heading"><div><div class="customer-section-kicker">'.e(tr('YOUR ORDERS')).'</div><h2>'.e(tr('My bookings')).'</h2><p>'.e(tr('Review bookings, payment status and receipts.')).'</p></div><a class="btn btn-outline-primary" href="'.e(url('customer_events')).'">'.e(tr('Explore events')).'</a></section>';
    bookingHistoryForm('customer_bookings',$filters);
    if(!$orders){if($filters['search']!==''||$filters['status']!=='')echo '<p>No bookings match the selected filters.</p>';else customerEmpty('No bookings yet','Find your first event and reserve your tickets.','customer_events','Browse events');return;}
    panel('Booking history');$rows=[];
    foreach($orders as $o){$rows[]=[e($o['booking_ref']),e($o['title']),e(($o['label']??'').' · '.$o['start_at']).' MYT',b(bookingDisplayStatus($o)),money($o['grand_total']),'<a class="btn btn-sm btn-outline-primary" href="'.e(url('booking',['order_id'=>$o['id']])).'">'.e(tr('Open')).'</a>'];}
    tbl(['Booking reference','Event','Session','Status','Total','Action'],$rows);endPanel();
}
function customerFavoritesView(array $u): void {
    $events=customerVisibleEvents();$saved=array_map('intval',array_column(all('SELECT event_id FROM favorites WHERE user_id=?',[$u['id']]),'event_id'));
    $savedEvents=array_values(array_filter($events,static fn(array $ev):bool=>in_array((int)$ev['id'],$saved,true)));
    echo '<section class="customer-section-heading"><div><div class="customer-section-kicker">'.e(tr('YOUR SHORTLIST')).'</div><h2>'.e(tr('Saved events')).'</h2><p>'.e(tr('Published upcoming events you have saved.')).'</p></div></section>';
    if(!$savedEvents){customerEmpty('No saved upcoming events','Save an event to find it here later.','customer_events','Explore events');return;}
    echo '<div class="customer-event-grid">';foreach($savedEvents as $ev)customerEventCard($ev,true);echo '</div>';
}
function customerRewardsView(array $u): void {
    $expiryReady=rewardsSchemaReady();
    $balance=rewardsBalance((int)$u['id']);
    $program=one('SELECT id,title,points_per_myr,redeem_myr_per_point FROM reward_programs WHERE active=1 ORDER BY id LIMIT 1');
    $tab=is_string($_GET['rewards_tab']??null)?$_GET['rewards_tab']:'overview';
    if(!in_array($tab,['overview','earn','redeem','history'],true))$tab='overview';
    $ledger=$expiryReady
        ?all('SELECT points_delta,entry_type,created_at,expires_at,order_id FROM reward_ledger WHERE user_id=? ORDER BY id DESC LIMIT 80',[$u['id']])
        :all('SELECT points_delta,entry_type,created_at,order_id FROM reward_ledger WHERE user_id=? ORDER BY id DESC LIMIT 80',[$u['id']]);
    $expiryPoints=0;$nextExpiry=null;
    if($expiryReady){
        $timezone=new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC');
        $now=new DateTimeImmutable('now',$timezone);$cutoff=$now->modify('+30 days');
        foreach(rewardsAvailableLots((int)$u['id']) as $lot){
            if(empty($lot['expires_at']))continue;
            $expires=new DateTimeImmutable((string)$lot['expires_at'],$timezone);
            if($expires<=$cutoff){
                $expiryPoints+=(int)$lot['available_points'];
                if($nextExpiry===null||$expires<$nextExpiry)$nextExpiry=$expires;
            }
        }
    }
    echo '<div class="customer-rewards">';
    echo '<header class="customer-rewards-hero"><div><p class="customer-rewards-kicker">'.e(tr('REWARDS & BENEFITS')).'</p><h1>'.e(tr('Rewards')).'</h1><p>'.e(tr('Track your points, vouchers and loyalty benefits in one place.')).'</p></div></header>';
    echo '<section class="customer-rewards-summary" aria-label="'.e(tr('Rewards summary')).'">';
    customerRewardsSummaryCard(tr('Available points'),number_format($balance),tr($balance>0?'Redeemable points available now':'No redeemable points yet.'));
    customerRewardsSummaryCard(tr('Current tier'),tr('Not available'),tr('Loyalty tiers are not configured.'));
    customerRewardsSummaryCard(tr('Available vouchers'),tr('Not available'),tr('A customer voucher wallet is not supported.'));
    customerRewardsSummaryCard(tr('Points expiring soon'),$expiryReady?number_format($expiryPoints):tr('Unavailable'),$expiryReady?($nextExpiry?tr('Next expiry').' '.customerRewardsFormatDate($nextExpiry->format('Y-m-d H:i:s')):tr('No points expire in the next 30 days')):tr('Expiry tracking is not available.'));
    echo '</section>';
    if(!$expiryReady)echo '<p class="alert alert-info customer-rewards-notice" role="status">'.e(tr('Points expiry tracking and expiry-aware history are unavailable pending approval of the loyalty schema proposal. Your current balance and redemption remain available.')).'</p>';
    echo '<nav class="customer-rewards-tabs" aria-label="'.e(tr('Rewards navigation')).'">';
    foreach(['overview'=>'Overview','earn'=>'Earn Points','redeem'=>'Redeem Rewards','history'=>'History'] as $key=>$label){
        $active=$tab===$key;
        echo '<a class="customer-rewards-tab'.($active?' is-active':'').'"'.($active?' aria-current="page"':'').' href="'.e(url('customer_rewards',['rewards_tab'=>$key])).'">'.e(tr($label)).'</a>';
    }
    echo '</nav>';
    if($tab==='overview'){
        echo '<section class="customer-rewards-section"><div class="customer-rewards-section-heading"><div><h2>'.e(tr('Loyalty tier progress')).'</h2><p>'.e(tr('Tier progression and tier benefits are not configured for this rewards programme.')).'</p></div></div><div class="customer-rewards-empty" role="status">'.e(tr('No loyalty tiers are configured.')).'</div></section>';
        echo '<section class="customer-rewards-section"><div class="customer-rewards-section-heading"><div><h2>'.e(tr('Available rewards')).'</h2><p>'.e(tr('Use loyalty points as a discount during eligible ticket checkout.')).'</p></div><a class="btn btn-outline-primary" href="'.e(url('customer_events')).'">'.e(tr('Browse events')).'</a></div><div class="customer-rewards-empty" role="status">'.e(tr('A standalone rewards catalogue is not available. Points can be redeemed during checkout.')).'</div></section>';
        echo '<section class="customer-rewards-section"><div class="customer-rewards-section-heading"><div><h2>'.e(tr('My vouchers')).'</h2><p>'.e(tr('Promotional codes are applied during booking; they are not stored as customer vouchers.')).'</p></div></div><div class="customer-rewards-empty" role="status">'.e(tr('No customer voucher wallet is available.')).'</div></section>';
        echo '<section class="customer-rewards-section"><div class="customer-rewards-section-heading"><div><h2>'.e(tr('Recent points activity')).'</h2><p>'.e(tr('Your latest recorded loyalty transactions.')).'</p></div><a class="customer-rewards-text-link" href="'.e(url('customer_rewards',['rewards_tab'=>'history'])).'">'.e(tr('View history')).' →</a></div>';
        customerRewardsActivity($ledger,$expiryReady,5);
        echo '</section>';
    }elseif($tab==='earn'){
        echo '<section class="customer-rewards-section"><div class="customer-rewards-section-heading"><div><h2>'.e(tr('How to earn points')).'</h2><p>'.e(tr('Points are awarded according to the active loyalty programme.')).'</p></div></div>';
        if($program){
            echo '<article class="customer-rewards-method"><span class="customer-rewards-method-icon" aria-hidden="true">✦</span><div><h3>'.e(tr('Eligible paid ticket bookings')).'</h3><p>'.e(tr('Points are calculated from the amount actually paid after the selected booking discount, and recorded after successful payment.')).'</p><strong>'.e(number_format((float)$program['points_per_myr'],2)).' '.e(tr('points per MYR paid')).'</strong></div></article>';
            echo '<p class="customer-rewards-footnote">'.e(tr('Promotions and bundle offers follow their existing booking rules; they do not create separate points awards. Only one eligible discount applies to a booking.')).'</p>';
        }else echo '<div class="customer-rewards-empty" role="status">'.e(tr('Points earning is not currently configured.')).'</div>';
        echo '</section>';
    }elseif($tab==='redeem'){
        echo '<section class="customer-rewards-section"><div class="customer-rewards-section-heading"><div><h2>'.e(tr('Redeem rewards')).'</h2><p>'.e(tr('Loyalty points are redeemed through the existing booking checkout.')).'</p></div></div>';
        if($program){
            echo '<div class="customer-rewards-redemption"><div><span>'.e(tr('Available points')).'</span><strong>'.e(number_format($balance)).'</strong></div><p>'.e(tr('Configured redemption rate')).': <strong>'.e(number_format((float)$program['redeem_myr_per_point'],4)).' '.e(tr('MYR discount per point')).'</strong></p><p>'.e(tr('The discount cannot exceed 10% of the eligible ticket subtotal. Points are deducted only after successful payment.')).'</p><a class="btn btn-primary" href="'.e(url('customer_events')).'">'.e(tr('Choose an event to book')).'</a></div>';
        }else echo '<div class="customer-rewards-empty" role="status">'.e(tr('Points redemption is not currently configured.')).'</div>';
        echo '<div class="customer-rewards-empty customer-rewards-empty--secondary" role="status">'.e(tr('There is no standalone rewards catalogue or customer voucher wallet.')).'</div></section>';
    }else{
        echo '<section class="customer-rewards-section"><div class="customer-rewards-section-heading"><div><h2>'.e(tr('Points activity')).'</h2><p>'.e(tr('Recorded points earned, redeemed and adjusted after refunds.')).'</p></div></div>';
        customerRewardsActivity($ledger,$expiryReady);
        echo '</section>';
    }
    echo '</div>';
}
function customerRewardsSummaryCard(string $label,string $value,string $detail): void {
    echo '<article class="customer-rewards-summary-card"><span>'.e($label).'</span><strong>'.e($value).'</strong><small>'.e($detail).'</small></article>';
}
function customerRewardsFormatDate(string $value): string {
    $date=new DateTimeImmutable($value,new DateTimeZone(defined('APP_TZ')?APP_TZ:'UTC'));
    return $date->format('d M Y');
}
function customerRewardsActivity(array $ledger,bool $expiryReady,int $limit=0): void {
    $rows=$limit>0?array_slice($ledger,0,$limit):$ledger;
    if(!$rows){
        echo '<div class="customer-rewards-empty" role="status">'.e(tr('No rewards activity yet. Complete an eligible paid booking to start earning points.')).'</div>';
        return;
    }
    echo '<div class="customer-rewards-table-wrap"><table class="customer-rewards-table"><thead><tr><th>'.e(tr('Transaction description')).'</th><th>'.e(tr('Date')).'</th><th>'.e(tr('Points')).'</th><th>'.e(tr('Transaction status')).'</th>'.($expiryReady?'<th>'.e(tr('Expiry')).'</th>':'').'</tr></thead><tbody>';
    foreach($rows as $entry){
        $type=(string)$entry['entry_type'];$delta=(int)$entry['points_delta'];
        $description=match($type){
            'earn'=>tr('Points earned'),
            'redeem'=>tr('Points redeemed'),
            'redeem_restore'=>tr('Points restored after refund'),
            'refund_reversal'=>tr('Refund points reversal'),
            default=>tr(ucwords(str_replace('_',' ',$type)))
        };
        if(!empty($entry['order_id']))$description.=' · '.tr('Booking').' #'.(int)$entry['order_id'];
        $class=$delta>0?'is-positive':'is-negative';$points=($delta>0?'+':'').number_format($delta);
        echo '<tr><td>'.e($description).'</td><td>'.e(customerRewardsFormatDate((string)$entry['created_at'])).'</td><td><strong class="customer-rewards-points '.$class.'">'.e($points).'</strong></td><td><span class="customer-rewards-recorded">'.e(tr('Recorded')).'</span></td>';
        if($expiryReady){
            $expiry=empty($entry['expires_at'])?tr('Never'):((rewardsExpiryExpired((string)$entry['expires_at'])?tr('Expired'):tr('Expires')).' '.customerRewardsFormatDate((string)$entry['expires_at']));
            echo '<td>'.e($expiry).'</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
}
function customerEmpty(string $heading,string $description,string $page,string $action): void {
    echo '<div class="customer-empty-state"><div class="customer-empty-icon" aria-hidden="true">✧</div><h3>'.e(tr($heading)).'</h3><p>'.e(tr($description)).'</p><a class="btn btn-primary" href="'.e(url($page)).'">'.e(tr($action)).'</a></div>';
}
