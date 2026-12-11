<?php
declare(strict_types=1);
require_once __DIR__.'/../app/search.php';
function searchCheck(bool $ok,string $message):void {if(!$ok)throw new RuntimeException('FAIL '.$message);echo 'PASS '.$message.PHP_EOL;}
$params=[17];$term="cAn%_'; --";$where=esSearchSql(['u.full_name','u.id','u.email'],$term,$params);
searchCheck($params===[17,$term,$term,$term],'Search binds literal substrings and preserves existing role/owner parameters');
searchCheck(substr_count($where,'?')===3&&!str_contains($where,$term),'No user text interpolated into SQL');
searchCheck(str_contains($where,'LOCATE(LOWER(?),LOWER(COALESCE(CAST(u.full_name AS CHAR)')&&str_contains($where,'CAST(u.id AS CHAR)'),'Case-insensitive substring matching covers names and numeric IDs');
$params=[];esSearchSql(['e.id'],'#123',$params);searchCheck($params===['123'],'Displayed numeric ID prefix accepted');
