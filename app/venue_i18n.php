<?php
declare(strict_types=1);
require_once __DIR__.'/venue_content_i18n.php';
function venueTranslation(string $label,string $locale):?string {
 static $dictionary=null;
 if($dictionary===null){$dictionary=[];$rows=<<<'TEXT'
Car Park|Tempat letak kereta|停车场|停車場
Washroom|Tandas|洗手间|洗手間
Visitor parking|Tempat letak kereta pelawat|访客停车区|訪客停車區
Public washroom|Tandas awam|公共洗手间|公共洗手間
Parking area for building visitors.|Kawasan letak kereta untuk pelawat bangunan.|供访客使用的停车区。|供訪客使用的停車區。
Washroom entrance for building visitors.|Pintu masuk tandas untuk pelawat bangunan.|供访客使用的洗手间入口。|供訪客使用的洗手間入口。
Directory only · Not requestable|Direktori sahaja · Tidak boleh dimohon|仅供查阅 · 不可申请|僅供查閱 · 不可申請
Car park|Tempat letak kereta|停车场|停車場
B2, B1, Levels 1, 2, 3 and 5|B2, B1, Aras 1, 2, 3 dan 5|B2、B1、1、2、3 和 5 层|B2、B1、1、2、3 和 5 樓
Parking level for building visitors. Directory only; not requestable for events.|Aras letak kereta untuk pelawat. Untuk direktori sahaja; tidak boleh ditempah untuk acara.|访客停车层，仅供导航，不可申请举办活动。|訪客停車樓層，僅供導航，不可申請舉辦活動。
Browse requestable venue types and check their availability.|Lihat jenis tempat yang boleh dipohon dan semak ketersediaannya.|浏览可申请的场地类型并查看可用性。|瀏覽可申請的場地類型並查看可用性。
Operational venue directory|Direktori tempat operasi|运营场地目录|營運場地目錄
Please log in first.|Sila log masuk dahulu.|请先登录。|請先登入。
You do not have permission for this page.|Anda tidak mempunyai kebenaran untuk halaman ini.|您无权访问此页面。|您無權存取此頁面。
Venue filters|Penapis tempat|场地筛选|場地篩選
Search name or code|Cari nama atau kod|搜索名称或代码|搜尋名稱或代碼
Record status|Status rekod|记录状态|紀錄狀態
Configured operational capacity|Kapasiti operasi yang direkodkan|已配置的运营容量|已設定的營運容量
Estimated planning capacity|Anggaran kapasiti perancangan|规划容量估算|規劃容量估算
Configured capacity is the recorded operational limit, not proof of current SICC approval. Confirm the approved layout and event capacity before use.|Kapasiti yang direkodkan ialah had operasi dalam sistem, bukan bukti kelulusan semasa SICC. Sahkan susun atur dan kapasiti acara yang diluluskan sebelum digunakan.|配置容量是系统记录的运营上限，并非 SICC 当前批准的证明。使用前请确认获批的布局和活动容量。|設定容量是系統記錄的營運上限，並非 SICC 目前核准的證明。使用前請確認獲准的佈局與活動容量。
Status describes this venue record only. It does not show real-time availability or confirm a booking.|Status hanya menerangkan rekod tempat ini. Ia tidak menunjukkan ketersediaan masa nyata atau mengesahkan tempahan.|状态仅描述此场地记录，不表示实时可用情况，也不确认预订。|狀態僅描述此場地紀錄，不表示即時可用情況，也不確認預訂。
Apply filters|Gunakan penapis|应用筛选|套用篩選
Matching venues|Tempat sepadan|匹配场地|相符場地
Matching spaces|Ruang sepadan|匹配空间|相符空間
Venue results|Hasil tempat|场地结果|場地結果
Parent venue|Tempat induk|上级场地|上層場地
Not recorded|Tidak direkodkan|未记录|未記錄
Read only|Baca sahaja|只读|唯讀
Browse floor directory|Lihat direktori aras|浏览楼层目录|瀏覽樓層目錄
Recorded unavailable periods|Tempoh tidak tersedia yang direkodkan|已记录的不可用时段|已記錄的不可用時段
Back to venue directory|Kembali ke direktori tempat|返回场地目录|返回場地目錄
View planning information|Lihat maklumat perancangan|查看规划信息|查看規劃資訊
This venue was not found. Return to the directory and choose another record.|Tempat ini tidak ditemui. Kembali ke direktori dan pilih rekod lain.|未找到此场地。请返回目录并选择其他记录。|找不到此場地。請返回目錄並選擇其他紀錄。
Check the venue filters and try again.|Semak penapis tempat dan cuba lagi.|请检查场地筛选条件并重试。|請檢查場地篩選條件並重試。
No matching venues. Change or reset the filters.|Tiada tempat sepadan. Tukar atau tetapkan semula penapis.|没有匹配的场地。请更改或重置筛选。|沒有相符的場地。請更改或重設篩選。
Venue information could not be loaded. Try again or contact the administrator.|Maklumat tempat tidak dapat dimuatkan. Cuba lagi atau hubungi pentadbir.|无法加载场地信息。请重试或联系管理员。|無法載入場地資訊。請重試或聯絡管理員。
Image unavailable. Use the venue details or contact SICC.|Imej tidak tersedia. Rujuk butiran tempat atau hubungi SICC.|图片不可用。请参阅场地详情或联系 SICC。|圖片無法顯示。請參閱場地詳情或聯絡 SICC。
Reference image only; not a verified floor plan or current room condition.|Imej rujukan sahaja; bukan pelan aras yang disahkan atau keadaan bilik semasa.|图片仅供参考，并非经核实的平面图或当前房间状况。|圖片僅供參考，並非經核實的平面圖或目前房間狀況。
Venue details|Butiran tempat|场地详情|場地詳情
More details|Maklumat lanjut|更多详情|更多詳情
Close venue details|Tutup butiran tempat|关闭场地详情|關閉場地詳情
About this venue|Mengenai tempat ini|关于此场地|關於此場地
Estimated guest capacity|Anggaran kapasiti tetamu|预计宾客容量|預估賓客容量
Location|Lokasi|位置|位置
Suggested uses|Kegunaan dicadangkan|建议用途|建議用途
Back to floor directory|Kembali ke direktori aras|返回楼层目录|返回樓層目錄
Approx.|Anggaran|约|約
people|orang|人|人
Not estimated (outdoor)|Tiada anggaran (luar bangunan)|未估算（室外）|未估算（室外）
Outdoor · capacity not estimated|Luar bangunan · kapasiti tidak dianggarkan|室外 · 容量未估算|室外 · 容量未估算
No matching spaces found. Try another search or level.|Tiada ruang sepadan. Cuba carian atau aras lain.|未找到匹配空间。请尝试其他关键词或楼层。|找不到相符空間。請嘗試其他關鍵字或樓層。
Planning estimates are not certified or approved attendance limits. Final venue capacity, seating configuration and availability must be confirmed by SICC before booking.|Anggaran perancangan bukan had kehadiran yang diperakui atau diluluskan. Kapasiti akhir, susun atur tempat duduk dan ketersediaan mesti disahkan oleh SICC sebelum tempahan.|规划估算并非经认证或批准的入场人数上限。预订前须由 SICC 确认最终场地容量、座位布局及可用情况。|規劃估算並非經認證或核准的入場人數上限。預訂前須由 SICC 確認最終場地容量、座位佈局及可用情況。
Estimated guest ranges are illustrative planning figures only, not SICC-approved capacities. Actual safe occupancy depends on the room layout and SICC approval. Illustrations are not verified room photographs.|Julat tetamu hanyalah anggaran perancangan, bukan kapasiti yang diluluskan SICC. Penghunian selamat bergantung pada susun atur dan kelulusan SICC. Ilustrasi bukan foto bilik yang disahkan.|宾客人数范围仅为规划示例，并非 SICC 批准的容量。安全容纳人数取决于布局和 SICC 批准。图像并非经核实的房间照片。|賓客人數範圍僅為規劃示例，並非 SICC 核准的容量。安全容納人數取決於佈局與 SICC 核准。圖像並非經核實的房間照片。
All statuses|Semua status|所有状态|所有狀態
Active|Aktif|启用|啟用
Inactive|Tidak aktif|停用|停用
Archived|Diarkibkan|已归档|已封存
Browse venues, view details and check availability.|Semak tempat, lihat butiran dan ketersediaan.|浏览场地、查看详情和可用时段。|瀏覽場地、查看詳情和可用時段。
Capacity and record status information|Maklumat kapasiti dan status rekod|容量和记录状态说明|容量和紀錄狀態說明
Edit venue & facilities|Sunting tempat dan kemudahan|编辑场地与设施|編輯場地與設施
Check availability|Semak ketersediaan|查询可用时段|查詢可用時段
Choose a date and time. Malaysia time (MYT).|Pilih tarikh dan masa. Waktu Malaysia (MYT).|选择日期和时间（马来西亚时间）。|選擇日期和時間（馬來西亞時間）。
Availability result|Hasil semakan ketersediaan|可用时段查询结果|可用時段查詢結果
Booked period|Tempoh ditempah|已预订时段|已預訂時段
Blocked period|Tempoh disekat|停用时段|停用時段
No recorded conflict|Tiada konflik direkodkan|无已记录冲突|無已記錄衝突
A red day contains at least one booked period; other times that day may be free.|Hari merah mempunyai sekurang-kurangnya satu tempahan; masa lain mungkin tersedia.|红色日期至少有一个已预订时段，当天其他时间可能可用。|紅色日期至少有一個已預訂時段，當天其他時間可能可用。
This venue is not requestable.|Tempat ini tidak boleh dimohon.|此场地不可申请。|此場地不可申請。
Not available for the selected period.|Tidak tersedia untuk tempoh dipilih.|所选时段不可用。|所選時段不可用。
No recorded conflict for the selected period.|Tiada konflik direkodkan untuk tempoh dipilih.|所选时段无已记录冲突。|所選時段無已記錄衝突。
Select a period and check availability.|Pilih tempoh dan semak ketersediaan.|选择时段并查询可用性。|選擇時段並查詢可用性。
Request this venue|Mohon tempat ini|申请此场地|申請此場地
A request is not a reservation until Admin approval.|Permohonan bukan tempahan sehingga diluluskan pentadbir.|申请须经管理员批准后才算预订。|申請須經管理員批准後才算預訂。
TEXT;
 foreach(explode("\n",$rows) as $row){$parts=explode('|',trim($row));if(count($parts)===4)$dictionary[$parts[0]]=array_combine(['ms','zh-CN','zh-TW'],array_slice($parts,1));}
 }
 return $dictionary[$label][$locale]??venueContentTranslation($label,$locale);
}
