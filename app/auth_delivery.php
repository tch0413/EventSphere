<?php
declare(strict_types=1);

const T4Y_AUTH_MAIL_PREFIX = 'T4Y-AUTH-V1:';

function authSealMail(string $recipient,string $subject,string $body): string {
 $iv=random_bytes(12);$tag='';
 $cipher=openssl_encrypt($body,'aes-256-gcm',secret(),OPENSSL_RAW_DATA,$iv,$tag,$recipient."\0".$subject);
 if ($cipher===false) throw new RuntimeException('Private authentication delivery unavailable.');
 return T4Y_AUTH_MAIL_PREFIX.base64_encode($iv.$tag.$cipher);
}

/** Decrypt only at the private local delivery boundary. Existing ordinary mail remains compatible. */
function authOpenMail(string $recipient,string $subject,string $body): string {
 if (!str_starts_with($body,T4Y_AUTH_MAIL_PREFIX)) return $body;
 $bytes=base64_decode(substr($body,strlen(T4Y_AUTH_MAIL_PREFIX)),true);
 if ($bytes===false || strlen($bytes)<29) throw new RuntimeException('Private authentication delivery unavailable.');
 $plain=openssl_decrypt(substr($bytes,28),'aes-256-gcm',secret(),OPENSSL_RAW_DATA,substr($bytes,0,12),substr($bytes,12,16),$recipient."\0".$subject);
 if ($plain===false) throw new RuntimeException('Private authentication delivery unavailable.');
 return $plain;
}

function authPrivateMail(string $email,string $subject,string $body): void {
 $email=ensureEmail($email);
 externalMail($email,$subject,authSealMail($email,$subject,$body));
}

function authQueueNotice(int $uid,string $email,string $subject,string $privateBody): void {
 authPrivateMail($email,$subject,$privateBody);
 notify($uid,$subject,'An account security message was queued for your email. No link, password or code is included in this notification.');
}
