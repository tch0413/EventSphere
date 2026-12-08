<?php
declare(strict_types=1);
/** One-time administrative credential handoff, never stored as plaintext in the database. */
function staffNewId(): string {
 for($attempt=0;$attempt<8;$attempt++){
  $id='STF'.strtoupper(bin2hex(random_bytes(8)));
  if(!one('SELECT id FROM users WHERE staff_id=?',[$id]))return $id;
 }
 throw new RuntimeException('Unable to allocate a Staff ID. Try again.');
}
function staffTemporaryPassword(): string {
 // 128 random bits, plus characters satisfying the existing password policy.
 return 'Aa1!'.bin2hex(random_bytes(16));
}
function staffCredentialEnvelope(int $actorId,int $targetId,string $staffId,string $password,bool $reset): array {
 $expiry=time()+300;
 $context='staff-handoff:'.$actorId.':'.$targetId.':'.$expiry.':'.(int)$reset;
 return ['actor'=>$actorId,'target'=>$targetId,'expires'=>$expiry,'reset'=>$reset,
  'sealed'=>authSealMail($context,'staff credentials',json_encode(['id'=>$staffId,'password'=>$password],JSON_THROW_ON_ERROR))];
}
function staffTakeCredentials(array $actor): ?array {
 $data=$_SESSION['new_staff']??null;unset($_SESSION['new_staff']);
 if(!is_array($data)||!in_array('admin',$actor['roles']??[],true)||(int)$actor['id']!==($data['actor']??null)||($data['expires']??0)<=time())return null;
 $target=(int)$data['target'];$reset=(bool)$data['reset'];
 $context='staff-handoff:'.$data['actor'].':'.$target.':'.$data['expires'].':'.(int)$reset;
 $credential=json_decode(authOpenMail($context,'staff credentials',$data['sealed']),true,512,JSON_THROW_ON_ERROR);
 $u=one("SELECT u.staff_id,u.password_hash,u.force_password_change,u.status FROM users u JOIN user_roles r ON r.user_id=u.id AND r.role='staff' WHERE u.id=?",[$target]);
 if(!$u||$u['status']!=='active'||!(int)$u['force_password_change']||!hash_equals((string)$u['staff_id'],$credential['id'])||!password_verify($credential['password'],$u['password_hash']))return null;
 return $credential+['reset'=>$reset];
}
