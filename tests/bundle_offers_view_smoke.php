<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
if(!defined('APP_TZ'))define('APP_TZ','Asia/Kuching');
$queries=[];
function must(bool $ok,string $message='Invalid'):void{if(!$ok)throw new DomainException($message);}
function scalar(string $sql,array $params=[]):mixed{
 if(str_contains($sql,'information_schema.COLUMNS')&&str_contains($sql,'IS_NULLABLE'))return 2;
 if(str_contains($sql,'information_schema.COLUMNS'))return 6;
 if(str_contains($sql,'information_schema.TABLES'))return 1;
 return 0;
}
function all(string $sql,array $params=[]):array{
 global $queries;$queries[]=[$sql,$params];
 if(str_contains($sql,'FROM bundle_offers b'))return [
  ['id'=>11,'name'=>'Assigned event bundle','event_id'=>7,'event_title'=>'Test event','discount_percent'=>'5.00','minimum_quantity'=>3,'max_uses'=>20,'used'=>2,'starts_at'=>'2026-01-01 00:00:00','ends_at'=>'2026-02-01 00:00:00','active'=>1],
  ['id'=>12,'name'=>'Any event bundle','event_id'=>null,'event_title'=>null,'discount_percent'=>'8.00','minimum_quantity'=>4,'max_uses'=>20,'used'=>1,'starts_at'=>'2026-01-01 00:00:00','ends_at'=>'2026-02-01 00:00:00','active'=>1]
 ];
 if(str_contains($sql,'event_organisers'))return [['id'=>7,'title'=>'Test event']];
 if(str_contains($sql,'FROM events ORDER BY title'))return [['id'=>7,'title'=>'Test event']];
 return [];
}
function one(string $sql,array $params=[]):?array{return null;}
function eventAllowed(int $id,string $permission='operate'):bool{return $id===7&&$permission==='operate';}
function e(mixed $value):string{return htmlspecialchars((string)($value??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $value):string{return $value;}
function url(string $page,array $params=[]):string{return '?'.http_build_query(['page'=>$page]+$params);}
function money(mixed $value):string{return 'RM '.number_format((float)$value,2);}
function postButton(string $action,string $label,string $css='btn btn-primary',array $extra=[]):string{return '<button data-action="'.e($action).'">'.e($label).'</button>';}
function panel(string $title):void{echo '<section><h2>'.e($title).'</h2>';}
function endPanel():void{echo '</section>';}
function tbl(array $headers,array $rows):void{echo '<table>';foreach($rows as $row)echo '<tr>'.implode('',array_map(static fn($cell):string=>'<td>'.$cell.'</td>',$row)).'</tr>';echo '</table>';}
function choices(string $name,string $label,array $options,mixed $selected=null):void{echo '<select name="'.e($name).'">';foreach($options as $value=>$text)echo '<option value="'.e($value).'">'.e($text).'</option>';echo '</select>';}
function field(string $name,string $label,string $type='text',mixed $value='',string $attributes=''):void{echo '<input name="'.e($name).'" type="'.e($type).'" value="'.e($value).'" '.$attributes.'>';}
function startForm(string $action,array $extra=[]):void{echo '<form><input type="hidden" name="action" value="'.e($action).'">';}
function endForm(string $label):void{echo '<button>'.e($label).'</button></form>';}
function datetimeInput(?string $value):string{return $value??'2026-01-15T10:00';}
function b(string $text,string $class='secondary'):string{return '<span class="badge text-bg-'.e($class).'">'.e(tr($text)).'</span>';}
require_once dirname(__DIR__).'/features/Rewards.php';
function verify(bool $ok,string $message):void{if(!$ok)throw new RuntimeException('FAIL '.$message);echo "PASS $message\n";}

$organizer=['id'=>9,'roles'=>['organiser']];
ob_start();bundleOfferList($organizer);$list=(string)ob_get_clean();
verify(str_contains($list,'Assigned event bundle')&&!str_contains($list,'Any event bundle'),'Organizer list displays only offers returned within event ownership scope');
verify((bool)array_filter($queries,static fn(array $query):bool=>str_contains($query[0],'event_organisers')),'Organizer offer listing is parameterized by assigned events');
$queries=[];ob_start();bundleOfferForm($organizer);$organizerForm=(string)ob_get_clean();
verify(str_contains($organizerForm,'name="discount_percent"')&&str_contains($organizerForm,'max="8"')&&str_contains($organizerForm,'Test event'),'Organizer form exposes percentage limits and assigned event choices');
verify(str_contains($organizerForm,'name="action" value="bundle_offer_create"')&&!str_contains($organizerForm,'name="action" value="bundle_create"'),'Organizer can create percentage offers but cannot create legacy fixed-price bundles');

$admin=['id'=>1,'roles'=>['admin']];
ob_start();bundleOfferForm($admin);$adminForm=(string)ob_get_clean();
verify(str_contains($adminForm,'Any eligible event')&&str_contains($adminForm,'name="action" value="bundle_offer_create"'),'Admin can create global or event-scoped percentage offers');
$queries=[];ob_start();bundleOfferList($admin);$adminList=(string)ob_get_clean();
verify(str_contains($adminList,'bundle-offer-grid')&&str_contains($adminList,'Assigned event bundle'),'Bundle management renders responsive offer cards');
verify(str_contains($adminList,'8.00%')&&str_contains($adminList,'2 / 20')&&str_contains($adminList,'Minimum paid tickets'),'Bundle cards show savings, redemption usage and eligibility threshold');
