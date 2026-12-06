<?php
declare(strict_types=1);
function vmTranslation(string $label,string $locale):?string {
 static $map=null;
 if($map===null){$map=[];$rows=<<<'TEXT'
Use valid text without control characters.|Gunakan teks sah tanpa aksara kawalan.|请使用不含控制字符的有效文本。|請使用不含控制字元的有效文字。
Enter a layout name of 1–120 bytes.|Masukkan nama susun atur sepanjang 1–120 bait.|请输入 1–120 字节的布局名称。|請輸入 1–120 位元組的佈局名稱。
Enter a venue name of 1–160 bytes.|Masukkan nama tempat sepanjang 1–160 bait.|请输入 1–160 字节的场地名称。|請輸入 1–160 位元組的場地名稱。
Enter a whole capacity from 1 to 100000.|Masukkan kapasiti nombor bulat dari 1 hingga 100000.|请输入 1 至 100000 的整数容量。|請輸入 1 至 100000 的整數容量。
Choose an active venue.|Pilih tempat yang aktif.|请选择有效场地。|請選擇有效場地。
Use 1–32 letters, digits, underscores or hyphens.|Gunakan 1–32 huruf, digit, garis bawah atau sempang.|请使用 1–32 个字母、数字、下划线或连字符。|請使用 1–32 個字母、數字、底線或連字號。
Enter a whole floor number from 0 to 30.|Masukkan nombor aras bulat dari 0 hingga 30.|请输入 0 至 30 的整数楼层。|請輸入 0 至 30 的整數樓層。
Choose an active parent hall or None.|Pilih dewan induk aktif atau Tiada.|请选择有效的上级大厅或无。|請選擇有效的上層大廳或無。
Keep facilities within 1000 bytes.|Hadkan kemudahan kepada 1000 bait.|设施说明不得超过 1000 字节。|設施說明不得超過 1000 位元組。
This record changed or is unavailable. Open a fresh form and compare your retained input before trying again.|Rekod ini berubah atau tidak tersedia. Buka borang baharu dan bandingkan input yang disimpan sebelum mencuba lagi.|此记录已更改或不可用。请打开新表单，对比保留的输入后重试。|此紀錄已變更或無法使用。請開啟新表單，對比保留的輸入後重試。
This record is archived. Historical records cannot be edited here.|Rekod ini diarkibkan. Rekod sejarah tidak boleh disunting di sini.|此记录已归档，不能在此编辑历史记录。|此紀錄已封存，不能在此編輯歷史紀錄。
Resolve active allocations, requests, blocks, layouts or child venues before archiving. No records were removed.|Selesaikan peruntukan, permohonan, sekatan, susun atur atau tempat anak yang aktif sebelum mengarkibkan. Tiada rekod dibuang.|请先处理有效分配、申请、封锁时段、布局或子场地，再归档。未删除任何记录。|請先處理有效分配、申請、封鎖時段、佈局或子場地，再封存。未刪除任何紀錄。
A saved layout cannot move to another venue. Create a separate layout.|Susun atur tersimpan tidak boleh dipindahkan ke tempat lain. Cipta susun atur berasingan.|已保存的布局不能移至其他场地。请创建独立布局。|已儲存的佈局不能移至其他場地。請建立獨立佈局。
Layout capacity exceeds the physical venue limit. Reduce it or verify the venue configuration first.|Kapasiti susun atur melebihi had fizikal tempat. Kurangkan atau sahkan konfigurasi tempat dahulu.|布局容量超过场地物理上限。请降低容量或先核实场地配置。|佈局容量超過場地物理上限。請降低容量或先核實場地設定。
Capacity is below a linked session. Review allocations before reducing this limit.|Kapasiti kurang daripada sesi berkaitan. Semak peruntukan sebelum mengurangkan had ini.|容量低于关联场次。降低上限前请检查分配。|容量低於關聯場次。降低上限前請檢查分配。
This layout name already exists for the venue. Choose another name or edit the existing record.|Nama susun atur ini sudah wujud untuk tempat tersebut. Pilih nama lain atau sunting rekod sedia ada.|该场地已有此布局名称。请选择其他名称或编辑现有记录。|該場地已有此佈局名稱。請選擇其他名稱或編輯現有紀錄。
This venue code already exists. Choose another code or edit the existing record.|Kod tempat ini sudah wujud. Pilih kod lain atau sunting rekod sedia ada.|此场地代码已存在。请选择其他代码或编辑现有记录。|此場地代碼已存在。請選擇其他代碼或編輯現有紀錄。
Select an active top-level hall. Self-parenting, cycles and nested subdivisions are not supported.|Pilih dewan induk aktif. Induk sendiri, kitaran dan pembahagian bersarang tidak disokong.|请选择有效的顶层大厅。不支持自身父级、循环或多层分区。|請選擇有效的頂層大廳。不支援自身父級、循環或多層分區。
A subdivision cannot exceed its parent hall capacity.|Kapasiti bahagian tidak boleh melebihi dewan induk.|分区容量不能超过上级大厅容量。|分區容量不能超過上層大廳容量。
A hall with subdivisions cannot become a subdivision.|Dewan yang mempunyai bahagian tidak boleh menjadi bahagian.|有分区的大厅不能成为其他大厅的分区。|有分區的大廳不能成為其他大廳的分區。
This venue has allocation history. Keep its parent unchanged and contact the allocation owner.|Tempat ini mempunyai sejarah peruntukan. Kekalkan induknya dan hubungi pemilik peruntukan.|此场地有分配历史。请保留现有父级并联系分配负责人。|此場地有分配歷史。請保留現有父級並聯絡分配負責人。
Capacity is below a child venue, active layout, session or pending request. Review these dependencies before reducing it.|Kapasiti kurang daripada tempat anak, susun atur aktif, sesi atau permohonan belum selesai. Semak kebergantungan ini dahulu.|容量低于子场地、有效布局、场次或待处理申请。降低前请检查这些关联记录。|容量低於子場地、有效佈局、場次或待處理申請。降低前請檢查這些關聯紀錄。
This record was not found. Return to the directory and choose another record.|Rekod ini tidak ditemui. Kembali ke direktori dan pilih rekod lain.|未找到此记录。请返回目录并选择其他记录。|找不到此紀錄。請返回目錄並選擇其他紀錄。
This form expired or was already submitted. Check the directory before opening a fresh form.|Borang ini tamat tempoh atau sudah dihantar. Semak direktori sebelum membuka borang baharu.|此表单已过期或已提交。打开新表单前请检查目录。|此表單已過期或已提交。開啟新表單前請檢查目錄。
Confirm that you reviewed these details before saving.|Sahkan bahawa anda telah menyemak butiran ini sebelum menyimpan.|保存前请确认已检查这些详情。|儲存前請確認已檢查這些詳情。
Record archived. Historical records were retained.|Rekod diarkibkan. Rekod sejarah dikekalkan.|记录已归档，历史记录已保留。|紀錄已封存，歷史紀錄已保留。
Venue change saved.|Perubahan tempat disimpan.|场地更改已保存。|場地變更已儲存。
Review the form before confirming. No changes were saved.|Semak borang sebelum mengesahkan. Tiada perubahan disimpan.|确认前请检查表单。未保存任何更改。|確認前請檢查表單。未儲存任何變更。
A matching record already exists. Check the directory or choose a different code or name.|Rekod sepadan sudah wujud. Semak direktori atau pilih kod atau nama lain.|已有匹配记录。请检查目录或选择其他代码或名称。|已有相符紀錄。請檢查目錄或選擇其他代碼或名稱。
The change could not be saved. Your input is retained; retry review or return to the directory.|Perubahan tidak dapat disimpan. Input anda dikekalkan; cuba semakan semula atau kembali ke direktori.|无法保存更改。已保留输入；请重新检查或返回目录。|無法儲存變更。已保留輸入；請重新檢查或返回目錄。
Archive record|Arkibkan rekod|归档记录|封存紀錄
Review and confirm|Semak dan sahkan|检查并确认|檢查並確認
Venue and layout details|Butiran tempat dan susun atur|场地和布局详情|場地與佈局詳情
Check the highlighted fields. Your valid input has been retained.|Semak medan yang ditandakan. Input sah anda dikekalkan.|请检查标出的字段。有效输入已保留。|請檢查標出的欄位。有效輸入已保留。
Archiving preserves this record and its history. Permanent deletion is not available here.|Pengarkiban mengekalkan rekod dan sejarahnya. Pemadaman kekal tidak tersedia di sini.|归档保留此记录及其历史。此处不提供永久删除。|封存保留此紀錄及其歷史。此處不提供永久刪除。
Complete required fields, review the details, then confirm. Nothing is saved until confirmation.|Lengkapkan medan wajib, semak butiran, kemudian sahkan. Tiada apa disimpan sebelum pengesahan.|请填写必填字段、检查详情，然后确认。确认前不会保存。|請填寫必填欄位、檢查詳情，然後確認。確認前不會儲存。
I have reviewed these details and confirm this change.|Saya telah menyemak butiran ini dan mengesahkan perubahan ini.|我已检查这些详情并确认此更改。|我已檢查這些詳情並確認此變更。
Confirm only after checking the operational capacity and existing allocations.|Sahkan hanya selepas menyemak kapasiti operasi dan peruntukan sedia ada.|请核查运营容量及现有分配后再确认。|請核查營運容量及現有分配後再確認。
Confirm archive|Sahkan arkib|确认归档|確認封存
Confirm and save|Sahkan dan simpan|确认并保存|確認並儲存
Back to edit|Kembali untuk sunting|返回编辑|返回編輯
(optional)|(pilihan)|（可选）|（選填）
(required)|(wajib)|（必填）|（必填）
Unavailable selection|Pilihan tidak tersedia|选择项不可用|選擇項無法使用
Review details|Semak butiran|检查详情|檢查詳情
No layouts yet. Create a layout after verifying the venue capacity.|Belum ada susun atur. Cipta susun atur selepas mengesahkan kapasiti tempat.|尚无布局。核实场地容量后请创建布局。|尚無佈局。核實場地容量後請建立佈局。
TEXT;
 foreach(explode("\n",$rows) as $row){$v=explode('|',trim($row));if(count($v)===4)$map[$v[0]]=['ms'=>$v[1],'zh-CN'=>$v[2],'zh-TW'=>$v[3]];}}
 return $map[$label][$locale]??null;
}
