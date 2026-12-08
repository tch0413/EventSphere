<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require_once dirname(__DIR__).'/app/mailer.php';
$recipient=$argv[1]??'';
if(!filter_var($recipient,FILTER_VALIDATE_EMAIL)){fwrite(STDERR,"Provide a test recipient email.\n");exit(1);}
try{esSendMail($recipient,'EventSphere - Email service test','<h2>EventSphere</h2><p>The application email service is working.</p>','The EventSphere application email service is working.');echo "SUCCESS: Application mail service sent a test email.\n";}
catch(Throwable $ex){fwrite(STDERR,"FAILED: Check the private SMTP configuration and Gmail account.\n");exit(1);}
