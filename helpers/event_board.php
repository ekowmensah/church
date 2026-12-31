<?php
require_once __DIR__.'/permissions_v2.php';
require_once __DIR__.'/../services/EventManagementService.php';

function event_board_context(mysqli $conn): array {
    $userId=(int)($_SESSION['user_id']??0);$memberId=(int)($_SESSION['member_id']??0);
    $member=$userId<=0 && $memberId>0;
    if ($member) {
        $stmt=$conn->prepare("SELECT id FROM members WHERE id=? AND status='active' AND is_archived=0 AND church_id>0");
        $stmt->bind_param('i',$memberId);
    } else {
        if ($userId<=0) throw new InvalidArgumentException('Sign in to view the Event Board.');
        $stmt=$conn->prepare("SELECT id FROM users WHERE id=? AND status='active'");$stmt->bind_param('i',$userId);
    }
    $stmt->execute();$active=$stmt->get_result()->fetch_assoc();$stmt->close();
    if (!$active) throw new InvalidArgumentException('An active church account is required.');
    $super=!$member && is_super_admin();
    if (!$member && !$super && !has_permission('view_event_board')) throw new InvalidArgumentException('You do not have permission to view the Event Board.');
    $service=new EventManagementService($conn,$member?null:$userId,$member?$memberId:null,$super);
    return ['member'=>$member,'super'=>$super,'service'=>$service];
}

/** Return only existing local image files, never paths supplied by a request. */
function event_board_poster_path(string $photo): ?string {
    if ($photo==='' || basename(str_replace('\\','/',$photo))!==$photo || !preg_match('/\.(jpe?g|png|webp)$/i',$photo)) return null;
    $root=realpath(__DIR__.'/../uploads/events');$path=realpath(__DIR__.'/../uploads/events/'.$photo);
    if (!$root || !$path || !is_file($path) || strncasecmp($path,$root.DIRECTORY_SEPARATOR,strlen($root)+1)!==0) return null;
    $image=@getimagesize($path);
    return $image && in_array($image['mime']??'',['image/jpeg','image/png','image/webp'],true)?$path:null;
}
