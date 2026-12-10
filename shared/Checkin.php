<?php
declare(strict_types=1);

function checkinText(string $label): string {
 $index=array_search(localeCode(),['ms','zh-CN','zh-TW'],true);
 $labels=[
  'Admission control'=>['Kawalan kemasukan','入场管理','入場管理'],
  'Admission history'=>['Sejarah kemasukan','入场历史','入場歷史'],
  'Scan tickets'=>['Imbas tiket','扫描门票','掃描門票'],
  'Ticket operations'=>['Operasi tiket','门票操作','門票作業'],
  'Camera scanner'=>['Pengimbas kamera','相机扫描','相機掃描'],
  'Scan QR'=>['Imbas QR','扫描 QR','掃描 QR'],
  'Upload QR'=>['Muat naik QR','上传 QR','上傳 QR'],
  'Manual'=>['Manual','手动','手動'],
  'Manual admission code (TK-...)'=>['Kod kemasukan manual (TK-...)','手动入场代码 (TK-...)','手動入場代碼 (TK-...)'],
  'Upload a QR image'=>['Muat naik imej QR','上传二维码图片','上傳 QR 碼圖片'],
  'External scanner / signed QR'=>['Pengimbas luaran / QR bertandatangan','外接扫描器／签名二维码','外接掃描器／簽章 QR 碼'],
  'Manual check-in'=>['Daftar masuk manual','手动验票','手動驗票'],
  'Event'=>['Acara','活动','活動'],
  'Event context'=>['Konteks acara','活动范围','活動範圍'],
  'Select an event'=>['Pilih acara','选择活动','選擇活動'],
  'Ticket ID'=>['ID tiket','门票编号','門票編號'],
  'Ticket type'=>['Jenis tiket','门票类型','門票類型'],
  'Session'=>['Sesi','场次','場次'],
  'Venue'=>['Tempat','场地','場地'],
  'Admission result'=>['Keputusan kemasukan','验票结果','驗票結果'],
  'Check-in staff'=>['Petugas kemasukan','验票员工','驗票員工'],
  'Date & time'=>['Tarikh & masa','日期与时间','日期與時間'],
  'Signed QR payload / external scanner input'=>['Kod QR bertandatangan / input pengimbas luaran','签名二维码内容／外接扫描器输入','簽章 QR 碼內容／外接掃描器輸入'],
  'QR payload text'=>['Teks kandungan QR','二维码内容文字','QR 碼內容文字'],
  'Scan, upload, or enter the signed QR payload. Admission is recorded only after server validation.'=>['Imbas, muat naik atau masukkan kod QR bertandatangan. Kemasukan hanya direkodkan selepas pengesahan pelayan.','扫描、上传或输入签名二维码。仅在服务器验证成功后记录入场。','掃描、上傳或輸入簽章 QR 碼。僅在伺服器驗證成功後記錄入場。'],
  'Your browser will request camera access when you start scanning. Use HTTPS or localhost.'=>['Pelayar akan meminta akses kamera apabila imbasan dimulakan. Gunakan HTTPS atau localhost.','启动扫描时浏览器会请求相机权限。请使用 HTTPS 或 localhost。','啟動掃描時瀏覽器會要求相機權限。請使用 HTTPS 或 localhost。'],
  'Camera is off.'=>['Kamera dimatikan.','相机已关闭。','相機已關閉。'],
  'Starting camera…'=>['Memulakan kamera…','正在启动相机…','正在啟動相機…'],
  'Reading QR image…'=>['Membaca imej QR…','正在读取二维码图片…','正在讀取 QR 碼圖片…'],
  'Camera ready. Point it at a QR code.'=>['Kamera sedia. Halakan ke kod QR.','相机已就绪，请对准二维码。','相機已就緒，請對準 QR 碼。'],
  'Camera access is not available in this browser. Use QR image upload or external scanner input.'=>['Akses kamera tidak tersedia dalam pelayar ini. Gunakan muat naik imej QR atau input pengimbas luaran.','此浏览器无法使用相机。请上传二维码图片或使用外接扫描器。','此瀏覽器無法使用相機。請上傳 QR 碼圖片或使用外接掃描器。'],
  'Camera access needs HTTPS. Use HTTPS, localhost, or 127.0.0.1; a LAN IP address is not treated as localhost.'=>['Akses kamera memerlukan HTTPS. Gunakan HTTPS, localhost atau 127.0.0.1; alamat IP LAN bukan localhost.','相机需要 HTTPS。请使用 HTTPS、localhost 或 127.0.0.1；局域网 IP 不属于 localhost。','相機需要 HTTPS。請使用 HTTPS、localhost 或 127.0.0.1；區域網路 IP 並非 localhost。'],
  'Camera permission was denied. Allow camera access in browser settings and try again.'=>['Kebenaran kamera ditolak. Benarkan akses kamera dalam tetapan pelayar dan cuba lagi.','相机权限被拒绝。请在浏览器设置中允许相机访问，然后重试。','相機權限遭拒。請在瀏覽器設定中允許相機存取，然後重試。'],
  'No camera was found.'=>['Kamera tidak ditemui.','未找到相机。','找不到相機。'],
  'The camera is already in use. Close other apps using it and retry.'=>['Kamera sedang digunakan. Tutup aplikasi lain yang menggunakannya dan cuba lagi.','相机正在使用中。请关闭其他使用相机的应用后重试。','相機正在使用中。請關閉其他使用相機的應用程式後重試。'],
  'Unable to start the camera. Use image upload or an external scanner instead.'=>['Kamera tidak dapat dimulakan. Gunakan muat naik imej atau pengimbas luaran.','无法启动相机。请改用图片上传或外接扫描器。','無法啟動相機。請改用圖片上傳或外接掃描器。'],
  'No QR code was found in that image.'=>['Kod QR tidak ditemui dalam imej tersebut.','图片中未找到二维码。','圖片中找不到 QR 碼。'],
  'The QR decoder is unavailable. Use external scanner input.'=>['Penyahkod QR tidak tersedia. Gunakan input pengimbas luaran.','二维码解码器不可用。请使用外接扫描器输入。','QR 碼解碼器無法使用。請使用外接掃描器輸入。'],
  'QR detected. Validating admission with the server…'=>['QR dikesan. Kemasukan sedang disahkan oleh pelayan…','已识别二维码，正在由服务器验证入场…','已識別 QR 碼，正在由伺服器驗證入場…'],
  'Select an active event for admission.'=>['Pilih acara aktif untuk kemasukan.','请选择要验票的活动。','請選擇要驗票的活動。'],
  'No active events are available.'=>['Tiada acara aktif tersedia.','没有可用的活动。','沒有可用的活動。'],
  'Start camera'=>['Mulakan kamera','启动相机','啟動相機'],
  'Stop camera'=>['Hentikan kamera','停止相机','停止相機'],
  'Switch camera'=>['Tukar kamera','切换相机','切換相機'],
  'Retry'=>['Cuba lagi','重试','重試'],
  'Choose QR image'=>['Pilih imej QR','选择二维码图片','選擇 QR 碼圖片'],
  'Validate and admit'=>['Sahkan dan benarkan masuk','验证并准许入场','驗證並准許入場'],
  'Ticket reference (TK-...)'=>['Rujukan tiket (TK-...)','门票编号（TK-...）','門票編號（TK-...）'],
  'Reason for manual admission'=>['Sebab kemasukan manual','手动验票原因','手動驗票原因'],
  'Record manual admission'=>['Rekod kemasukan manual','记录手动验票','記錄手動驗票'],
  'Confirm restricted-category eligibility'=>['Sahkan kelayakan kategori terhad','确认受限类别资格','確認受限類別資格'],
  'Verified any restricted category eligibility'=>['Kelayakan kategori terhad telah disahkan','已核实受限类别资格','已核實受限類別資格'],
  'Admission accepted'=>['Kemasukan diterima','验票通过','驗票通過'],
  'Admission not recorded'=>['Kemasukan tidak direkodkan','未记录入场','未記錄入場'],
  'First valid check-in recorded'=>['Kemasukan sah pertama direkodkan','已记录首次有效入场','已記錄首次有效入場'],
  'No admission record was created.'=>['Tiada rekod kemasukan dibuat.','未创建入场记录。','未建立入場紀錄。'],
  'Admission control requires staff check-in permission.'=>['Kawalan kemasukan memerlukan kebenaran daftar masuk kakitangan.','入场管理需要员工验票权限。','入場管理需要員工驗票權限。'],
  'No active assigned event shifts are available.'=>['Tiada syif acara aktif yang ditetapkan.','没有可用的已分配活动班次。','沒有可用的已指派活動班次。'],
  'Event / ticket / session / venue'=>['Acara / tiket / sesi / tempat','活动／门票／场次／场地','活動／門票／場次／場地'],
  'Search'=>['Cari','搜索','搜尋'],
  'All events'=>['Semua acara','所有活动','所有活動'],
  'All sessions'=>['Semua sesi','所有场次','所有場次'],
  'All staff'=>['Semua kakitangan','所有员工','所有員工'],
  'Staff'=>['Kakitangan','员工','員工'],
  'From date'=>['Dari tarikh','开始日期','開始日期'],
  'To date'=>['Hingga tarikh','结束日期','結束日期'],
  'Filter admissions'=>['Tapis kemasukan','筛选入场记录','篩選入場紀錄'],
  'Showing page'=>['Memaparkan halaman','当前页','目前頁'],
  'of'=>['daripada','共','共'],
  'Previous'=>['Sebelumnya','上一页','上一頁'],
  'Next'=>['Seterusnya','下一页','下一頁'],
  'View details'=>['Lihat butiran','查看详情','查看詳情'],
  'Back to admission history'=>['Kembali ke sejarah kemasukan','返回入场记录','返回入場紀錄'],
  'Admission record'=>['Rekod kemasukan','入场记录详情','入場紀錄詳情'],
  'Admitted'=>['Dibenarkan masuk','已入场','已入場'],
  'Unknown ticket'=>['Tiket tidak dikenali','未知门票','未知門票'],
  'QR token is invalid or has been superseded by a formal transfer.'=>['Token QR tidak sah atau telah digantikan melalui pemindahan rasmi.','二维码令牌无效或已因正式转让而失效。','QR 碼權杖無效或已因正式轉讓而失效。'],
  'Ticket reference not found.'=>['Rujukan tiket tidak ditemui.','未找到门票编号。','找不到門票編號。'],
  'Ticket not recognised.'=>['Tiket tidak dikenali.','无法识别门票。','無法識別門票。'],
  'Manual check-in requires a justification of 10+ characters.'=>['Daftar masuk manual memerlukan alasan sekurang-kurangnya 10 aksara.','手动验票理由至少需要10个字符。','手動驗票理由至少需要10個字元。'],
  'Staff check-in permission or shift is not active.'=>['Kebenaran daftar masuk atau syif kakitangan tidak aktif.','员工验票权限或班次尚未生效。','員工驗票權限或班次尚未生效。'],
  'Event/session not accepting admission.'=>['Acara/sesi tidak menerima kemasukan.','活动／场次目前不接受入场。','活動／場次目前不接受入場。'],
  'Admission outside approved event session window.'=>['Kemasukan di luar tempoh sesi acara yang diluluskan.','当前不在活动场次的准许入场时间内。','目前不在活動場次的准許入場時間內。'],
  'Ticket cancelled or void.'=>['Tiket dibatalkan atau tidak sah.','门票已取消或作废。','門票已取消或作廢。'],
  'Ticket invalid, refunded, disputed or awaiting refund review.'=>['Tiket tidak sah, dibayar balik, dipertikaikan atau menunggu semakan bayaran balik.','门票无效、已退款、存在争议或正在等待退款审核。','門票無效、已退款、存在爭議或正在等待退款審核。'],
  'Ticket belongs to a different event.'=>['Tiket ini milik acara lain.','此门票属于其他活动。','此門票屬於其他活動。'],
  'Ticket already checked in; first entry is recorded once.'=>['Tiket telah didaftarkan masuk; kemasukan pertama hanya direkodkan sekali.','门票已验票；仅记录首次入场。','門票已驗票；僅記錄首次入場。'],
  'Restricted category requires manual eligibility confirmation.'=>['Kategori terhad memerlukan pengesahan kelayakan manual.','受限类别需要人工确认资格。','受限類別需要人工確認資格。'],
  'Ticket admitted. Exactly one first check-in recorded.'=>['Tiket diterima. Tepat satu kemasukan pertama direkodkan.','门票已通过。仅记录一次首次入场。','門票已通過。僅記錄一次首次入場。'],
  'Admission record not found or not accessible.'=>['Rekod kemasukan tidak ditemui atau tidak boleh diakses.','找不到入场记录或无权查看。','找不到入場紀錄或無權檢視。'],
 ];
 return $index!==false&&isset($labels[$label][$index])?$labels[$label][$index]:tr($label);
}

function checkinEventOptions(array $u): array {
 if(isAdmin()){
  return all("SELECT DISTINCT e.id,e.title FROM events e JOIN event_sessions s ON s.event_id=e.id WHERE e.status IN ('published','ongoing') AND s.status='scheduled' ORDER BY e.title,e.id");
 }
 return all("SELECT DISTINCT e.id,e.title FROM events e JOIN event_sessions s ON s.event_id=e.id JOIN staff_shifts sh ON sh.event_id=e.id AND sh.staff_user_id=? AND sh.status='scheduled' AND NOW()>=DATE_SUB(sh.start_at,INTERVAL 30 MINUTE) AND NOW()<=DATE_ADD(sh.end_at,INTERVAL 30 MINUTE) AND (sh.session_id IS NULL OR sh.session_id=s.id) WHERE e.status IN ('published','ongoing') AND s.status='scheduled' ORDER BY e.title,e.id",[(int)$u['id']]);
}

function checkinCanAccessTicket(array $u,array $ticket): bool {
 return isAdmin() || (in_array('checkin',staffPermissions($u),true)&&staffOnDuty((int)$ticket['event_id'],(int)$ticket['session_id']));
}

function checkinTicketDetails(int $ticketId): ?array {
 return one('SELECT t.id,t.ticket_code,t.status ticket_status,t.checked_in_at,cat.name ticket_type,e.id event_id,e.title event_title,s.id session_id,s.label session_label,s.start_at,s.end_at,v.name venue_name,ci.checked_in_at admission_at FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories cat ON cat.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id LEFT JOIN checkins ci ON ci.ticket_id=t.id WHERE t.id=?',[$ticketId]);
}

/** Lock the booking and its ticket rows before confirmation. One booking = one session. */
function checkinBookingRows(int $orderId,array $u,int $eventId,int $sessionId,bool $lock=false): array {
 $o=one("SELECT o.id,o.booking_ref,o.status,o.session_id,s.event_id,s.label session_label,s.start_at,s.end_at,s.status session_status,e.title event_title,e.status event_status FROM booking_orders o JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE o.id=?".($lock?' FOR UPDATE':''),[$orderId]);
 must((bool)$o&&$o['status']==='paid','Booking not available for admission.');
 must((int)$o['event_id']===$eventId,'Ticket belongs to a different event.');
 must((int)$o['session_id']===$sessionId,'Booking belongs to a different session.');
 must(checkinCanAccessTicket($u,$o),'Staff check-in permission or shift is not active.');
 must(in_array($o['event_status'],['published','ongoing'],true)&&$o['session_status']==='scheduled','Event/session not accepting admission.');
 must(time()>=strtotime($o['start_at'])-3600&&time()<=strtotime($o['end_at'])+3600,'Admission outside approved event session window.');
 // Only tickets still held by the original purchaser belong to the shared QR.
 $rows=all("SELECT t.id,t.status,t.checked_in_at,bi.category_id,c.name category_name,c.eligibility FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN users u ON u.id=o.user_id WHERE o.id=? AND LOWER(t.holder_email)=LOWER(u.email) ORDER BY t.id".($lock?' FOR UPDATE':''),[$orderId]);
 $categories=[];$admitted=0;
 foreach($rows as $t){
  $checked=(bool)$t['checked_in_at']||(bool)one('SELECT ticket_id FROM checkins WHERE ticket_id=?'.($lock?' FOR UPDATE':''),[$t['id']]);
  if($checked)$admitted++;
  if($checked||$t['status']!=='valid')continue;
  $id=(int)$t['category_id'];if(!isset($categories[$id]))$categories[$id]=['name'=>$t['category_name'],'eligibility'=>$t['eligibility'],'ids'=>[]];
  $categories[$id]['ids'][]=(int)$t['id'];
 }
 return ['order'=>$o,'total'=>count($rows),'admitted'=>$admitted,'categories'=>$categories,'remaining'=>array_sum(array_map(static fn($c)=>count($c['ids']),$categories))];
}
function checkinBookingSelection(array $categories,mixed $raw,bool $eligibilityConfirmed): array {
 must(is_array($raw),'Select the number of attendees to admit.');$selected=[];
 foreach($raw as $key=>$value){
  must(isset($categories[$key])&&(is_string($value)||is_int($value)),'Invalid admission quantity.');
  $qty=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>count($categories[$key]['ids'])]]);
  must($qty!==false,'Invalid admission quantity.');
  if($qty){must(!$categories[$key]['eligibility']||$eligibilityConfirmed,'Restricted category requires manual eligibility confirmation.');array_push($selected,...array_slice($categories[$key]['ids'],0,$qty));}
 }
 must((bool)$selected,'Select the number of attendees to admit.');return $selected;
}
function checkinBookingCommit(array $pending,array $u,mixed $quantity,bool $eligibilityConfirmed): array {
 return tx(function()use($pending,$u,$quantity,$eligibilityConfirmed){
  $d=checkinBookingRows((int)$pending['order_id'],$u,(int)$pending['event'],(int)$pending['session'],true);
  must(hash_equals(bookingAdmissionPayload((int)$d['order']['id'],(string)$d['order']['booking_ref']),$pending['payload']),'Invalid booking QR.');
  must($d['categories']===$pending['data']['categories'],'Booking admission changed. Scan again.');
  $ids=checkinBookingSelection($d['categories'],$quantity,$eligibilityConfirmed);
  foreach($ids as $id){q('INSERT INTO checkins(ticket_id,staff_id) VALUES(?,?)',[$id,$u['id']]);q('UPDATE tickets SET checked_in_at=NOW() WHERE id=?',[$id]);audit('booking_qr_checkin','tickets',$id,'first admission');}
  return ['admitted_count'=>count($ids),'remaining'=>$d['remaining']-count($ids),'booking_ref'=>$d['order']['booking_ref'],'session_id'=>$d['order']['session_id']];
 });
}
function checkinBookingSessions(array $u): array {
 $rows=all("SELECT s.id,s.event_id,s.label,s.start_at,e.title FROM event_sessions s JOIN events e ON e.id=s.event_id WHERE e.status IN ('published','ongoing') AND s.status='scheduled' AND NOW() BETWEEN DATE_SUB(s.start_at,INTERVAL 1 HOUR) AND DATE_ADD(s.end_at,INTERVAL 1 HOUR) ORDER BY s.start_at,s.id");
 return array_values(array_filter($rows,static fn($s)=>checkinCanAccessTicket($u,['event_id'=>$s['event_id'],'session_id'=>$s['id']])));
}
function checkinBookingSessionSelect(array $sessions,string $fieldId,int $selected=0): void {
 echo '<div class="mb-3"><label class="form-label" for="'.e($fieldId).'">'.e(checkinText('Admission session')).'</label><select class="form-select" id="'.e($fieldId).'" name="session_id"><option value="">'.e(checkinText('Select a session for booking QR')).'</option>';
 foreach($sessions as $s)echo '<option value="'.e($s['id']).'"'.((int)$s['id']===$selected?' selected':'').'>'.e($s['title'].' · '.$s['label'].' · '.$s['start_at']).'</option>';echo '</select></div>';
}
function checkinBookingPreview(array $preview): void {
 $d=$preview['data'];$o=$d['order'];
 echo '<section class="card shadow-sm mb-4"><div class="card-header fw-semibold">'.e(checkinText('Booking admission')).'</div><div class="card-body"><h2 class="h5">'.e($o['event_title']).'</h2><p>'.e($o['booking_ref'].' · '.$o['session_label'].' · '.$o['start_at']).'</p><dl class="admission-ticket-details">';
 foreach(['Total tickets'=>'total','Admitted'=>'admitted','Remaining admissions'=>'remaining'] as $label=>$key)echo '<div><dt>'.e(checkinText($label)).'</dt><dd>'.e($d[$key]).'</dd></div>';echo '</dl>';
 if(!$d['remaining']){echo '<p>'.e(checkinText('No eligible admissions remain.')).'</p></div></section>';return;}
 echo '<form method="post">'.csrfInput().'<input type="hidden" name="action" value="checkin_scan"><input type="hidden" name="booking_confirm" value="'.e($preview['nonce']).'"><p>'.e(checkinText('Select the number of attendees to admit.')).'</p>';
 foreach($d['categories'] as $id=>$category){$max=count($category['ids']);echo '<div class="mb-3"><label for="admit-'.e($id).'" class="form-label">'.e($category['name']).' ('.e($max).' '.e(checkinText('Remaining admissions')).')</label><input id="admit-'.e($id).'" class="form-control" name="admit_qty['.e($id).']" type="number" min="0" max="'.e($max).'" step="1" value="0" required>';if($category['eligibility'])echo '<small>'.e($category['eligibility']).'</small>';echo '</div>';}
 echo '<label class="form-check mb-3"><input type="checkbox" name="eligibility_confirmed" value="1" class="form-check-input"><span class="form-check-label">'.e(checkinText('Confirm restricted-category eligibility')).'</span></label><button class="btn btn-primary" type="submit">'.e(checkinText('Confirm admission')).'</button> <a class="btn btn-outline-secondary" href="'.e(url('checkin',['task'=>'scan','cancel_booking_preview'=>1])).'">'.e(checkinText('Cancel')).'</a></form></div></section>';
}
function checkinHandle(): void {
 if(!posted('checkin_scan')&&!posted('checkin_manual'))return;
 $u=requireRole('staff','admin');
 $ticketId=0;$eventId=0;$payload='';$code='';
 try {
  if(posted('checkin_scan')&&isset($_POST['booking_confirm'])){
   $pending=$_SESSION['booking_admission_preview']??null;unset($_SESSION['booking_admission_preview']);
   must(is_array($pending)&&(int)$pending['staff']===(int)$u['id']&&$pending['expires']>=time()&&hash_equals($pending['nonce'],req('booking_confirm',64)),'Admission preview expired. Scan again.');
   $eventId=(int)$pending['event'];
   $result=checkinBookingCommit($pending,$u,$_POST['admit_qty']??null,($_POST['eligibility_confirmed']??null)==='1');
   $_SESSION['admission_result']=$result+['ticket_id'=>0,'event_id'=>$eventId,'admitted'=>true,'message'=>'Booking admission recorded.'];go('checkin',['task'=>'scan']);
  }
  unset($_SESSION['booking_admission_preview']);
  $selectedEvent=checkinPositiveQuery($_POST['event_id']??null);must($selectedEvent!==null,'Select an active event for admission.');$eventId=$selectedEvent;
  $events=array_map(static fn($event)=>(int)$event['id'],checkinEventOptions($u));
  must(in_array($eventId,$events,true),'Select an active event for admission.');
  $isManual=posted('checkin_manual');
  if($isManual){
   $code=req('ticket_code',50);$ticket=one('SELECT id FROM tickets WHERE ticket_code=?',[$code]);must((bool)$ticket,'Ticket reference not found.');
   must(strlen(req('reason',250))>=10,'Manual check-in requires a justification of 10+ characters.');$ticketId=(int)$ticket['id'];
  }else{
   $payload=req('qr_payload',200);
   if(str_starts_with($payload,'ESB:')){
    $orderId=decodeBookingAdmissionPayload($payload);must($orderId!==null,'Invalid booking QR.');
    $sessionId=checkinPositiveQuery($_POST['session_id']??null);must($sessionId!==null,'Select a session for booking QR');
    $data=checkinBookingRows($orderId,$u,$eventId,$sessionId);
    $_SESSION['booking_admission_preview']=['nonce'=>bin2hex(random_bytes(16)),'staff'=>(int)$u['id'],'order_id'=>$orderId,'event'=>$eventId,'session'=>$sessionId,'payload'=>$payload,'expires'=>time()+300,'data'=>$data];go('checkin',['task'=>'scan']);
   }
   $ticketId=decodeTicketPayload($payload)??0;must($ticketId>0,'QR token is invalid or has been superseded by a formal transfer.');
  }
  tx(function()use($u,$ticketId,$eventId,$isManual,$payload,$code){
   $t=one('SELECT t.*,o.session_id,s.event_id,s.start_at,s.end_at,s.status session_status,e.status event_status,c.eligibility FROM tickets t JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories c ON c.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id WHERE t.id=? FOR UPDATE',[$ticketId]);
   must((bool)$t,'Ticket not recognised.');
   must(checkinCanAccessTicket($u,$t),'Staff check-in permission or shift is not active.');
   if(!$isManual)must(decodeTicketPayload($payload)===$ticketId,'QR token is invalid or has been superseded by a formal transfer.');
   else must(hash_equals(strtoupper((string)$t['ticket_code']),strtoupper($code)),'Manual admission code has been superseded by a formal transfer.');
   must((int)$t['event_id']===$eventId,'Ticket belongs to a different event.');
   if($t['status']==='void')must(false,'Ticket cancelled or void.');
   must($t['status']==='valid','Ticket invalid, refunded, disputed or awaiting refund review.');
   must(!$t['checked_in_at']&&!(bool)scalar('SELECT COUNT(*) FROM checkins WHERE ticket_id=?',[$ticketId]),'Ticket already checked in; first entry is recorded once.');
   must(in_array($t['event_status'],['published','ongoing'],true)&&$t['session_status']==='scheduled','Event/session not accepting admission.');
   must(time()>=strtotime($t['start_at'])-3600&&time()<=strtotime($t['end_at'])+3600,'Admission outside approved event session window.');
   if($t['eligibility'])must(isset($_POST['eligibility_confirmed']),'Restricted category requires manual eligibility confirmation.');
   q('INSERT INTO checkins(ticket_id,staff_id) VALUES(?,?)',[$ticketId,$u['id']]);q('UPDATE tickets SET checked_in_at=NOW() WHERE id=?',[$ticketId]);
   audit($isManual?'manual_checkin':'qr_checkin','tickets',$ticketId,$isManual?'justified manual admission':'first admission');
  });
  $_SESSION['admission_result']=['ticket_id'=>$ticketId,'event_id'=>$eventId,'admitted'=>true,'message'=>'Ticket admitted. Exactly one first check-in recorded.'];
 }catch(PDOException $error){
  if(!in_array((int)($error->errorInfo[1]??0),[1062,1205,1213],true)&&(string)$error->getCode()!=='40001')throw $error;
  $_SESSION['admission_result']=['ticket_id'=>0,'event_id'=>$eventId,'admitted'=>false,'message'=>'Booking admission changed. Scan again.'];
 }catch(DomainException $error){
  $_SESSION['admission_result']=['ticket_id'=>$ticketId,'event_id'=>$eventId,'admitted'=>false,'message'=>$error->getMessage()];
 }
 go('checkin',['task'=>'scan']);
}

function checkinPositiveQuery(mixed $value): ?int {
 if(!is_string($value)&&!is_int($value))return null;
 $number=filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
 return $number===false?null:(int)$number;
}

function checkinDateQuery(mixed $value): string {
 if(!is_string($value)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value))return '';
 $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
 return $date&&$date->format('Y-m-d')===$value?$value:'';
}

function checkinHistoryCriteria(array $input,bool $admin,int $staffId): array {
 $from=checkinDateQuery($input['date_from']??null);$to=checkinDateQuery($input['date_to']??null);
 if($from!==''&&$to!==''&&$from>$to){$from='';$to='';}
 $page=checkinPositiveQuery($input['history_page']??null)??1;
 return [
  'search'=>is_string($input['search']??null)?substr(trim($input['search']),0,120):'',
  'event_id'=>checkinPositiveQuery($input['event_id']??null),
  'session_id'=>checkinPositiveQuery($input['session_id']??null),
  'staff_id'=>$admin?checkinPositiveQuery($input['staff_id']??null):$staffId,
  'date_from'=>$from,'date_to'=>$to,'page'=>min($page,100000)
 ];
}

function checkinHistoryWhere(array $criteria,bool $admin,int $staffId): array {
 $where=[];$params=[];
 if(!$admin){$where[]='c.staff_id=?';$params[]=$staffId;}
 elseif($criteria['staff_id']!==null){$where[]='c.staff_id=?';$params[]=$criteria['staff_id'];}
 if($criteria['event_id']!==null){$where[]='e.id=?';$params[]=$criteria['event_id'];}
 if($criteria['session_id']!==null){$where[]='s.id=?';$params[]=$criteria['session_id'];}
 if($criteria['date_from']!==''){$where[]='c.checked_in_at>=?';$params[]=$criteria['date_from'].' 00:00:00';}
 if($criteria['date_to']!==''){$where[]='c.checked_in_at<?';$params[]=(new DateTimeImmutable($criteria['date_to']))->modify('+1 day')->format('Y-m-d').' 00:00:00';}
 if($criteria['search']!==''){
  $where[]='(CAST(c.ticket_id AS CHAR) LIKE ? OR t.ticket_code LIKE ? OR e.title LIKE ? OR cat.name LIKE ? OR s.label LIKE ? OR v.name LIKE ? OR u.full_name LIKE ?)';
  $search='%'.$criteria['search'].'%';array_push($params,$search,$search,$search,$search,$search,$search,$search);
 }
 return [$where?' WHERE '.implode(' AND ',$where):'',$params];
}

function checkinHistoryJoins(): string {
 return ' FROM checkins c JOIN tickets t ON t.id=c.ticket_id JOIN booking_items bi ON bi.id=t.booking_item_id JOIN ticket_categories cat ON cat.id=bi.category_id JOIN booking_orders o ON o.id=bi.order_id JOIN event_sessions s ON s.id=o.session_id JOIN events e ON e.id=s.event_id JOIN venues v ON v.id=s.venue_id JOIN users u ON u.id=c.staff_id';
}

function checkinHistoryOptionRows(string $kind,bool $admin,int $staffId,?int $eventId=null): array {
 $scope=$admin?'':' WHERE c.staff_id=?';$scopeParams=$admin?[]:[$staffId];
 if($kind==='events')return all('SELECT DISTINCT e.id,e.title'.checkinHistoryJoins().$scope.' ORDER BY e.title,e.id',$scopeParams);
 if($kind==='sessions'){
  $where=[];$params=$scopeParams;
  if(!$admin)$where[]='c.staff_id=?';
  if($eventId!==null){$where[]='e.id=?';$params[]=$eventId;}
  return all('SELECT DISTINCT s.id,s.label,e.title event_title'.checkinHistoryJoins().($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY e.title,s.id',$params);
 }
 if($kind==='staff'&&$admin)return all('SELECT DISTINCT u.id,u.full_name'.checkinHistoryJoins().' ORDER BY u.full_name,u.id');
 return [];
}

function checkinHistoryView(array $u): void {
 $admin=isAdmin();$staffId=(int)$u['id'];
 $criteria=checkinHistoryCriteria($_GET,$admin,$staffId);[$where,$params]=checkinHistoryWhere($criteria,$admin,$staffId);
 $joins=checkinHistoryJoins();
 $total=(int)scalar('SELECT COUNT(*)'.$joins.$where,$params);
 $perPage=25;$pages=max(1,(int)ceil($total/$perPage));$page=min($criteria['page'],$pages);$offset=($page-1)*$perPage;
 $rows=all('SELECT c.ticket_id,t.ticket_code,e.title event_title,cat.name ticket_type,s.label session_label,v.name venue_name,u.full_name staff_name,c.checked_in_at'.$joins.$where.' ORDER BY c.checked_in_at DESC,c.ticket_id DESC LIMIT '.$perPage.' OFFSET '.$offset,$params);
 $eventOptions=checkinHistoryOptionRows('events',$admin,$staffId);
 $sessionOptions=checkinHistoryOptionRows('sessions',$admin,$staffId,$criteria['event_id']);
 $staffOptions=$admin?checkinHistoryOptionRows('staff',true,$staffId):[];
 echo '<section class="card shadow-sm mb-4"><div class="card-header fw-semibold">'.e(checkinText('Filter admissions')).'</div><div class="card-body"><form class="admission-history-filters" method="get"><input type="hidden" name="page" value="checkin"><input type="hidden" name="task" value="history">';
 checkinInput('search',checkinText('Search'),$criteria['search'],'search');
 checkinSelect('event_id',checkinText('All events'),$eventOptions,$criteria['event_id'],'title');
 checkinSelect('session_id',checkinText('All sessions'),$sessionOptions,$criteria['session_id'],'label');
 if($admin)checkinSelect('staff_id',checkinText('All staff'),$staffOptions,$criteria['staff_id'],'full_name');
 checkinInput('date_from',checkinText('From date'),$criteria['date_from'],'date');
 checkinInput('date_to',checkinText('To date'),$criteria['date_to'],'date');
 echo '<button class="btn btn-primary" type="submit">'.e(checkinText('Filter admissions')).'</button></form></div></section>';
 $tableRows=[];
 foreach($rows as $row){
  $detail='<a class="btn btn-sm btn-outline-primary" href="'.e(url('checkin',['task'=>'detail','record_id'=>$row['ticket_id']])).'">'.e(checkinText('View details')).'</a>';
  $tableRows[]=[e($row['event_title']),e($row['ticket_code']),e($row['ticket_type']),e($row['session_label']),e($row['venue_name']),e($row['staff_name']),e($row['checked_in_at']),e(checkinText('First valid check-in recorded')).' '.$detail];
 }
 panel('Admission history');tbl(['Event','Ticket ID','Ticket type','Session','Venue','Check-in staff','Date & time','Admission result'],$tableRows);endPanel();
 $params=['task'=>'history','search'=>$criteria['search'],'event_id'=>$criteria['event_id'],'session_id'=>$criteria['session_id'],'staff_id'=>$criteria['staff_id'],'date_from'=>$criteria['date_from'],'date_to'=>$criteria['date_to']];
 $params=array_filter($params,static fn($value)=>$value!==null&&$value!=='');
 echo '<div class="event-pagination"><span>'.e(checkinText('Showing page')).' '.e((string)$page).' '.e(checkinText('of')).' '.e((string)$pages).' · '.e((string)$total).' '.e(checkinText('Admission history')).'</span><nav aria-label="'.e(checkinText('Admission history')).'">';
 if($page>1)echo '<a class="btn btn-outline-primary btn-sm" href="'.e(url('checkin',$params+['history_page'=>$page-1])).'">'.e(checkinText('Previous')).'</a>';
 if($page<$pages)echo '<a class="btn btn-outline-primary btn-sm" href="'.e(url('checkin',$params+['history_page'=>$page+1])).'">'.e(checkinText('Next')).'</a>';
 echo '</nav></div>';
}

function checkinInput(string $key,string $label,string $value,string $type='text',string $extra=''): void {
 echo '<div class="admission-filter-field"><label class="form-label" for="f_'.e($key).'">'.e($label).'</label><input class="form-control" id="f_'.e($key).'" name="'.e($key).'" type="'.e($type).'" value="'.e($value).'" '.$extra.'></div>';
}

function checkinSelect(string $key,string $empty,array $options,mixed $current,string $labelField): void {
 echo '<div class="admission-filter-field"><label class="form-label" for="f_'.e($key).'">'.e(checkinText(match($key){'event_id'=>'Event','session_id'=>'Session','staff_id'=>'Staff',default=>$key})).'</label><select class="form-select" id="f_'.e($key).'" name="'.e($key).'"><option value="">'.e($empty).'</option>';
 foreach($options as $option)echo '<option value="'.e($option['id']).'"'.((string)$current===(string)$option['id']?' selected':'').'>'.e($option[$labelField]).'</option>';
 echo '</select></div>';
}

function checkinEventSelect(array $events,string $selected,string $fieldId): void {
 echo '<div class="mb-3"><label class="form-label" for="'.e($fieldId).'">'.e(checkinText('Event context')).'</label><select class="form-select" id="'.e($fieldId).'" name="event_id" required><option value="">'.e(checkinText('Select an event')).'</option>';
 foreach($events as $event)echo '<option value="'.e($event['id']).'"'.((string)$event['id']===$selected?' selected':'').'>'.e($event['title']).'</option>';
 echo '</select></div>';
}

function checkinRenderResult(array $result,?array $ticket,array $u): void {
 $admitted=(bool)$result['admitted'];
 echo '<section class="admission-result '.($admitted?'is-admitted':'is-blocked').'" role="status" aria-live="polite"><h2>'.e(checkinText($admitted?'Admission accepted':'Admission not recorded')).'</h2><p>'.e(checkinText((string)$result['message'])).'</p>';
 if(isset($result['admitted_count']))echo '<p>'.e(checkinText('Admitted')).': '.e($result['admitted_count']).' · '.e(checkinText('Remaining admissions')).': '.e($result['remaining']).'</p>';
 if(!$admitted)echo '<p>'.e(checkinText('No admission record was created.')).'</p>';
 if($ticket&&checkinCanAccessTicket($u,$ticket)){
  echo '<dl class="admission-ticket-details">';
  foreach(['event_title'=>'Event','ticket_code'=>'Ticket ID','ticket_type'=>'Ticket type','session_label'=>'Session','venue_name'=>'Venue'] as $field=>$label)echo '<div><dt>'.e(checkinText($label)).'</dt><dd>'.e($ticket[$field]).'</dd></div>';
  $admission=$admitted?checkinText('First valid check-in recorded'):checkinText('Admission not recorded');
  echo '<div><dt>'.e(checkinText('Admission result')).'</dt><dd>'.e($admission).'</dd></div></dl>';
 }
 echo '</section>';
}

function checkinNavigation(string $task): void {
 if(isAdmin())return;
 echo '<nav class="admission-nav" aria-label="'.e(checkinText('Admission control')).'"><a class="admin-task-link'.($task==='scan'?' active':'').'" href="'.e(url('checkin',['task'=>'scan'])).'">'.e(checkinText('Admission control')).'</a><a class="admin-task-link'.($task==='history'||$task==='detail'?' active':'').'" href="'.e(url('checkin',['task'=>'history'])).'">'.e(checkinText('Admission history')).'</a></nav>';
}

function checkinView(): void {
 $u=requireRole('staff','admin');
 must(isAdmin()||in_array('checkin',staffPermissions($u),true),'Admission control requires staff check-in permission.');
 $requestedTask=$_GET['task']??'scan';
 $task=adminTaskEnabled()?adminTaskCurrent('checkin'):(is_string($requestedTask)&&in_array($requestedTask,['scan','history','detail'],true)?$requestedTask:'scan');
 checkinNavigation($task);
 if($task==='history'){checkinHistoryView($u);return;}
 if($task==='detail'){
  $recordId=checkinPositiveQuery($_GET['record_id']??null);
  $sql='SELECT c.ticket_id,t.ticket_code,e.title event_title,cat.name ticket_type,s.label session_label,v.name venue_name,u.full_name staff_name,c.checked_in_at'.checkinHistoryJoins().' WHERE c.ticket_id=?';
  $params=[$recordId??0];if(!isAdmin()){$sql.=' AND c.staff_id=?';$params[]=(int)$u['id'];}
  $record=one($sql,$params);must((bool)$record,'Admission record not found or not accessible.');
  panel('Admission record');
  echo '<dl class="admission-ticket-details">';
  foreach(['event_title'=>'Event','ticket_code'=>'Ticket ID','ticket_type'=>'Ticket type','session_label'=>'Session','venue_name'=>'Venue','staff_name'=>'Check-in staff','checked_in_at'=>'Date & time'] as $field=>$label)echo '<div><dt>'.e(checkinText($label)).'</dt><dd>'.e($record[$field]).'</dd></div>';
  echo '<div><dt>'.e(checkinText('Admission result')).'</dt><dd>'.e(checkinText('First valid check-in recorded')).'</dd></div></dl><a class="btn btn-outline-primary" href="'.e(url('checkin',['task'=>'history'])).'">'.e(checkinText('Back to admission history')).'</a>';
  endPanel();return;
 }
 $result=$_SESSION['admission_result']??null;unset($_SESSION['admission_result']);
 $selectedEvent=(string)(is_array($result)?($result['event_id']??''):'');
 $resultTicket=is_array($result)&&!empty($result['ticket_id'])?checkinTicketDetails((int)$result['ticket_id']):null;
 $events=checkinEventOptions($u);$sessions=checkinBookingSessions($u);
 if(isset($_GET['cancel_booking_preview']))unset($_SESSION['booking_admission_preview']);
 $preview=$_SESSION['booking_admission_preview']??null;
 if(is_array($preview)&&(int)$preview['staff']===(int)$u['id']&&$preview['expires']>=time()){checkinBookingPreview($preview);return;}
 unset($_SESSION['booking_admission_preview']);
 if(is_array($result))checkinRenderResult($result,$resultTicket,$u);
 if(!$events)echo '<div class="alert alert-warning">'.e(checkinText(isAdmin()?'No active events are available.':'No active assigned event shifts are available.')).'</div>';
 echo '<section class="admission-grid">';
 echo '<article class="card shadow-sm admission-scanner-card"><div class="card-header fw-semibold">'.e(checkinText('Camera scanner')).'</div><div class="card-body">';
 echo '<p class="text-muted">'.e(checkinText('Scan, upload, or enter the signed QR payload. Admission is recorded only after server validation.')).'</p>';
 echo '<div class="admission-camera-stage" id="admission-camera-stage"><video id="admission-camera" class="admission-camera" playsinline muted aria-label="'.e(checkinText('Camera scanner')).'"></video><div class="admission-camera-placeholder" id="admission-camera-placeholder" aria-hidden="true"><svg viewBox="0 0 48 48" focusable="false"><path d="M8 16h7l3-4h12l3 4h7v21H8z"/><circle cx="24" cy="26" r="7"/></svg></div><span class="admission-camera-corner top-left" aria-hidden="true"></span><span class="admission-camera-corner top-right" aria-hidden="true"></span><span class="admission-camera-corner bottom-left" aria-hidden="true"></span><span class="admission-camera-corner bottom-right" aria-hidden="true"></span><span class="admission-camera-scanline" aria-hidden="true"></span></div><canvas id="admission-frame" hidden></canvas>';
 echo '<div class="admission-camera-controls"><button class="btn btn-outline-primary" id="admission-camera-start" type="button">'.e(checkinText('Start camera')).'</button><button class="btn btn-outline-secondary" id="admission-camera-switch" type="button" disabled>'.e(checkinText('Switch camera')).'</button><button class="btn btn-outline-secondary" id="admission-camera-retry" type="button" hidden>'.e(checkinText('Retry')).'</button><button class="btn btn-outline-secondary" id="admission-camera-stop" type="button" disabled>'.e(checkinText('Stop camera')).'</button></div>';
 echo '<p class="admission-camera-status" id="admission-camera-status" role="status" aria-live="polite" data-off="'.e(checkinText('Camera is off.')).'" data-starting="'.e(checkinText('Starting camera…')).'" data-reading-image="'.e(checkinText('Reading QR image…')).'" data-live="'.e(checkinText('Camera ready. Point it at a QR code.')).'" data-unsupported="'.e(checkinText('Camera access is not available in this browser. Use QR image upload or external scanner input.')).'" data-https="'.e(checkinText('Camera access needs HTTPS. Use HTTPS, localhost, or 127.0.0.1; a LAN IP address is not treated as localhost.')).'" data-permission="'.e(checkinText('Camera permission was denied. Allow camera access in browser settings and try again.')).'" data-no-camera="'.e(checkinText('No camera was found.')).'" data-camera-busy="'.e(checkinText('The camera is already in use. Close other apps using it and retry.')).'" data-camera-error="'.e(checkinText('Unable to start the camera. Use image upload or an external scanner instead.')).'" data-no-qr="'.e(checkinText('No QR code was found in that image.')).'" data-no-decoder="'.e(checkinText('The QR decoder is unavailable. Use external scanner input.')).'" data-detected="'.e(checkinText('QR detected. Validating admission with the server…')).'"><span class="admission-status-dot" aria-hidden="true"></span><span id="admission-camera-message">'.e(checkinText('Camera is off.')).'</span></p>';
 echo '<div class="admission-scanner-tabs" role="tablist" aria-label="'.e(checkinText('Camera scanner')).'"><button class="admission-scanner-tab is-active" id="admission-tab-scan" type="button" role="tab" aria-selected="true" aria-controls="admission-panel-scan" data-admission-tab="scan">'.e(checkinText('Scan QR')).'</button><button class="admission-scanner-tab" id="admission-tab-upload" type="button" role="tab" aria-selected="false" aria-controls="admission-panel-upload" data-admission-tab="upload">'.e(checkinText('Upload QR')).'</button><button class="admission-scanner-tab" id="admission-tab-manual" type="button" role="tab" aria-selected="false" aria-controls="admission-panel-manual" data-admission-tab="manual">'.e(checkinText('Manual')).'</button></div>';
 echo '<div class="admission-scanner-panels"><section class="admission-scanner-panel" id="admission-panel-scan" role="tabpanel" aria-labelledby="admission-tab-scan"><form id="admission-scan-form" method="post">'.csrfInput().'<input type="hidden" name="action" value="checkin_scan">';
 checkinEventSelect($events,$selectedEvent,'admission-event-scan');checkinBookingSessionSelect($sessions,'admission-session-scan',(int)($result['session_id']??0));
 echo '<label class="form-label" for="admission-qr">'.e(checkinText('Signed QR payload / external scanner input')).'</label><input class="form-control mb-3" id="admission-qr" name="qr_payload" type="text" maxlength="200" autocomplete="off" autocapitalize="off" spellcheck="false" aria-describedby="admission-scanner-help" required><p id="admission-scanner-help" class="form-text">'.e(checkinText('Your browser will request camera access when you start scanning. Use HTTPS or localhost.')).'</p><label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="eligibility_confirmed" value="1"><span class="form-check-label">'.e(checkinText('Confirm restricted-category eligibility')).'</span></label><button class="btn btn-primary" type="submit">'.e(checkinText('Validate QR')).'</button></form></section>';
 echo '<section class="admission-scanner-panel" id="admission-panel-upload" role="tabpanel" aria-labelledby="admission-tab-upload"><form id="admission-upload-form" method="post">'.csrfInput().'<input type="hidden" name="action" value="checkin_scan"><input type="hidden" id="admission-upload-payload" name="qr_payload">';
 checkinEventSelect($events,$selectedEvent,'admission-event-upload');checkinBookingSessionSelect($sessions,'admission-session-upload',(int)($result['session_id']??0));
 echo '<label class="form-label" for="admission-image">'.e(checkinText('Choose QR image')).'</label><input class="form-control mb-3" id="admission-image" type="file" accept="image/*" aria-describedby="admission-image-help"><p class="form-text" id="admission-image-help">'.e(checkinText('Scan, upload, or enter the signed QR payload. Admission is recorded only after server validation.')).'</p><label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="eligibility_confirmed" value="1"><span class="form-check-label">'.e(checkinText('Confirm restricted-category eligibility')).'</span></label><button class="btn btn-primary" type="submit">'.e(checkinText('Validate QR')).'</button></form></section>';
 echo '<section class="admission-scanner-panel" id="admission-panel-manual" role="tabpanel" aria-labelledby="admission-tab-manual"><form id="admission-manual-form" method="post">'.csrfInput().'<input type="hidden" name="action" value="checkin_manual">';
 checkinEventSelect($events,$selectedEvent,'admission-event-manual');
 echo '<div class="mb-3"><label class="form-label" for="manual-ticket-code">'.e(checkinText('Manual admission code (TK-...)')).'</label><input class="form-control" id="manual-ticket-code" name="ticket_code" type="text" maxlength="50" required></div>';
 echo '<div class="mb-3"><label class="form-label" for="manual-ticket-reason">'.e(checkinText('Reason for manual admission')).'</label><textarea class="form-control" id="manual-ticket-reason" name="reason" rows="3" maxlength="250" minlength="10" required></textarea></div>';
 echo '<label class="form-check mb-3"><input class="form-check-input" type="checkbox" name="eligibility_confirmed" value="1"><span class="form-check-label">'.e(checkinText('Verified any restricted category eligibility')).'</span></label>';
 echo '<button class="btn btn-primary" type="submit">'.e(checkinText('Record manual admission')).'</button></form></section></div></div></article></section>';
}
