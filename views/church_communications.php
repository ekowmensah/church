<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../services/UnifiedAttendanceReportService.php';
require_login();
if (!is_super_admin() && !has_permission('edit_church')) { http_response_code(403); require __DIR__.'/errors/403.php'; exit; }
$churches = UnifiedAttendanceReportService::fromSession($conn)->getAllowedChurches();
$allowed = array_map('intval', array_column($churches, 'id'));
$churchId = (int) ($_POST['church_id'] ?? $_GET['church_id'] ?? ($allowed[0] ?? 0));
if (!in_array($churchId, $allowed, true)) { http_response_code(403); exit('Church access denied.'); }
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) { http_response_code(419); exit('Your form expired. Refresh and try again.'); }
    $action = (string) ($_POST['action'] ?? ''); $id = (int) ($_POST['id'] ?? 0);
    if ($action === 'archive' || $action === 'restore') {
        $archived = $action === 'archive' ? 1 : 0;
        $stmt = $conn->prepare('UPDATE church_communications SET archived = ? WHERE id = ? AND church_id = ?'); $stmt->bind_param('iii', $archived, $id, $churchId); $stmt->execute(); $stmt->close();
        header('Location: church_communications.php?church_id='.$churchId.'&saved=1'); exit;
    }
    if ($action === 'save') {
        $kind = (string) ($_POST['kind'] ?? ''); $title = trim((string) ($_POST['title'] ?? '')); $body = trim((string) ($_POST['body'] ?? '')); $urgent = isset($_POST['urgent']) ? 1 : 0;
        $starts = trim((string) ($_POST['starts_at'] ?? '')); $expires = trim((string) ($_POST['expires_at'] ?? ''));
        $parseDate = static function ($value) { $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value); return $d && $d->format('Y-m-d\TH:i') === $value ? $d->format('Y-m-d H:i:s') : null; };
        $startsSql = $starts === '' ? date('Y-m-d H:i:s') : $parseDate($starts); $expiresSql = $expires === '' ? null : $parseDate($expires);
        if (!in_array($kind, ['announcement','notice'], true) || $title === '' || mb_strlen($title) > 200 || $body === '' || mb_strlen($body) > 30000) $error = 'Choose a type and enter a title and message.';
        elseif (!$startsSql || ($expires !== '' && !$expiresSql) || ($expiresSql && $expiresSql <= $startsSql)) $error = 'Enter valid dates; the expiry must be after the start.';
        $file = $_FILES['attachment'] ?? null; $fileData = null; $fileName = null; $fileType = null;
        if (!$error && $file && $file['error'] !== UPLOAD_ERR_NO_FILE) {
            $allowedTypes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];
            $fileType = $file['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : '';
            if (!in_array($fileType, $allowedTypes, true) || $file['size'] > 5 * 1024 * 1024 || $file['size'] < 1) $error = 'Attach a PDF, JPEG, PNG or WebP file up to 5 MB.';
            else { $fileData = file_get_contents($file['tmp_name']); $fileName = mb_substr(basename(str_replace('\\', '/', $file['name'])), 0, 255); if ($fileData === false) $error = 'Unable to read the attachment.'; }
        }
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
            header('Location: church_communications.php?church_id='.$churchId.'&saved=1'); exit;
        } catch (Throwable $e) { $conn->rollback(); error_log('Communication save failed: '.$e->getMessage()); $error = 'Unable to save this item. Please try again.'; }
    }
}
$editId = (int) ($_GET['edit'] ?? 0); $editing = null;
if ($editId) { $stmt = $conn->prepare('SELECT id,kind,title,body,urgent,starts_at,expires_at,attachment_name FROM church_communications WHERE id=? AND church_id=?'); $stmt->bind_param('ii',$editId,$churchId); $stmt->execute(); $editing = $stmt->get_result()->fetch_assoc(); $stmt->close(); if (!$editing) { http_response_code(404); exit('Item not found.'); } }
$stmt = $conn->prepare('SELECT id, kind, title, urgent, starts_at, expires_at, archived, attachment_name FROM church_communications WHERE church_id=? ORDER BY archived, starts_at DESC, id DESC'); $stmt->bind_param('i',$churchId); $stmt->execute(); $items=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
function communication_escape($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }
$page_title='Church Communication'; ob_start();
?>
<h1 class="h3 mb-4">Church Communication</h1>
<form method="get" class="form-inline mb-3"><label for="church_id" class="mr-2">Church</label><select id="church_id" name="church_id" class="form-control mr-2"><?php foreach($churches as $church): ?><option value="<?= (int)$church['id'] ?>" <?= (int)$church['id']===$churchId?'selected':'' ?>><?= communication_escape($church['name']) ?></option><?php endforeach; ?></select><button class="btn btn-secondary">Select</button></form>
<?php if ($error): ?><div class="alert alert-danger"><?= communication_escape($error) ?></div><?php elseif(isset($_GET['saved'])): ?><div class="alert alert-success">Communication updated.</div><?php endif; ?>
<div class="card shadow-sm mb-4"><div class="card-header"><h2 class="h5 mb-0"><?= $editing ? 'Edit' : 'Publish' ?> announcement or notice</h2></div><div class="card-body"><form method="post" enctype="multipart/form-data"><?= csrf_input() ?><input type="hidden" name="action" value="save"><input type="hidden" name="church_id" value="<?= $churchId ?>"><input type="hidden" name="id" value="<?= (int)($editing['id'] ?? 0) ?>">
<div class="form-row"><div class="form-group col-md-4"><label for="kind">Type</label><select class="form-control" id="kind" name="kind"><option value="announcement" <?= ($editing['kind']??'')==='announcement'?'selected':'' ?>>Announcement</option><option value="notice" <?= ($editing['kind']??'')==='notice'?'selected':'' ?>>Notice board</option></select></div><div class="form-group col-md-8"><label for="title">Title</label><input class="form-control" id="title" name="title" maxlength="200" required value="<?= communication_escape($_POST['title'] ?? $editing['title'] ?? '') ?>"></div></div>
<div class="form-group"><label for="body">Message</label><textarea class="form-control" id="body" name="body" rows="5" maxlength="30000" required><?= communication_escape($_POST['body'] ?? $editing['body'] ?? '') ?></textarea></div>
<div class="form-row"><div class="form-group col-md-6"><label for="starts_at">Publish from (leave blank for now)</label><input class="form-control" type="datetime-local" id="starts_at" name="starts_at" value="<?= communication_escape($_POST['starts_at'] ?? (isset($editing['starts_at']) ? date('Y-m-d\TH:i', strtotime($editing['starts_at'])) : '')) ?>"></div><div class="form-group col-md-6"><label for="expires_at">Expires (optional)</label><input class="form-control" type="datetime-local" id="expires_at" name="expires_at" value="<?= communication_escape($_POST['expires_at'] ?? (!empty($editing['expires_at']) ? date('Y-m-d\TH:i', strtotime($editing['expires_at'])) : '')) ?>"></div></div>
<div class="form-group"><label for="attachment">Attachment (PDF or image, maximum 5 MB)</label><input class="form-control-file" id="attachment" name="attachment" type="file" accept="application/pdf,image/jpeg,image/png,image/webp"><?php if (!empty($editing['attachment_name'])): ?><small>Current: <?= communication_escape($editing['attachment_name']) ?>. Upload a file to replace it.</small><br><label><input type="checkbox" name="remove_attachment" value="1"> Remove current attachment</label><?php endif; ?></div><div class="form-check mb-3"><input class="form-check-input" id="urgent" type="checkbox" name="urgent" value="1" <?= !empty($_POST['urgent']) || (!$_POST && !empty($editing['urgent'])) ? 'checked' : '' ?>><label class="form-check-label" for="urgent">Urgent</label></div><button class="btn btn-primary">Save</button><?php if($editing): ?> <a class="btn btn-secondary" href="?church_id=<?= $churchId ?>">Cancel edit</a><?php endif; ?></form></div></div>
<div class="card shadow-sm"><div class="card-header"><h2 class="h5 mb-0">Published and archived items</h2></div><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Type</th><th>Title</th><th>Publish from</th><th>Expires</th><th>Status</th><th>Actions</th></tr></thead><tbody><?php foreach($items as $item): ?><tr><td><?= communication_escape(ucfirst($item['kind'])) ?></td><td><?= communication_escape($item['title']) ?><?= $item['urgent']?' <span class="badge badge-danger">Urgent</span>':'' ?></td><td><?= communication_escape($item['starts_at']) ?></td><td><?= communication_escape($item['expires_at'] ?: 'No expiry') ?></td><td><?= $item['archived'] ? 'Archived' : ($item['starts_at'] > date('Y-m-d H:i:s') ? 'Scheduled' : ($item['expires_at'] && $item['expires_at'] <= date('Y-m-d H:i:s') ? 'Expired' : 'Published')) ?></td><td><a class="btn btn-sm btn-outline-primary" href="?church_id=<?= $churchId ?>&amp;edit=<?= (int)$item['id'] ?>">Edit</a> <form method="post" class="d-inline"><?= csrf_input() ?><input type="hidden" name="church_id" value="<?= $churchId ?>"><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="action" value="<?= $item['archived']?'restore':'archive' ?>"><button class="btn btn-sm btn-outline-secondary"><?= $item['archived']?'Restore':'Archive' ?></button></form></td></tr><?php endforeach; ?></tbody></table><?php if (!$items): ?><p class="p-3 text-muted">No items yet.</p><?php endif; ?></div></div>
<?php $page_content=ob_get_clean(); require __DIR__.'/../includes/layout.php';
