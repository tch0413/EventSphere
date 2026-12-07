<?php
/** Separate sign-in interfaces (same UAM identity database; no duplicated accounts). */
declare(strict_types=1);
require_once __DIR__.'/uam_forms.php';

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
 if($page==='forgot'){
  echo '<div class="login-split"><section class="login-side"><span class="login-side-label">'.e(APP_NAME).' · SICC</span><h2>'.e(tr('Recover your account')).'</h2><p>'.e(tr('Customer and Organiser password recovery uses your verified email address.')).'</p><div class="login-side-art" aria-hidden="true">'.e(APP_NAME).'</div></section>';
  echo '<div class="login-form-card"><a class="login-back" href="'.e(url('login')).'">← '.e(tr('Back to sign in')).'</a><h2>'.e(tr('Forgot password?')).'</h2><p class="login-subtitle">'.e(tr('Enter your email to request a password-reset link.')).'</p>';
  uamPublicForm('forgot');echo '</div></div>';
  return;
 }
 if($page!=='login')throw new DomainException('Unknown sign-in page.');
 $eventId=pendingBookingEvent();
 echo '<div class="login-split compact-login"><section class="login-side"><span class="login-side-label">SICC · SABAH</span><div class="es-glass-art" aria-hidden="true"><span class="es-glass-orbit"></span><span class="es-glass-orb"></span><span class="es-glass-plinth"></span></div><h2>'.e(tr('Welcome to {app}')).'</h2><p>'.e(APP_CLIENT_NAME).'</p></section><section class="login-form-card"><div class="compact-login-inner">';
 echo '<a class="login-back" href="'.e(url($eventId?'booking_signin':'home')).'">← '.e(tr($eventId?'Back to booking portal':'Explore events')).'</a><h1>'.e(tr('Sign in')).'</h1>';
 if($eventId)echo '<p class="small text-muted">'.e(tr('Your selected event will be reopened after sign-in.')).'</p>';
 uamPublicForm('login');echo '<div class="login-under-form">'.e(tr('New customer?')).' <a href="'.e(url('register')).'">'.e(tr('Create an account')).'</a></div></div></section></div>';
}
