<?php
declare(strict_types=1);
/** Shared loading UI; uses only local brand assets and translated status text. */
function esLoadingStyles(): string {
 return '<link rel="stylesheet" href="assets/global-loading.css?v='.e((string)filemtime(dirname(__DIR__).'/assets/global-loading.css')).'">';
}
function esLoadingMarkup(): void {
 echo '<div class="es-loader es-global-loading" data-es-loader data-download-ready="'.e(tr('Your file is ready. Check your downloads.')).'" data-download-error="'.e(tr('Could not generate the file. Please try again.')).'" data-download-cancelled="'.e(tr('Download cancelled.')).'" role="status" aria-live="polite" aria-atomic="true" hidden><div class="es-loading-content"><span class="es-loader-rings" aria-hidden="true"><img src="assets/brand/eventsphere-mark-dark.svg" alt=""></span><strong aria-hidden="true">'.e(APP_NAME).'<span>.</span></strong><span class="es-loading-label">'.e(esUiText('Loading')).'…</span></div></div>';
}
/** Presentation-only helpers; no database access or permissions. */
function esUiText(string $label): string {
 static $copy=[
 'Verify your identity'=>['ms'=>'Sahkan identiti anda','zh-CN'=>'验证您的身份','zh-TW'=>'驗證您的身分'],
 'Enter your 6-digit authenticator code.'=>['ms'=>'Masukkan kod pengesah 6 digit anda.','zh-CN'=>'输入您的 6 位身份验证器代码。','zh-TW'=>'輸入您的 6 位驗證器代碼。'],
 'Verification or recovery code'=>['ms'=>'Kod pengesahan atau pemulihan','zh-CN'=>'验证码或恢复代码','zh-TW'=>'驗證碼或復原代碼'],
 'You can also use an unused recovery code.'=>['ms'=>'Anda juga boleh menggunakan kod pemulihan yang belum digunakan.','zh-CN'=>'您也可以使用未使用的恢复代码。','zh-TW'=>'您也可以使用尚未使用的復原代碼。'],
 'Verify and continue'=>['ms'=>'Sahkan dan teruskan','zh-CN'=>'验证并继续','zh-TW'=>'驗證並繼續'],
 'Verification failed. Check your code or sign in again.'=>['ms'=>'Pengesahan gagal. Semak kod atau log masuk semula.','zh-CN'=>'验证失败。请检查代码或重新登录。','zh-TW'=>'驗證失敗。請檢查代碼或重新登入。'],
 'Verification expired. Sign in again.'=>['ms'=>'Pengesahan tamat tempoh. Log masuk semula.','zh-CN'=>'验证已过期。请重新登录。','zh-TW'=>'驗證已過期。請重新登入。'],
 'No assigned events yet'=>['ms'=>'Belum ada acara yang ditugaskan','zh-CN'=>'暂无已分配的活动','zh-TW'=>'暫無已分配的活動'],
 'Find a section'=>['ms'=>'Cari bahagian','zh-CN'=>'查找功能','zh-TW'=>'尋找功能'],
 'No matching sections'=>['ms'=>'Tiada bahagian sepadan','zh-CN'=>'没有匹配的功能','zh-TW'=>'沒有相符的功能'],
 'If filters are applied, try changing them.'=>['ms'=>'Jika penapis digunakan, cuba ubah penapis.','zh-CN'=>'如果已使用筛选条件，请尝试调整。','zh-TW'=>'如果已使用篩選條件，請嘗試調整。'],
 'Loading'=>['ms'=>'Memuatkan','zh-CN'=>'加载中','zh-TW'=>'載入中'],
 'Your SICC operations at a glance.'=>['ms'=>'Ringkasan operasi SICC anda.','zh-CN'=>'SICC 运营概览。','zh-TW'=>'SICC 營運概覽。'],
 'Upcoming sessions'=>['ms'=>'Sesi akan datang','zh-CN'=>'即将开始的场次','zh-TW'=>'即將開始的場次'],
 'Next five scheduled sessions · MYT'=>['ms'=>'Lima sesi berjadual seterusnya · MYT','zh-CN'=>'接下来五个已排期场次 · MYT','zh-TW'=>'接下來五個已排定場次 · MYT'],
 'No upcoming sessions'=>['ms'=>'Tiada sesi akan datang','zh-CN'=>'暂无即将开始的场次','zh-TW'=>'暫無即將開始的場次'],
 'Next session'=>['ms'=>'Sesi seterusnya','zh-CN'=>'下一场次','zh-TW'=>'下一場次'],
 'View all'=>['ms'=>'Lihat semua','zh-CN'=>'查看全部','zh-TW'=>'查看全部'],
 ];
 return $copy[$label][localeCode()]??(function_exists('tr')?tr($label):$label);
}
function esUiIcon(string $name): string {
 $paths=[
 'grid'=>'<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
 'calendar'=>'<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18M8 15h2m4 0h2"/>',
 'clock'=>'<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
 'key'=>'<path d="M21 7a6 6 0 0 1-7.6 5.8L6 20H3v-3l7.3-7.4A6 6 0 1 1 21 7Z"/><path d="m7 13 3 3M15 7h.01"/>',
 'ticket'=>'<path d="M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4zM15 6v2m0 3v2m0 3v2"/>',
 'users'=>'<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 4v2"/>',
 'message'=>'<path d="M21 11a8 8 0 0 1-8 8H5l1.5-4A8 8 0 1 1 21 11Z"/><path d="M9 10h7m-7 4h4"/>',
 'gift'=>'<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M5 12v9h14v-9M12 8v13M12 8C3 8 6 0 12 8c6-8 9 0 0 0Z"/>',
 'chart'=>'<path d="M4 4v16h16M8 16v-4m5 4V8m5 8V5"/>',
 'layers'=>'<path d="m12 3 9 5-9 5-9-5 9-5ZM3 12l9 5 9-5M3 16l9 5 9-5"/>',
 'map-pin'=>'<path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>',
 'building'=>'<rect x="5" y="3" width="14" height="18" rx="1"/><path d="M9 7h1m4 0h1M9 11h1m4 0h1M9 15h1m4 0h1M10 21v-3h4v3"/>',
 'shield'=>'<path d="M12 3 21 7v5c0 5-4 8-9 10-5-2-9-5-9-10V7l9-4Z"/><path d="m8 12 3 3 5-6"/>',
 'check'=>'<rect x="4" y="4" width="16" height="16" rx="3"/><path d="m8 12 3 3 5-6"/>',
 'heart'=>'<path d="M20.8 8.6c0 4.2-8.8 10-8.8 10s-8.8-5.8-8.8-10a4.6 4.6 0 0 1 8.8-2 4.6 4.6 0 0 1 8.8 2Z"/>',
 'document'=>'<path d="M5 3h9l5 5v13H5zM14 3v5h5M8 12h8m-8 4h8"/>',
 'bell'=>'<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/>',
 ];
 return '<svg class="es-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.($paths[$name]??$paths['grid']).'</svg>';
}
