<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/list_sort.php';
function e(mixed $value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function tr(string $s): string {return $s;}
function check(bool $ok,string $msg): void {if(!$ok){fwrite(STDERR,"FAIL $msg\n");exit(1);}echo "PASS $msg\n";}
check(count(esSortDefinitions())===29,'29 independent list scopes');
foreach(esSortDefinitions() as $scope=>$def){
 $key=esSortKey($scope);check(esSortOrder($scope,[])===' ORDER BY '.$def[0],$scope.' default order');
 foreach(esSortOptions($scope) as $id=>$entry)if(esSortOrder($scope,[$key=>$id])!==' ORDER BY '.$entry[1])throw new RuntimeException('Invalid option '.$scope);
 foreach([['0_asc'],'0_asc; DROP TABLE users','-1_asc','999_desc','0_DESC'] as $bad)if(esSortOrder($scope,[$key=>$bad])!==' ORDER BY '.$def[0])throw new RuntimeException('Unsafe option '.$scope);
}
check(esSortOrder('accounts',['es_sort_accounts'=>'0_asc'])===' ORDER BY LOWER(u.full_name) ASC,u.id','Case-insensitive A-Z with stable ID tie-break');
check(esSortOrder('bookings',['es_sort_bookings'=>'3_desc'])===' ORDER BY o.grand_total DESC,o.id','Numeric amount descending');
check(str_contains(esAccountSortOrder('customer',true,['es_sort_accounts'=>'5_desc']),"ac.role='customer'"),'Role-specific account reference order');
check(!str_contains(esAccountSortOrder("bad';DROP",true,['es_sort_accounts'=>'5_asc']),'DROP'),'Account role is allowlisted');
$_GET=['page'=>'uam','search'=>'can<"','user_page'=>'8','es_sort_accounts'=>'0_asc','status'=>'active'];
check(esSortPaginationParams('uam',['user_page'=>2])['es_sort_accounts']==='0_asc','Pagination preserves sorting');
check(!isset(esSortPaginationParams('events',['list_page'=>2])['es_sort_accounts']),'Unrelated route does not inherit sorting');
check(!isset(esSortPaginationParams('uam',['task'=>'list'])['es_sort_accounts']),'Reset link does not inherit sorting');
ob_start();esSortBar('accounts');$html=ob_get_clean();
check(str_contains($html,'can&lt;&quot;')&&!str_contains($html,'name="user_page"'),'Sort control preserves escaped filter and resets pagination');
check(str_contains($html,'value="0_asc" selected'),'Sort control retains selected option');
$_GET['report_format']='pdf';ob_start();esSortBar('accounts');check(ob_get_clean()==='','No HTML sort control in report output');
