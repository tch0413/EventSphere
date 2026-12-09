<?php
declare(strict_types=1);
/** Display-only role-specific references. Numeric user IDs remain the relational keys. */
function roleCodeSchemaReady(): bool {
 static $ready=null;
 if($ready!==null)return $ready;
 if((defined('T4Y_OFFLINE_CHECK')&&T4Y_OFFLINE_CHECK)||!function_exists('db')||!(db() instanceof PDO))return false;
 return $ready=(bool)one("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='user_roles' AND COLUMN_NAME='account_code'");
}
function roleCodeFormat(string $role,int $letter,int $digits): string {
 $prefix=['customer'=>'C','organiser'=>'O','staff'=>'S'][$role]??null;
 if($prefix===null||$letter<0||$letter>25||$digits<1||$digits>99999)throw new InvalidArgumentException('Invalid role account reference.');
 return $prefix.chr(65+$letter).sprintf('%05d',$digits);
}
function roleCodeNew(string $role): string {
 if($role==='admin'){
  for($n=1;$n<=999;$n++){$code=sprintf('A%03d',$n);if(!one('SELECT user_id FROM user_roles WHERE account_code=?',[$code]))return $code;}
  throw new RuntimeException('Administrator account reference range exhausted.');
 }
 for($n=0;$n<32;$n++){
  $code=roleCodeFormat($role,random_int(0,25),random_int(1,99999));
  if(roleCodeSchemaReady()&&one('SELECT user_id FROM user_roles WHERE account_code=?',[$code]))continue;
  if($role==='staff'&&one('SELECT id FROM users WHERE staff_id=?',[$code]))continue;
  return $code;
 }
 throw new RuntimeException('Unable to allocate a unique account reference. Try again.');
}
/** Called within the account/role creation transaction. Unique index resolves concurrent allocation races. */
function roleCodeEnsure(int $uid,string $role,?string $staffId=null): void {
 if(!roleCodeSchemaReady())return;
 $row=one('SELECT account_code FROM user_roles WHERE user_id=? AND role=? FOR UPDATE',[$uid,$role]);
 if(!$row)throw new RuntimeException('Role reference cannot be assigned to a missing role.');
 if(!empty($row['account_code']))return;
 $code=$role==='staff'&&is_string($staffId)&&preg_match('/^S[A-Z][0-9]{5}$/D',$staffId)?$staffId:roleCodeNew($role);
 q('UPDATE user_roles SET account_code=? WHERE user_id=? AND role=? AND account_code IS NULL',[$code,$uid,$role]);
}
function roleCodeDisplay(array $record,string $scope): string {
 $codes=[];
 foreach(explode(',',(string)($record['role_codes']??'')) as $pair){$parts=explode(':',$pair,2);if(count($parts)===2&&$parts[1]!=='')$codes[$parts[0]]=$parts[1];}
 if($scope!=='all'&&isset($codes[$scope]))return $codes[$scope];
 if($scope==='all'&&$codes)return implode(' / ',array_values($codes));
 return (string)($record['id']??'—');
}
