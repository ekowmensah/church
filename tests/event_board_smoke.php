<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/event_board.php';
function expect_event_board(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
function deny_event_board(callable $operation,string $message): void {
    try {$operation();} catch (InvalidArgumentException $e) {return;}
    throw new RuntimeException($message);
}

// Shadow tables on this connection; no real event, account or grant is changed.
foreach (['events','user_roles','role_permissions','user_permissions'] as $table) {
    $ddl=$conn->query("SHOW CREATE TABLE `$table`")->fetch_row()[1];
    $ddl=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$ddl);
    $ddl=preg_replace('/,\s*CONSTRAINT `[^`]+` FOREIGN KEY[^\n]+/','',$ddl);$conn->query($ddl);
}
$conn->query('CREATE TEMPORARY TABLE users(id INT PRIMARY KEY,church_id INT NULL,member_id INT NULL,status VARCHAR(20))');
$conn->query('CREATE TEMPORARY TABLE members(id INT PRIMARY KEY,church_id INT,status VARCHAR(20),is_archived TINYINT)');
$conn->query('CREATE TEMPORARY TABLE churches(id INT PRIMARY KEY,name VARCHAR(100))');
$conn->query('CREATE TEMPORARY TABLE event_types(id INT PRIMARY KEY,name VARCHAR(100))');
$conn->query("INSERT INTO churches VALUES(1,'First church'),(2,'Second church')");
$conn->query("INSERT INTO event_types VALUES(1,'Worship')");
$conn->query("INSERT INTO users VALUES(901001,1,NULL,'active'),(901002,NULL,NULL,'active')");
$conn->query("INSERT INTO members VALUES(901031,1,'active',0),(901032,2,'inactive',0)");
$conn->query("INSERT INTO events(id,church_id,name,event_type_id,event_date,event_time,location,status) VALUES
 (1,1,'Unique <script>poster</script>',1,CURDATE(),'10:00:00','First venue','active'),
 (2,2,'Foreign event',1,CURDATE(),'11:00:00','Other venue','active'),
 (3,1,'Past event',1,CURDATE()-INTERVAL 1 DAY,'10:00:00','First venue','active'),
 (4,1,'Cancelled event',1,CURDATE()+INTERVAL 1 DAY,'10:00:00','First venue','cancelled')");
for ($id=10;$id<=22;$id++) $conn->query("INSERT INTO events(id,church_id,name,event_type_id,event_date,event_time,location) VALUES($id,1,'Future event $id',1,CURDATE()+INTERVAL 1 DAY,'10:00:00','Hall')");
$service=new EventManagementService($conn,901001,null,false);
$first=$service->listBoardEvents();$second=$service->listBoardEvents(false,'',2);
expect_event_board($first['total']===14&&count($first['events'])===12&&count($second['events'])===2,'Event Board pagination or active/upcoming filtering failed.');
expect_event_board($service->countUpcomingBoardEvents()===14,'Notification count differs from board scope.');
expect_event_board(array_column($service->listBoardEvents(true)['events'],'id')===[3],'Past event filtering failed.');
expect_event_board(array_column($service->listBoardEvents(false,'Unique')['events'],'id')===[1],'Event search failed.');
expect_event_board($service->listBoardEvents(false,'Other venue')['total']===0,'Search leaked another church event.');
expect_event_board($service->getEvent(2)===null&&$service->getEvent(4)===null,'Foreign or cancelled event poster could be retrieved.');
expect_event_board((new EventManagementService($conn,901002,null,false))->listBoardEvents()['total']===0,'Unassigned staff can read church events.');
expect_event_board((new EventManagementService($conn,901001,null,true))->listBoardEvents()['total']===15,'Super Admin event scope is incorrect.');
foreach (['../config.php','..\\photo.jpg','/photo.jpg','photo.svg','missing.png'] as $path) expect_event_board(event_board_poster_path($path)===null,'Unsafe or missing image accepted.');

RBACServiceFactory::setConnection($conn);RBACServiceFactory::getPermissionChecker()->setCacheEnabled(false);
$_SESSION=['user_id'=>901001];
deny_event_board(fn()=>event_board_context($conn),'Staff accessed the Event Board without its permission.');
$permission=(int)$conn->query("SELECT id FROM permissions WHERE name='view_event_board' AND is_active=1")->fetch_row()[0];
expect_event_board($permission>0,'Event Board permission was not registered.');
$conn->query("INSERT INTO user_permissions(user_id,permission_id,allowed) VALUES(901001,$permission,1)");
expect_event_board(!event_board_context($conn)['member'],'Explicit staff viewing permission failed.');
$conn->query("UPDATE user_permissions SET allowed=0 WHERE user_id=901001 AND permission_id=$permission");
deny_event_board(fn()=>event_board_context($conn),'Explicit permission denial was bypassed.');
$_SESSION=['member_id'=>901032];deny_event_board(fn()=>event_board_context($conn),'Inactive member accessed the Event Board.');
$_SESSION=['member_id'=>901031];expect_event_board(event_board_context($conn)['member'],'Active member cannot access the board.');
$_GET=['q'=>'Unique'];$_SERVER['REQUEST_METHOD']='GET';
$source=file_get_contents(__DIR__.'/../views/event_board.php');
$source=str_replace("require __DIR__.'/../includes/layout.php';",'echo $page_content;',$source);
$source=str_replace('__DIR__',var_export(dirname(__DIR__).'/views',true),$source);
ob_start();eval('?>'.$source);$html=ob_get_clean();
expect_event_board(strpos($html,'Unique &lt;script&gt;poster&lt;/script&gt;')!==false&&strpos($html,'Unique <script>poster</script>')===false,'Event titles were not escaped.');
expect_event_board(strpos($html,'Poster to follow')!==false&&strpos($html,'event_register.php?event_id=1')!==false,'Missing-image fallback or member registration link failed.');
echo "PASS: Event Board scopes, periods, search, pagination, counts, poster paths, permissions, member validation and escaped rendering.\n";
