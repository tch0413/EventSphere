<?php
/** Offline shared sign-in and booking gateway checks. */
declare(strict_types=1);
$_SESSION=[];
function user(): ?array {return null;}
require_once __DIR__.'/../app/core.php';
require_once __DIR__.'/../app/i18n.php';
require_once __DIR__.'/../app/layout.php';
require_once __DIR__.'/../app/login_ui.php';
function pendingBookingEvent(): ?int {return null;}
function checkPortal(bool $ok,string $label): void {if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
ob_start();loginScreensView('login');$html=ob_get_clean();
checkPortal(substr_count($html,'name="login"')===1 && substr_count($html,'name="password"')===1,'One shared login form');
checkPortal(str_contains($html,'Email address or Staff ID') && str_contains($html,'name="csrf"'),'Existing identifiers and CSRF');
checkPortal(str_contains($html,'?page=forgot') && str_contains($html,'?page=register'),'Recovery and registration links');
checkPortal(!str_contains($html,'?page=login_customer'),'No separate role selection');
ob_start();loginScreensView('booking_signin');$html=ob_get_clean();
checkPortal(str_contains($html,'?page=home'),'Expired booking gateway returns to events');
ob_start();loginScreensView('forgot');$html=ob_get_clean();
checkPortal(str_contains($html,'name="email"') && str_contains($html,'name="csrf"'),'Recovery form and CSRF');
