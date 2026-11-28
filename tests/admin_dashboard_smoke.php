<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
// Isolated render test: no connection to a live database.
$_SESSION=['login_portal'=>'admin','locale'=>'en'];
$fixture=['id'=>1,'full_name'=>'Test Admin','roles'=>['admin']];
function user(): ?array {global $fixture;return $fixture;}
function requireLogin(): array {return user()??throw new DomainException('Login required');}
function hasRole(string $role): bool {return in_array($role,user()['roles']??[],true);}
function isAdmin(): bool {return hasRole('admin');}
function requireRole(string ...$roles): array {foreach($roles as $role)if(hasRole($role))return requireLogin();throw new DomainException('Forbidden');}
function scalar(string $sql,array $params=[]): mixed {return 0;}
function all(string $sql,array $params=[]): array {return [];}
function e(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function url(string $page,array $params=[]): string {return '?'.http_build_query(['page'=>$page]+$params);}
function mbSafe(string $s,int $n): string {return substr($s,0,$n);}
function money(mixed $v): string {return 'RM '.number_format((float)$v,2);}
function cents(mixed $v): int {return (int)round((float)$v*100);}
function myr(int $c): string {return number_format($c/100,2,'.','');}
function customerPortalView(string $page): void {echo 'CUSTOMER VIEW';}
function staffPermissions(?array $u=null): array {return [];}
define('APP_TZ','Asia/Kuching');
require_once dirname(__DIR__).'/app/i18n.php';
require_once dirname(__DIR__).'/app/layout.php';
require_once dirname(__DIR__).'/shared/AdminAnalytics.php';
require_once dirname(__DIR__).'/shared/Dashboard.php';
function verify(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);echo "PASS $message\n";}
function renderDashboard(string $tab): string {$_GET=['page'=>'dashboard','tab'=>$tab];ob_start();layoutTop('Administrator Dashboard');dashboardView();layoutBottom();return (string)ob_get_clean();}
$overview=renderDashboard('overview');
verify(substr_count($overview,'class="stat"')===4,'Overview displays four key metrics');
verify(!str_contains($overview,'class="analytics-grid"')&&!str_contains($overview,'class="table-responsive"'),'Overview has no charts or detailed tables');
verify(str_contains($overview,'id="adminSidebar"')&&!str_contains($overview,'id="managementNavigation"'),'Admin sidebar replaces management dropdown');
$analytics=renderDashboard('analytics');
verify(str_contains($analytics,'class="analytics-grid"')&&str_contains($analytics,'name="tab" value="analytics"'),'Analytics and filters stay on separate view');
$finance=renderDashboard('finance');
verify(str_contains($finance,'Historical paid tickets')&&str_contains($finance,'Gross charged')&&!str_contains($finance,'class="analytics-grid"'),'Finance preserves detailed ticket and financial metrics');
$events=renderDashboard('events');
verify(str_contains($events,'Published events')&&str_contains($events,'class="table-responsive"'),'Event overview preserves summary table');
$fixture=['id'=>3,'full_name'=>'Test Staff','roles'=>['staff']];$_SESSION['login_portal']='staff';
$staff=renderDashboard('overview');
verify(str_contains($staff,'My staff tasks')&&str_contains($staff,'?page=staff_tasks'),'Staff dashboard links to assigned tasks');
$_GET=['page'=>'dashboard','tab'=>['invalid']];verify(adminDashboardTab()==='overview','Invalid tab falls back safely');
$_GET=['page'=>'dashboard','range'=>'7d'];verify(adminDashboardTab()==='analytics','Legacy analytics links retain their destination');
$fixture=['id'=>2,'full_name'=>'Customer','roles'=>['customer']];$_SESSION['login_portal']='customer';
$customer=renderDashboard('analytics');verify(str_contains($customer,'CUSTOMER VIEW')&&!str_contains($customer,'id="adminSidebar"')&&!str_contains($customer,'class="analytics-grid"'),'Customer cannot open admin dashboard sections');
