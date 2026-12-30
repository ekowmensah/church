<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/communication.php';
require_once __DIR__.'/../services/UnifiedAttendanceReportService.php';
require_login();
$kind = ($_GET['type'] ?? $_POST['kind'] ?? '') === 'notice' ? 'notice' : 'announcement';
$context=communication_context($conn);
if ($context['member'] || !($kind==='notice' ? $context['noticeboard'] : $context['announcements'])) { http_response_code(403); require __DIR__.'/errors/403.php'; exit; }
$churches = $context['churches'];
$allowed = array_map('intval', array_column($churches, 'id'));
$churchId = (int) ($_POST['church_id'] ?? $_GET['church_id'] ?? ($allowed[0] ?? 0));
if (!in_array($churchId, $allowed, true)) { http_response_code(403); exit('Church access denied.'); }
$isBoard = $kind === 'notice';
$pageLabel = $isBoard ? 'Noticeboard' : 'Announcements';
$baseUrl = 'church_communications.php?type='.$kind.'&church_id='.$churchId;
communication_archive_expired($conn, [$churchId]);
$existing = null;
$targetId = (int)($_POST['id'] ?? $_GET['edit'] ?? 0);
if ($targetId > 0) {
 $target=$conn->prepare('SELECT id,kind,expires_at,attachment_type,attachment_name FROM church_communications WHERE id=? AND church_id=? AND kind=?');
 $target->bind_param('iis',$targetId,$churchId,$kind);$target->execute();$existing=$target->get_result()->fetch_assoc();$target->close();
 if (!$existing) {http_response_code(404);exit('Item not found.');}
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) { http_response_code(419); exit('Your form expired. Refresh and try again.'); }
    $action = (string) ($_POST['action'] ?? ''); $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'archive' || $action === 'restore') {
        $archived = $action === 'archive' ? 1 : 0;
        if (!$existing) {http_response_code(404);exit('Item not found.');}
        if (!$archived && (empty($existing['expires_at']) || $existing['expires_at'] <= date('Y-m-d H:i:s'))) {
            $error='Set a future expiry date before restoring this item. Save the edit below, then restore it from the Archive.';
        } else {
        $stmt = $conn->prepare('UPDATE church_communications SET archived = ? WHERE id = ? AND church_id = ?'); $stmt->bind_param('iii', $archived, $id, $churchId); $stmt->execute(); $stmt->close();
        header('Location: '.$baseUrl.'&saved=1'); exit;
        }
    }
    if ($action === 'save') {
        $title = trim((string) ($_POST['title'] ?? '')); $body = trim((string) ($_POST['body'] ?? '')); $urgent = isset($_POST['urgent']) ? 1 : 0;
        $starts = trim((string) ($_POST['starts_at'] ?? '')); $expires = trim((string) ($_POST['expires_at'] ?? ''));
        $parseDate = static function ($value) { $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value); return $d && $d->format('Y-m-d\TH:i') === $value ? $d->format('Y-m-d H:i:s') : null; };
        $startsSql = $starts === '' ? date('Y-m-d H:i:s') : $parseDate($starts); $expiresSql = $parseDate($expires);
        if (!in_array($kind, ['announcement','notice'], true) || $title === '' || mb_strlen($title) > 200 || (!$isBoard && $body === '') || mb_strlen($body) > 30000) $error = $isBoard ? 'Enter a title of up to 200 characters.' : 'Enter a title and written message.';
        elseif (!$startsSql || !$expiresSql || $expiresSql <= $startsSql || $expiresSql <= date('Y-m-d H:i:s')) $error = 'Expiry is required and must be after the publish date and the current time.';
        $file = $_FILES['attachment'] ?? null; $fileData = null; $fileName = null; $fileType = null;
        if (!$error && $file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
            $allowedTypes = $isBoard ? ['image/jpeg', 'image/png', 'image/webp'] : ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
            $fileType = $file['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';
            if (!in_array($fileType, $allowedTypes, true) || $file['size'] > 5 * 1024 * 1024 || $file['size'] < 1) $error = $isBoard ? 'Upload a JPEG, PNG or WebP poster up to 5 MB.' : 'Attach a PDF or image up to 5 MB.';
            elseif (strpos($fileType,'image/')===0 && !@getimagesize($file['tmp_name'])) $error='The uploaded image is invalid.';
            else { $fileData = file_get_contents($file['tmp_name']); $fileName = mb_substr(basename(str_replace('\\', '/', $file['name'])), 0, 255); if ($fileData === false) $error = 'Unable to read the attachment.'; }
        }
        if (!$error && $isBoard && $fileData === null && (empty($existing['attachment_name']) || !in_array($existing['attachment_type'], ['image/jpeg','image/png','image/webp'],true) || !empty($_POST['remove_attachment']))) $error='A flyer or poster image is required for the Noticeboard.';
        if (!$error) try {
            $conn->begin_transaction();
            if ($id > 0) {
                $stmt = $conn->prepare('UPDATE church_communications SET kind=?, title=?, body=?, urgent=?, starts_at=?, expires_at=? WHERE id=? AND church_id=?');
                $stmt->bind_param('sssissii', $kind, $title, $body, $urgent, $startsSql, $expiresSql, $id, $churchId); $stmt->execute(); $stmt->close();
                $check = $conn->prepare('SELECT id FROM church_communications WHERE id=? AND church_id=?'); $check->bind_param('ii',$id,$churchId); $check->execute(); $exists = $check->get_result()->fetch_assoc(); $check->close(); if (!$exists) throw new RuntimeException('Item not found.');
            } else {
                $userId = (int) ($_SESSION['user_id'] ?? 0);
                $stmt = $conn->prepare('INSERT INTO church_communications (church_id,kind,title,body,urgent,starts_at,expires_at,created_by) VALUES (?,?,?,?,?,?,?,NULLIF(?,0))');
                $stmt->bind_param('isssissi',$churchId,$kind,$title,$body,$urgent,$startsSql,$expiresSql,$userId); $stmt->execute(); $id = $stmt->insert_id; $stmt->close();
            }
            if ($fileData !== null) { $stmt = $conn->prepare('UPDATE church_communications SET attachment_name=?, attachment_type=?, attachment_data=? WHERE id=? AND church_id=?'); $stmt->bind_param('sssii',$fileName,$fileType,$fileData,$id,$churchId); $stmt->execute(); $stmt->close(); }
            elseif (!empty($_POST['remove_attachment'])) { $stmt = $conn->prepare('UPDATE church_communications SET attachment_name=NULL, attachment_type=NULL, attachment_data=NULL WHERE id=? AND church_id=?'); $stmt->bind_param('ii',$id,$churchId); $stmt->execute(); $stmt->close(); }
            $conn->commit();
            header('Location: '.$baseUrl.'&saved=1'); exit;
        } catch (Throwable $e) { $conn->rollback(); error_log('Communication save failed: '.$e->getMessage()); $error = 'Unable to save this item. Please try again.'; }
    }
}
$editId = (int) ($_POST['id'] ?? $_GET['edit'] ?? 0); $editing = null;
if ($editId) { $stmt = $conn->prepare('SELECT id,kind,title,body,urgent,starts_at,expires_at,archived,attachment_name FROM church_communications WHERE id=? AND church_id=?'); $stmt->bind_param('ii',$editId,$churchId); $stmt->execute(); $editing = $stmt->get_result()->fetch_assoc(); $stmt->close(); if (!$editing) { http_response_code(404); exit('Item not found.'); } }
$archivedView = ($_GET['status'] ?? '') === 'archived' ? 1 : 0;
$stmt = $conn->prepare('SELECT id, kind, title, urgent, starts_at, expires_at, archived, attachment_name, attachment_type FROM church_communications WHERE church_id=? AND kind=? AND archived=? ORDER BY starts_at DESC, id DESC'); $stmt->bind_param('isi',$churchId,$kind,$archivedView); $stmt->execute(); $items=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
function communication_escape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$page_title=$pageLabel; ob_start();
?>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/communication.css">
<header class="communication-hero mb-4"><div><small>COMMUNICATION / PUBLISH</small><h1><?= communication_escape($pageLabel) ?></h1><p><?= $isBoard ? 'Pin a flyer or poster to the church noticeboard.' : 'Written messages, notices and general information for members.' ?></p></div><?php if($isBoard ? $context['announcements'] : $context['noticeboard']):?><a class="btn btn-light" href="church_communications.php?type=<?= $isBoard?'announcement':'notice' ?>&amp;church_id=<?= $churchId ?>"><?= $isBoard?'Announcements':'Noticeboard' ?></a><?php endif;?></header>
<form method="get" class="form-inline mb-3"><input type="hidden" name="type" value="<?= $kind ?>"><label for="church_id" class="mr-2">Church</label><select id="church_id" name="church_id" class="form-control mr-2"><?php foreach($churches as $church): ?><option value="<?= (int)$church['id'] ?>" <?= (int)$church['id']===$churchId?'selected':'' ?>><?= communication_escape($church['name']) ?></option><?php endforeach; ?></select><button class="btn btn-secondary">Select</button></form>
<?php $missingExpiry=count(array_filter($items,static fn($item)=>empty($item['expires_at'])));if($missingExpiry&&!$archivedView):?><div class="alert alert-warning"><?= $missingExpiry ?> older item<?= $missingExpiry===1?' has':'s have' ?> no expiry date. Edit <?= $missingExpiry===1?'it':'them' ?> to set an expiry.</div><?php endif; ?>
<?php if ($error): ?><div class="alert alert-danger"><?= communication_escape($error) ?></div><?php elseif(isset($_GET['saved'])): ?><div class="alert alert-success">Communication updated.</div><?php endif; ?>
<?php if($isBoard && !$archivedView && $items): ?>
<section class="church-noticeboard mb-4" aria-label="Noticeboard preview"><div class="noticeboard-sign">NOTICEBOARD PREVIEW</div><div class="noticeboard-pins"><?php foreach($items as $poster): ?><article class="pinned-poster"><span class="poster-pin" aria-hidden="true"></span><?php if(in_array($poster['attachment_type'],['image/jpeg','image/png','image/webp'],true)): ?><button type="button" class="poster-image-button" data-toggle="modal" data-target="#communicationPosterPreview" data-poster-src="communication_attachment.php?id=<?= (int)$poster['id'] ?>&amp;inline=1" data-poster-title="<?= communication_escape($poster['title']) ?>" aria-label="View poster: <?= communication_escape($poster['title']) ?>"><img loading="lazy" src="communication_attachment.php?id=<?= (int)$poster['id'] ?>&amp;inline=1" alt="<?= communication_escape($poster['title']) ?>"></button><?php else: ?><div class="poster-legacy"><i class="far fa-file-alt fa-3x"></i></div><?php endif; ?><div class="poster-caption"><h2><?= communication_escape($poster['title']) ?></h2><small><?= $poster['starts_at']>date('Y-m-d H:i:s')?'Scheduled for '.communication_escape($poster['starts_at']):'Published' ?></small></div></article><?php endforeach; ?></div></section>
<?php endif; ?>
<div class="card shadow-sm mb-4"><div class="card-header"><h2 class="h5 mb-0"><?= $editing ? 'Edit' : 'Publish' ?> <?= $isBoard?'poster':'announcement' ?></h2></div><div class="card-body"><form method="post" enctype="multipart/form-data"><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="church_id" value="<?= $churchId ?>"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
<?php if(!empty($editing['archived'])):?><p class="text-muted">This item is archived. Saving an edit keeps it archived; use Restore in the Archive when it is ready to publish again.</p><?php endif; ?><input type="hidden" name="kind" value="<?= $kind ?>"><div class="form-row"><div class="form-group col-md-8"><label for="title">Title</label><input class="form-control" id="title" name="title" maxlength="200" required value="<?= communication_escape($_POST['title'] ?? $editing['title'] ?? '') ?>"></div></div>
<div class="form-group"><label for="body"><?= $isBoard?'Caption / additional details (optional)':'Written message *' ?></label><textarea class="form-control" id="body" name="body" rows="5" maxlength="30000" <?= $isBoard?'':'required' ?>><?= communication_escape($_POST['body'] ?? $editing['body'] ?? '') ?></textarea></div>
<div class="form-row"><div class="form-group col-md-6"><label for="starts_at">Publish from (leave blank for now)</label><input class="form-control" type="datetime-local" id="starts_at" name="starts_at" value="<?= communication_escape($_POST['starts_at'] ?? (isset($editing['starts_at']) ? date('Y-m-d\TH:i', strtotime($editing['starts_at'])) : '')) ?>"></div><div class="form-group col-md-6"><label for="expires_at">Expiry date and time *</label><input class="form-control" type="datetime-local" id="expires_at" name="expires_at" required value="<?= communication_escape($_POST['expires_at'] ?? (!empty($editing['expires_at']) ? date('Y-m-d\TH:i', strtotime($editing['expires_at'])) : '')) ?>"></div></div>
<div class="form-group"><label for="attachment"><?= $isBoard?'Flyer / poster image * (JPEG, PNG, WebP; maximum 5 MB)':'Supporting attachment (optional, PDF or image; maximum 5 MB)' ?></label><input class="form-control-file" id="attachment" name="attachment" type="file" accept="<?= $isBoard?'image/jpeg,image/png,image/webp':'application/pdf,image/jpeg,image/png,image/webp' ?>" <?= $isBoard&&(!$existing||!in_array($existing['attachment_type'],['image/jpeg','image/png','image/webp'],true))?'required':'' ?>><?php if (!empty($editing['attachment_name'])): ?><small>Current: <?= communication_escape($editing['attachment_name']) ?>. Upload a file to replace it.</small><?php if(!$isBoard):?><br><label><input type="checkbox" name="remove_attachment" value="1"> Remove current attachment</label><?php endif;?><?php endif; ?></div><?php if($isBoard):?><div id="posterUploadPreview" class="d-none mb-3"><p class="small text-muted mb-2">Selected image preview - click to enlarge.</p><button type="button" class="poster-image-button" style="max-width:280px" data-toggle="modal" data-target="#communicationPosterPreview" aria-label="Enlarge selected poster"><img style="max-height:300px;object-fit:contain" alt=""></button></div><?php endif;?><div class="form-check mb-3"><input class="form-check-input" id="urgent" type="checkbox" name="urgent" value="1" <?= !empty($_POST['urgent']) || (!$_POST && !empty($editing['urgent'])) ? 'checked' : '' ?>><label class="form-check-label" for="urgent">Urgent</label></div><button class="btn btn-primary">Save</button><?php if($editing): ?> <a class="btn btn-secondary" href="<?= communication_escape($baseUrl) ?>">Cancel edit</a><?php endif; ?></form></div></div>
<div class="card shadow-sm"><div class="card-header"><h2 class="h5 mb-0"><?= $archivedView?'Archive':'Current and scheduled items' ?></h2><small>Expired items are automatically hidden and archived.</small><div class="mt-2"><a class="btn btn-sm btn-outline-primary" href="<?= communication_escape($baseUrl) ?>">Current</a> <a class="btn btn-sm btn-outline-secondary" href="<?= communication_escape($baseUrl) ?>&amp;status=archived">Archive</a></div></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Type</th><th>Title</th><th>Publish from</th><th>Expires</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($items as $item): ?><tr><td><?= communication_escape(ucfirst($item['kind'])) ?></td><td><?= communication_escape($item['title']) ?><?= $item['urgent']?' <span class="badge badge-danger">Urgent</span>':'' ?></td><td><?= communication_escape($item['starts_at']) ?></td><td><?= communication_escape($item['expires_at'] ?: 'Expiry required') ?></td><td><?= $item['archived'] ? 'Archived' : ($item['starts_at'] > date('Y-m-d H:i:s') ? 'Scheduled' : ($item['expires_at'] && $item['expires_at'] <= date('Y-m-d H:i:s') ? 'Expired' : 'Published')) ?></td><td><a class="btn btn-sm btn-outline-primary" href="<?= communication_escape($baseUrl) ?>&amp;edit=<?= (int)$item['id'] ?>">Edit</a> <form method="post" class="d-inline"><?= csrf_input() ?><input type="hidden" name="church_id" value="<?= $churchId ?>"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="action" value="<?= $item['archived']?'restore':'archive' ?>"><button class="btn btn-sm btn-outline-secondary"><?= $item['archived']?'Restore':'Archive' ?></button></form></td></tr><?php endforeach; ?></tbody></table><?php if (!$items): ?><p class="p-3 text-muted">No items yet.</p><?php endif; ?></div></div>
<?php if($isBoard) require __DIR__.'/../includes/communication_poster_preview.php'; ?>
<?php $page_content=ob_get_clean(); require __DIR__.'/../includes/layout.php';
