<?php
require_once __DIR__.'/../includes/member_auth.php';
$memberId = (int) ($_SESSION['member_id'] ?? 0);
if (!$memberId) { http_response_code(403); exit('Member access required.'); }
$stmt = $conn->prepare("SELECT church_id FROM members WHERE id = ? AND status = 'active' AND is_archived = 0");
$stmt->bind_param('i', $memberId); $stmt->execute(); $member = $stmt->get_result()->fetch_assoc(); $stmt->close();
$churchId = (int) ($member['church_id'] ?? 0);
if ($churchId <= 0) { http_response_code(403); exit('No church is assigned to your membership.'); }
$kind = ($_GET['type'] ?? '') === 'notice' ? 'notice' : 'announcement';
$stmt = $conn->prepare("SELECT id, title, body, urgent, starts_at, expires_at, attachment_name FROM church_communications WHERE church_id = ? AND kind = ? AND archived = 0 AND starts_at <= NOW() AND (expires_at IS NULL OR expires_at > NOW()) ORDER BY urgent DESC, starts_at DESC, id DESC");
$stmt->bind_param('is', $churchId, $kind); $stmt->execute(); $items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
$page_title = $kind === 'notice' ? 'Notice Board' : 'Announcements';
ob_start();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-4"><h1 class="h3 text-gray-800"><?= htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8') ?></h1><div><a class="btn btn-sm <?= $kind === 'announcement' ? 'btn-primary' : 'btn-outline-primary' ?>" href="member_communications.php?type=announcement">Announcements</a> <a class="btn btn-sm <?= $kind === 'notice' ? 'btn-primary' : 'btn-outline-primary' ?>" href="member_communications.php?type=notice">Notice Board</a></div></div>
<p class="text-muted"><?= $kind === 'notice' ? 'Official notices, programmes, circulars, schedules and flyers.' : 'Updates, reminders, urgent information and upcoming events.' ?></p>
<?php if (!$items): ?><div class="card shadow-sm"><div class="card-body text-muted">There are no current <?= $kind === 'notice' ? 'notices' : 'announcements' ?>.</div></div><?php endif; ?>
<?php foreach ($items as $item): ?><article class="card shadow-sm mb-3"><div class="card-body"><div class="d-flex justify-content-between flex-wrap"><h2 class="h5 font-weight-bold"><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?> <?php if ($item['urgent']): ?><span class="badge badge-danger">Urgent</span><?php endif; ?></h2><small class="text-muted"><?= date('d M Y', strtotime($item['starts_at'])) ?></small></div><div style="white-space:pre-wrap;overflow-wrap:anywhere"><?= htmlspecialchars($item['body'], ENT_QUOTES, 'UTF-8') ?></div><?php if ($item['attachment_name']): ?><div class="mt-3"><a class="btn btn-sm btn-outline-primary" href="communication_attachment.php?id=<?= (int) $item['id'] ?>"><i class="fas fa-paperclip mr-1"></i><?= htmlspecialchars($item['attachment_name'], ENT_QUOTES, 'UTF-8') ?></a></div><?php endif; ?></div></article><?php endforeach; ?>
<?php $page_content = ob_get_clean(); require __DIR__.'/../includes/layout.php';
