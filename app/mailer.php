<?php
declare(strict_types=1);

/** The default local configuration is outside XAMPP's htdocs directory. */
function esMailConfigPath(): string {
 $override=getenv('EVENTSPHERE_MAIL_CONFIG');
 return $override!==false && $override!==''?$override:dirname(__DIR__,3).DIRECTORY_SEPARATOR.'eventsphere-secrets'.DIRECTORY_SEPARATOR.'mail.php';
}
function esMailConfig(): array {
 $path=esMailConfigPath();$real=realpath($path);
 $roots=[realpath(dirname(__DIR__)),realpath((string)($_SERVER['DOCUMENT_ROOT']??''))];
 if($real===false||!is_file($real))throw new DomainException('Email delivery is temporarily unavailable.');
 foreach($roots as $root){if(!$root)continue;$prefix=rtrim(str_replace('\\','/',$root),'/').'/';$file=str_replace('\\','/',$real);if(DIRECTORY_SEPARATOR==='\\'){$prefix=strtolower($prefix);$file=strtolower($file);}if(str_starts_with($file,$prefix))throw new DomainException('Email delivery is temporarily unavailable.');}
 $cfg=require $real;
 if(!is_array($cfg)||!is_string($cfg['sender']??null)||!filter_var($cfg['sender'],FILTER_VALIDATE_EMAIL)||!is_string($cfg['app_password']??null)||strlen(str_replace(' ','',$cfg['app_password']))!==16)throw new DomainException('Email delivery is temporarily unavailable.');
 return $cfg;
}
/** Immediate security mail; never store OTPs in the development outbox. */
function esSendMail(string $to,string $subject,string $html,string $plain): void {
 try {
  $cfg=esMailConfig();$autoload=dirname(__DIR__).'/vendor/autoload.php';
  if(!is_file($autoload))throw new RuntimeException('Dependency unavailable');
  require_once $autoload;
  $mail=new \PHPMailer\PHPMailer\PHPMailer(true);
  $mail->isSMTP();$mail->Host='smtp.gmail.com';$mail->Port=587;$mail->SMTPAuth=true;
  $mail->Username=$cfg['sender'];$mail->Password=str_replace(' ','',$cfg['app_password']);
  $mail->SMTPSecure=\PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
  $mail->SMTPDebug=0;$mail->Timeout=15;$mail->CharSet='UTF-8';
  $mail->setFrom($cfg['sender'],'EventSphere | SICC');$mail->addAddress($to);
  $mail->isHTML(true);$mail->Subject=$subject;$mail->Body=$html;$mail->AltBody=$plain;
  $mail->send();
 }catch(Throwable $ex){error_log('[EventSphere] SMTP security mail failed; sensitive details suppressed.');throw new DomainException('Email delivery is temporarily unavailable.');}
}
function esSendOtp(string $to,string $purpose,string $code): void {
 $title=match($purpose){'recovery'=>'Password recovery verification code','mfa_login'=>'Login verification code','mfa_enable'=>'Enable MFA verification code','mfa_disable'=>'Disable MFA verification code',default=>throw new LogicException('Unknown purpose')};
 $title=tr($title);$intro=tr('Enter this verification code in EventSphere.');$expiry=tr('Valid for 5 minutes.');$notice=tr('Do not share this code. If you did not request it, ignore this email.');
 $html='<div style="max-width:560px;margin:auto;font-family:Arial,sans-serif;color:#173650;border:1px solid #dce4ed;border-radius:12px;overflow:hidden"><div style="background:#153650;color:white;padding:24px"><strong style="font-size:25px">EventSphere</strong><div style="color:#efd08a">SICC Integrated Event Management System</div></div><div style="padding:24px"><h2>'.e($title).'</h2><p>'.e($intro).'</p><div style="background:#fff5dd;border:1px solid #d5a94c;border-radius:10px;padding:20px;text-align:center"><strong style="font-size:32px;letter-spacing:6px">'.e($code).'</strong><p>'.e($expiry).'</p></div><p>'.e($notice).'</p><hr><p>EventSphere Customer Care · SICC</p></div></div>';
 esSendMail($to,'EventSphere - '.$title,$html,$title."\n".$intro."\n".$code."\n".$expiry."\n".$notice);
}
