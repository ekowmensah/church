<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';
require_login();
if (!is_super_admin() && !has_permission('edit_church')) { http_response_code(403); require __DIR__.'/errors/403.php'; exit; }
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit('Invalid church ID.'); }
$stmt = $conn->prepare('SELECT * FROM churches WHERE id = ?');
$stmt->bind_param('i', $id); $stmt->execute(); $church = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$church) { http_response_code(404); exit('Church not found.'); }
function church_find_member_by_crn(mysqli $conn, int $churchId, string $crn): array {
    $stmt = $conn->prepare("SELECT id, crn, TRIM(CONCAT_WS(' ', first_name, middle_name, last_name)) AS full_name FROM members WHERE church_id = ? AND crn = ? AND status = 'active' AND is_archived = 0 LIMIT 2");
    $stmt->bind_param('is', $churchId, $crn); $stmt->execute(); $matches = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close(); return $matches;
}
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['lookup_crn'])) {
    header('Content-Type: application/json; charset=UTF-8'); header('Cache-Control: no-store');
    $crn = trim((string) $_GET['lookup_crn']);
    $matches = $crn !== '' && mb_strlen($crn) <= 50 ? church_find_member_by_crn($conn, $id, $crn) : [];
    echo json_encode(count($matches) === 1 ? ['found' => true, 'name' => $matches[0]['full_name'], 'crn' => $matches[0]['crn']] : ['found' => false, 'message' => count($matches) > 1 ? 'More than one active member has this CRN. Resolve the duplicate before assigning a position.' : 'No active member with this CRN was found in this church.']); exit;
}
$fields = ['denomination' => 'Denomination', 'diocese' => 'Diocese', 'circuit' => 'Circuit', 'society' => 'Society', 'postal_address' => 'Postal address', 'telephone' => 'Telephone numbers', 'email' => 'Email', 'website' => 'Website', 'portal' => 'Portal', 'gps_address' => 'GPS address', 'street_address' => 'Street address', 'online_address' => 'Online address'];
$positions = ['Ministers' => ['Superintendent Minister' => true, 'Circuit Minister' => false], 'Administration' => ['Steward' => false, 'Administrator' => true, 'Charity Funds Stewards' => true, 'Society Lay Council Chairman' => true, 'Chapel Steward' => true]];
$positionLimits = []; foreach ($positions as $group) foreach ($group as $title => $single) $positionLimits[$title] = $single;
$error = '';
$stmt = $conn->prepare('SELECT * FROM church_profiles WHERE church_id = ?'); $stmt->bind_param('i', $id); $stmt->execute(); $profile = $stmt->get_result()->fetch_assoc() ?: []; $stmt->close();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) { $error = 'Your session has expired. Refresh the page and try again.'; }
    elseif ($action === 'save') {
        $name = trim((string) ($_POST['name'] ?? '')); $churchCode = trim((string) ($_POST['church_code'] ?? '')); $circuitCode = trim((string) ($_POST['circuit_code'] ?? ''));
        foreach ($fields as $key => $label) $profile[$key] = trim((string) ($_POST[$key] ?? ''));
        $church['name'] = $name; $church['church_code'] = $churchCode; $church['circuit_code'] = $circuitCode;
        if ($name === '' || $churchCode === '') $error = 'Name and Church Code are required.';
        elseif ($profile['email'] !== '' && !filter_var($profile['email'], FILTER_VALIDATE_EMAIL)) $error = 'Enter a valid email address.';
        else {
            $logo = $church['logo'] ?? ''; $uploadedLogo = null;
            if (isset($_FILES['logo']) && $_FILES['logo']['error'] !== UPLOAD_ERR_NO_FILE) {
                $file = $_FILES['logo']; $imageTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
                $mime = $file['error'] === UPLOAD_ERR_OK ? (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : false;
                if (!isset($imageTypes[$mime]) || $file['size'] > 5 * 1024 * 1024 || !getimagesize($file['tmp_name'])) $error = 'Choose a valid JPEG, PNG, GIF or WebP image under 5 MB.';
                else { $logo = 'logo_'.bin2hex(random_bytes(16)).'.'.$imageTypes[$mime]; $uploadedLogo = __DIR__.'/../uploads/'.$logo; if (!move_uploaded_file($file['tmp_name'], $uploadedLogo)) { $uploadedLogo = null; $error = 'Unable to upload the logo.'; } }
            }
            if (!$error) try {
                $conn->begin_transaction();
                $stmt = $conn->prepare('UPDATE churches SET name = ?, church_code = ?, circuit_code = ?, logo = ? WHERE id = ?'); $stmt->bind_param('ssssi', $name, $churchCode, $circuitCode, $logo, $id); $stmt->execute(); $stmt->close();
                $columns = array_keys($fields); $updates = array_map(static function ($column) { return "$column = VALUES($column)"; }, $columns);
                $stmt = $conn->prepare('INSERT INTO church_profiles (church_id, '.implode(', ', $columns).') VALUES (?'.str_repeat(', ?', count($columns)).') ON DUPLICATE KEY UPDATE '.implode(', ', $updates));
                $values = [$id]; foreach ($columns as $column) $values[] = $profile[$column]; $stmt->bind_param('i'.str_repeat('s', count($columns)), ...$values); $stmt->execute(); $stmt->close();
                $conn->commit(); header('Location: church_edit.php?id='.$id.'&saved=1'); exit;
            } catch (Throwable $e) { $conn->rollback(); if ($uploadedLogo) unlink($uploadedLogo); error_log('Church profile save failed: '.$e->getMessage()); $error = 'Unable to save church details. Check that the church code is unique.'; }
        }
    } elseif ($action === 'add_officer') {
        $memberCrn = trim((string) ($_POST['member_crn'] ?? '')); $matches = $memberCrn !== '' && mb_strlen($memberCrn) <= 50 ? church_find_member_by_crn($conn, $id, $memberCrn) : [];
        $memberId = count($matches) === 1 ? (int) $matches[0]['id'] : 0;
        $selection = (string) ($_POST['position_title'] ?? ''); $position = $selection === '__other__' ? trim((string) ($_POST['other_position'] ?? '')) : $selection;
        foreach ($positionLimits as $title => $single) if (strcasecmp($position, $title) === 0) { $position = $title; break; }
        if (!$memberId) $error = count($matches) > 1 ? 'More than one active member has this CRN. Resolve the duplicate before assigning a position.' : 'Enter the CRN of an active registered member of this church.';
        elseif ($position === '' || mb_strlen($position) > 150 || ($selection !== '__other__' && !array_key_exists($selection, $positionLimits))) $error = 'Choose a valid position.';
        else try {
            $stmt = $conn->prepare("INSERT INTO church_officers (church_id, member_id, position_title) SELECT ?, id, ? FROM members WHERE id = ? AND church_id = ? AND crn = ? AND status = 'active' AND is_archived = 0");
            $stmt->bind_param('isiis', $id, $position, $memberId, $id, $memberCrn); $stmt->execute(); $added = $stmt->affected_rows; $stmt->close();
            if (!$added) $error = 'Select an active registered member of this church.'; else { if (isset($_POST['ajax_assignment']) && $_POST['ajax_assignment'] === '1') { header('Content-Type: application/json; charset=UTF-8'); echo json_encode(['success' => true]); exit; } header('Location: church_edit.php?id='.$id.'&saved=1#officers'); exit; }
        } catch (mysqli_sql_exception $e) { error_log('Church officer assignment failed: '.$e->getMessage()); $error = $e->getCode() === 1062 ? (!empty($positionLimits[$position]) ? 'This position already has an assigned member. Remove the existing assignment before assigning someone else.' : 'This member is already assigned to this position.') : 'Unable to add this assignment. Please try again.'; }
    } elseif ($action === 'remove_officer') {
        $officerId = (int) ($_POST['officer_id'] ?? 0); $stmt = $conn->prepare('DELETE FROM church_officers WHERE id = ? AND church_id = ?'); $stmt->bind_param('ii', $officerId, $id); $stmt->execute(); $stmt->close(); header('Location: church_edit.php?id='.$id.'&saved=1#officers'); exit;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax_assignment'] ?? '') === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $error ?: 'Invalid request.']);
    exit;
}
$stmt = $conn->prepare("SELECT o.id, o.position_title, m.crn, m.status, m.is_archived, m.church_id AS member_church_id, TRIM(CONCAT_WS(' ', m.first_name, m.middle_name, m.last_name)) AS full_name FROM church_officers o JOIN members m ON m.id = o.member_id WHERE o.church_id = ? ORDER BY o.position_title, m.last_name, m.first_name");
$stmt->bind_param('i', $id); $stmt->execute(); $officers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
function church_edit_escape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
ob_start();
?>
<div class="d-sm-flex align-items-center justify-content-between mb-4"><h1 class="h3 mb-0 text-gray-800">Edit Church</h1><a href="church_list.php" class="btn btn-secondary btn-sm">Back to List</a></div>
<?php if ($error): ?><div class="alert alert-danger"><?= church_edit_escape($error) ?></div><?php elseif (isset($_GET['saved'])): ?><div class="alert alert-success">Changes saved.</div><?php endif; ?>
<div class="card shadow mb-4"><div class="card-header"><h2 class="h6 m-0 font-weight-bold text-primary">Church details and contact information</h2></div><div class="card-body">
<form method="post" enctype="multipart/form-data" autocomplete="off"><?= csrf_input() ?><input type="hidden" name="action" value="save"><div class="form-row">
<?php foreach (['name' => 'Church name', 'church_code' => 'Church code', 'circuit_code' => 'Circuit code'] as $key => $label): ?>
<div class="form-group col-md-6"><label for="<?= $key ?>"><?= church_edit_escape($label) ?></label><input class="form-control" id="<?= $key ?>" name="<?= $key ?>" value="<?= church_edit_escape($church[$key] ?? '') ?>" <?= $key !== 'circuit_code' ? 'required' : '' ?> maxlength="<?= $key === 'name' ? 255 : 10 ?>"></div>
<?php endforeach; foreach ($fields as $key => $label): ?>
<div class="form-group col-md-6"><label for="<?= $key ?>"><?= church_edit_escape($label) ?></label><input class="form-control" id="<?= $key ?>" name="<?= $key ?>" value="<?= church_edit_escape($profile[$key] ?? '') ?>" maxlength="<?= in_array($key, ['diocese', 'circuit', 'society'], true) ? 150 : 255 ?>" <?= $key === 'email' ? 'type="email"' : '' ?>></div>
<?php endforeach; ?><div class="form-group col-md-6"><label for="logo">Logo</label><?php if (!empty($church['logo'])): ?><br><img src="<?= church_edit_escape(BASE_URL.'/uploads/'.$church['logo']) ?>" alt="Current church logo" height="40"><?php endif; ?><input type="file" class="form-control-file" id="logo" name="logo" accept="image/jpeg,image/png,image/gif,image/webp"></div></div><button class="btn btn-primary">Save church details</button></form></div></div>
<div class="card shadow mb-4" id="officers"><div class="card-header"><h2 class="h6 m-0 font-weight-bold text-primary">Ministers, stewards and administrative positions</h2></div><div class="card-body">
<p>Assign active registered members of this church. A member may hold more than one position. Single-person positions are limited to one assignment per church.</p>
<?php if ($officers): ?><div class="table-responsive"><table class="table"><thead><tr><th>Position</th><th>Member</th><th>CRN</th><th></th></tr></thead><tbody><?php foreach ($officers as $officer): ?><tr><td><?= church_edit_escape($officer['position_title']) ?></td><td><?= church_edit_escape($officer['full_name']) ?><?php if ($officer['status'] !== 'active' || $officer['is_archived'] || (int)$officer['member_church_id'] !== $id): ?> <span class="text-warning">(membership needs review)</span><?php endif; ?></td><td><?= church_edit_escape($officer['crn']) ?></td><td><form method="post" onsubmit="return confirm('Remove this assignment?')"><?= csrf_input() ?><input type="hidden" name="action" value="remove_officer"><input type="hidden" name="officer_id" value="<?= (int)$officer['id'] ?>"><button class="btn btn-sm btn-outline-danger">Remove</button></form></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><p class="text-muted">No positions assigned yet.</p><?php endif; ?>
<form method="post"><?= csrf_input() ?><input type="hidden" name="action" value="add_officer"><div class="form-row"><div class="form-group col-md-5"><label for="member_crn">Member CRN</label><div class="input-group"><input id="member_crn" name="member_crn" class="form-control" maxlength="50" required autocomplete="off" placeholder="Enter exact CRN"><div class="input-group-append"><button type="button" id="find_member" class="btn btn-outline-primary">Find</button></div></div><small id="member_lookup_result" class="form-text text-muted" role="status" aria-live="polite">Enter a CRN and select Find to check the member.</small></div><div class="form-group col-md-5"><label for="position_title">Position</label><select id="position_title" name="position_title" class="form-control" required onchange="document.getElementById('other_position_group').hidden = this.value !== '__other__'; document.getElementById('other_position').required = this.value === '__other__';"><option value="">Select a position</option><?php foreach ($positions as $group => $titles): ?><optgroup label="<?= church_edit_escape($group) ?>"><?php foreach ($titles as $title => $single): ?><option value="<?= church_edit_escape($title) ?>"><?= church_edit_escape($title) ?><?= $single ? ' (one person)' : ' (multiple)' ?></option><?php endforeach; ?></optgroup><?php endforeach; ?><option value="__other__">Other administrative position</option></select></div><div class="form-group col-md-5" id="other_position_group" hidden><label for="other_position">Other position</label><input id="other_position" name="other_position" class="form-control" maxlength="150"></div><div class="form-group col-md-2 d-flex align-items-end"><button class="btn btn-primary">Assign</button></div></div></form></div></div>
<script>
(function () {
    var input = document.getElementById('member_crn');
    var button = document.getElementById('find_member');
    var result = document.getElementById('member_lookup_result');
    var requestNumber = 0;
    input.addEventListener('input', function () { requestNumber++; result.textContent = 'Enter a CRN and select Find to check the member.'; });
    button.addEventListener('click', function () {
        var crn = input.value.trim();
        if (!crn) { result.textContent = 'Enter a CRN.'; return; }
        var current = ++requestNumber;
        result.textContent = 'Searching...';
        var url = new URL(window.location.href);
        url.searchParams.set('lookup_crn', crn);
        fetch(url.toString(), {headers: {'Accept': 'application/json'}})
            .then(function (response) { if (!response.ok) throw new Error('Lookup failed'); return response.json(); })
            .then(function (data) { if (current === requestNumber) result.textContent = data.found ? data.name + ' (' + data.crn + ')' : data.message; })
            .catch(function () { if (current === requestNumber) result.textContent = 'Unable to search for the member. Please try again.'; });
    });
})();
</script>
<?php $page_content = ob_get_clean(); include __DIR__.'/../includes/layout.php';
