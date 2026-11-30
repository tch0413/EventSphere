<?php
/** Separate sign-in interfaces (same UAM identity database; no duplicated accounts). */
declare(strict_types=1);

function loginPortals(): array {
 return [
  'customer'=>['page'=>'login_customer','title'=>'Customer','heading'=>'Customer sign in','subtitle'=>'Book SICC experiences and manage your tickets.','icon'=>'✦','login_label'=>'Email address','placeholder'=>'you@example.com','type'=>'email','help'=>'New to Tickets4You?'],
  'organiser'=>['page'=>'login_organiser','title'=>'Organiser','heading'=>'Organiser sign in','subtitle'=>'Manage the SICC events assigned to your account.','icon'=>'◈','login_label'=>'Email address','placeholder'=>'organiser@example.com','type'=>'email','help'=>'Organiser access is granted after approval.'],
  'staff'=>['page'=>'login_staff','title'=>'Staff','heading'=>'Staff sign in','subtitle'=>'View assigned shifts and access authorised event operations.','icon'=>'◇','login_label'=>'Staff ID','placeholder'=>'Your issued Staff ID','type'=>'text','help'=>'Use the Staff ID issued by an administrator.'],
  'admin'=>['page'=>'login_admin','title'=>'Administrator','heading'=>'Administrator sign in','subtitle'=>'Secure access to SICC event and platform management.','icon'=>'⌘','login_label'=>'Administrator email','placeholder'=>'admin@example.com','type'=>'email','help'=>'Restricted to authorised administrators.'],
 ];
}
function loginPortalForPage(string $page): ?string {
 foreach(loginPortals() as $role=>$data)if($data['page']===$page)return $role;
 return null;
}
function loginScreensView(string $page): void {
 if(user()){
  echo '<div class="alert alert-info">'.e(tr('You are already signed in.')).' <a href="'.e(url('dashboard')).'">'.e(tr('Go to dashboard')).'</a></div>';
  return;
 }
 if($page==='booking_signin'){
  $eventId=pendingBookingEvent();
  if(!$eventId){echo '<p><a href="'.e(url('home')).'">'.e(tr('Explore events')).'</a></p>';return;}
  $event=one("SELECT title,description FROM events WHERE id=? AND status='published' AND (visible_before_sales=1 OR sales_start<=NOW())",[$eventId]);
  must((bool)$event,'Event not open to public.');
  [$title,$description]=eventText($eventId,$event['title'],$event['description']);
  echo '<section class="portal-intro"><div class="portal-kicker">TICKETS4YOU · SICC</div><h2>'.e(tr('Sign in to continue your booking')).'</h2><p>'.e($title).'</p><p>'.e(tr('You can explore events without an account. Sign in to reserve your tickets.')).'</p></section>';
  echo '<div class="single-login-portal"><a class="portal-option" href="'.e(url('login')).'"><div class="portal-icon" aria-hidden="true">✦</div><div class="portal-card-content"><h3>'.e(tr('Tickets4You login portal')).'</h3><p>'.e(tr('Continue with your existing account.')).'</p></div><span class="portal-action">'.e(tr('Continue to sign in')).' →</span></a></div>';
  echo '<p class="portal-footnote">'.e(tr('New customer?')).' <a href="'.e(url('register')).'">'.e(tr('Create an account')).'</a> · <a href="'.e(url('event_details',['event_id'=>$eventId])).'">'.e(tr('Back to event')).'</a></p>';return;
 }
 if($page==='forgot'){
  echo '<div class="login-split"><section class="login-side"><span class="login-side-label">TICKETS4YOU · SICC</span><h2>'.e(tr('Recover your account')).'</h2><p>'.e(tr('Customer and Organiser password recovery uses your verified email address.')).'</p><div class="login-side-art" aria-hidden="true">T4Y.</div></section>';
  echo '<div class="login-form-card"><a class="login-back" href="'.e(url('login')).'">← '.e(tr('Back to sign in')).'</a><h2>'.e(tr('Forgot password?')).'</h2><p class="login-subtitle">'.e(tr('Enter your email to request a password-reset link.')).'</p>';
  startForm('forgot');
  echo '<label for="f_email" class="form-label">'.e(tr('Email address')).'</label><input required autocomplete="email" type="email" class="form-control mb-4" id="f_email" name="email" maxlength="255" placeholder="you@example.com">';
  echo '<button class="btn btn-primary login-submit" type="submit">'.e(tr('Request reset')).' <span aria-hidden="true">→</span></button></form>';
  echo '<p class="login-help">'.e(tr('Staff and administrators must use authorised administrator assistance for password recovery.')).' <a href="'.e(url('staffhelp')).'">'.e(tr('Staff assistance')).'</a></p></div></div>';
  return;
 }
 if($page!=='login')throw new DomainException('Unknown sign-in page.');
 $eventId=pendingBookingEvent();
 echo '<div class="login-split"><section class="login-side"><span class="login-side-label">TICKETS4YOU · SICC</span><div class="login-side-symbol" aria-hidden="true">✦</div><h2>'.e(tr('Welcome to Tickets4You')).'</h2><p>'.e(tr('Discover, book and manage events at Sabah International Convention Centre.')).'</p><div class="login-side-divider"></div><span class="login-side-footer">SICC · SABAH</span></section><section class="login-form-card">';
 echo '<a class="login-back" href="'.e(url($eventId?'booking_signin':'home')).'">← '.e(tr($eventId?'Back to booking portal':'Explore events')).'</a><div class="login-form-kicker">'.e(tr('SECURE ACCOUNT ACCESS')).'</div><h2>'.e(tr('Welcome back')).'</h2><p class="login-subtitle">'.e(tr('Sign in to your Tickets4You account.')).'</p>';
 if($eventId)echo '<p class="small text-muted">'.e(tr('Your selected event will be reopened after sign-in.')).'</p>';
 startForm('login');
 echo '<div class="mb-4"><label class="form-label" for="f_login">'.e(tr('Email address or Staff ID')).'</label><input required class="form-control" name="login" id="f_login" type="text" autocomplete="username" maxlength="255" placeholder="'.e(tr('Enter your email or Staff ID')).'"></div>';
 echo '<div class="login-password-row"><label class="form-label" for="f_password">'.e(tr('Password')).'</label><a class="login-forgot-link" href="'.e(url('forgot')).'">'.e(tr('Forgot password?')).'</a></div><div class="mb-4"><input required class="form-control" type="password" name="password" id="f_password" autocomplete="current-password" maxlength="256" placeholder="'.e(tr('Enter your password')).'"></div>';
 echo '<button type="submit" class="btn btn-primary login-submit">'.e(tr('Sign in')).' →</button></form><div class="login-under-form">'.e(tr('New customer?')).' <a href="'.e(url('register')).'">'.e(tr('Create an account')).'</a></div><div class="login-security-hint">'.e(tr('Your access is limited to your authorised role.')).'</div></section></div>';
}
