<?php
// Offline receipt rendering only, no database or real credentials.
declare(strict_types=1);
function e(mixed $v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function tr(string $v):string{return $v;}
function money(mixed $v):string{return 'RM '.number_format((float)$v,2);}
function url(string $p,array $q=[]):string{return '?'.http_build_query(['page'=>$p]+$q);}
function bookingPaymentLabel(string $m,?string $p=null):string{return $m;}
function secret():string{return 'offline-receipt-key';}
require_once dirname(__DIR__).'/app/domain.php';
require_once dirname(__DIR__).'/shared/CustomerTickets.php';
function check(bool $ok,string $msg):void{if(!$ok)throw new RuntimeException('FAIL '.$msg);echo "PASS $msg\n";}
$r=['id'=>14,'booking_ref'=>'T4Y-DEMO','payment_id'=>4,'attempt_key'=>'DEMO-TXN','method'=>'fpx','provider'=>null,'amount'=>'360.00','subtotal'=>'360.00','discount_total'=>'0.00','fee_total'=>'0.00','payment_at'=>'2026-12-11 10:00:00','title'=>'Demo event','session_label'=>'Morning','start_at'=>date('Y-m-d H:i:s',time()+3600),'end_at'=>date('Y-m-d H:i:s',time()+7200),'venue_name'=>'Demo hall'];
$items=[['category_name'=>'Standard','qty'=>2]];
$t=['order_id'=>14,'booking_ref'=>'T4Y-DEMO','order_status'=>'paid','status'=>'valid','checked_in_at'=>null,'event_status'=>'published','session_status'=>'scheduled','end_at'=>$r['end_at'],'ticket_code'=>'TK-DEMO-1'];
$t2=array_replace($t,['ticket_code'=>'TK-DEMO-2']);
ob_start();customerReceiptContent($r,$items,[$t,$t2]);$html=ob_get_clean();
check(str_contains($html,'DEMO-TXN')&&str_contains($html,'RM 360.00')&&str_contains($html,'Standard × 2'),'Actual receipt data and purchased quantity are shown');
check(substr_count($html,'data-admission-qr=')===1&&str_contains($html,e(bookingAdmissionPayload(14,'T4Y-DEMO'))),'Receipt uses one existing signed booking QR');
check(str_contains($html,'TK-DEMO-1')&&str_contains($html,'TK-DEMO-2'),'Staff-compatible per-ticket manual codes are shown');
check(!str_contains($html,'Remaining admissions')&&!str_contains($html,'Total admissions')&&!str_contains($html,'View my bookings'),'Customer admission counters and redundant button omitted');
ob_start();customerReceiptContent($r,$items,[$t,array_replace($t2,['status'=>'refunded'])],true);$print=ob_get_clean();
check(str_contains($print,'TK-DEMO-1')&&!str_contains($print,'TK-DEMO-2')&&!str_contains($print,'data-ticket-copy')&&!str_contains($print,'es-receipt-actions'),'Combined printable receipt retains only valid admission codes and no actions');
ob_start();customerReceiptPass([array_replace($t,['status'=>'refund_pending']),array_replace($t2,['checked_in_at'=>'2026-12-11 11:00:00'])]);$invalid=ob_get_clean();
check(!str_contains($invalid,'data-admission-qr=')&&!str_contains($invalid,'TK-DEMO-1')&&str_contains($invalid,'Admission is unavailable'),'No valid admission QR or manual codes for ineligible tickets');
check(str_contains($html,'data-es-qr-enlarge')&&str_contains($html,'Click QR to enlarge')&&!str_contains($print,'data-es-qr-enlarge')&&!str_contains($invalid,'data-es-qr-enlarge'),'Enlargement is available on live receipt only when admission is eligible');
