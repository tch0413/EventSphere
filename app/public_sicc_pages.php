<?php
declare(strict_types=1);
/** Public read-only information. Never authorises a venue request or refund. */
require_once __DIR__.'/venue_booking_policy.php';
function siccPublicText(string $key): string {
 static $copy=[
 'Explore SICC'=>['Terokai SICC','探索 SICC','探索 SICC'],
 'About SICC'=>['Tentang SICC','关于 SICC','關於 SICC'],
 'Event Spaces'=>['Ruang acara','活动空间','活動空間'],
 'Location'=>['Lokasi','地点','地點'],
 'Event Experiences'=>['Pengalaman acara','活动体验','活動體驗'],
 'Discover halls, meeting rooms and requestable venues.'=>['Terokai dewan, bilik mesyuarat dan ruang yang boleh dimohon.','探索大厅、会议室及可申请场地。','探索大廳、會議室及可申請場地。'],
 'Different types of events at SICC'=>['Pelbagai jenis acara di SICC','SICC 的不同活动类型','SICC 的不同活動類型'],
 'Venue Directory'=>['Direktori tempat','场地目录','場地目錄'],
 'Google Maps'=>['Google Maps','Google 地图','Google 地圖'],
 'Previous Events'=>['Acara terdahulu','往期活动','往期活動'],
 'Previous Events at SICC'=>['Acara terdahulu di SICC','SICC 往期活动','SICC 往期活動'],
 'Back to homepage'=>['Kembali ke laman utama','返回主页','返回主頁'],
 'Back to dashboard'=>['Kembali ke papan pemuka','返回工作台','返回工作台'],
 'About us'=>['Tentang kami','关于我们','關於我們'],
 'Contact us'=>['Hubungi kami','联系我们','聯絡我們'],
 'Refund Policy'=>['Dasar bayaran balik','退款政策','退款政策'],
 'Opened in 2020, SICC is a purpose-built waterfront convention and exhibition centre in Kota Kinabalu. Developed by Yayasan Sabah Group, it supports business tourism, economic development and cultural exchange through conferences, exhibitions, meetings and special events.'=>['Dibuka pada 2020, SICC ialah pusat konvensyen dan pameran tepi laut di Kota Kinabalu. Dibangunkan oleh Kumpulan Yayasan Sabah, pusat ini menyokong pelancongan perniagaan, pembangunan ekonomi dan pertukaran budaya melalui persidangan, pameran, mesyuarat dan acara khas.','SICC 于 2020 年启用，是哥打基纳巴卢专门建造的海滨会议展览中心。由沙巴基金会集团开发，通过会议、展览、商务会议和特别活动推动商务旅游、经济发展及文化交流。','SICC 於 2020 年啟用，是亞庇專門建造的海濱會議展覽中心。由沙巴基金會集團開發，透過會議、展覽、商務會議和特別活動推動商務旅遊、經濟發展及文化交流。'],
 'Year opened'=>['Tahun dibuka','启用年份','啟用年份'],
 'Gross built-up area'=>['Keluasan binaan kasar','总建筑面积','總建築面積'],
 'Reported visitor capacity'=>['Kapasiti pengunjung dilaporkan','公布的访客容量','公布的訪客容量'],
 'Capacity depends on layout and venue approval.'=>['Kapasiti bergantung pada susun atur dan kelulusan tempat.','容量取决于布局与场地批准。','容量取決於佈局與場地批准。'],
 'Venue information sources'=>['Sumber maklumat tempat','场地资料来源','場地資料來源'],
 'Representative images'=>['Imej rujukan','参考图片','參考圖片'],
 'Official SICC event photos'=>['Foto acara rasmi SICC','SICC 官方活动照片','SICC 官方活動照片'],
 'Conferences'=>['Persidangan','会议','會議'], 'Conventions'=>['Konvensyen','大会','大會'], 'Exhibitions'=>['Pameran','展览','展覽'], 'Workshops'=>['Bengkel','工作坊','工作坊'], 'Concerts'=>['Konsert','音乐会','音樂會'], 'Cultural Events'=>['Acara kebudayaan','文化活动','文化活動'], 'Corporate Meetings'=>['Mesyuarat korporat','企业会议','企業會議'], 'Award Ceremonies'=>['Majlis anugerah','颁奖典礼','頒獎典禮'], 'Banquets'=>['Jamuan','宴会','宴會'], 'Community Programmes'=>['Program komuniti','社区活动','社區活動'],
 'Explore venues for events. Venue requests are restricted to authorised organisers.'=>['Terokai ruang acara. Permohonan tempat hanya untuk penganjur yang diberi kuasa.','浏览活动场地。只有获授权的主办方可以申请场地。','瀏覽活動場地。只有獲授權的主辦方可以申請場地。'],
 'No venues currently listed.'=>['Tiada tempat disenaraikan buat masa ini.','目前没有场地。','目前沒有場地。'],
 'Browse venue details'=>['Lihat butiran tempat','查看场地详情','查看場地詳情'],
 'Capacity'=>['Kapasiti','容量','容量'], 'people'=>['orang','人','人'],
 'EventSphere is an academic prototype designed for event discovery, ticket bookings, venue requests, event management and customer support at SICC. It is not an official SICC service.'=>['EventSphere ialah prototaip akademik untuk penemuan acara, tempahan tiket, permohonan tempat, pengurusan acara dan sokongan pelanggan di SICC. Ia bukan perkhidmatan rasmi SICC.','EventSphere 是面向 SICC 的学术原型，用于活动发现、门票预订、场地申请、活动管理及客户支持，并非 SICC 官方服务。','EventSphere 是面向 SICC 的學術原型，用於活動探索、門票預訂、場地申請、活動管理及客戶支援，並非 SICC 官方服務。'],
 'Official venue contact'=>['Hubungan rasmi tempat','官方场地联系方式','官方場地聯絡方式'],
 'For EventSphere account or booking enquiries, use Help & Support after signing in.'=>['Untuk pertanyaan akaun atau tempahan EventSphere, gunakan Bantuan & Sokongan selepas log masuk.','如有 EventSphere 账户或预订问题，请登录后使用帮助与支持。','如有 EventSphere 帳戶或預訂問題，請登入後使用幫助與支援。'],
 'Official SICC website'=>['Laman rasmi SICC','SICC 官方网站','SICC 官方網站'],
 'Only applicable to events that need to purchase tickets.'=>['Hanya terpakai kepada acara yang memerlukan pembelian tiket.','仅适用于需要购买门票的活动。','僅適用於需要購買門票的活動。'],
 'Free tickets, open admission and complimentary tickets have no monetary refund.'=>['Tiket percuma, kemasukan terbuka dan tiket percuma jemputan tidak mempunyai bayaran balik wang.','免费票、开放入场及赠票无现金退款。','免費票、開放入場及贈票無金錢退款。'],
 'Default policy example'=>['Contoh dasar lalai','默认政策示例','預設政策範例'],
 'Time before session starts'=>['Masa sebelum sesi bermula','距离场次开始时间','距離場次開始時間'], 'Ticket amount refunded'=>['Jumlah tiket dibayar balik','门票退款金额','門票退款金額'],
 '31 days or more'=>['31 hari atau lebih','31 天或以上','31 天或以上'], '16 to under 31 days'=>['16 hingga kurang 31 hari','16 天至不足 31 天','16 天至不足 31 天'], '8 to under 16 days'=>['8 hingga kurang 16 hari','8 天至不足 16 天','8 天至不足 16 天'], 'Less than 8 days'=>['Kurang daripada 8 hari','不足 8 天','不足 8 天'],
 'Example: a RM100 paid ticket refunded 20 days before the session gives RM50 (50%), excluding fees under the default example.'=>['Contoh: tiket berbayar RM100 yang dibayar balik 20 hari sebelum sesi memberikan RM50 (50%), tidak termasuk fi dalam contoh lalai.','示例：100 令吉的付费门票，在场次开始前 20 天申请退款，可退 50 令吉（50%），默认示例不含费用。','範例：100 令吉的付費門票，在場次開始前 20 天申請退款，可退 50 令吉（50%），預設範例不含費用。'],
 'If an event is cancelled, a full refund including customer-paid fees applies.'=>['Jika acara dibatalkan, bayaran balik penuh termasuk fi pelanggan terpakai.','活动取消时，全额退还包括客户支付的费用。','活動取消時，全額退還包括客戶支付的費用。'],
 'Actual eligibility follows the policy attached to the purchased ticket and the request submission time. Event-specific terms may differ. This page does not submit or approve refunds.'=>['Kelayakan sebenar mengikut dasar pada tiket yang dibeli dan masa penghantaran permohonan. Syarat acara mungkin berbeza. Halaman ini tidak menghantar atau meluluskan bayaran balik.','实际资格以购票时适用政策及申请提交时间为准。个别活动条款可能不同。本页不提交或批准退款。','實際資格以購票時適用政策及申請提交時間為準。個別活動條款可能不同。本頁不提交或批准退款。'],
 'Reference image only'=>['Imej rujukan sahaja','仅供参考','僅供參考'],
 ];
 $i=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);return $i!==false&&isset($copy[$key])?$copy[$key][$i]:tr($key);
}
function siccPublicAddress(): string {return 'Jalan Tanjung Lipat, Jalan Tun Fuad Stephens, 88400 Kota Kinabalu, Sabah, Malaysia.';}
function siccPublicMap(): string {return 'https://www.google.com/maps/search/?api=1&query=Sabah+International+Convention+Centre+Kota+Kinabalu';}
function siccPublicFooter(): void {
 echo '<nav class="footer-home-links" aria-label="'.e(siccPublicText('About us')).'">';
 foreach(['about_us'=>'About us','contact_us'=>'Contact us','refund_policy_info'=>'Refund Policy'] as $route=>$label)echo '<a href="'.e(url($route)).'">'.e(siccPublicText($label)).'</a>';
 echo '</nav>';
}
function siccPublicCard(string $image,string $icon,string $title,string $description,string $action,string $href,bool $external=false): void {
 echo '<a class="sicc-feature-card" href="'.e($href).'"'.($external?' target="_blank" rel="noopener noreferrer"':'').'><img src="'.e($image).'" alt="" loading="lazy" decoding="async" width="640" height="360"><div class="sicc-feature-copy">'.esUiIcon($icon).'<h3>'.e(siccPublicText($title)).'</h3><p>'.e($description).'</p><span class="sicc-feature-action">'.e(siccPublicText($action)).'<span aria-hidden="true">'.($external?'↗':'→').'</span></span></div></a>';
}
function siccGalleryItems(): array {
 return ['conference'=>'Conferences','convention'=>'Conventions','exhibition'=>'Exhibitions','workshop'=>'Workshops','concert'=>'Concerts','culture'=>'Cultural Events','corporate'=>'Corporate Meetings','awards'=>'Award Ceremonies','banquet'=>'Banquets','community'=>'Community Programmes'];
}
function siccPublicPageStart(string $title): void {
 $u=user();$ops=$u&&in_array(roleWorkspaceName($u),['admin','staff','organiser'],true);
 echo '<section class="sicc-public-page"><a class="sicc-public-back btn" href="'.e(url($ops?'dashboard':'home')).'">← '.e(siccPublicText($ops?'Back to dashboard':'Back to homepage')).'</a><h1>'.e(siccPublicText($title)).'</h1>';
}
function siccPublicPageEnd(): void {echo '</section>';}
function siccPublicGallery(): void {
 siccPublicPageStart('Previous Events at SICC');
 $icons=['conference'=>'chart','convention'=>'users','exhibition'=>'building','workshop'=>'document','concert'=>'ticket','culture'=>'heart','corporate'=>'grid','awards'=>'gift','banquet'=>'check','community'=>'message'];
 echo '<p class="sicc-public-lead">'.e(siccPublicText('Different types of events at SICC')).'</p><div class="sicc-gallery-grid">';
 foreach(siccGalleryItems() as $slug=>$label)echo '<article class="sicc-gallery-card"><img src="assets/sicc-gallery/'.e($slug).'.webp" alt="" loading="lazy" decoding="async"><h2>'.esUiIcon($icons[$slug]).e(siccPublicText($label)).'</h2></article>';
 echo '</div><p class="sicc-gallery-credit">'.e(siccPublicText('Representative images')).' · <a href="https://siccsabah.com/photo-gallery/" target="_blank" rel="noopener noreferrer">'.e(siccPublicText('Official SICC event photos')).'</a></p>';siccPublicPageEnd();
}
function siccPublicVenueRows(array $rows): array {return array_values(array_filter($rows,static fn(array $v):bool=>venueSpaceAllowed($v)&&(int)($v['capacity']??0)>0&&($v['status']??'')==='active'));}
function siccPublicVenues(): void {
 siccPublicPageStart('Venue Directory');echo '<p class="sicc-public-lead">'.e(siccPublicText('Explore venues for events. Venue requests are restricted to authorised organisers.')).'</p>';
 $rows=siccPublicVenueRows(all("SELECT name,code,level_no,capacity,status FROM venues WHERE status='active' ORDER BY level_no,name"));
 if(!$rows)echo '<p>'.e(siccPublicText('No venues currently listed.')).'</p>';
 echo '<div class="sicc-public-venue-grid">';
 foreach($rows as $v){$level=(int)$v['level_no'];$name=venueDirectoryName($v['name'],$level);$info=siccVenueRecord($name,$level);echo '<article class="sicc-public-venue-card">';if($info['image'])echo '<img src="'.e($info['image']).'" alt="" loading="lazy" width="640" height="360">';echo '<div><h2>'.e($v['name']).'</h2><p>'.e(venueFloorLabel($level)).' · '.e(venueText($info['category'])).'</p><p>'.e(venueText($info['description'])).'</p><p>'.e(siccPublicText('Capacity')).': '.number_format((int)$v['capacity']).' '.e(siccPublicText('people')).'</p><p class="small text-muted">'.e(siccPublicText('Reference image only')).'</p>';
 if(siccRoomAtFloor($name,$level))echo '<a class="btn btn-outline-primary" href="'.e(url('floor',['room'=>$level.':'.$name])).'">'.e(siccPublicText('Browse venue details')).'</a>';echo '</div></article>';}
 echo '</div><p class="small text-muted">'.e(siccPublicText('Capacity depends on layout and venue approval.')).'</p>';siccPublicPageEnd();
}
function siccPublicInfo(string $page): void {
 $titles=['about_us'=>'About us','contact_us'=>'Contact us','refund_policy_info'=>'Refund Policy'];siccPublicPageStart($titles[$page]);echo '<div class="sicc-info-panel">';
 if($page==='about_us')echo '<p>'.e(siccPublicText('EventSphere is an academic prototype designed for event discovery, ticket bookings, venue requests, event management and customer support at SICC. It is not an official SICC service.')).'</p>';
 elseif($page==='contact_us')echo '<h2>'.e(siccPublicText('Official venue contact')).'</h2><p>Sabah International Convention Centre</p><address><a href="'.e(siccPublicMap()).'" target="_blank" rel="noopener noreferrer">'.e(siccPublicAddress()).'</a><br><a href="tel:+6088206000">+60 88-206 000</a><br><a href="mailto:sales@siccsabah.com">sales@siccsabah.com</a></address><p><a href="https://siccsabah.com/contact/" target="_blank" rel="noopener noreferrer">'.e(siccPublicText('Official SICC website')).' ↗</a></p><p>'.e(siccPublicText('For EventSphere account or booking enquiries, use Help & Support after signing in.')).'</p>';
 else {echo '<div class="sicc-policy-callout"><strong>'.e(siccPublicText('Only applicable to events that need to purchase tickets.')).'</strong><p>'.e(siccPublicText('Free tickets, open admission and complimentary tickets have no monetary refund.')).'</p></div><h2>'.e(siccPublicText('Default policy example')).'</h2><table class="table sicc-policy-table"><thead><tr><th scope="col">'.e(siccPublicText('Time before session starts')).'</th><th scope="col">'.e(siccPublicText('Ticket amount refunded')).'</th></tr></thead><tbody>';foreach(['31 days or more'=>'100%','16 to under 31 days'=>'50%','8 to under 16 days'=>'25%','Less than 8 days'=>'0%'] as $days=>$rate)echo '<tr><td>'.e(siccPublicText($days)).'</td><td>'.$rate.'</td></tr>';echo '</tbody></table><p>'.e(siccPublicText('Example: a RM100 paid ticket refunded 20 days before the session gives RM50 (50%), excluding fees under the default example.')).'</p><p>'.e(siccPublicText('If an event is cancelled, a full refund including customer-paid fees applies.')).'</p><p class="small text-muted">'.e(siccPublicText('Actual eligibility follows the policy attached to the purchased ticket and the request submission time. Event-specific terms may differ. This page does not submit or approve refunds.')).'</p>';}
 echo '</div>';siccPublicPageEnd();
}
