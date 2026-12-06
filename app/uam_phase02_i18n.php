<?php
declare(strict_types=1);
/** UAM Phase 02 display text only; existing locale selection and fallback are unchanged. */
function uamPhase02Translation(string $label,string $locale): ?string {
 static $dictionary=null;
 if($dictionary===null){
 $rows=<<<'TEXT'
Selected account|Akaun dipilih|所选账户|所選帳戶
You do not have permission for this page.|Anda tidak mempunyai kebenaran untuk halaman ini.|您无权访问此页面。|您無權存取此頁面。
New email address|Alamat e-mel baharu|新邮箱地址|新電子郵件地址
Category name|Nama kategori|类别名称|類別名稱
Proposed status|Status dicadangkan|拟更改状态|擬變更狀態
Confirmation|Pengesahan|确认|確認
Identity check|Semakan identiti|身份核查|身分核查
View assigned events|Lihat acara yang ditugaskan|查看所分配的活动|檢視所分配的活動
Operate assigned events|Kendalikan acara yang ditugaskan|操作所分配的活动|操作所分配的活動
Manage assigned-event bookings|Urus tempahan acara yang ditugaskan|管理所分配活动的预订|管理所分配活動的預訂
Check tickets during authorised shifts|Semak tiket semasa syif yang dibenarkan|在获授权班次查验门票|在獲授權班次查驗門票
Perform authorised event finance operations|Jalankan operasi kewangan acara yang dibenarkan|执行获授权的活动财务操作|執行獲授權的活動財務操作
Choose a valid record from the available results.|Pilih rekod yang sah daripada hasil tersedia.|请从结果中选择有效记录。|請從結果中選擇有效紀錄。
Choose at least one valid permission.|Pilih sekurang-kurangnya satu kebenaran yang sah.|请选择至少一项有效权限。|請選擇至少一項有效權限。
Choose an approved account status.|Pilih status akaun yang dibenarkan.|请选择获准的账户状态。|請選擇獲准的帳戶狀態。
Choose Customer or Organiser.|Pilih Pelanggan atau Penganjur.|请选择客户或主办方。|請選擇客戶或主辦方。
Review the information and confirm this operation.|Semak maklumat dan sahkan operasi ini.|请核对信息并确认此操作。|請核對資料並確認此操作。
Complete the authorised identity check before resetting this staff account.|Lengkapkan semakan identiti yang dibenarkan sebelum menetapkan semula akaun kakitangan ini.|重置员工账户前，请完成获授权的身份核查。|重設員工帳戶前，請完成獲授權的身分核查。
You cannot change your own account status.|Anda tidak boleh menukar status akaun sendiri.|您不能更改自己的账户状态。|您不能變更自己的帳戶狀態。
Closed accounts cannot be reactivated.|Akaun yang ditutup tidak boleh diaktifkan semula.|已关闭的账户无法重新激活。|已關閉的帳戶無法重新啟用。
The record changed or the review is missing. Select it again and review the current information.|Rekod berubah atau semakan tiada. Pilih semula dan semak maklumat terkini.|记录已更改或缺少核对信息。请重新选择并核对当前信息。|紀錄已變更或缺少核對資料。請重新選擇並核對目前資料。
Select an existing account.|Pilih akaun yang wujud.|请选择现有账户。|請選擇現有帳戶。
No changes were needed.|Tiada perubahan diperlukan.|无需更改。|無需變更。
Profile updated.|Profil dikemas kini.|个人资料已更新。|個人資料已更新。
Choose a different email address.|Pilih alamat e-mel yang berbeza.|请选择其他邮箱地址。|請選擇其他電子郵件地址。
This email address cannot be used. Check it or use another address.|Alamat e-mel ini tidak boleh digunakan. Semak atau gunakan alamat lain.|此邮箱地址不可用。请检查或使用其他地址。|此電子郵件地址無法使用。請檢查或使用其他地址。
Verification queued for your new email. Your current email remains active until verified.|Pengesahan e-mel baharu telah dibariskan. E-mel semasa kekal aktif sehingga pengesahan selesai.|新邮箱验证邮件已加入队列。验证前，当前邮箱继续有效。|新電子郵件驗證信已加入佇列。驗證前，目前電子郵件繼續有效。
Customer preferences are available only to Customer accounts.|Keutamaan pelanggan hanya tersedia untuk akaun Pelanggan.|客户偏好仅供客户账户使用。|客戶偏好僅供客戶帳戶使用。
Optional preferences updated.|Keutamaan pilihan dikemas kini.|可选偏好已更新。|選填偏好已更新。
Consent withdrawn. Optional research preferences were removed.|Persetujuan ditarik balik. Keutamaan penyelidikan pilihan telah dipadam.|同意已撤回。可选研究偏好已移除。|同意已撤回。選填研究偏好已移除。
Administrator account closure requires another authorised administrator.|Penutupan akaun pentadbir memerlukan pentadbir lain yang dibenarkan.|关闭管理员账户需由另一位获授权管理员处理。|關閉管理員帳戶需由另一位獲授權管理員處理。
Resolve pending booking holds before closing your account.|Selesaikan pegangan tempahan tertunda sebelum menutup akaun.|关闭账户前，请处理待定预订占位。|關閉帳戶前，請處理待定預訂保留。
Account access closed. Eligible profile fields were anonymised; related records remain.|Akses akaun ditutup. Medan profil yang berkenaan telah dianonimkan; rekod berkaitan dikekalkan.|账户访问已关闭。适用个人资料字段已匿名化；相关记录仍保留。|帳戶存取已關閉。適用個人資料欄位已匿名化；相關紀錄仍保留。
Select an active staff category.|Pilih kategori kakitangan yang aktif.|请选择启用的员工类别。|請選擇啟用的員工類別。
Category permissions changed. Review them again before creating staff.|Kebenaran kategori berubah. Semak semula sebelum mencipta akaun kakitangan.|类别权限已更改。创建员工账户前请重新核对。|類別權限已變更。建立員工帳戶前請重新核對。
Staff account created. Private credentials were queued; first-login password change is required.|Akaun kakitangan dicipta. Maklumat log masuk peribadi telah dibariskan; kata laluan mesti ditukar pada log masuk pertama.|员工账户已创建。私密凭据已加入发送队列；首次登录必须更改密码。|員工帳戶已建立。私密憑證已加入傳送佇列；首次登入必須變更密碼。
That category name already exists. Select Edit instead.|Nama kategori itu sudah wujud. Pilih Sunting.|该类别名称已存在。请选择编辑。|該類別名稱已存在。請選擇編輯。
Staff category created.|Kategori kakitangan dicipta.|员工类别已创建。|員工類別已建立。
Select an existing staff category.|Pilih kategori kakitangan yang wujud.|请选择现有员工类别。|請選擇現有員工類別。
Staff category updated. Permissions take effect immediately.|Kategori kakitangan dikemas kini. Kebenaran berkuat kuasa serta-merta.|员工类别已更新。权限立即生效。|員工類別已更新。權限立即生效。
Select an existing event.|Pilih acara yang wujud.|请选择现有活动。|請選擇現有活動。
Account status updated. Existing sessions and challenges were revoked.|Status akaun dikemas kini. Sesi dan cabaran pengesahan sedia ada dibatalkan.|账户状态已更新。现有会话和验证挑战已撤销。|帳戶狀態已更新。現有工作階段和驗證挑戰已撤銷。
This organiser assignment no longer exists. Select an existing assignment.|Penugasan penganjur ini tidak lagi wujud. Pilih penugasan yang wujud.|此主办方分配已不存在。请选择现有分配。|此主辦方指派已不存在。請選擇現有指派。
Assign a replacement organiser before revoking the last organiser of a published event.|Tugaskan penganjur pengganti sebelum membatalkan penganjur terakhir acara diterbitkan.|撤销已发布活动的最后一位主办方前，请先分配替代主办方。|撤銷已發布活動的最後一位主辦方前，請先指派替代主辦方。
Organiser access to this event was revoked.|Akses penganjur kepada acara ini dibatalkan.|主办方对此活动的访问权限已撤销。|主辦方對此活動的存取權限已撤銷。
Select an active account.|Pilih akaun yang aktif.|请选择启用的账户。|請選擇啟用的帳戶。
Select an active staff account without Administrator access.|Pilih akaun kakitangan aktif tanpa akses Pentadbir.|请选择没有管理员权限的启用员工账户。|請選擇沒有管理員權限的啟用員工帳戶。
Staff reset completed. Private credentials were queued; first-login password change is required.|Tetapan semula kakitangan selesai. Maklumat log masuk peribadi dibariskan; kata laluan mesti ditukar pada log masuk pertama.|员工密码重置已完成。私密凭据已加入发送队列；首次登录必须更改密码。|員工密碼重設已完成。私密憑證已加入傳送佇列；首次登入必須變更密碼。
Organiser assigned. Newly granted roles require signing in again.|Penganjur ditugaskan. Peranan baharu memerlukan log masuk semula.|主办方已分配。使用新授予角色需重新登录。|主辦方已指派。使用新授予角色需重新登入。
Role granted. The user must sign in again before using changed roles.|Peranan diberikan. Pengguna mesti log masuk semula sebelum menggunakan peranan yang berubah.|角色已授予。用户需重新登录才能使用更改后的角色。|角色已授予。使用者需重新登入才能使用變更後的角色。
A duplicate or conflicting record prevented this change. Review the current records and try again.|Rekod pendua atau bercanggah menghalang perubahan ini. Semak rekod semasa dan cuba lagi.|重复或冲突的记录阻止了更改。请核对当前记录后重试。|重複或衝突的紀錄阻止了變更。請核對目前紀錄後重試。
Select deliberately|Pilih secara sengaja|请主动选择|請主動選擇
Confirm withdrawal if analytics consent is unchecked.|Sahkan penarikan balik jika persetujuan analisis tidak ditandakan.|如未勾选分析同意，请确认撤回。|如未勾選分析同意，請確認撤回。
Choose an available account section.|Pilih bahagian akaun yang tersedia.|请选择可用账户栏目。|請選擇可用帳戶欄目。
Account sections|Bahagian akaun|账户栏目|帳戶欄目
Current email|E-mel semasa|当前邮箱|目前電子郵件
The current address stays active until the new address is verified. Earlier change links will be replaced.|Alamat semasa kekal aktif sehingga alamat baharu disahkan. Pautan perubahan terdahulu akan diganti.|新地址验证前，当前地址继续有效。之前的更改链接将被替换。|新地址驗證前，目前地址繼續有效。先前的變更連結將被替換。
Confirm the new email and verification request.|Sahkan e-mel baharu dan permintaan pengesahan.|确认新邮箱及验证请求。|確認新電子郵件及驗證請求。
Closure disables access and anonymises your name, email and phone. It is not permanent deletion.|Penutupan menyahdayakan akses dan menganonimkan nama, e-mel serta telefon. Ini bukan pemadaman kekal.|关闭账户会禁用访问，并将姓名、邮箱和电话匿名化。这不是永久删除。|關閉帳戶會停用存取，並將姓名、電子郵件和電話匿名化。這不是永久刪除。
Bookings, finance, tickets, audit records and other related information may remain. Pending booking holds must be resolved first.|Tempahan, kewangan, tiket, rekod audit dan maklumat berkaitan mungkin kekal. Pegangan tempahan tertunda mesti diselesaikan dahulu.|预订、财务、门票、审计记录及其他相关信息可能保留。必须先处理待定预订占位。|預訂、財務、門票、稽核紀錄及其他相關資料可能保留。必須先處理待定預訂保留。
I understand the closure consequences and want to close my account.|Saya memahami akibat penutupan dan mahu menutup akaun.|我理解关闭账户的后果，并希望关闭账户。|我理解關閉帳戶的後果，並希望關閉帳戶。
Pagination|Penomboran halaman|分页|分頁
Previous|Sebelumnya|上一页|上一頁
Search user, email or staff ID|Cari pengguna, e-mel atau ID kakitangan|搜索用户、邮箱或员工编号|搜尋使用者、電子郵件或員工編號
Matching accounts|Akaun sepadan|匹配账户|符合條件的帳戶
No matching accounts. Change or reset the filters.|Tiada akaun sepadan. Tukar atau tetapkan semula penapis.|没有匹配账户。请更改或重置筛选条件。|沒有符合條件的帳戶。請變更或重設篩選條件。
Reset filters|Tetapkan semula penapis|重置筛选|重設篩選
Email / Staff ID|E-mel / ID Kakitangan|邮箱 / 员工编号|電子郵件 / 員工編號
Matching events|Acara sepadan|匹配活动|符合條件的活動
Search assignments|Cari penugasan|搜索分配|搜尋指派
Existing assignments|Penugasan sedia ada|现有分配|現有指派
Review revocation|Semak pembatalan|核对撤销|核對撤銷
Assign account roles|Tugaskan peranan akaun|分配账户角色|指派帳戶角色
Assign event organisers|Tugaskan penganjur acara|分配活动主办方|指派活動主辦方
No lifecycle action is available for this account.|Tiada tindakan kitar hayat tersedia untuk akaun ini.|此账户没有可用的启停操作。|此帳戶沒有可用的啟停操作。
Changing status revokes sessions and outstanding authentication challenges.|Perubahan status membatalkan sesi dan cabaran pengesahan yang belum selesai.|更改状态将撤销会话及尚未完成的验证挑战。|變更狀態將撤銷工作階段及尚未完成的驗證挑戰。
Proposed role|Peranan dicadangkan|拟授予角色|擬授予角色
New roles revoke the current session and require signing in again.|Peranan baharu membatalkan sesi semasa dan memerlukan log masuk semula.|新角色将撤销当前会话，需重新登录。|新角色將撤銷目前工作階段，需重新登入。
This explicitly grants Organiser role if missing and access to this event.|Ini memberikan peranan Penganjur jika belum ada dan akses kepada acara ini secara jelas.|此操作会明确授予缺少的主办方角色及此活动的访问权限。|此操作會明確授予缺少的主辦方角色及此活動的存取權限。
Only this event assignment is removed. Published events must keep an organiser.|Hanya penugasan acara ini dipadam. Acara diterbitkan mesti mengekalkan seorang penganjur.|仅移除此活动分配。已发布活动必须保留一位主办方。|僅移除此活動指派。已發布活動必須保留一位主辦方。
Verify staff identity through the existing authorised procedure before continuing. Reset revokes sessions and requires a new first-login password change.|Sahkan identiti kakitangan melalui prosedur dibenarkan yang sedia ada sebelum meneruskan. Tetapan semula membatalkan sesi dan memerlukan perubahan kata laluan pada log masuk pertama.|继续前，请按现有授权流程核查员工身份。重置将撤销会话，并要求首次登录更改密码。|繼續前，請按現有授權流程核查員工身分。重設將撤銷工作階段，並要求首次登入變更密碼。
I completed the authorised staff identity check.|Saya telah melengkapkan semakan identiti kakitangan yang dibenarkan.|我已完成获授权的员工身份核查。|我已完成獲授權的員工身分核查。
I reviewed the selected identity, change and consequences.|Saya telah menyemak identiti dipilih, perubahan dan akibatnya.|我已核对所选身份、更改及其后果。|我已核對所選身分、變更及其後果。
Confirm change|Sahkan perubahan|确认更改|確認變更
Unknown permission|Kebenaran tidak diketahui|未知权限|未知權限
Create an active staff category before provisioning staff.|Cipta kategori kakitangan aktif sebelum menyediakan akaun kakitangan.|配置员工账户前，请先创建启用的员工类别。|配置員工帳戶前，請先建立啟用的員工類別。
Staff permissions|Kebenaran kakitangan|员工权限|員工權限
Staff category and permission review|Semakan kategori dan kebenaran kakitangan|核对员工类别及权限|核對員工類別及權限
Permissions are shown with each category. Select deliberately; changes are checked again before creation.|Kebenaran dipaparkan bersama setiap kategori. Pilih secara sengaja; perubahan disemak semula sebelum penciptaan.|每个类别旁显示对应权限。请主动选择；创建前会再次核查更改。|每個類別旁顯示對應權限。請主動選擇；建立前會再次核查變更。
Private credentials will be queued. Staff must change the temporary password at first sign-in.|Maklumat log masuk peribadi akan dibariskan. Kakitangan mesti menukar kata laluan sementara pada log masuk pertama.|私密凭据将加入发送队列。员工首次登录必须更改临时密码。|私密憑證將加入傳送佇列。員工首次登入必須變更臨時密碼。
I reviewed the staff details and category permissions.|Saya telah menyemak butiran kakitangan dan kebenaran kategori.|我已核对员工资料及类别权限。|我已核對員工資料及類別權限。
Permissions|Kebenaran|权限|權限
Edit staff category|Sunting kategori kakitangan|编辑员工类别|編輯員工類別
Create staff category|Cipta kategori kakitangan|创建员工类别|建立員工類別
Current permissions|Kebenaran semasa|当前权限|目前權限
Use a unique category name.|Gunakan nama kategori yang unik.|请使用唯一类别名称。|請使用唯一類別名稱。
I reviewed the category name and permissions.|Saya telah menyemak nama dan kebenaran kategori.|我已核对类别名称及权限。|我已核對類別名稱及權限。
Review permission changes|Semak perubahan kebenaran|核对权限更改|核對權限變更
Create category|Cipta kategori|创建类别|建立類別
Permissions added|Kebenaran ditambah|新增权限|新增權限
Permissions removed|Kebenaran dibuang|移除权限|移除權限
Affected staff|Kakitangan terjejas|受影响员工|受影響員工
View affected staff|Lihat kakitangan terjejas|查看受影响员工|檢視受影響員工
Permissions take effect immediately. Existing category activation status is preserved.|Kebenaran berkuat kuasa serta-merta. Status pengaktifan kategori sedia ada dikekalkan.|权限立即生效。现有类别启用状态保持不变。|權限立即生效。現有類別啟用狀態保持不變。
I reviewed the permission differences and affected staff.|Saya telah menyemak perbezaan kebenaran dan kakitangan terjejas.|我已核对权限差异及受影响员工。|我已核對權限差異及受影響員工。
Choose an available administration section.|Pilih bahagian pentadbiran yang tersedia.|请选择可用管理栏目。|請選擇可用管理欄目。
Check the selected filters or records and start again.|Semak penapis atau rekod dipilih dan mulakan semula.|请检查所选筛选条件或记录，然后重新开始。|請檢查所選篩選條件或紀錄，然後重新開始。
Reset selection|Tetapkan semula pilihan|重置选择|重設選擇
TEXT;
 $dictionary=[];foreach(explode("\n",$rows) as $row){$parts=explode('|',trim($row));$dictionary[$parts[0]]=['ms'=>$parts[1],'zh-CN'=>$parts[2],'zh-TW'=>$parts[3]];}
 }
 return $dictionary[$label][$locale]??null;
}
