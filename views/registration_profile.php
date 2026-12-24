<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_login();
header('Cache-Control: private, no-store');
$identifier=trim((string)($_GET['identifier']??''));
if(!preg_match('/^FMC-[A-Z0-9]{1,12}-[A-Z0-9]{1,12}$/i',$identifier)){http_response_code(400);exit('Invalid registration number.');}
$userId=(int)($_SESSION['user_id']??0);$memberId=(int)($_SESSION['member_id']??0);
if(!$userId){
    if(!$memberId){http_response_code(403);exit('Profile access is not available.');}
    $stmt=$conn->prepare('SELECT id FROM members WHERE id=? AND crn=? AND is_archived=0 LIMIT 1');$stmt->bind_param('is',$memberId,$identifier);$stmt->execute();$own=$stmt->get_result()->fetch_assoc();$stmt->close();
    if(!$own){http_response_code(404);exit('Profile not found or not available.');}
    header('Location: member_profile.php');exit;
}
$super=is_super_admin();$canMember=$super||has_permission('view_member_profile');$canChild=$super||has_permission('view_sundayschool_list');
if(!$canMember&&!$canChild){http_response_code(403);exit('You do not have permission to view profiles.');}
$churchId=(int)($_SESSION['church_id']??0);
if(!$super&&$churchId<=0){$stmt=$conn->prepare('SELECT church_id FROM users WHERE id=? LIMIT 1');$stmt->bind_param('i',$userId);$stmt->execute();$churchId=(int)($stmt->get_result()->fetch_assoc()['church_id']??0);$stmt->close();}
if(!$super&&$churchId<=0){http_response_code(403);exit('No authorized church is available.');}
$matches=[];
foreach([['members','crn','member_view.php',$canMember],['sunday_school','srn','sundayschool_view.php',$canChild]] as [$table,$column,$target,$allowed]){
    if(!$allowed)continue;
    $sql="SELECT id FROM $table WHERE $column=?".($super?'':' AND church_id=?').' LIMIT 2';
    $stmt=$conn->prepare($sql);if($super)$stmt->bind_param('s',$identifier);else $stmt->bind_param('si',$identifier,$churchId);
    $stmt->execute();$result=$stmt->get_result();while($row=$result->fetch_assoc())$matches[]=[$target,(int)$row['id']];$stmt->close();
}
if(count($matches)!==1){http_response_code(count($matches)>1?409:404);exit(count($matches)>1?'This registration number matches more than one profile. Open the correct profile from the member list.':'Profile not found or not available.');}
header('Location: '.$matches[0][0].'?id='.$matches[0][1]);exit;
