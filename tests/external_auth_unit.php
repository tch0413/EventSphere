<?php
declare(strict_types=1);
require_once __DIR__.'/../app/core.php';
require_once __DIR__.'/../app/external_auth.php';
function ck(bool $ok,string $label):void{if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";}
function denied(callable $f,string $label):void{try{$f();}catch(DomainException){ck(true,$label);return;}throw new RuntimeException('FAIL '.$label);}
$now=1700000000;$key=openssl_pkey_new(['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048]);$details=openssl_pkey_get_details($key);
$jwks=['keys'=>[['kid'=>'test','kty'=>'RSA','alg'=>'RS256','n'=>externalAuthB64($details['rsa']['n']),'e'=>externalAuthB64($details['rsa']['e'])]]];
$p=['issuer'=>'https://accounts.google.com','client_id'=>'test-client'];$claims=['iss'=>$p['issuer'],'aud'=>$p['client_id'],'sub'=>'unique-test-subject','nonce'=>'nonce','iat'=>$now-1,'exp'=>$now+600];
function makeJwt(array $claims,$key,array $head=['alg'=>'RS256','kid'=>'test']):string{$body=externalAuthB64(json_encode($head)).'.'.externalAuthB64(json_encode($claims));openssl_sign($body,$sig,$key,OPENSSL_ALGO_SHA256);return $body.'.'.externalAuthB64($sig);}
$jwt=makeJwt($claims,$key);ck(externalAuthVerify($jwt,$p,'nonce',$jwks,$now)===$claims,'Valid RSA signature and OIDC claims');
foreach(['iss'=>'https://evil.example','aud'=>'wrong','nonce'=>'wrong','exp'=>$now,'iat'=>$now+1000,'nbf'=>$now+1000,'sub'=>''] as $field=>$value)denied(fn()=>externalAuthVerify(makeJwt(array_replace($claims,[$field=>$value]),$key),$p,'nonce',$jwks,$now),'Reject invalid '.$field);
denied(fn()=>externalAuthVerify(makeJwt($claims,$key,['alg'=>'none','kid'=>'test']),$p,'nonce',$jwks,$now),'Reject unexpected algorithm');
denied(fn()=>externalAuthVerify(makeJwt($claims,$key,['alg'=>'RS256','kid'=>'unknown']),$p,'nonce',$jwks,$now),'Reject unknown signing key');
[$h,$b,$s]=explode('.',$jwt);$b=externalAuthB64(json_encode(array_replace($claims,['sub'=>'tampered'])));denied(fn()=>externalAuthVerify($h.'.'.$b.'.'.$s,$p,'nonce',$jwks,$now),'Reject tampered signature');
denied(fn()=>externalAuthVerify(makeJwt(array_replace($claims,['aud'=>['test-client','other']]),$key),$p,'nonce',$jwks,$now),'Reject ambiguous audience without azp');
ck(externalAuthIdentity($p,$claims)!==externalAuthIdentity($p,array_replace($claims,['sub'=>'other'])),'Different subjects have distinct identity hashes');
ck(externalAuthIdentity($p,$claims)!==externalAuthIdentity(array_replace($p,['client_id'=>'other-client']),$claims),'Identity bound to client ID');
ck(externalAuthIdentity($p,$claims)===externalAuthIdentity($p,array_replace($claims,['email'=>'new@example.test'])),'Identity does not rely on email');
ck(externalAuthPublicRoles(['customer'])&&externalAuthPublicRoles(['organiser'])&&externalAuthPublicRoles(['customer','organiser']),'Public workspaces permitted');
foreach([[],['staff'],['admin'],['customer','admin'],['organiser','staff']] as $roles)ck(!externalAuthPublicRoles($roles),'Privileged or missing roles denied');
$_SESSION=['external_auth_flow'=>['state'=>'one-time','expires'=>$now+60]];ck(externalAuthTakeState('one-time',$now)['state']==='one-time','Consume session-bound state');denied(fn()=>externalAuthTakeState('one-time',$now),'Reject replay');
$_SESSION=['external_auth_flow'=>['state'=>'one-time','expires'=>$now+60]];denied(fn()=>externalAuthTakeState('wrong',$now),'Reject state mismatch');
$_SESSION=['external_auth_flow'=>['state'=>'one-time','expires'=>$now-1]];denied(fn()=>externalAuthTakeState('one-time',$now),'Reject expired state');
$flow=['provider'=>'google','state'=>'state','nonce'=>'nonce','verifier'=>'verifier'];$url=externalAuthURL(['client_id'=>'c','redirect_uri'=>'http://localhost/T4Y/oauth-callback.php','auth'=>'https://accounts.google.com/o/oauth2/v2/auth','pkce'=>true],$flow);parse_str(parse_url($url,PHP_URL_QUERY),$params);ck($params['code_challenge_method']==='S256'&&$params['code_challenge']===externalAuthB64(hash('sha256','verifier',true))&&$params['scope']==='openid email profile','Google login PKCE and profile scope');
$flow['mode']='link';$url=externalAuthURL(['client_id'=>'c','redirect_uri'=>'http://localhost/T4Y/oauth-callback.php','auth'=>'https://accounts.google.com/o/oauth2/v2/auth','pkce'=>true],$flow);parse_str(parse_url($url,PHP_URL_QUERY),$params);ck($params['scope']==='openid','Google linking keeps minimal scope');
$flow['provider']='microsoft';$flow['mode']='login';$url=externalAuthURL(['client_id'=>'c','redirect_uri'=>'http://localhost/T4Y/oauth-callback.php','auth'=>'https://login.microsoftonline.com/consumers/oauth2/v2.0/authorize','pkce'=>true],$flow);parse_str(parse_url($url,PHP_URL_QUERY),$params);ck($params['scope']==='openid','Microsoft keeps minimal scope');
$flow['provider']='apple';$url=externalAuthURL(['client_id'=>'c','redirect_uri'=>'https://example.test/oauth-callback.php','auth'=>'https://appleid.apple.com/auth/authorize','pkce'=>false],$flow);parse_str(parse_url($url,PHP_URL_QUERY),$params);ck($params['response_type']==='code'&&$params['response_mode']==='query'&&!isset($params['scope']),'Apple code-only GET callback');
$_SESSION=['pending_external_auth'=>['provider'=>'google','identity'=>'hash']];authClearPendingLogin();ck(!isset($_SESSION['pending_external_auth']),'Pending provider marker cleared with other login challenges');

$profile=['email'=>'NEW@gmail.com','email_verified'=>true,'name'=>'New Customer'];
ck(externalAuthGoogleProfile($profile)===['email'=>'new@gmail.com','name'=>'New Customer'],'Google profile normalized');
ck(externalAuthGoogleProfile(['email'=>'person@school.example','email_verified'=>true,'hd'=>'school.example'])===['email'=>'person@school.example','name'=>'Google user'],'Hosted account accepted; missing name handled');
foreach([['email_verified'=>false],['email_verified'=>'false'],['email'=>'x@example.com'],['email'=>'x@example.com','hd'=>'other.example'],['email'=>'invalid']] as $bad)denied(fn()=>externalAuthGoogleProfile(array_replace($profile,$bad)),'Reject non-authoritative or invalid email');
ck(externalAuthGoogleProfile(array_replace($profile,['name'=>'<script>bad</script>']))['name']==='Google user','Reject unsafe display name');
