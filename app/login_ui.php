<?php
/** Separate sign-in interfaces (same UAM identity database; no duplicated accounts). */
declare(strict_types=1);
require_once __DIR__.'/uam_forms.php';
require_once __DIR__.'/email_recovery.php';

function loginPortals(): array {
 return [
  'customer'=>['page'=>'login_customer','title'=>'Customer','heading'=>'Customer sign in','subtitle'=>'Book SICC experiences and manage your tickets.','icon'=>'✦','login_label'=>'Email address','placeholder'=>'you@example.com','type'=>'email','help'=>'New to {app}?'],
  'organiser'=>['page'=>'login_organiser','title'=>'Organiser','heading'=>'Organiser sign in','subtitle'=>'Manage the SICC events assigned to your account.','icon'=>'◈','login_label'=>'Email address','placeholder'=>'organiser@example.com','type'=>'email','help'=>'Organiser access is granted after approval.'],
  'staff'=>['page'=>'login_staff','title'=>'Staff','heading'=>'Staff sign in','subtitle'=>'View assigned shifts and access authorised event operations.','icon'=>'◇','login_label'=>'Staff ID','placeholder'=>'Your issued Staff ID','type'=>'text','help'=>'Use the Staff ID issued by an administrator.'],
  'admin'=>['page'=>'login_admin','title'=>'Administrator','heading'=>'Administrator sign in','subtitle'=>'Secure access to SICC event and platform management.','icon'=>'⌘','login_label'=>'Administrator email','placeholder'=>'admin@example.com','type'=>'email','help'=>'Restricted to authorised administrators.'],
 ];
}
function loginPortalForPage(string $page): ?string {
 foreach(loginPortals() as $role=>$data)if($data['page']===$page)return $role;
 return null;
}
function loginScreensView(string $page,bool $checkSession=true): void {
 if($checkSession&&user()){
  echo '<div class="alert alert-info">'.e(tr('You are already signed in.')).' <a href="'.e(url('dashboard')).'">'.e(tr('Go to dashboard')).'</a></div>';
  return;
 }
 if($page==='booking_signin'){
  $eventId=pendingBookingEvent();
  if(!$eventId){echo '<p><a href="'.e(url('home')).'">'.e(tr('Explore events')).'</a></p>';return;}
  $event=one("SELECT title,description FROM events WHERE id=? AND status='published' AND (visible_before_sales=1 OR sales_start<=NOW())",[$eventId]);
  must((bool)$event,'Event not open to public.');
  [$title,$description]=eventText($eventId,$event['title'],$event['description']);
  echo '<section class="portal-intro"><div class="portal-kicker">'.e(APP_NAME).' · SICC</div><h2>'.e(tr('Sign in to continue your booking')).'</h2><p>'.e($title).'</p><p>'.e(tr('You can explore events without an account. Sign in to reserve your tickets.')).'</p></section>';
  echo '<div class="single-login-portal"><a class="portal-option" href="'.e(url('login')).'"><div class="portal-icon" aria-hidden="true">✦</div><div class="portal-card-content"><h3>'.e(tr('{app} login portal')).'</h3><p>'.e(tr('Continue with your existing account.')).'</p></div><span class="portal-action">'.e(tr('Continue to sign in')).' →</span></a></div>';
  echo '<p class="portal-footnote">'.e(tr('New customer?')).' <a href="'.e(url('register')).'">'.e(tr('Create an account')).'</a> · <a href="'.e(url('event_details',['event_id'=>$eventId])).'">'.e(tr('Back to event')).'</a></p>';return;
 }
 if($page==='forgot'){esRecoveryView();return;}
 if($page!=='login')throw new DomainException('Unknown sign-in page.');
 $eventId=pendingBookingEvent();
 echo '<div class="login-split compact-login es-sicc-login"><section class="login-side"><span class="es-sicc-brand-mark" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="3" stroke-linejoin="round"><path d="M24 4C26 17 31 22 44 24C31 26 26 31 24 44C22 31 17 26 4 24C17 22 22 17 24 4Z"/></svg></span><span class="visually-hidden">SICC · SABAH</span><h2>'.e(APP_NAME).'</h2><p>'.e(tr('SICC Integrated Event Management System')).'</p></section><section class="login-form-card"><div class="compact-login-inner">';
 echo '<a class="login-back" href="'.e(url($eventId?'booking_signin':'home')).'">← '.e(tr($eventId?'Back to booking portal':'Explore events')).'</a><h1>'.e(tr('Welcome')).'</h1><p class="es-sicc-login-subtitle">'.e(tr('Sign in to your account.')).'</p>';
 if($eventId)echo '<p class="small text-muted">'.e(tr('Your selected event will be reopened after sign-in.')).'</p>';
 uamPublicForm('login');echo '<div class="login-under-form">'.e(tr('New customer?')).' <a href="'.e(url('register')).'">'.e(tr('Create an account')).'</a></div></div></section></div>';
}
