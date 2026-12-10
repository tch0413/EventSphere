<?php
declare(strict_types=1);
require_once __DIR__.'/venue_booking_policy.php';
require_once __DIR__.'/public_sicc_pages.php';
/** Public homepage only. Never changes lifecycle status, capacity or reservations. */
function homeCopy(string $label): string {
 static $labels=[
  'Discover Events'=>['Terokai Acara','探索活动','探索活動'],
  'at SICC'=>['di SICC','在 SICC','在 SICC'],
  'Your one-stop platform to explore, book tickets, and manage events at the Sabah International Convention Centre.'=>['Platform sehenti untuk meneroka acara, menempah tiket dan mengurus acara di SICC.','在沙巴国际会议中心探索活动、预订门票和管理活动的一站式平台。','在沙巴國際會議中心探索活動、預訂門票和管理活動的一站式平台。'],
  'View Events'=>['Lihat acara','查看活动','查看活動'],
  'Explore venue'=>['Terokai tempat','探索场地','探索場地'],
  'Upcoming Events at SICC'=>['Acara Akan Datang di SICC','SICC 即将举行的活动','SICC 即將舉行的活動'],
  'Previous Events at SICC'=>['Acara Terdahulu di SICC','SICC 往期活动','SICC 往期活動'],
  'Explore upcoming events at the Sabah International Convention Centre.'=>['Terokai acara akan datang di Pusat Konvensyen Antarabangsa Sabah.','探索沙巴国际会议中心即将举行的活动。','探索沙巴國際會議中心即將舉行的活動。'],
  'A look back at recent public events at SICC.'=>['Imbas kembali acara awam terkini di SICC.','回顾 SICC 近期公开活动。','回顧 SICC 近期公開活動。'],
  'No previous events yet'=>['Tiada acara terdahulu','暂无往期活动','暫無往期活動'],
  'Recent public events will appear here after their sessions end.'=>['Acara awam terkini akan dipaparkan selepas sesi tamat.','公开活动结束后将在此显示。','公開活動結束後將在此顯示。'],
  'Scroll sideways to explore more events'=>['Tatal ke sisi untuk meneroka lebih banyak acara','横向滚动以查看更多活动','橫向捲動以查看更多活動'],
  'Past event'=>['Acara terdahulu','往期活动','往期活動'],
  'Completed'=>['Selesai','已完成','已完成'],
  'View event info'=>['Lihat maklumat acara','查看活动资讯','查看活動資訊'],
  'Event poster'=>['Poster acara','活动海报','活動海報'],
  'About the venue'=>['Tentang tempat','关于场地','關於場地'],
  'Sabah International Convention Centre'=>['Pusat Konvensyen Antarabangsa Sabah','沙巴国际会议中心','沙巴國際會議中心'],
  'Explore the halls, meeting rooms and other event spaces at SICC in Kota Kinabalu, Sabah. The floor directory helps you discover the spaces available for different event needs.'=>['Terokai dewan, bilik mesyuarat dan ruang acara di SICC, Kota Kinabalu, Sabah. Direktori tingkat membantu anda mencari ruang yang sesuai.','探索沙巴哥打基纳巴卢 SICC 的会展大厅、会议室及其他活动空间。楼层目录可帮助您查找合适的场地。','探索沙巴亞庇 SICC 的會展大廳、會議室及其他活動空間。樓層目錄可協助您查找合適的場地。'],
  'Flexible event spaces'=>['Ruang acara fleksibel','灵活的活动空间','靈活的活動空間'],
  'Convention halls, meeting rooms and foyers.'=>['Dewan konvensyen, bilik mesyuarat dan ruang legar.','会展大厅、会议室及前厅。','會展大廳、會議室及前廳。'],
  'Kota Kinabalu, Sabah'=>['Kota Kinabalu, Sabah','沙巴哥打基纳巴卢','沙巴亞庇'],
  'Discover events at the SICC venue.'=>['Terokai acara di SICC.','探索 SICC 场地的活动。','探索 SICC 場地的活動。'],
  'Different event experiences'=>['Pelbagai pengalaman acara','多元活动体验','多元活動體驗'],
  'Conferences, exhibitions, workshops and community programmes.'=>['Persidangan, pameran, bengkel dan program komuniti.','会议、展览、工作坊及社区活动。','會議、展覽、工作坊及社區活動。'],
  'Reference image only; not a verified current room condition.'=>['Imej rujukan sahaja; keadaan semasa ruang tidak disahkan.','仅供参考；未核实场地现状。','僅供參考；未核實場地現況。'],
  'This event has ended. Bookings are no longer available.'=>['Acara ini telah tamat. Tempahan tidak lagi tersedia.','活动已结束，无法再预订。','活動已結束，無法再預訂。'],
  'Previous event information'=>['Maklumat acara terdahulu','往期活动资讯','往期活動資訊'],
 ];
 $i=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);return $i!==false&&isset($labels[$label])?$labels[$label][$i]:tr($label);
}
/** Historical scope: previously published and publicly visible, with public paid/free ticket evidence.
 * The existing schema has no independent invitation-only visibility field. Do not expose
 * unpublished, complimentary-only, cancelled, postponed or archived events as historical listings.
 */
function homePastPredicate(): string {
 return "e.status IN ('completed','published','ongoing') AND e.published_at IS NOT NULL AND e.published_at<=NOW()
  AND (e.visible_before_sales=1 OR e.sales_start<=NOW())
  AND EXISTS(SELECT 1 FROM event_sessions p WHERE p.event_id=e.id AND p.status='scheduled' AND p.end_at<=NOW())
  AND NOT EXISTS(SELECT 1 FROM event_sessions f WHERE f.event_id=e.id AND f.status IN ('scheduled','postponed') AND f.end_at>NOW())
  AND EXISTS(SELECT 1 FROM event_sessions p JOIN ticket_categories c ON c.session_id=p.id WHERE p.event_id=e.id AND p.status='scheduled' AND p.end_at<=NOW() AND c.type IN ('paid','free'))";
}
function homeUpcomingEvents(): array {
 $rows=all("SELECT e.*,v.name venue_name,(SELECT MIN(s.start_at) FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.start_at>NOW()) next_session FROM events e JOIN venues v ON v.id=e.venue_id WHERE e.status='published' AND (e.visible_before_sales=1 OR e.sales_start<=NOW()) AND EXISTS(SELECT 1 FROM event_sessions s WHERE s.event_id=e.id AND s.start_at>NOW() AND s.status='scheduled') ORDER BY next_session ASC,e.id ASC");
 $eligible=[];return array_values(array_filter($rows,function(array $ev)use(&$eligible):bool{$id=(int)$ev['venue_id'];return $eligible[$id]??=venueBookingAllowed($id);}));
}
function homePreviousEvents(?int $id=null): array {
 $sql="SELECT e.*,v.name venue_name,(SELECT MAX(s.start_at) FROM event_sessions s WHERE s.event_id=e.id AND s.status='scheduled' AND s.end_at<=NOW()) next_session FROM events e JOIN venues v ON v.id=e.venue_id WHERE ".homePastPredicate();
 return all($sql.($id!==null?' AND e.id=?':'')." ORDER BY next_session DESC,e.id DESC".($id===null?' LIMIT 40':''),$id===null?[]:[$id]);
}
function homeEventCard(array $event,int $i,bool $past): void {
 [$title,$description]=eventText((int)$event['id'],$event['title'],$event['description']);
 $time=strtotime((string)$event['next_session']);$date=$time?date('d M Y',$time):'TBA';$hour=$time?date('g:i A',$time):'TBA';
 $onSale=!$past&&eventIsOnSale(['event_status'=>$event['status'],'status'=>'scheduled','sales_start'=>$event['sales_start'],'sales_end'=>$event['sales_end'],'start_at'=>$event['next_session']]);
 $label=$past?homeCopy($event['status']==='completed'?'Completed':'Past event'):$event['category_tag'];
 echo '<article class="card event-card sicc-event-card" role="listitem"><div class="event-art art-'.($i%3).'" role="group" aria-label="'.e($title).'"><span class="event-art-geometry" aria-hidden="true"></span><span class="event-category">'.e($label).'</span><span class="event-art-wordmark" aria-hidden="true">SICC</span><span class="sicc-poster-placeholder">'.e(homeCopy('Event poster')).'</span>';
 if(trim($description)!=='')echo '<details class="sicc-event-info"><summary class="sicc-event-info__toggle"><span class="visually-hidden">'.e(tr('Show event description')).'</span><span aria-hidden="true">i</span></summary><span class="sicc-event-info__description">'.e(mbSafe($description,170)).'</span></details>';
 $params=['event_id'=>$event['id']]+($past?['history'=>1]:[]);
 echo '</div><div class="card-body"><div class="event-date">'.e($date).' <span class="event-date-dot"></span> '.e($hour).' MYT</div><h3 class="event-title">'.e($title).'</h3><div class="event-location"><span aria-hidden="true">⌖</span> '.e($event['venue_name']).'</div></div><div class="event-card-footer"><a class="btn btn-outline-primary" href="'.e(url('event_details',$params)).'">'.e($past?homeCopy('View event info'):tr('View details')).'</a>'.($onSale?' <a class="btn btn-primary" href="'.e(url('booking',['event_id'=>$event['id']])).'">'.e(tr('Book now')).' <span aria-hidden="true">↗</span></a>':'');
 if(!$past&&user())echo postButton('favourite','☆ '.tr('Save event'),'btn btn-save-event',['event_id'=>$event['id']]);
 echo '</div></article>';
}
function homeEventSection(array $events,bool $past): void {
 $id=$past?'previous-events':'upcoming-events';$title=homeCopy($past?'Previous Events at SICC':'Upcoming Events at SICC');
 echo '<section class="sicc-home-events '.($past?'sicc-history':'sicc-upcoming').'" id="'.$id.'" aria-labelledby="'.$id.'-heading"><div class="sicc-section-heading"><div><span class="section-eyebrow">SICC · KOTA KINABALU, SABAH</span><h2 id="'.$id.'-heading">'.e($title).'</h2><p>'.e(homeCopy($past?'A look back at recent public events at SICC.':'Explore upcoming events at the Sabah International Convention Centre.')).'</p></div></div>';
 if(!$events){echo '<div class="empty-state"><div class="empty-state-icon" aria-hidden="true">✧</div><h3>'.e(homeCopy($past?'No previous events yet':'No upcoming events yet')).'</h3><p>'.e(homeCopy($past?'Recent public events will appear here after their sessions end.':'New events will appear here once published.')).'</p></div>';}
 else {echo '<div class="sicc-event-carousel"><div class="sicc-event-track" role="list" aria-label="'.e($title).'" tabindex="0">';foreach($events as $i=>$event)homeEventCard($event,$i,$past);echo '</div></div><p class="sicc-scroll-hint">'.e(homeCopy('Scroll sideways to explore more events')).' ↔</p>';}
 echo '</section>';
}
function homeAboutVenue(): void {
 echo '<section class="sicc-home-about" id="about-sicc" aria-labelledby="sicc-about-heading"><div><span class="section-eyebrow">'.e(siccPublicText('About SICC')).'</span><h2 id="sicc-about-heading">'.e(homeCopy('Sabah International Convention Centre')).'</h2><p>'.e(siccPublicText('Opened in 2020, SICC is a purpose-built waterfront convention and exhibition centre in Kota Kinabalu. Developed by Yayasan Sabah Group, it supports business tourism, economic development and cultural exchange through conferences, exhibitions, meetings and special events.')).'</p><div class="sicc-about-actions"><a class="btn sicc-about__button" href="'.e(url('floor')).'">'.e(tr('Explore the Floor Directory')).' <span aria-hidden="true">→</span></a></div></div><figure class="sicc-about-photo"><img src="assets/venues/lobby.webp" alt="SICC lobby reference image" loading="lazy" width="600" height="400"><figcaption>'.e(homeCopy('Reference image only; not a verified current room condition.')).'</figcaption></figure><div class="sicc-about-stats">';
 foreach([['calendar','2020','Year opened'],['building','60,514 m²','Gross built-up area'],['users','5,000','Reported visitor capacity']] as [$icon,$value,$label])echo '<div>'.esUiIcon($icon).'<span><strong>'.e($value).'</strong><small>'.e(siccPublicText($label)).'</small></span></div>';
 echo '<p>'.e(siccPublicText('Capacity depends on layout and venue approval.')).' <a href="https://siccsabah.com/" target="_blank" rel="noopener noreferrer">SICC</a> · <a href="https://kepkas.sabah.gov.my/in_the_news/sabah-ready-for-business-events/" target="_blank" rel="noopener noreferrer">KePKAS</a> · <a href="https://www.meetings-conventions-asia.com/News/Convention-Bureau/Sabahs-first-dedicated-convention-centre-opens" target="_blank" rel="noopener noreferrer">2020</a></p></div><div class="sicc-about-highlights">';
 siccPublicCard('assets/venues/kinabatangan-iii.webp','building','Event Spaces',siccPublicText('Discover halls, meeting rooms and requestable venues.'),'Venue Directory',url('public_venues'));
 siccPublicCard('assets/images/sicc-hero.jpg','map-pin','Location',siccPublicAddress(),'Google Maps',siccPublicMap(),true);
 siccPublicCard('assets/sicc-gallery/concert.webp','calendar','Event Experiences',siccPublicText('Different types of events at SICC'),'Previous Events',url('previous_events'));
 echo '</div></section>';
}
function homeHistoricalDetails(int $id): void {
 $event=homePreviousEvents($id)[0]??null;must((bool)$event,'This event is not currently public.');
 [$title,$description]=eventText($id,$event['title'],$event['description']);
 echo '<div class="event-detail-hero"><span class="event-detail-tag">'.e(homeCopy($event['status']==='completed'?'Completed':'Past event')).' · '.e($event['category_tag']).'</span><h2>'.e($title).'</h2><p class="event-detail-lead">'.nl2br(e($description)).'</p><div class="event-detail-summary"><span>⌖ '.e($event['venue_name']).'</span><span>'.e(date('d M Y, g:i A',strtotime($event['next_session']))).' MYT</span></div></div><p class="alert alert-secondary">'.e(homeCopy('This event has ended. Bookings are no longer available.')).'</p><p><a class="btn btn-outline-primary" href="'.e(url('previous_events')).'">← '.e(homeCopy('Previous Events at SICC')).'</a></p>';
}
