<?php
require_once __DIR__.'/../includes/member_auth.php';
require_once __DIR__.'/../helpers/communication.php';
$memberId = (int) ($_SESSION['member_id'] ?? 0);
if (!$memberId) { http_response_code(403); exit('Member access required.'); }
$stmt = $conn->prepare("SELECT church_id FROM members WHERE id = ? AND status = 'active' AND is_archived = 0");
$stmt->bind_param('i', $memberId); $stmt->execute(); $member = $stmt->get_result()->fetch_assoc(); $stmt->close();
$churchId = (int) ($member['church_id'] ?? 0);
if ($churchId <= 0) { http_response_code(403); exit('No church is assigned to your membership.'); }
communication_archive_expired($conn, [$churchId]);
$kind = ($_GET['type'] ?? '') === 'notice' ? 'notice' : 'announcement';
$stmt = $conn->prepare("SELECT id, title, body, urgent, starts_at, expires_at, attachment_name, attachment_type FROM church_communications WHERE church_id = ? AND kind = ? AND archived = 0 AND starts_at <= NOW() AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY urgent DESC, starts_at DESC, id DESC");
$stmt->bind_param('is', $churchId, $kind); $stmt->execute(); $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
$page_title = $kind === 'notice' ? 'Noticeboard' : 'Announcements';
ob_start();
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/communication.css">
<div class="communication-workspace">
<header class="communication-hero mb-4"><div><small>YOUR CHURCH / COMMUNICATION</small><h1><?= communication_h($page_title) ?></h1><p><?= $kind==='notice'?'The church wall, wherever you are. Tap a poster to take a closer look.':'Written messages, notices and general information from your church.' ?></p></div><a class="btn btn-light" href="member_communications.php?type=<?= $kind==='notice'?'announcement':'notice' ?>"><?= $kind==='notice'?'Announcements':'Noticeboard' ?></a></header>
<?php if($kind==='notice'): ?>
<section class="church-noticeboard" aria-label="Church noticeboard"><div class="noticeboard-sign"><i class="fas fa-thumbtack mr-2"></i>CHURCH NOTICEBOARD</div><div class="noticeboard-pins">
<?php foreach($items as $item): $image=in_array($item['attachment_type'],['image/jpeg','image/png','image/webp'],true); ?>
<article class="pinned-poster" <?= $item['expires_at']?'data-communication-expires="'.strtotime($item['expires_at']).'"':'' ?>><span class="poster-pin" aria-hidden="true"></span>
<?php if($item['urgent']):?><span class="poster-urgent">URGENT</span><?php endif;?>
<?php if($image):?><button type="button" class="poster-image-button" data-toggle="modal" data-target="#poster<?= (int)$item['id'] ?>" aria-label="View poster: <?= communication_h($item['title']) ?>"><img loading="lazy" src="communication_attachment.php?id=<?= (int)$item['id'] ?>&amp;inline=1" alt="<?= communication_h($item['title']) ?>"></button><?php else:?><div class="poster-legacy"><i class="far fa-file-alt fa-3x mb-3"></i><p><?= communication_h(mb_strimwidth($item['body'],0,180,'...')) ?></p></div><?php endif;?>
<div class="poster-caption"><h2><?= communication_h($item['title']) ?></h2><small>On the board until <?= $item['expires_at']?date('d M Y, H:i',strtotime($item['expires_at'])):'further notice' ?></small><button type="button" class="btn btn-sm btn-link p-0 d-block mt-2" data-toggle="modal" data-target="#poster<?= (int)$item['id'] ?>">View details <i class="fas fa-expand-alt ml-1"></i></button></div>
</article><?php endforeach;?>
<div class="noticeboard-empty <?= $items?'d-none':'' ?>" data-communication-empty><i class="fas fa-thumbtack fa-2x mb-3"></i><h2 class="h5">A fresh board</h2><p>No current posters. Check back for church events and updates.</p></div>
</div></section>
<?php foreach($items as $item):?><div class="modal fade" id="poster<?= (int)$item['id'] ?>" <?= $item['expires_at']?'data-communication-expires="'.strtotime($item['expires_at']).'"':'' ?> tabindex="-1" aria-labelledby="posterTitle<?= (int)$item['id'] ?>" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h2 class="h5 modal-title" id="posterTitle<?= (int)$item['id'] ?>"><?= communication_h($item['title']) ?></h2><button class="close" type="button" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div><div class="modal-body"><?php if(in_array($item['attachment_type'],['image/jpeg','image/png','image/webp'],true)):?><img class="img-fluid d-block mx-auto" src="communication_attachment.php?id=<?= (int)$item['id'] ?>&amp;inline=1" alt="<?= communication_h($item['title']) ?>"><?php endif;?><div class="communication-message mt-3"><?= communication_h($item['body']) ?></div><?php if($item['attachment_name']):?><a class="btn btn-outline-primary mt-3" href="communication_attachment.php?id=<?= (int)$item['id'] ?>"><i class="fas fa-download mr-1"></i>Download</a><?php endif;?></div></div></div></div><?php endforeach;?>
<?php else: ?>
<div class="announcement-feed">
<?php foreach($items as $item):?><article class="announcement-paper mb-4" <?= $item['expires_at']?'data-communication-expires="'.strtotime($item['expires_at']).'"':'' ?>><div class="d-flex justify-content-between flex-wrap mb-3"><span class="text-muted small"><i class="far fa-calendar mr-1"></i><?= date('d M Y',strtotime($item['starts_at'])) ?></span><?php if($item['urgent']):?><span class="badge badge-danger">Urgent</span><?php endif;?></div><h2 class="h4"><?= communication_h($item['title']) ?></h2><div class="communication-message my-3"><?= communication_h($item['body']) ?></div><div class="small text-muted">Available until <?= $item['expires_at']?date('d M Y, H:i',strtotime($item['expires_at'])):'further notice' ?></div><?php if($item['attachment_name']):?><a class="btn btn-sm btn-outline-primary mt-3" href="communication_attachment.php?id=<?= (int)$item['id'] ?>"><i class="fas fa-paperclip mr-1"></i><?= communication_h($item['attachment_name']) ?></a><?php endif;?></article><?php endforeach;?>
<div class="card card-body text-muted <?= $items?'d-none':'' ?>" data-communication-empty>There are no current announcements.</div></div>
<?php endif;?></div>
<?php $page_content=ob_get_clean();require __DIR__.'/../includes/layout.php';
