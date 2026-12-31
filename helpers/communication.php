<?php
require_once __DIR__.'/permissions_v2.php';
require_once __DIR__.'/../services/UnifiedAttendanceReportService.php';

function communication_h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Use database membership and existing staff church scopes for every communication query. */
function communication_context(mysqli $conn): array {
    $isMember = empty($_SESSION['user_id']) && !empty($_SESSION['member_id']);
    $actorId = (int)($isMember ? $_SESSION['member_id'] : ($_SESSION['user_id'] ?? 0));
    if ($actorId <= 0) throw new RuntimeException('Sign in to access Communication.');
    if ($isMember) {
        $stmt=$conn->prepare("SELECT church_id FROM members WHERE id=? AND status='active' AND is_archived=0");
        $stmt->bind_param('i',$actorId);$stmt->execute();$row=$stmt->get_result()->fetch_assoc();$stmt->close();
        if (empty($row['church_id'])) throw new RuntimeException('Active church membership is required.');
        $churches=[['id'=>(int)$row['church_id']]];
    } else {
        $churches=UnifiedAttendanceReportService::fromSession($conn)->getAllowedChurches();
        if (!$churches) {
            $stmt=$conn->prepare("SELECT church.id,church.name FROM users actor JOIN churches church ON church.id=actor.church_id WHERE actor.id=? AND actor.status='active'");
            $stmt->bind_param('i',$actorId);$stmt->execute();$churches=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
        }
    }
    $announcements=!$isMember && (is_super_admin() || has_permission('manage_announcements'));
    $noticeboard=!$isMember && (is_super_admin() || has_permission('manage_noticeboard'));
    return ['member'=>$isMember,'actor_id'=>$actorId,'churches'=>$churches,
        'church_ids'=>array_map('intval',array_column($churches,'id')),
        'event_board'=>$isMember||is_super_admin()||has_permission('view_event_board'),
        'announcements'=>$announcements,'noticeboard'=>$noticeboard,'publish'=>$announcements||$noticeboard,
        'feedback'=>$isMember||is_super_admin()||has_permission('view_communication_feedback'),
        'feedback_reply'=>$isMember||is_super_admin()||has_permission('respond_communication_feedback')];
}

function communication_archive_expired(mysqli $conn, array $churchIds): void {
    if (!$churchIds) return;
    $marks=implode(',',array_fill(0,count($churchIds),'?'));$types=str_repeat('i',count($churchIds));
    $stmt=$conn->prepare("UPDATE church_communications SET archived=1 WHERE church_id IN ($marks) AND archived=0 AND expires_at IS NOT NULL AND expires_at<=NOW()");
    $stmt->bind_param($types,...$churchIds);$stmt->execute();$stmt->close();
}

function communication_counts(mysqli $conn, array $context): array {
    $counts=['announcement'=>0,'notice'=>0,'event'=>0,'chat'=>0,'feedback'=>0];
    $ids=$context['church_ids'];
    if ($ids) {
        communication_archive_expired($conn,$ids);
        $marks=implode(',',array_fill(0,count($ids),'?'));$types=str_repeat('i',count($ids));
        $stmt=$conn->prepare("SELECT kind,COUNT(*) total FROM church_communications WHERE church_id IN ($marks) AND archived=0 AND starts_at<=NOW() AND (expires_at IS NULL OR expires_at>NOW()) GROUP BY kind");
        $stmt->bind_param($types,...$ids);$stmt->execute();$result=$stmt->get_result();while($row=$result->fetch_assoc()) {if ($context['member'] || ($row['kind']==='notice' ? $context['noticeboard'] : $context['announcements'])) $counts[$row['kind']]=(int)$row['total'];}$stmt->close();
        if ($context['feedback']) {
            $sql="SELECT COUNT(*) total FROM communication_feedback WHERE church_id IN ($marks) AND status='open'";
            $params=$ids;
            if ($context['member']) {$sql.=' AND member_id=?';$types.='i';$params[]=$context['actor_id'];}
            $stmt=$conn->prepare($sql);$stmt->bind_param($types,...$params);$stmt->execute();$counts['feedback']=(int)$stmt->get_result()->fetch_assoc()['total'];$stmt->close();
        }
    }
    if (!empty($context['event_board'])) {
        require_once __DIR__.'/event_board.php';
        try {$counts['event']=event_board_context($conn)['service']->countUpcomingBoardEvents();}
        catch (Throwable $e) {error_log('Event Board count: '.$e->getMessage());}
    }
    require_once __DIR__.'/../services/InAppMessagingService.php';
    try {$counts['chat']=InAppMessagingService::fromSession($conn)->unreadMessageCount();} catch (Throwable $e) {error_log('Communication chat count: '.$e->getMessage());}
    return $counts;
}

function communication_badge(string $key, int $count): string {
    $description=$key==='event'?'upcoming events':($key==='chat'?'unread messages':($key==='feedback'?'open feedback':'available items'));
    return '<span class="badge badge-info ml-2 communication-count" data-communication-count="'.communication_h($key).'" title="'.communication_h($description).'" aria-label="'.$count.' '.communication_h($description).'">'.$count.'</span>';
}

/** Published dashboard posters only, within the same scope as attachments. */
function communication_dashboard_posters(mysqli $conn, array $context, int $limit = 6): array {
    if (empty($context['member']) && empty($context['noticeboard'])) return [];
    $ids=array_values(array_unique(array_filter(array_map('intval',$context['church_ids']??[]),static fn($id)=>$id>0)));
    if (!$ids) return [];
    $limit=max(1,min(6,$limit));
    $marks=implode(',',array_fill(0,count($ids),'?'));
    $stmt=$conn->prepare("SELECT poster.id,poster.church_id,poster.title,poster.urgent,poster.expires_at,poster.attachment_type,church.name AS church_name
        FROM church_communications poster JOIN churches church ON church.id=poster.church_id
        WHERE poster.church_id IN ($marks) AND poster.kind='notice' AND poster.archived=0
          AND poster.starts_at<=NOW() AND (poster.expires_at IS NULL OR poster.expires_at>NOW())
          AND poster.attachment_type IN ('image/jpeg','image/png','image/webp') AND OCTET_LENGTH(poster.attachment_data)>0
        ORDER BY poster.urgent DESC,poster.starts_at DESC,poster.id DESC LIMIT ?");
    $types=str_repeat('i',count($ids)).'i';$params=array_merge($ids,[$limit]);
    $stmt->bind_param($types,...$params);$stmt->execute();$posters=$stmt->get_result()->fetch_all(MYSQLI_ASSOC);$stmt->close();
    return $posters;
}
