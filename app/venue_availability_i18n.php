<?php
declare(strict_types=1);
function vaTranslation(string $label,string $locale):?string {
 static $map=null;if($map===null){$map=[];$rows=<<<'TEXT'
Venue availability|Ketersediaan tempat|场地可用时段|場地可用時段
Venue hierarchy|Hierarki tempat|场地层级|場地層級
Venue|Tempat|场地|場地
None|Tiada|无|無
Scheduled|Dijadualkan|已排期|已排期
Postponed|Ditangguhkan|已延期|已延期
Matches selected filter|Sepadan dengan penapis dipilih|符合所选筛选|符合所選篩選
Check the calendar filters. Choose a venue and a valid date range of up to 62 days.|Semak penapis kalendar. Pilih tempat dan julat tarikh sah sehingga 62 hari.|请检查日历筛选。选择场地和不超过 62 天的有效日期范围。|請檢查日曆篩選。選擇場地和不超過 62 天的有效日期範圍。
Choose an existing venue from the directory.|Pilih tempat sedia ada dalam direktori.|请选择目录中的场地。|請選擇目錄中的場地。
The venue hierarchy is invalid. Ask an administrator to correct it before continuing.|Hierarki tempat tidak sah. Minta pentadbir membetulkannya sebelum meneruskan.|场地层级无效。请先让管理员更正再继续。|場地層級無效。請先讓管理員更正再繼續。
Choose an active venue with an active parent hall.|Pilih tempat aktif dengan dewan induk aktif.|请选择自身和上级大厅均有效的场地。|請選擇自身和上層大廳均有效的場地。
Enter a valid start date and time (2000–2199).|Masukkan tarikh dan masa mula yang sah (2000–2199).|请输入有效的开始日期和时间（2000–2199）。|請輸入有效的開始日期和時間（2000–2199）。
Enter a valid end date and time (2000–2199).|Masukkan tarikh dan masa tamat yang sah (2000–2199).|请输入有效的结束日期和时间（2000–2199）。|請輸入有效的結束日期和時間（2000–2199）。
End must be after start. Adjacent periods may share a boundary.|Masa tamat mesti selepas mula. Tempoh bersebelahan boleh berkongsi sempadan masa.|结束必须晚于开始。相邻时段可共用边界时间。|結束必須晚於開始。相鄰時段可共用邊界時間。
Enter a clear reason of 1–255 bytes without control characters.|Masukkan sebab jelas sepanjang 1–255 bait tanpa aksara kawalan.|请输入 1–255 字节的明确原因，不含控制字符。|請輸入 1–255 位元組的明確原因，不含控制字元。
This period overlaps an active unavailable period on this venue or its parent/child. Choose another time.|Tempoh ini bertindih dengan tempoh tidak tersedia aktif bagi tempat ini atau induk/anaknya. Pilih masa lain.|此时段与该场地或其父子场地的有效不可用时段重叠。请选择其他时间。|此時段與該場地或其父子場地的有效不可用時段重疊。請選擇其他時間。
This period overlaps an allocation, including setup or teardown. Review the calendar and choose another time.|Tempoh ini bertindih dengan peruntukan termasuk persediaan atau pengemasan. Semak kalendar dan pilih masa lain.|此时段与分配重叠，包括布置或撤场时间。请检查日历并选择其他时间。|此時段與分配重疊，包括佈置或撤場時間。請檢查日曆並選擇其他時間。
Too many records for this view. Narrow the date range before checking availability.|Terlalu banyak rekod untuk paparan ini. Kecilkan julat tarikh sebelum menyemak ketersediaan.|此视图记录过多。请缩小日期范围后再检查可用时段。|此檢視紀錄過多。請縮小日期範圍後再檢查可用時段。
Allocated period (includes setup and teardown)|Tempoh diperuntukkan (termasuk persediaan dan pengemasan)|已分配时段（含布置及撤场）|已分配時段（含佈置及撤場）
Create unavailable period|Cipta tempoh tidak tersedia|创建不可用时段|建立不可用時段
Calendar snapshot only; no booking is held. Refresh before planning. Times are Malaysia time (UTC+08:00).|Kalendar ialah gambaran semasa sahaja; tiada tempahan ditahan. Muat semula sebelum merancang. Masa Malaysia (UTC+08:00).|日历仅为当前快照，不保留预订。规划前请刷新。时间为马来西亚时间（UTC+08:00）。|日曆僅為目前快照，不保留預訂。規劃前請重新整理。時間為馬來西亞時間（UTC+08:00）。
Show records|Papar rekod|显示记录|顯示紀錄
All records|Semua rekod|全部记录|全部紀錄
Allocated periods|Tempoh diperuntukkan|已分配时段|已分配時段
Active unavailable periods|Tempoh tidak tersedia aktif|有效不可用时段|有效不可用時段
Cancelled unavailable periods|Tempoh tidak tersedia dibatalkan|已取消不可用时段|已取消不可用時段
Days without recorded conflicts|Hari tanpa konflik direkodkan|无已记录冲突的日期|無已記錄衝突的日期
Choose a venue to view recorded allocations and unavailable periods.|Pilih tempat untuk melihat peruntukan dan tempoh tidak tersedia yang direkodkan.|选择场地以查看已记录的分配及不可用时段。|選擇場地以查看已記錄的分配及不可用時段。
Parent halls and their subdivisions exclude each other. Sibling partitions remain independently usable.|Dewan induk dan bahagiannya tidak boleh digunakan serentak. Bahagian setara boleh digunakan secara berasingan.|上级大厅与其分区互斥。同级分区可独立使用。|上層大廳與其分區互斥。同級分區可獨立使用。
This venue or its parent is inactive or archived. A clear calendar does not make it usable.|Tempat ini atau induknya tidak aktif atau diarkibkan. Kalendar kosong tidak bermaksud boleh digunakan.|此场地或其父级已停用或归档。日历无冲突不代表可以使用。|此場地或其父級已停用或封存。日曆無衝突不代表可以使用。
An allocation differs from its event venue. Ask the Event/Session owner to reconcile it; this calendar does not change allocations.|Peruntukan berbeza daripada tempat acaranya. Minta pemilik modul Acara/Sesi menyelaraskannya; kalendar ini tidak mengubah peruntukan.|某分配与活动场地不一致。请让活动/场次负责人核对；此日历不会更改分配。|某分配與活動場地不一致。請讓活動/場次負責人核對；此日曆不會變更分配。
Month navigation|Navigasi bulan|月份导航|月份導覽
Previous month|Bulan sebelumnya|上个月|上個月
Next month|Bulan berikutnya|下个月|下個月
Choose a day|Pilih hari|选择日期|選擇日期
Recorded conflicts|Konflik direkodkan|已记录冲突|已記錄衝突
No recorded conflict|Tiada konflik direkodkan|无已记录冲突|無已記錄衝突
Status filters change the record list, never the conflict calculation.|Penapis status mengubah senarai rekod sahaja, bukan pengiraan konflik.|状态筛选仅更改记录列表，不影响冲突计算。|狀態篩選僅變更紀錄清單，不影響衝突計算。
No records match this filter. Change the status or dates; this is not a booking confirmation.|Tiada rekod sepadan. Tukar status atau tarikh; ini bukan pengesahan tempahan.|没有符合筛选的记录。请更改状态或日期；这不是预订确认。|沒有符合篩選的紀錄。請變更狀態或日期；這不是預訂確認。
Recorded periods|Tempoh direkodkan|已记录时段|已記錄時段
Active unavailable period|Tempoh tidak tersedia aktif|有效不可用时段|有效不可用時段
Cancelled unavailable period|Tempoh tidak tersedia dibatalkan|已取消不可用时段|已取消不可用時段
Review cancellation|Semak pembatalan|检查取消操作|檢查取消操作
Availability could not be loaded. Retry or contact the administrator; do not assume the venue is free.|Ketersediaan tidak dapat dimuatkan. Cuba lagi atau hubungi pentadbir; jangan anggap tempat kosong.|无法加载可用时段。请重试或联系管理员；不要假定场地空闲。|無法載入可用時段。請重試或聯絡管理員；不要假定場地空閒。
No venues are configured. Add a verified venue before planning allocations.|Tiada tempat dikonfigurasi. Tambah tempat yang disahkan sebelum merancang peruntukan.|尚未配置场地。规划分配前请添加经核实的场地。|尚未設定場地。規劃分配前請新增經核實的場地。
Hierarchy check|Semakan hierarki|层级检查|層級檢查
Valid hall or subdivision|Dewan atau bahagian sah|有效大厅或分区|有效大廳或分區
Invalid hierarchy; review before use|Hierarki tidak sah; semak sebelum guna|层级无效；使用前请检查|層級無效；使用前請檢查
This unavailable period is missing or already cancelled. Refresh the calendar.|Tempoh tidak tersedia ini tiada atau sudah dibatalkan. Muat semula kalendar.|此不可用时段不存在或已取消。请刷新日历。|此不可用時段不存在或已取消。請重新整理日曆。
This unavailable period changed or was cancelled. Refresh the calendar before continuing.|Tempoh tidak tersedia ini berubah atau dibatalkan. Muat semula kalendar sebelum meneruskan.|此不可用时段已更改或取消。继续前请刷新日历。|此不可用時段已變更或取消。繼續前請重新整理日曆。
This form expired or was already submitted. Check the calendar and open a fresh form.|Borang ini tamat tempoh atau sudah dihantar. Semak kalendar dan buka borang baharu.|此表单已过期或已提交。请检查日历并打开新表单。|此表單已過期或已提交。請檢查日曆並開啟新表單。
Confirm the venue, period and consequences before saving.|Sahkan tempat, tempoh dan kesan sebelum menyimpan.|保存前请确认场地、时段及影响。|儲存前請確認場地、時段及影響。
Unavailable period recorded.|Tempoh tidak tersedia direkodkan.|不可用时段已记录。|不可用時段已記錄。
Unavailable period cancelled; history retained.|Tempoh tidak tersedia dibatalkan; sejarah dikekalkan.|不可用时段已取消；历史已保留。|不可用時段已取消；歷史已保留。
The change could not be saved. Your input is retained; retry review or return to the calendar.|Perubahan tidak dapat disimpan. Input dikekalkan; cuba semak lagi atau kembali ke kalendar.|无法保存更改。已保留输入；请重新检查或返回日历。|無法儲存變更。已保留輸入；請重新檢查或返回日曆。
Cancel unavailable period|Batalkan tempoh tidak tersedia|取消不可用时段|取消不可用時段
Review unavailable period|Semak tempoh tidak tersedia|检查不可用时段|檢查不可用時段
Cancellation releases this recorded block only. It does not cancel an event or delete history.|Pembatalan hanya melepaskan sekatan ini. Ia tidak membatalkan acara atau memadam sejarah.|取消仅解除此记录的封锁，不取消活动或删除历史。|取消僅解除此紀錄的封鎖，不取消活動或刪除歷史。
Complete the required fields, review conflicts, then confirm. Setup and teardown time also count as occupied.|Lengkapkan medan wajib, semak konflik, kemudian sahkan. Masa persediaan dan pengemasan juga dikira sebagai digunakan.|请填写必填字段、检查冲突，然后确认。布置及撤场时间也算占用。|請填寫必填欄位、檢查衝突，然後確認。佈置及撤場時間也算佔用。
Times are Malaysia time (UTC+08:00).|Masa Malaysia (UTC+08:00).|时间为马来西亚时间（UTC+08:00）。|時間為馬來西亞時間（UTC+08:00）。
Confirm cancellation of this unavailable period?|Sahkan pembatalan tempoh tidak tersedia ini?|确认取消此不可用时段？|確認取消此不可用時段？
Confirm creation of this unavailable period?|Sahkan penciptaan tempoh tidak tersedia ini?|确认创建此不可用时段？|確認建立此不可用時段？
Cancellation reason|Sebab pembatalan|取消原因|取消原因
Original reason|Sebab asal|原始原因|原始原因
Confirm cancellation|Sahkan pembatalan|确认取消|確認取消
Reason is required.|Sebab diperlukan.|必须填写原因。|必須填寫原因。
Cancellation reason is required.|Sebab pembatalan diperlukan.|必须填写取消原因。|必須填寫取消原因。
Back to venue details|Kembali ke butiran tempat|返回场地详情|返回場地詳情
Back without saving|Kembali tanpa menyimpan|返回且不保存|返回且不儲存
Check availability / create unavailable period|Semak ketersediaan / cipta tempoh tidak tersedia|检查可用时段 / 创建不可用时段|檢查可用時段 / 建立不可用時段
Select a venue and dates to find recorded unavailable periods. Cancel an active period to release that block only.|Pilih tempat dan tarikh untuk mencari tempoh tidak tersedia. Batalkan tempoh aktif untuk melepaskan sekatan itu sahaja.|选择场地和日期查找已记录的不可用时段。取消有效时段仅解除该时段的封锁。|選擇場地和日期查找已記錄的不可用時段。取消有效時段僅解除該時段的封鎖。
No unavailable periods match these filters.|Tiada tempoh tidak tersedia sepadan dengan penapis ini.|没有符合筛选条件的不可用时段。|沒有符合篩選條件的不可用時段。
TEXT;
 foreach(explode("\n",$rows) as $row){$v=explode('|',trim($row));if(count($v)===4)$map[$v[0]]=['ms'=>$v[1],'zh-CN'=>$v[2],'zh-TW'=>$v[3]];}}
 return $map[$label][$locale]??null;
}
