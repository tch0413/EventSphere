<?php
declare(strict_types=1);
/** Scoped booking QR labels, without changing the shared translation catalogue. */
function bookingQrViewText(string $label): string {
 $labels=[
  'Enlarge QR code'=>['ms'=>'Besarkan kod QR','zh-CN'=>'放大二维码','zh-TW'=>'放大 QR 碼'],
  'Click QR to enlarge'=>['ms'=>'Tekan QR untuk membesarkan','zh-CN'=>'点击二维码放大','zh-TW'=>'點擊 QR 碼放大'],
  'Payment simulation'=>['ms'=>'Simulasi pembayaran','zh-CN'=>'模拟付款','zh-TW'=>'模擬付款'],
  'Non-payable demonstration QR'=>['ms'=>'QR demonstrasi tidak boleh dibayar','zh-CN'=>'不可付款的演示二维码','zh-TW'=>'不可付款的示範 QR 碼'],
  'QR no longer available. Close this viewer to see the current code.'=>['ms'=>'QR tidak lagi tersedia. Tutup paparan ini untuk melihat kod semasa.','zh-CN'=>'二维码已不可用。关闭此窗口查看当前二维码。','zh-TW'=>'QR 碼已不可用。關閉此視窗查看目前 QR 碼。'],
 ];
 $locale=function_exists('localeCode')?localeCode():'en';
 return $labels[$label][$locale]??tr($label);
}
