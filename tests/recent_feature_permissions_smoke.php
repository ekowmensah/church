<?php
if (session_status()===PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/cash_denomination_access.php';
require_once __DIR__.'/../helpers/communication.php';

function expect_feature_permission(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException($message);
}

// Exercise canonical RBAC against existing role identities, with all grants
// shadowed on this connection. No real account permissions are changed.
$role=$conn->query("SELECT id FROM roles WHERE name='ADMIN' AND is_active=1 LIMIT 1")->fetch_assoc();
$church=$conn->query('SELECT id FROM churches ORDER BY id LIMIT 1')->fetch_assoc();
if (!$role || !$church) throw new RuntimeException('An active ADMIN role and a church fixture are required.');
$actor=['id'=>910001,'role_id'=>(int)$role['id']];$roleId=(int)$role['id'];
$_SESSION=['user_id'=>$actor['id']];
foreach (['user_roles','role_permissions','user_permissions'] as $table) {
    $ddl=$conn->query("SHOW CREATE TABLE `$table`")->fetch_row()[1];
    $ddl=preg_replace('/^CREATE TABLE /','CREATE TEMPORARY TABLE ',$ddl);
    $ddl=preg_replace('/,\s*CONSTRAINT `[^`]+` FOREIGN KEY[^\n]+/','',$ddl);
    $conn->query($ddl);
}
$conn->query("CREATE TEMPORARY TABLE users(id INT PRIMARY KEY,member_id INT NULL,church_id INT,status VARCHAR(20))");
$conn->query("INSERT INTO users VALUES(910001,NULL,".(int)$church['id'].",'active')");
$conn->query('INSERT INTO user_roles(user_id,role_id,is_active) VALUES(910001,'.$roleId.',1)');
$names=['manage_announcements','manage_noticeboard','view_communication_feedback','respond_communication_feedback','edit_cash_denominations','delete_cash_denominations','check_cash_denominations','view_cash_denomination_history'];
$allNames=array_merge($names,['payment_statistics','view_cash_analysis_review','edit_church','view_feedback_report']);
$ids=[];
foreach ($allNames as $name) {
    $stmt=$conn->prepare('SELECT id,is_active,requires_context FROM permissions WHERE name=?');$stmt->bind_param('s',$name);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
    if ((!$row || !(int)$row['is_active']) && !in_array($name,$names,true)) continue;
    expect_feature_permission($row && (int)$row['is_active']===1,'Permission missing from catalogue: '.$name);
    $ids[$name]=(int)$row['id'];
    $conn->query('INSERT INTO role_permissions(role_id,permission_id) VALUES('.$roleId.','.$ids[$name].')');
}
RBACServiceFactory::setConnection($conn);RBACServiceFactory::getPermissionChecker()->setCacheEnabled(false);
$access=cash_denomination_access($conn,(int)$actor['id']);
expect_feature_permission($access['can_check']&&$access['can_edit']&&$access['can_delete']&&$access['can_history'],'Explicit denomination grants do not enable their actions.');
foreach (['check_cash_denominations'=>'can_check','edit_cash_denominations'=>'can_edit','delete_cash_denominations'=>'can_delete','view_cash_denomination_history'=>'can_history'] as $name=>$flag) {
    $conn->query('DELETE FROM role_permissions WHERE permission_id='.$ids[$name]);
    expect_feature_permission(!cash_denomination_access($conn,(int)$actor['id'])[$flag],'Admin or base statistics access bypasses missing permission: '.$name);
    $conn->query('INSERT INTO role_permissions(role_id,permission_id) VALUES('.$roleId.','.$ids[$name].')');
}
$conn->query('INSERT INTO user_permissions(user_id,permission_id,allowed) VALUES('.(int)$actor['id'].','.$ids['check_cash_denominations'].',0)');
expect_feature_permission(!cash_denomination_access($conn,(int)$actor['id'])['can_check'],'Explicit denial did not override admin checking grant.');
foreach (['manage_announcements'=>'announcements','manage_noticeboard'=>'noticeboard','view_communication_feedback'=>'feedback','respond_communication_feedback'=>'feedback_reply'] as $name=>$flag) {
    expect_feature_permission(communication_context($conn)[$flag],'Communication permission did not enable its feature: '.$name);
    $conn->query('DELETE FROM role_permissions WHERE permission_id='.$ids[$name]);
    expect_feature_permission(!communication_context($conn)[$flag],'Legacy church/report access bypasses missing Communication permission: '.$name);
    $conn->query('INSERT INTO role_permissions(role_id,permission_id) VALUES('.$roleId.','.$ids[$name].')');
}
foreach (['communication_attachment.php','member_communications.php'] as $file) {
    expect_feature_permission(substr(file_get_contents(__DIR__.'/../views/'.$file),0,3)!=="\xEF\xBB\xBF",'UTF-8 BOM would corrupt poster output: '.$file);
}
echo "PASS: registered action permissions, independent grants, admin revocation, explicit denial, Communication gates and binary-response BOM regression.\n";
