<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit('CLI only');
function e(mixed $value): string {return htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function csrfInput(): string {return '<input type="hidden" name="csrf" value="test-token">';}
function mbSafe(string $value,int $length): string {return substr($value,0,$length);}
function tr(string $value): string {return $value;}
function scalar(string $sql,array $params=[]): int {return 1;}
function all(string $sql,array $params=[]): array {
 if(str_contains($sql,'SELECT e.id,e.title,e.category_tag'))return [[
  'id'=>12,'title'=>'SICC Test Event','category_tag'=>'Conference','status'=>'draft',
  'venue_name'=>'Test Hall','session_count'=>2,'first_session'=>'2026-12-10 10:00:00'
 ]];
 return [];
}
function panel(string $title): void {echo '<section><h2>'.e($title).'</h2>';}
function endPanel(): void {echo '</section>';}
function tbl(array $headers,array $rows): void {
 echo '<table><thead><tr>';foreach($headers as $header)echo '<th>'.e($header).'</th>';echo '</tr></thead><tbody>';
 foreach($rows as $row){echo '<tr>';foreach($row as $cell)echo '<td>'.$cell.'</td>';echo '</tr>';}echo '</tbody></table>';
}
function url(string $page,array $params=[]): string {return '?'.http_build_query(array_merge(['page'=>$page],$params));}
function checkEventManagement(bool $condition,string $label): void {
 if(!$condition){fwrite(STDERR,"FAIL: $label\n");exit(1);}
 echo "PASS: $label\n";
}
require_once dirname(__DIR__).'/app/list_sort.php';
require_once dirname(__DIR__).'/modules/Event.php';
require_once dirname(__DIR__).'/modules/Session.php';

$eventTransitions=eventStatusTransitions();
checkEventManagement(in_array('published',$eventTransitions['draft'],true),'Draft can only advance to permitted lifecycle states');
checkEventManagement(!in_array('archived',$eventTransitions['draft'],true)&&!in_array('archived',$eventTransitions['published'],true),'Only completed or cancelled events may be archived');
checkEventManagement(!in_array('ongoing',$eventTransitions['draft'],true)&&!array_key_exists('approved',$eventTransitions)&&!in_array('approved',array_merge(...array_values($eventTransitions)),true),'Approval remains separate from event execution states');
checkEventManagement(in_array('archived',$eventTransitions['completed'],true)&&$eventTransitions['archived']===[],'Completed events can be archived and archived events are terminal');

$sessionTransitions=sessionStatusTransitions();
checkEventManagement(in_array('cancelled',$sessionTransitions['scheduled'],true)&&!in_array('completed',$sessionTransitions['scheduled'],true),'Session transitions respect statuses supported by the current schema');
checkEventManagement(in_array('scheduled',$sessionTransitions['archived'],true)&&in_array('archived',$sessionTransitions['scheduled'],true),'Admins can change between all supported session statuses');

$eventForm=eventStatusControl(['id'=>12,'title'=>'SICC Test Event','status'=>'draft']);
checkEventManagement(str_contains($eventForm,'name="csrf"')&&str_contains($eventForm,'name="action" value="event_state"'),'Event status form includes CSRF and the existing action route');
checkEventManagement(str_contains($eventForm,'Event Status')&&str_contains($eventForm,'Draft (current)'),'Event status dropdown identifies its current value');
checkEventManagement(str_contains($eventForm,'value="published"')&&!str_contains($eventForm,'value="ongoing"'),'Event dropdown offers only permitted transitions');

$sessionForm=sessionStatusControl(['id'=>23,'label'=>'Morning session','status'=>'scheduled']);
checkEventManagement(str_contains($sessionForm,'data-bs-target="#sessionStatusModal"')&&str_contains($sessionForm,'Update Status'),'Session status uses a dedicated update modal action');
checkEventManagement(str_contains(sessionStatusModal(),'name="status"')&&str_contains(sessionStatusModal(),'name="reason"')&&str_contains(sessionStatusModal(),'Reason for status change'),'Session status modal contains status and reason controls');

$applicationForm=applicationReviewControl(['id'=>34,'status'=>'pending']);
checkEventManagement(str_contains($applicationForm,'data-reason-when="revision,rejected"')&&str_contains($applicationForm,'name="reason"'),'Application rejection and revision collect a decision reason');

$_GET=['page'=>'events'];
ob_start();eventAdminList();$list=ob_get_clean();
checkEventManagement(str_contains($list,'Event management')&&str_contains($list,'Search events'),'Admin list includes search and event management table');
checkEventManagement(str_contains($list,'SICC Test Event')&&str_contains($list,'Event Status')&&str_contains($list,'View details'),'Event rows show current status controls and detail access');
echo "PASS: Event Management workflow checks completed.\n";

