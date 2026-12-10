<?php
declare(strict_types=1);
// Register this exact URL with each provider (no query or fragment).
define('ES_EXTERNAL_CALLBACK',true);
$_GET['page']='external_auth';
require __DIR__.'/index.php';
