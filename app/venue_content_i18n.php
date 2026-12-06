<?php
declare(strict_types=1);
/** Translations of the existing illustrative directory copy; not new venue facts. */
function venueContentTranslation(string $label,string $locale):?string {
 static $map=null;
 if($map===null){$map=[];$rows=<<<'TEXT'
Pre-function foyer|Ruang legar praacara|活动前厅|活動前廳
Exhibition / conference hall|Dewan pameran / persidangan|展览／会议厅|展覽／會議廳
Business support space|Ruang sokongan perniagaan|商务支持空间|商務支援空間
Combined meeting suite|Bilik mesyuarat gabungan|组合会议室|組合會議室
Meeting room|Bilik mesyuarat|会议室|會議室
VVIP lounge|Ruang istirahat VVIP|VVIP 贵宾休息室|VVIP 貴賓休息室
Foyer|Ruang legar|前厅|前廳
Outdoor promenade|Persiaran luar bangunan|室外步道|室外步道
Outdoor open plaza|Dataran terbuka|室外广场|室外廣場
VVIP room|Bilik VVIP|VVIP 贵宾室|VVIP 貴賓室
VIP lounge|Ruang istirahat VIP|VIP 贵宾休息室|VIP 貴賓休息室
VIP foyer|Ruang legar VIP|VIP 前厅|VIP 前廳
Main lobby|Lobi utama|主大堂|主大堂
Café / dining|Kafe / tempat makan|咖啡厅／餐饮|咖啡廳／餐飲
Vehicle drop-off / arrivals|Tempat turun kenderaan / ketibaan|车辆落客／到达区|車輛落客／抵達區
Meeting / hospitality space|Ruang mesyuarat / layanan tetamu|会议／接待空间|會議／接待空間
Convention foyer|Ruang legar persidangan|会展前厅|會展前廳
Combined convention hall|Dewan persidangan gabungan|组合会展厅|組合會展廳
Performing arts foyer|Ruang legar seni persembahan|表演艺术前厅|表演藝術前廳
Meeting / conference room|Bilik mesyuarat / persidangan|会议／研讨室|會議／研討室
Meeting / function room|Bilik mesyuarat / majlis|会议／活动室|會議／活動室
Divisible meeting room|Bilik mesyuarat boleh dibahagi|可分隔会议室|可分隔會議室
Meeting-suite foyer|Ruang legar bilik mesyuarat|会议室前厅|會議室前廳
A flexible arrival and gathering area serving the Kinabatangan halls.|Ruang ketibaan dan berkumpul yang fleksibel untuk dewan Kinabatangan.|服务于 Kinabatangan 各厅的灵活到达及聚集空间。|服務於 Kinabatangan 各廳的靈活抵達及聚集空間。
Large divisible convention-hall space suited to adaptable event layouts.|Ruang dewan besar yang boleh dibahagi untuk pelbagai susun atur acara.|可分隔的大型会展空间，适合灵活的活动布局。|可分隔的大型會展空間，適合靈活的活動佈局。
Large convention-hall section suitable for organised visitor flow and temporary event layouts.|Bahagian dewan besar untuk aliran pengunjung teratur dan susun atur acara sementara.|大型会展厅分区，适合有序客流及临时活动布局。|大型會展廳分區，適合有序客流及臨時活動佈局。
Large configurable hall section for exhibitions, presentations and formal functions.|Bahagian dewan besar yang boleh disusun untuk pameran, pembentangan dan majlis rasmi.|可配置的大型厅区，适合展览、演示及正式活动。|可配置的大型廳區，適合展覽、簡報及正式活動。
A quieter support area for small professional meetings and event-related work.|Ruang sokongan lebih tenang untuk mesyuarat kecil dan kerja berkaitan acara.|较安静的支持空间，适合小型专业会议及活动相关工作。|較安靜的支援空間，適合小型專業會議及活動相關工作。
A flexible combined meeting space for discussion-led events and presentations.|Ruang mesyuarat gabungan yang fleksibel untuk perbincangan dan pembentangan.|灵活的组合会议空间，适合讨论型活动和演示。|靈活的組合會議空間，適合討論型活動和簡報。
A smaller meeting room suited to focused discussions and workshops.|Bilik mesyuarat kecil untuk perbincangan berfokus dan bengkel.|适合专题讨论和工作坊的小型会议室。|適合專題討論和工作坊的小型會議室。
A compact space for collaborative sessions and scheduled talks.|Ruang kompak untuk sesi kerjasama dan ceramah berjadual.|适合协作活动和定期讲座的紧凑空间。|適合協作活動和定期講座的精巧空間。
A versatile meeting space for medium-sized professional gatherings.|Ruang mesyuarat serba guna untuk perhimpunan profesional sederhana.|适合中型专业聚会的多用途会议空间。|適合中型專業聚會的多用途會議空間。
A private hospitality setting intended for more intimate guest reception.|Ruang layanan peribadi untuk penerimaan tetamu dalam kumpulan kecil.|用于小规模宾客接待的私密空间。|用於小規模賓客接待的私密空間。
An adjoining circulation and gathering area for lounge guests.|Ruang laluan dan berkumpul bersebelahan untuk tetamu ruang istirahat.|供休息室宾客使用的相邻通行及聚集区域。|供休息室賓客使用的相鄰通行及聚集區域。
An outdoor waterfront-oriented space; no numerical capacity is estimated here.|Ruang luar menghadap kawasan pesisir; tiada anggaran kapasiti berangka di sini.|面向滨水区域的室外空间；此处不估算人数容量。|面向濱水區域的室外空間；此處不估算人數容量。
An open-air plaza adaptable to event setups, subject to access and safety plans.|Dataran terbuka untuk susun atur acara, tertakluk pada pelan akses dan keselamatan.|可配合活动布置的露天广场，须遵守通行和安全规划。|可配合活動佈置的露天廣場，須遵守通行和安全規劃。
A private meeting and hosting space for small groups.|Ruang mesyuarat dan layanan peribadi untuk kumpulan kecil.|适合小团体的私密会议及接待空间。|適合小團體的私密會議及接待空間。
A compact high-privacy room for hosted discussions.|Bilik kompak dengan privasi tinggi untuk perbincangan terancang.|适合接待讨论的紧凑、高私密性房间。|適合接待討論的精巧、高私密性房間。
An intimate waiting and hospitality setting for invited guests.|Ruang menunggu dan layanan kecil untuk tetamu jemputan.|供受邀宾客使用的小型等候及接待空间。|供受邀賓客使用的小型等候及接待空間。
A private breakout or hosting room for selected attendees.|Bilik perbincangan kumpulan atau layanan peribadi untuk peserta terpilih.|供指定参与者使用的私密分组讨论或接待室。|供指定參與者使用的私密分組討論或接待室。
A transition and reception area adjoining the VIP facilities.|Ruang peralihan dan penerimaan bersebelahan kemudahan VIP.|与 VIP 设施相邻的过渡及接待区域。|與 VIP 設施相鄰的過渡及接待區域。
The central arrival and circulation area of the venue.|Ruang ketibaan dan laluan utama tempat ini.|场馆的主要到达及通行区域。|場館的主要抵達及通行區域。
A dining and hospitality venue within SICC. This is a planning-only guest range.|Tempat makan dan layanan di SICC. Julat tetamu ini untuk perancangan sahaja.|SICC 内的餐饮接待空间。宾客人数范围仅供规划参考。|SICC 內的餐飲接待空間。賓客人數範圍僅供規劃參考。
An arrival and vehicle-access area; the estimate is for indicative transient visitors, not seated event occupancy.|Ruang ketibaan dan akses kenderaan; anggaran untuk pengunjung sementara, bukan kapasiti tempat duduk acara.|到达及车辆通行区域；估算针对临时过往访客，并非活动座位容量。|抵達及車輛通行區域；估算針對臨時過往訪客，並非活動座位容量。
A small-to-medium space for hosted gatherings, pending venue-layout confirmation.|Ruang kecil hingga sederhana untuk majlis, tertakluk pada pengesahan susun atur.|适合接待聚会的中小型空间，布局尚需确认。|適合接待聚會的中小型空間，佈局尚需確認。
A pre-function space adjoining the Sipadan convention facilities.|Ruang praacara bersebelahan kemudahan persidangan Sipadan.|与 Sipadan 会展设施相邻的活动前厅。|與 Sipadan 會展設施相鄰的活動前廳。
Large combined hall for major events; capacity varies substantially by seating plan.|Dewan gabungan besar untuk acara utama; kapasiti sangat bergantung pada pelan tempat duduk.|适合大型活动的组合厅；容量会随座位安排显著变化。|適合大型活動的組合廳；容量會隨座位安排顯著變化。
An arrival and interval gathering area supporting the performing arts facilities.|Ruang ketibaan dan rehat selang persembahan untuk kemudahan seni persembahan.|为表演艺术设施提供到达及中场聚集空间。|為表演藝術設施提供抵達及中場聚集空間。
A flexible meeting room for formal programmes and group sessions.|Bilik mesyuarat fleksibel untuk program rasmi dan sesi berkumpulan.|适合正式项目及小组活动的灵活会议室。|適合正式項目及小組活動的靈活會議室。
A versatile professional room suited to presentations and discussions.|Bilik profesional serba guna untuk pembentangan dan perbincangan.|适合演示和讨论的多用途专业会议室。|適合簡報和討論的多用途專業會議室。
A configurable meeting space for mid-sized groups.|Ruang mesyuarat boleh disusun untuk kumpulan sederhana.|适合中型团体、可调整布局的会议空间。|適合中型團體、可調整佈局的會議空間。
An intimate meeting area for focused sessions.|Ruang mesyuarat kecil untuk sesi berfokus.|适合专题活动的小型会议空间。|適合專題活動的小型會議空間。
A small meeting room for a range of discussion-led formats.|Bilik mesyuarat kecil untuk pelbagai format perbincangan.|适合多种讨论形式的小型会议室。|適合多種討論形式的小型會議室。
A compact breakout room for facilitated sessions.|Bilik perbincangan kompak untuk sesi berpandu.|适合主持式活动的紧凑分组讨论室。|適合主持式活動的精巧分組討論室。
A flexible room for seminars and small formal functions.|Bilik fleksibel untuk seminar dan majlis rasmi kecil.|适合研讨会和小型正式活动的灵活房间。|適合研討會和小型正式活動的靈活房間。
A smaller professional space suited to short sessions.|Ruang profesional kecil untuk sesi singkat.|适合短时活动的小型专业空间。|適合短時活動的小型專業空間。
An adaptable space for discussions and scheduled activities.|Ruang boleh suai untuk perbincangan dan aktiviti berjadual.|适合讨论和定期活动的灵活空间。|適合討論和定期活動的靈活空間。
A medium-sized function space for formal or collaborative programmes.|Ruang majlis sederhana untuk program rasmi atau kerjasama.|适合正式或协作项目的中型活动空间。|適合正式或協作項目的中型活動空間。
One section of the combined Kinabalu meeting suite; estimates are not additive to the combined configuration.|Satu bahagian bilik mesyuarat gabungan Kinabalu; anggaran tidak boleh ditambah pada kapasiti susun atur gabungan.|Kinabalu 组合会议室的一个分区；不可将此估算与组合布局容量相加。|Kinabalu 組合會議室的一個分區；不可將此估算與組合佈局容量相加。
A section of the Kinabalu suite for individually scheduled meetings.|Bahagian bilik Kinabalu untuk mesyuarat berjadual berasingan.|供独立安排会议使用的 Kinabalu 会议室分区。|供獨立安排會議使用的 Kinabalu 會議室分區。
A flexible section of the Kinabalu suite for independent events.|Bahagian fleksibel bilik Kinabalu untuk acara berasingan.|供独立活动使用的灵活 Kinabalu 会议室分区。|供獨立活動使用的靈活 Kinabalu 會議室分區。
The full three-room combined arrangement; not a separate simultaneous capacity from the individual rooms.|Gabungan penuh tiga bilik; bukan kapasiti berasingan yang boleh digunakan serentak dengan bilik individu.|完整的三室组合布局；不可与各独立房间同时计算为额外容量。|完整的三室組合佈局；不可與各獨立房間同時計算為額外容量。
An arrival and gathering area supporting adjacent meeting rooms.|Ruang ketibaan dan berkumpul untuk bilik mesyuarat bersebelahan.|服务于相邻会议室的到达及聚集区域。|服務於相鄰會議室的抵達及聚集區域。
Registration|Pendaftaran|登记|登記
receptions|penerimaan tetamu|接待|接待
networking|rangkaian hubungan|交流|交流
Exhibitions|Pameran|展览|展覽
conferences|persidangan|会议|會議
large seminars|seminar besar|大型研讨会|大型研討會
conventions|konvensyen|大会|大會
showcases|pameran khas|展示活动|展示活動
Trade events|Acara perdagangan|贸易活动|貿易活動
Business services|Perkhidmatan perniagaan|商务服务|商務服務
consultations|konsultasi|咨询|諮詢
small briefings|taklimat kecil|小型简报|小型簡報
Meetings|Mesyuarat|会议|會議
workshops|bengkel|工作坊|工作坊
training|latihan|培训|培訓
Boardroom meetings|Mesyuarat lembaga|董事会议|董事會議
interviews|temu duga|面谈|面談
breakouts|perbincangan kumpulan|分组讨论|分組討論
Training|Latihan|培训|培訓
small seminars|seminar kecil|小型研讨会|小型研討會
Briefings|Taklimat|简报|簡報
seminars|seminar|研讨会|研討會
meetings|mesyuarat|会议|會議
VIP reception|Penerimaan VIP|VIP 接待|VIP 接待
private hosting|layanan peribadi|私人接待|私人接待
Guest arrival|Ketibaan tetamu|宾客到达|賓客抵達
registration|pendaftaran|登记|登記
Walking|Berjalan|步行|步行
sightseeing|bersiar-siar|观光|觀光
informal gatherings|perhimpunan santai|非正式聚会|非正式聚會
Community events|Acara komuniti|社区活动|社區活動
outdoor showcases|pameran luar|室外展示|室外展示
public gatherings|perhimpunan awam|公众聚会|公眾聚會
VIP meetings|Mesyuarat VIP|VIP 会议|VIP 會議
private discussions|perbincangan peribadi|私人讨论|私人討論
Executive meetings|Mesyuarat eksekutif|高管会议|高階主管會議
VIP briefings|taklimat VIP|VIP 简报|VIP 簡報
VIP receptions|Penerimaan VIP|VIP 接待|VIP 接待
guest hospitality|layanan tetamu|宾客接待|賓客接待
private sessions|sesi peribadi|私人活动|私人活動
Arrival|Ketibaan|到达|抵達
informal networking|rangkaian santai|非正式交流|非正式交流
check-in|daftar masuk|签到|報到
Visitor orientation|Panduan pengunjung|访客导览|訪客導覽
arrivals|ketibaan|到达|抵達
Dining|Makan|餐饮|餐飲
refreshments|minuman dan makanan ringan|茶点|茶點
small hospitality functions|majlis layanan kecil|小型接待活动|小型接待活動
Drop-off|Menurunkan penumpang|落客|落客
pick-up|mengambil penumpang|接客|接客
guest arrivals|ketibaan tetamu|宾客到达|賓客抵達
small functions|majlis kecil|小型活动|小型活動
Conferences|Persidangan|会议|會議
banquets|jamuan|宴会|宴會
Ticket check-in|Pemeriksaan tiket|验票入场|驗票入場
interval gatherings|perhimpunan selang persembahan|中场聚集|中場聚集
Seminars|Seminar|研讨会|研討會
Workshops|Bengkel|工作坊|工作坊
briefings|taklimat|简报|簡報
breakout events|acara kumpulan|分组活动|分組活動
group meetings|mesyuarat kumpulan|小组会议|小組會議
Board meetings|Mesyuarat lembaga|董事会议|董事會議
Team meetings|Mesyuarat pasukan|团队会议|團隊會議
private workshops|bengkel peribadi|私人工作坊|私人工作坊
group sessions|sesi berkumpulan|小组活动|小組活動
talks|ceramah|讲座|講座
presentations|pembentangan|演示|簡報
Presentations|Pembentangan|演示|簡報
discussions|perbincangan|讨论|討論
medium functions|majlis sederhana|中型活动|中型活動
TEXT;
 foreach(explode("\n",$rows) as $row){$p=explode('|',trim($row));if(count($p)===4)$map[$p[0]]=array_combine(['ms','zh-CN','zh-TW'],array_slice($p,1));}
 }
 if(isset($map[$label][$locale]))return $map[$label][$locale];
 if(str_contains($label,', ')){$parts=explode(', ',$label);$translated=[];foreach($parts as $part){if(!isset($map[$part][$locale]))return null;$translated[]=$map[$part][$locale];}return implode($locale==='ms'?', ':'、',$translated);}
 return null;
}
