<?php
declare(strict_types=1);
/** Server-side OIDC code flow. No provider access/refresh tokens are persisted. */
function externalAuthProviders(): array {
 $tenant=cfg('OIDC_MICROSOFT_TENANT','consumers');
 $tid=$tenant==='consumers'?'9188040d-6c67-4c5b-b112-36a304b66dad':strtolower($tenant);
 $validTenant=$tenant==='consumers'||(bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D',$tid);
 $ms='https://login.microsoftonline.com/'.($validTenant?$tid:'invalid');
 $msEndpoint=$tenant==='consumers'?'https://login.microsoftonline.com/consumers':$ms;
 return [
  'google'=>['name'=>'Google','auth'=>'https://accounts.google.com/o/oauth2/v2/auth','token'=>'https://oauth2.googleapis.com/token','jwks'=>'https://www.googleapis.com/oauth2/v3/certs','issuer'=>'https://accounts.google.com','pkce'=>true,'valid'=>true],
  'microsoft'=>['name'=>'Microsoft','auth'=>$msEndpoint.'/oauth2/v2.0/authorize','token'=>$msEndpoint.'/oauth2/v2.0/token','jwks'=>$msEndpoint.'/discovery/v2.0/keys','issuer'=>$ms.'/v2.0','pkce'=>true,'valid'=>$validTenant],
  'apple'=>['name'=>'Apple','auth'=>'https://appleid.apple.com/auth/authorize','token'=>'https://appleid.apple.com/auth/token','jwks'=>'https://appleid.apple.com/auth/keys','issuer'=>'https://appleid.apple.com','pkce'=>false,'valid'=>true],
 ];
}
function externalAuthConfig(string $provider): ?array {
 $p=externalAuthProviders()[$provider]??null;if(!$p||!$p['valid'])return null;
 $prefix='OIDC_'.strtoupper($provider).'_';$p['client_id']=cfg($prefix.'CLIENT_ID');$p['client_secret']=cfg($prefix.'CLIENT_SECRET');$p['redirect_uri']=cfg('OIDC_CALLBACK_URL');
 $parts=parse_url($p['redirect_uri']);$local=is_array($parts)&&in_array($parts['host']??'',['localhost','127.0.0.1'],true);
 if(!$p['client_id']||!$p['client_secret']||!is_array($parts)||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||!str_ends_with($parts['path']??'','/oauth-callback.php')||empty($parts['host']))return null;
 if(($parts['scheme']??'')!=='https'&&!(($parts['scheme']??'')==='http'&&$local&&$provider!=='apple'))return null;
 if($provider==='apple'&&$local)return null;
 return $p;
}
function externalAuthReady(): bool {
 static $ready=null;if($ready!==null)return $ready;
 try{return $ready=(bool)scalar("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='external_login_identities'");}catch(Throwable){return $ready=false;}
}
function externalAuthPublicRoles(array $roles): bool {return (bool)array_intersect($roles,['customer','organiser'])&&!array_diff($roles,['customer','organiser']);}
function externalAuthRoles(int $id): array {return array_column(all('SELECT role FROM user_roles WHERE user_id=?',[$id]),'role');}
function externalAuthB64(string $raw): string {return rtrim(strtr(base64_encode($raw),'+/','-_'),'=');}
function externalAuthDecode(string $s): string {
 if($s===''||!preg_match('/^[A-Za-z0-9_-]+$/D',$s)||strlen($s)%4===1)throw new DomainException('Invalid provider response.');
 $raw=base64_decode(strtr($s,'-_','+/'),true);if($raw===false||externalAuthB64($raw)!==$s)throw new DomainException('Invalid provider response.');return $raw;
}
function externalAuthDer(int $tag,string $data): string {
 $len=strlen($data);$bytes='';for($n=$len;$n>0;$n>>=8)$bytes=chr($n&255).$bytes;
 return chr($tag).($len<128?chr($len):chr(128+strlen($bytes)).$bytes).$data;
}
function externalAuthRsaPem(array $key): string {
 $n=externalAuthDecode((string)($key['n']??''));$exp=externalAuthDecode((string)($key['e']??''));
 must(strlen($n)>=256&&strlen($n)<=1024&&strlen($exp)<=8,'Invalid provider key.');
 $integer=static function(string $v):string{$v=ltrim($v,"\0");if($v==='')$v="\0";if(ord($v[0])>=128)$v="\0".$v;return externalAuthDer(2,$v);};
 $rsa=externalAuthDer(48,$integer($n).$integer($exp));
 $spki=externalAuthDer(48,hex2bin('300d06092a864886f70d0101010500').externalAuthDer(3,"\0".$rsa));
 return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki),64,"\n")."-----END PUBLIC KEY-----\n";
}
function externalAuthJson(string $raw): array {$v=json_decode($raw,true,32,JSON_THROW_ON_ERROR);must(is_array($v),'Invalid provider response.');return $v;}
/** Fixed HTTPS endpoints only; no redirects, no tokens or response bodies in logs. */
function externalAuthHttp(string $url,?array $fields=null): array {
 must(function_exists('curl_init'),'External sign-in is unavailable.');$ch=curl_init($url);$body='';
 $opts=[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_TIMEOUT=>15,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>['Accept: application/json'],CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk)use(&$body):int{if(strlen($body)+strlen($chunk)>262144)return 0;$body.=$chunk;return strlen($chunk);}];
 if($fields!==null){$opts[CURLOPT_POST]=true;$opts[CURLOPT_POSTFIELDS]=http_build_query($fields,'','&',PHP_QUERY_RFC3986);$opts[CURLOPT_HTTPHEADER][]='Content-Type: application/x-www-form-urlencoded';}
 curl_setopt_array($ch,$opts);$ok=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
 must($ok!==false&&$status===200,'External sign-in is unavailable.');return externalAuthJson($body);
}
/** Validate signature before using any claim; only pinned provider issuer and client ID are accepted. */
function externalAuthVerify(string $jwt,array $p,string $nonce,array $keys,?int $now=null): array {
 $now??=time();must(strlen($jwt)<=32768,'Invalid provider response.');$parts=explode('.',$jwt);must(count($parts)===3,'Invalid provider response.');
 [$h,$b,$s]=$parts;$header=externalAuthJson(externalAuthDecode($h));$claims=externalAuthJson(externalAuthDecode($b));
 must(($header['alg']??null)==='RS256'&&is_string($header['kid']??null)&&!isset($header['crit']),'Invalid provider response.');
 $sig=externalAuthDecode($s);$valid=false;
 foreach($keys['keys']??[] as $key){if(!is_array($key)||($key['kid']??null)!==$header['kid']||($key['kty']??null)!=='RSA'||($key['use']??'sig')!=='sig'||($key['alg']??'RS256')!=='RS256')continue;
  if(isset($key['issuer'])&&str_replace('{tenantid}',basename(dirname($p['issuer'])),(string)$key['issuer'])!==$p['issuer'])continue;
  if(openssl_verify($h.'.'.$b,$sig,externalAuthRsaPem($key),OPENSSL_ALGO_SHA256)===1){$valid=true;break;}
 }
 must($valid,'Invalid provider signature.');
 $iss=$claims['iss']??null;$issuerOK=$iss===$p['issuer']||($p['issuer']==='https://accounts.google.com'&&$iss==='accounts.google.com');
 $aud=$claims['aud']??null;$audOK=$aud===$p['client_id']||(is_array($aud)&&in_array($p['client_id'],$aud,true)&&(count($aud)===1||($claims['azp']??null)===$p['client_id']));
 must($issuerOK&&$audOK&&(!isset($claims['azp'])||$claims['azp']===$p['client_id']),'Invalid provider identity.');
 must(is_int($claims['exp']??null)&&$claims['exp']>$now&&is_int($claims['iat']??null)&&$claims['iat']<=$now+60&&(!isset($claims['nbf'])||(is_int($claims['nbf'])&&$claims['nbf']<=$now+60)),'Expired provider response.');
 must(is_string($claims['nonce']??null)&&hash_equals($nonce,$claims['nonce']),'Invalid provider nonce.');
 must(is_string($claims['sub']??null)&&$claims['sub']!==''&&strlen($claims['sub'])<=255,'Invalid provider identity.');
 return $claims;
}
function externalAuthIdentity(array $p,array $claims): string {return hash('sha256',json_encode([$p['issuer'],$p['client_id'],$claims['sub']],JSON_THROW_ON_ERROR));}
function externalAuthTakeState(mixed $state,?int $now=null): array {
 $flow=$_SESSION['external_auth_flow']??null;unset($_SESSION['external_auth_flow']);$now??=time();
 must(is_array($flow)&&is_string($state)&&is_string($flow['state']??null)&&hash_equals($flow['state'],$state)&&($flow['expires']??0)>$now,'External sign-in expired.');return $flow;
}
function externalAuthURL(array $p,array $flow): string {
 $params=['client_id'=>$p['client_id'],'redirect_uri'=>$p['redirect_uri'],'response_type'=>'code','response_mode'=>'query','state'=>$flow['state'],'nonce'=>$flow['nonce']];
 // Apple code-only + no requested personal-data scope permits a top-level GET callback (Lax session cookie).
 if($p['pkce']){$params['scope']=$flow['provider']==='google'&&($flow['mode']??'login')==='login'?'openid email profile':'openid';$params['code_challenge']=externalAuthB64(hash('sha256',$flow['verifier'],true));$params['code_challenge_method']='S256';}
 if($flow['provider']!=='apple')$params['prompt']='select_account';
 if($flow['provider']==='google')unset($params['response_mode']);
 return $p['auth'].'?'.http_build_query($params,'','&',PHP_QUERY_RFC3986);
}
function externalAuthPassword(array $u): void {
 $pw=$_POST['current_password']??null;$id=(int)$u['id'];authAccountThrottleCheck($id);
 if(!is_string($pw)||strlen($pw)>256||!password_verify($pw,$u['password_hash'])){authAccountThrottleFailure($id);throw new DomainException('Incorrect current password.');}
 authAccountThrottleSuccess($id);
}
function externalAuthStart(): never {
 $u=user();$mode=$u?'link':'login';$provider=$_POST['provider']??'';$action=$_POST['action']??'';
 try{
  verifyCsrf();loginSourceBudget('external-auth-v1');must(is_string($provider)&&isset(externalAuthProviders()[$provider])&&externalAuthReady(),'External sign-in is unavailable.');
  if($u){must(externalAuthPublicRoles(workspaceAssignedRoles($u))&&empty($u['force_password_change']),'External sign-in is for Customer and Organiser accounts.');externalAuthPassword($u);}
  if($action==='external_unlink'){
   must((bool)$u,'Please sign in first.');tx(function()use($u,$provider){$id=(int)$u['id'];authLockAccount($id,$u);q('DELETE FROM external_login_identities WHERE user_id=? AND provider=?',[$id,$provider]);audit('external_unlink','users',$id,$provider);});message('Sign-in method disconnected.');go('account',['tab'=>'security']);
  }
  must($action===($u?'external_link':'external_login'),'Invalid sign-in request.');$p=externalAuthConfig($provider);must($p!==null&&function_exists('curl_init')&&function_exists('openssl_verify'),'External sign-in is unavailable.');
  if(!$u)authClearPendingLogin();
  $flow=['provider'=>$provider,'mode'=>$mode,'state'=>externalAuthB64(random_bytes(32)),'nonce'=>externalAuthB64(random_bytes(32)),'verifier'=>externalAuthB64(random_bytes(48)),'expires'=>time()+600];
  if($u){$flow['uid']=(int)$u['id'];$flow['fingerprint']=authCredentialFingerprint($u);$flow['session']=hash('sha256',(string)$_SESSION['login_key']);}
  $_SESSION['external_auth_flow']=$flow;header('Location: '.externalAuthURL($p,$flow),true,303);exit;
 }catch(Throwable $error){unset($_SESSION['external_auth_flow']);message($error instanceof LoginThrottled?'Please wait before trying again.':($error instanceof DomainException?$error->getMessage():'External sign-in is unavailable.'),'warning');go($u?'account':'login',$u?['tab'=>'security']:[]);}
}
/** Called only after externalAuthVerify succeeds for a Google login callback. */
function externalAuthGoogleProfile(array $claims): array {
 $email=$claims['email']??null;
 must(is_string($email)&&strlen($email)<=255&&filter_var($email,FILTER_VALIDATE_EMAIL)!==false&&($claims['email_verified']??null)===true,'Use a verified Google email or register normally first.');
 $email=strtolower($email);$domain=substr(strrchr($email,'@'),1);$hd=$claims['hd']??null;
 // Google is authoritative for Gmail and hosted Workspace email. A verified
 // third-party address alone is not sufficient for our email recovery system.
 must($domain==='gmail.com'||(is_string($hd)&&$hd!==''&&strtolower($hd)===$domain),'Use a verified Google email or register normally first.');
 $name=$claims['name']??'';
 if(!is_string($name)||strlen($name)>640||!preg_match('//u',$name)||preg_match('/[\x00-\x1f\x7f<>]/',$name))$name='';
 $name=trim($name);
 if($name===''||strlen($name)>160)$name='Google user';
 return ['email'=>$email,'name'=>$name];
}
function externalAuthFindIdentity(string $provider,string $identity): ?array {
 return one('SELECT u.* FROM users u JOIN external_login_identities x ON x.user_id=u.id WHERE x.provider=? AND x.identity_hash=?',[$provider,$identity]);
}
/** A new identity, Customer role, account code and link are created atomically.
 * Never grant access to an existing account based on its email address. */
function externalAuthGoogleRegister(string $identity,array $claims): array {
 $profile=externalAuthGoogleProfile($claims);
 // A high-entropy, discarded password satisfies the existing NOT NULL schema.
 // Users can set their own password through the existing email OTP recovery.
 $hash=securityPasswordHash(bin2hex(random_bytes(32)));
 return tx(function()use($identity,$profile,$hash){
  $linked=externalAuthFindIdentity('google',$identity);if($linked)return $linked;
  must(!one('SELECT id FROM users WHERE email=?',[$profile['email']]),'Connect this sign-in method in My Account first.');
  q("INSERT INTO users(full_name,email,phone,password_hash,verified_at) VALUES(?,?,'',?,NOW())",[$profile['name'],$profile['email'],$hash]);
  $id=(int)db()->lastInsertId();
  q("INSERT INTO user_roles(user_id,role) VALUES(?,'customer')",[$id]);roleCodeEnsure($id,'customer');
  q("INSERT INTO external_login_identities(user_id,provider,identity_hash) VALUES(?,'google',?)",[$id,$identity]);
  audit('external_register','users',$id,'google');
  $row=one('SELECT * FROM users WHERE id=?',[$id]);must((bool)$row,'External sign-in is unavailable.');return $row;
 });
}
/** Checked again under the account lock at passwordless login completion, including MFA completion. */
function externalAuthAssertPending(int $id,array $pending): void {
 must(externalAuthPublicRoles(externalAuthRoles($id))&&is_string($pending['provider']??null)&&is_string($pending['identity']??null)&& (bool)scalar('SELECT COUNT(*) FROM external_login_identities WHERE user_id=? AND provider=? AND identity_hash=?',[$id,$pending['provider'],$pending['identity']]),'External sign-in is no longer available.');
}
function externalAuthCallback(): never {
 $flow=null;
 try{
  must(($_SERVER['REQUEST_METHOD']??'')==='GET','Invalid sign-in request.');$flow=externalAuthTakeState($_GET['state']??null);$provider=$flow['provider'];$p=externalAuthConfig($provider);must($p!==null&&externalAuthReady(),'External sign-in is unavailable.');
  must(!isset($_GET['error']),'Sign-in cancelled.');$code=$_GET['code']??null;must(is_string($code)&&$code!==''&&strlen($code)<=4096,'Invalid provider response.');
  $u=user();must($flow['mode']==='link'?(bool)$u:!$u,'Sign-in session changed.');
  if($u)must((int)$u['id']===$flow['uid']&&hash_equals($flow['fingerprint'],authCredentialFingerprint($u))&&hash_equals($flow['session'],hash('sha256',(string)$_SESSION['login_key'])),'Sign-in session changed.');
  $fields=['grant_type'=>'authorization_code','code'=>$code,'client_id'=>$p['client_id'],'client_secret'=>$p['client_secret'],'redirect_uri'=>$p['redirect_uri']];if($p['pkce'])$fields['code_verifier']=$flow['verifier'];
  $tokens=externalAuthHttp($p['token'],$fields);must(is_string($tokens['id_token']??null),'Invalid provider response.');
  $claims=externalAuthVerify($tokens['id_token'],$p,$flow['nonce'],externalAuthHttp($p['jwks']));$identity=externalAuthIdentity($p,$claims);unset($tokens);
  if($u){
   tx(function()use($u,$provider,$identity){$id=(int)$u['id'];$locked=authLockAccount($id,$u);must(externalAuthPublicRoles(externalAuthRoles($id))&&empty($locked['force_password_change'])&&hash_equals((string)$locked['current_session_hash'],hash('sha256',(string)$_SESSION['login_key'])),'Sign-in session changed.');
    $existing=one('SELECT identity_hash FROM external_login_identities WHERE user_id=? AND provider=? FOR UPDATE',[$id,$provider]);
    if($existing){must(hash_equals($existing['identity_hash'],$identity),'Disconnect your existing sign-in method first.');return;}
    q('INSERT INTO external_login_identities(user_id,provider,identity_hash) VALUES(?,?,?)',[$id,$provider,$identity]);audit('external_link','users',$id,$provider);
   });message('Sign-in method connected.');go('account',['tab'=>'security']);
  }
  $row=externalAuthFindIdentity($provider,$identity);
  if(!$row&&$provider==='google')$row=externalAuthGoogleRegister($identity,$claims);
  unset($claims);
  must((bool)$row&&$row['status']==='active','Connect this sign-in method in My Account first.');$id=(int)$row['id'];$roles=externalAuthRoles($id);must(externalAuthPublicRoles($roles),'External sign-in is for Customer and Organiser accounts.');
  $role=unifiedLoginRole($roles,false,pendingBookingEvent()!==null);must($role!==null,'External sign-in is unavailable.');authAccountThrottleCheck($id);authClearPendingLogin();
  $_SESSION['pending_external_auth']=['provider'=>$provider,'identity'=>$identity];
  if(one("SELECT id FROM mfa_factors WHERE user_id=? AND status='active'",[$id])){
   if(session_status()===PHP_SESSION_ACTIVE)session_regenerate_id(true);$_SESSION['pending_uid']=$id;$_SESSION['pending_mfa']=time()+300;$_SESSION['pending_auth_fingerprint']=authCredentialFingerprint($row);$_SESSION['pending_login_portal']=$role;$_SESSION['mfa_attempts']=0;mfaBeginChallenge($id);go('mfa');
  }
  completeLogin($row);$_SESSION['login_portal']=$role;message('Login successful.');afterUnifiedLogin();
 }catch(Throwable $error){
  if(!$flow||($flow['mode']??null)!=='link')authClearPendingLogin();
  $msg=$error instanceof DomainException&&in_array($error->getMessage(),['Connect this sign-in method in My Account first.','Use a verified Google email or register normally first.','Sign-in cancelled.','Disconnect your existing sign-in method first.','External sign-in expired.'],true)?$error->getMessage():'External sign-in failed. Please try again.';
  message($msg,'warning');$link=($flow['mode']??null)==='link'&&user();go($link?'account':'login',$link?['tab'=>'security']:[]);
 }
}
/** Provider brand marks are local SVGs: no third-party tracking or browser SDK. */
function externalAuthIcon(string $provider): string {
 $paths=match($provider){
  'google'=>'<path fill="#4285F4" d="M21.6 12.23c0-.71-.06-1.4-.18-2.07H12v3.92h5.38a4.6 4.6 0 0 1-2 3.02v2.51h3.24c1.9-1.75 2.98-4.32 2.98-7.38z"/><path fill="#34A853" d="M12 22c2.7 0 4.96-.9 6.62-2.39l-3.24-2.51c-.9.6-2.04.96-3.38.96-2.6 0-4.8-1.76-5.6-4.12H3.06v2.59A10 10 0 0 0 12 22z"/><path fill="#FBBC05" d="M6.4 13.94a6 6 0 0 1 0-3.88V7.47H3.06a10 10 0 0 0 0 9.06z"/><path fill="#EA4335" d="M12 5.94c1.47 0 2.79.5 3.83 1.5l2.87-2.87A9.6 9.6 0 0 0 12 2a10 10 0 0 0-8.94 5.47l3.34 2.59C7.2 7.7 9.4 5.94 12 5.94z"/>',
  'microsoft'=>'<path fill="#f25022" d="M2 2h9v9H2z"/><path fill="#7fba00" d="M13 2h9v9h-9z"/><path fill="#00a4ef" d="M2 13h9v9H2z"/><path fill="#ffb900" d="M13 13h9v9h-9z"/>',
  'apple'=>'<path fill="#151515" d="M17.3 12.6c0-2 1.1-3.3 2.6-4.2-1-1.5-2.5-2.3-4.2-2.4-1.7-.2-3.1 1-4 1-.9 0-2.3-1-3.7-1-1.9.1-3.7 1.1-4.7 2.8-2 3.4-.5 8.3 1.5 10.9 1 1.3 2 2.5 3.4 2.4 1.4 0 1.9-.9 3.7-.9 1.7 0 2.2.9 3.7.9 1.5-.1 2.4-1.3 3.3-2.6.7-.9 1.3-2 1.7-3.1-1.9-.8-3.3-2.5-3.3-4.8zM14.6 4.4c.8-1 1.3-2.3 1.2-3.6-1.2.1-2.5.8-3.4 1.8-.8.9-1.4 2.2-1.2 3.5 1.3.1 2.5-.6 3.4-1.7z"/>',default=>''};
 return '<svg aria-hidden="true" focusable="false" width="23" height="23" viewBox="0 0 24 24">'.$paths.'</svg>';
}
function externalAuthLoginView(): void {
 $ready=externalAuthReady()&&function_exists('curl_init')&&function_exists('openssl_verify');$disabled=false;
 echo '<section class="es-external-login" aria-label="'.e(tr('Other sign-in methods')).'"><div class="es-external-divider"><span>'.e(tr('Or sign in with')).'</span></div><div class="es-external-grid">';
 foreach(externalAuthProviders() as $key=>$p){$enabled=$ready&&externalAuthConfig($key)!==null;$disabled=$disabled||!$enabled;
  echo '<form method="post" action="'.e(url('external_auth')).'">'.csrfInput().'<input type="hidden" name="action" value="external_login"><input type="hidden" name="provider" value="'.e($key).'"><button type="submit" class="es-external-button" aria-label="'.e(tr('Sign in with').' '.$p['name']).'"'.($enabled?'':' disabled').'>'.externalAuthIcon($key).'<span>'.e($p['name']).'</span></button></form>';
 }
 echo '</div><p class="es-external-note">'.e(tr('New Google users join as Customers. Other sign-in methods require a connected account.')).'</p>';if($disabled)echo '<p class="es-external-note">'.e(tr('Some sign-in methods are not available yet.')).'</p>';echo '</section>';
}
function externalAuthAccountView(array $u): void {
 if(!externalAuthPublicRoles(workspaceAssignedRoles($u)))return;
 panel('Connected sign-in methods');echo '<p>'.e(tr('Connect a provider to sign in without your EventSphere password.')).'</p>';
 echo '<p class="text-muted small">'.e(tr('If you joined with Google and have no EventSphere password, sign out and use Forgot password to set one before changing security settings.')).'</p>';
 if(!externalAuthReady()){echo '<p>'.e(tr('Some sign-in methods are not available yet.')).'</p>';endPanel();return;}
 $linked=array_column(all('SELECT provider FROM external_login_identities WHERE user_id=?',[$u['id']]),'provider');
 foreach(externalAuthProviders() as $key=>$p){$connected=in_array($key,$linked,true);$enabled=$connected||(externalAuthConfig($key)!==null&&function_exists('curl_init')&&function_exists('openssl_verify'));
  echo '<form class="es-external-link-form" method="post" action="'.e(url('external_auth')).'">'.csrfInput().'<input type="hidden" name="action" value="'.($connected?'external_unlink':'external_link').'"><input type="hidden" name="provider" value="'.e($key).'"><div class="es-external-provider-title">'.externalAuthIcon($key).'<strong>'.e($p['name']).'</strong><span class="text-muted">'.e(tr($connected?'Connected':'Not connected')).'</span></div>';
  if($enabled){$id='external-password-'.$key;echo '<label for="'.$id.'" class="form-label">'.e(tr('Current password')).'</label><input class="form-control" id="'.$id.'" type="password" name="current_password" autocomplete="current-password" maxlength="256" required><button class="btn btn-outline-primary" type="submit">'.e(tr($connected?'Disconnect':'Connect')).'</button>';}
  else echo '<p class="text-muted small">'.e(tr('Not available yet')).'</p>';echo '</form>';
 }
 endPanel();
}
