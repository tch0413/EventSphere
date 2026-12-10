<?php
declare(strict_types=1);
/** Persistent identifier/account throttling; no plaintext identifiers stored. */
const T4Y_LOGIN_WINDOW_SECONDS = 900;
const T4Y_LOGIN_MAX_FAILURES = 3;
const T4Y_LOGIN_MAX_LOCK_SECONDS = 900;
const T4Y_LOGIN_DECAY_SECONDS = 86400;
const T4Y_LOGIN_IP_LIMIT = 60;
final class LoginThrottled extends DomainException {
    public function __construct(public readonly int $seconds) {
        parent::__construct('Too many sign-in attempts. Try again in '.$seconds.' seconds.');
    }
}
function loginThrottleKey(string $login, string $portal): string {
    return hash_hmac('sha256', $portal . "\0" . strtolower(trim($login)), secret());
}
function loginThrottleRemaining(?array $row, int $now): int {
    $until = strtotime((string)($row['blocked_until'] ?? ''));
    return $until === false ? 0 : max(0, $until - $now);
}
/** Pure transition; attempts during a lock never extend it. */
function loginThrottleNext(array $row, int $now): array {
    if (loginThrottleRemaining($row, $now)>0) return $row;
    $start = strtotime((string)$row['window_started_at']);
    $prior = strtotime((string)($row['blocked_until']??''));
    $reset = $start===false || ($prior===false && $now-$start>=T4Y_LOGIN_WINDOW_SECONDS)
        || ($prior!==false && $now-$prior>=T4Y_LOGIN_DECAY_SECONDS);
    $failures = $reset ? 1 : min(31, (int)$row['failures']+1);
    $seconds = $failures>=3 ? min(T4Y_LOGIN_MAX_LOCK_SECONDS,60+30*($failures-3)) : 0;
    return ['failures'=>$failures,'window_started_at'=>$reset?date('Y-m-d H:i:s',$now):$row['window_started_at'],
        'blocked_until'=>$seconds?date('Y-m-d H:i:s',$now+$seconds):null];
}
function loginThrottleCheck(string $login, string $portal): void {
    $row=one('SELECT blocked_until FROM auth_login_attempts WHERE subject_key=?',[loginThrottleKey($login,$portal)]);
    $seconds=loginThrottleRemaining($row,time());
    if($seconds>0)throw new LoginThrottled($seconds);
}
function loginThrottleFailure(string $login, string $portal): int {
    $key=loginThrottleKey($login,$portal);
    q('INSERT IGNORE INTO auth_login_attempts(subject_key,failures,window_started_at) VALUES(?,0,NOW())',[$key]);
    return tx(static function()use($key):int{
        $row=one('SELECT failures,window_started_at,blocked_until FROM auth_login_attempts WHERE subject_key=? FOR UPDATE',[$key]);
        if(!$row)throw new RuntimeException('Login throttle record unavailable.');
        $now=time();$next=loginThrottleNext($row,$now);
        if($next!==$row)q('UPDATE auth_login_attempts SET failures=?,window_started_at=?,blocked_until=? WHERE subject_key=?',[$next['failures'],$next['window_started_at'],$next['blocked_until'],$key]);
        return loginThrottleRemaining($next,$now);
    });
}
function loginThrottleSuccess(string $login,string $portal):void {
    q('DELETE FROM auth_login_attempts WHERE subject_key=?',[loginThrottleKey($login,$portal)]);
}
/** Source budget counts all submissions; do not trust X-Forwarded-For from clients. */
function loginSourceBudget(string $namespace='source-budget-v1'):void {
    $ip=$_SERVER['REMOTE_ADDR']??'';
    if(!is_string($ip)||!filter_var($ip,FILTER_VALIDATE_IP)){if(PHP_SAPI==='cli')return;throw new RuntimeException('Login source address unavailable.');}
    $key=loginThrottleKey($ip,$namespace);
    q('INSERT IGNORE INTO auth_login_attempts(subject_key,failures,window_started_at) VALUES(?,0,NOW())',[$key]);
    $wait=tx(static function()use($key):int{
        $row=one('SELECT failures,window_started_at,blocked_until FROM auth_login_attempts WHERE subject_key=? FOR UPDATE',[$key]);
        if(!$row)throw new RuntimeException('Login source budget unavailable.');
        $now=time();$start=strtotime((string)$row['window_started_at']);
        if($start===false||$now-$start>=60){$start=$now;$n=0;}else{$n=(int)$row['failures'];}
        if($n>=T4Y_LOGIN_IP_LIMIT)return max(1,60-($now-$start));
        q('UPDATE auth_login_attempts SET failures=?,window_started_at=?,blocked_until=? WHERE subject_key=?',[$n+1,date('Y-m-d H:i:s',$start),null,$key]);
        return 0;
    });
    if($wait>0)throw new LoginThrottled($wait);
}
/** Uniform failure path: update both keys before reporting a lock. */
function loginReject(string $login,string $portal,?array $u):never {
    $wait=loginThrottleFailure($login,$portal);
    if($u)$wait=max($wait,loginThrottleFailure((string)$u['id'],'account'));
    if($wait>0)throw new LoginThrottled($wait);
    throw new DomainException('Invalid credentials or account type.');
}
