<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
$fixture=['id'=>1,'roles'=>['admin'],'full_name'=>'Test Admin'];$queries=[];
$_SESSION=['login_portal'=>'admin','locale'=>'en'];$_GET=['page'=>'rewards','task'=>'promo_create'];
function user():?array{global $fixture;return $fixture;}
function requireLogin():array{return user()??throw new DomainException('Login required.');}
function requireRole(string ...$roles):array{$u=requireLogin();foreach($roles as $role)if(in_array($role,$u['roles'],true))return $u;throw new DomainException('Forbidden.');}
function hasRole(string $role):bool{return in_array($role,user()['roles']??[],true);}
function isAdmin():bool{return hasRole('admin');}
function scalar(string $sql,array $params=[]):mixed{if(str_contains($sql,'information_schema.COLUMNS'))return 10;if(str_contains($sql,'information_schema.TABLES'))return 1;return 0;}
function all(string $sql,array $params=[]):array{global $queries;$queries[]=[$sql,$params];return [];}
function one(string $sql,array $params=[]):?array{return null;}
function e(mixed $value):string{return htmlspecialchars((string)($value??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $value):string{return $value;}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function csrfInput():string{return '<input type="hidden" name="csrf" value="fixture">';}
function datetimeInput(?string $value):string{return $value?str_replace(' ','T',substr($value,0,16)):'';}
function money(mixed $value):string{return 'RM '.number_format((float)$value,2);}
function mbSafe(string $value,int $length):string{return substr($value,0,$length);}
function postButton(string $action,string $label,string $css='btn btn-primary',array $extra=[]):string{return '<button class="'.e($css).'">'.e($label).'</button>';}
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function verify(bool $ok,string $message):void{if(!$ok)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}
require_once dirname(__DIR__).'/app/layout.php';
require_once dirname(__DIR__).'/features/Rewards.php';

ob_start();rewardsView();$adminForm=(string)ob_get_clean();
verify(str_contains($adminForm,'name="action" value="promo_create"'),'Admin create-campaign form rendered');
verify(str_contains($adminForm,'CAMPAIGN PREVIEW')&&str_contains($adminForm,'Kaamatan Festival'),'Campaign preview and optional templates rendered');
verify(str_contains($adminForm,'application_mode'),'Application mode control rendered');
verify(str_contains($adminForm,'data-creator-fields')&&str_contains($adminForm,'name="creator_name"')&&str_contains($adminForm,'name="creator_platform"'),'Creator metadata controls rendered');
verify(str_contains($adminForm,'Early Bird offers are unavailable until the Early Bird schema proposal is approved')&&!str_contains($adminForm,'value="early_bird"'),'Early Bird management stays disabled until its schema proposal is approved');
$creatorFixture=['id'=>4,'label'=>'Creator Feature','campaign_category'=>'creator','creator_name'=>'Aina Rahman','creator_platform'=>'instagram','type'=>'percentage','value'=>'5'];
ob_start();promotionForm($creatorFixture,$fixture);$creatorEditForm=(string)ob_get_clean();
verify(str_contains($creatorEditForm,'data-creator-fields>')&&str_contains($creatorEditForm,'value="Aina Rahman"')&&str_contains($creatorEditForm,'value="instagram" selected'),'Creator details are visible and populated while editing');
ob_start();startForm('promo_update',['id'=>5]);endForm();$editForm=(string)ob_get_clean();
verify(str_contains($editForm,'name="id" value="5"'),'Edit form preserves the campaign identifier');

$fixture=['id'=>22,'roles'=>['organiser'],'full_name'=>'Event Organizer'];$_SESSION['login_portal']='organiser';$_GET=['page'=>'rewards'];
ob_start();rewardsView();$organizerView=(string)ob_get_clean();
verify(str_contains($organizerView,'events assigned to your Organizer account'),'Organizer campaign workspace rendered');
verify((bool)array_filter($queries,fn($query)=>str_contains($query[0],'event_organisers')),'Organizer campaign listing is scoped to assigned events');
verify((bool)array_filter($queries,fn($query)=>str_contains($query[0],'redeemed_discount')&&str_contains($query[0],"bo.status='paid'")),'Creator redemption reporting uses paid booking totals');
$_GET=['page'=>'rewards','task'=>'bundles'];ob_start();rewardsView();$blockedTask=(string)ob_get_clean();
verify(str_contains($blockedTask,'Percentage bundle offers require approval')&&!str_contains($blockedTask,'name="action" value="bundle_create"'),'Unapproved bundle schema gates Organizer offer creation without exposing legacy Admin bundle management');
