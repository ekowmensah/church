<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';

require_login();
$isSuperAdmin = is_super_admin();
if (!$isSuperAdmin && !has_permission('view_church_list')) {
    http_response_code(403);
    require __DIR__.'/errors/403.php';
    exit;
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$id) { http_response_code(400); exit('Invalid church ID.'); }
$stmt = $conn->prepare('SELECT c.*, p.denomination, p.diocese, p.circuit, p.society, p.postal_address, p.telephone, p.email, p.website, p.portal, p.gps_address, p.street_address, p.online_address FROM churches c LEFT JOIN church_profiles p ON p.church_id = c.id WHERE c.id = ?');
$stmt->bind_param('i', $id); $stmt->execute(); $church = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$church) { http_response_code(404); exit('Church not found.'); }
$stmt = $conn->prepare("SELECT o.position_title, m.crn, m.phone, m.telephone, m.email, m.status, m.is_archived, m.church_id AS member_church_id, TRIM(CONCAT_WS(' ', m.first_name, m.middle_name, m.last_name)) AS full_name FROM church_officers o JOIN members m ON m.id = o.member_id WHERE o.church_id = ? ORDER BY o.position_title, m.last_name, m.first_name");
$stmt->bind_param('i', $id); $stmt->execute(); $officers = $stmt->get_result()->fetch_all(MYSQLI_ASSOC); $stmt->close();
$canEdit = $isSuperAdmin || has_permission('edit_church');
$sections = [
    'Church information' => ['church_code' => 'Church code', 'circuit_code' => 'Circuit code', 'denomination' => 'Denomination', 'diocese' => 'Diocese', 'circuit' => 'Circuit', 'society' => 'Society'],
    'Contact and address' => ['postal_address' => 'Postal address', 'telephone' => 'Telephone', 'email' => 'Email', 'website' => 'Website', 'portal' => 'Portal', 'gps_address' => 'GPS address', 'street_address' => 'Street address', 'online_address' => 'Online address'],
];
function church_view_escape($value) { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
$page_title = 'Church Details';
ob_start();
?>
<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-2 mb-sm-0 text-gray-800"><?= church_view_escape($church['name']) ?></h1>
    <div>
        <?php if ($canEdit): ?><a href="church_edit.php?id=<?= (int) $id ?>" class="btn btn-primary btn-sm"><i class="fas fa-edit" aria-hidden="true"></i> Edit Church</a><?php endif; ?>
        <a href="church_list.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left" aria-hidden="true"></i> Back to List</a>
    </div>
</div>
<?php if (!empty($church['logo'])): ?><div class="mb-4"><img src="<?= church_view_escape(BASE_URL.'/uploads/'.$church['logo']) ?>" alt="<?= church_view_escape($church['name']) ?> logo" style="max-height: 100px; max-width: 100%;"></div><?php endif; ?>
<div class="row">
<?php foreach ($sections as $heading => $fields): ?>
    <div class="col-lg-6"><section class="card shadow mb-4"><div class="card-header py-3"><h2 class="h6 m-0 font-weight-bold text-primary"><?= church_view_escape($heading) ?></h2></div><div class="card-body">
        <dl class="row mb-0">
        <?php foreach ($fields as $key => $label): ?>
            <dt class="col-sm-5"><?= church_view_escape($label) ?></dt><dd class="col-sm-7"><?= trim((string) ($church[$key] ?? '')) !== '' ? church_view_escape($church[$key]) : '<span class="text-muted">Not provided</span>' ?></dd>
        <?php endforeach; ?>
        </dl>
    </div></section></div>
<?php endforeach; ?>
</div>
<section class="card shadow mb-4"><div class="card-header py-3"><h2 class="h6 m-0 font-weight-bold text-primary">Ministers and administration</h2></div><div class="card-body">
<?php if (!$officers): ?><p class="text-muted mb-0">No positions assigned yet.</p><?php else: ?>
<div class="table-responsive"><table class="table table-bordered mb-0"><thead><tr><th>Position</th><th>Member</th><th>CRN</th><th>Phone</th><th>Telephone</th><th>Email</th></tr></thead><tbody>
<?php foreach ($officers as $officer): ?><tr><td><?= church_view_escape($officer['position_title']) ?></td><td><?= church_view_escape($officer['full_name']) ?><?php if ($officer['status'] !== 'active' || $officer['is_archived'] || (int)$officer['member_church_id'] !== $id): ?> <span class="text-warning">(membership needs review)</span><?php endif; ?></td><td><?= church_view_escape($officer['crn']) ?></td><td><?= church_view_escape($officer['phone'] ?: 'Not provided') ?></td><td><?= church_view_escape($officer['telephone'] ?: 'Not provided') ?></td><td><?= church_view_escape($officer['email'] ?: 'Not provided') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php endif; ?>
</div></section>
<?php $page_content = ob_get_clean(); require __DIR__.'/../includes/layout.php';
