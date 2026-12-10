<?php
declare(strict_types=1);
/** Plain-text fields only. Never use this on passwords, OTPs, tokens or signatures. */
function securityPlainText(string $raw):string {
    if(!preg_match('//u',$raw)||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$raw))throw new DomainException('Enter valid text without control characters.');
    // Strip executable blocks and tags; reject unclosed executable blocks.
    $v=preg_replace('~<(script|style|iframe|object|embed)\b[^>]*>.*?</\1\s*>~is','',$raw);
    if($v===null||preg_match('~<\s*/?\s*(script|style|iframe|object|embed)\b~i',$v))throw new DomainException('HTML or scripts are not permitted.');
    return trim(strip_tags($v));
}
function securityPostScalar(string $field,int $max,bool $required):string {
    $raw=$_POST[$field]??'';
    if(!is_string($raw)||strlen($raw)>$max||!preg_match('//u',$raw)||preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$raw))throw new DomainException('Invalid or oversized '.$field.'.');
    $textFields=['full_name','name','title','description','subject','body','reason','label','category_tag','eligibility','facilities','remarks'];
    $v=in_array($field,$textFields,true)?securityPlainText($raw):trim($raw);
    if($required&&$v==='')throw new DomainException('Invalid or missing '.$field.'.');
    return $v;
}
/** Use Argon2id for new user passwords where PHP supports it. Do not truncate bcrypt. */
function securityPasswordHash(string $password):string {
    if(in_array('argon2id',password_algos(),true))return password_hash($password,PASSWORD_ARGON2ID);
    if(strlen($password)>72)throw new DomainException('This server supports passwords up to 72 bytes.');
    return password_hash($password,PASSWORD_BCRYPT);
}
function securityHeaders():void {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    // Existing QR library is pinned to its current URL. Inline styles are required by existing layout/Bootstrap.
    header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.jsdelivr.net/npm/qrcodejs@1.0.0/qrcode.min.js; style-src 'self' 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self' https://accounts.google.com https://login.microsoftonline.com https://appleid.apple.com; frame-ancestors 'none'; frame-src 'none'");
}
