<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';

// Only allow logged-in users
if (!is_logged_in()) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// Robust super admin bypass and permission check
$is_super_admin = is_super_admin();

if (!$is_super_admin && !has_permission('view_church_list')) {
    http_response_code(403);
    if (file_exists(__DIR__.'/errors/403.php')) {
        include __DIR__.'/errors/403.php';
    } else if (file_exists(dirname(__DIR__).'/views/errors/403.php')) {
        include dirname(__DIR__).'/views/errors/403.php';
    } else {
        echo '<div class="alert alert-danger"><h4>403 Forbidden</h4><p>You do not have permission to access this page.</p></div>';
    }
    exit;
}

// Set permission flags for UI elements
$can_add = $is_super_admin || has_permission('create_church');
$can_edit = $is_super_admin || has_permission('edit_church');
$can_delete = $is_super_admin || has_permission('delete_church');
$can_view = true; // Already validated above

// Include churches that do not yet have a profile.
$churches = $conn->query("SELECT c.*, p.denomination, p.diocese, p.circuit, p.society,
    p.postal_address, p.telephone, p.email, p.website, p.portal, p.gps_address,
    p.street_address, p.online_address
    FROM churches c LEFT JOIN church_profiles p ON p.church_id = c.id
    ORDER BY c.created_at DESC");
$profileColumns = [
    'denomination' => 'Denomination', 'diocese' => 'Diocese', 'circuit' => 'Circuit',
    'society' => 'Society', 'postal_address' => 'Postal Address', 'telephone' => 'Telephone',
    'email' => 'Email', 'website' => 'Website', 'portal' => 'Portal', 'gps_address' => 'GPS Address',
    'street_address' => 'Street Address', 'online_address' => 'Online Address',
];

ob_start();
?>
<style>
#churchTable { width: 100%; font-size: .875rem; }
#churchTable th, #churchTable td { padding: .35rem .5rem; vertical-align: middle; white-space: nowrap; }
#churchTable td.church-detail { max-width: 15rem; overflow: hidden; text-overflow: ellipsis; }
#churchTable .btn-sm { padding: .2rem .4rem; }
@media screen {
    #churchTable .action-column, #churchTable .assign-column { position: sticky; z-index: 2; background: #fff; }
    #churchTable .action-column { right: var(--church-assign-width, 0px); box-shadow: -3px 0 5px rgba(0, 0, 0, .08); }
    #churchTable .assign-column { right: 0; }
    #churchTable thead .action-column, #churchTable thead .assign-column { z-index: 3; background: #f8f9fc; }
}
@media print {
    #churchTable td.church-detail { max-width: none; overflow: visible; white-space: normal; }
}
</style>
<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800">Churches</h1>
    <?php if ($can_add): ?>
    <a href="church_form.php" class="d-none d-sm-inline-block btn btn-sm btn-primary shadow-sm">
        <i class="fas fa-plus fa-sm text-white-50"></i> Add Church
    </a>
    <?php endif; ?>
</div>
<div class="card shadow mb-4">
    <div class="card-header py-3">
        <h6 class="m-0 font-weight-bold text-primary">Church List</h6>
    </div>
    <div class="card-body">
    <?php if (isset($_GET['added'])): ?>
        <div class="alert alert-success">Church added successfully!</div>
    <?php elseif (isset($_GET['updated'])): ?>
        <div class="alert alert-success">Church updated successfully!</div>
    <?php elseif (isset($_GET['deleted'])): ?>
        <div class="alert alert-success">Church deleted successfully!</div>
    <?php endif; ?>
    <div class="table-responsive">
        <table class="table table-bordered" id="churchTable" width="100%" cellspacing="0">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Church Code</th>
                    <th>Location Code</th>
                    <?php foreach ($profileColumns as $label): ?><th><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></th><?php endforeach; ?>
                    <th>Logo</th>
                    <th>Created At</th>
                    <th class="action-column">Actions</th>
                    <?php if ($can_edit): ?><th class="assign-column">Assign</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
            <?php while($row = $churches->fetch_assoc()): ?>
                <tr>
                    <td><?=htmlspecialchars($row['name'])?></td>
                    <td><?=htmlspecialchars($row['church_code'])?></td>
                    <td><?=htmlspecialchars($row['circuit_code'] ?? '', ENT_QUOTES, 'UTF-8')?></td>
                    <?php foreach ($profileColumns as $key => $label): ?>
                    <td class="church-detail" title="<?= htmlspecialchars((string) ($row[$key] ?? ''), ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars((string) ($row[$key] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                    <?php endforeach; ?>
                    <td><?php if ($row['logo']): ?><img src="<?= BASE_URL ?>/uploads/<?=htmlspecialchars($row['logo'])?>" alt="logo" height="40"><?php endif; ?></td>
                    <td><?=htmlspecialchars($row['created_at'])?></td>
                    <td class="action-column">
                        <a href="church_view.php?id=<?= (int) $row['id'] ?>" class="btn btn-sm btn-primary" title="View church" aria-label="View <?= htmlspecialchars((string) $row['name'], ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-eye" aria-hidden="true"></i></a>
                        <?php if ($can_edit): ?>
                        <a href="church_edit.php?id=<?=$row['id']?>" class="btn btn-sm btn-info" title="Edit"><i class="fas fa-edit"></i></a>
                        <?php endif; ?>
                        <?php if ($can_delete): ?>
                        <form method="post" action="church_delete.php" class="d-inline" onsubmit="return confirm('Delete this church?')"><?= csrf_input() ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>"><button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fas fa-trash"></i></button></form>
                        <?php endif; ?>
                    </td>
                    <?php if ($can_edit): ?><td class="assign-column"><button type="button" class="btn btn-sm btn-success assign-church" data-toggle="modal" data-target="#assignChurchModal" data-church-id="<?= (int) $row['id'] ?>" data-church-name="<?= htmlspecialchars((string) $row['name'], ENT_QUOTES, 'UTF-8') ?>"><i class="fas fa-user-plus" aria-hidden="true"></i> Assign</button></td><?php endif; ?>
                </tr>
            <?php endwhile; ?>
            </tbody>
            </table>
        </div>
    </div>
</div>
<?php if ($can_edit): ?>
<div class="modal fade" id="assignChurchModal" tabindex="-1" role="dialog" aria-labelledby="assignChurchTitle" aria-hidden="true">
 <div class="modal-dialog" role="document"><div class="modal-content">
  <div class="modal-header"><h2 class="modal-title h5" id="assignChurchTitle">Assign a position</h2><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>
  <div class="modal-body">
   <p id="assignChurchName" class="font-weight-bold"></p>
   <div class="form-group"><label for="assignCrn">Member CRN</label><div class="input-group"><input id="assignCrn" class="form-control" maxlength="50" autocomplete="off" placeholder="Enter exact CRN"><div class="input-group-append"><button type="button" class="btn btn-outline-primary" id="assignFind">Find member</button></div></div></div>
   <div id="assignMessage" role="status" aria-live="polite"></div>
   <div id="assignMemberFound" class="alert alert-success" hidden><div class="font-weight-bold h5">Member found</div><div id="assignMemberDetails" class="font-weight-bold h5 mb-0"></div></div>
   <form id="assignPositionForm" hidden><?= csrf_input() ?><input type="hidden" name="ajax_assignment" value="1"><input type="hidden" name="action" value="add_officer"><input type="hidden" name="member_crn" id="assignConfirmedCrn">
    <div class="form-group"><label for="assignPosition">Position</label><select id="assignPosition" name="position_title" class="form-control" required><option value="">Select a position</option><optgroup label="Ministers"><option>Superintendent Minister</option><option>Circuit Minister</option></optgroup><optgroup label="Administration"><option>Steward</option><option>Administrator</option><option>Charity Funds Stewards</option><option>Society Lay Council Chairman</option><option>Chapel Steward</option></optgroup><option value="__other__">Other administrative position</option></select></div>
    <div class="form-group" id="assignOtherGroup" hidden><label for="assignOther">Other position</label><input id="assignOther" name="other_position" class="form-control" maxlength="150"></div>
    <button class="btn btn-primary" type="submit" id="assignSubmit">Assign position</button>
   </form>
  </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
 </div></div>
</div>
<script>
(function () {
 var modal = document.getElementById('assignChurchModal'), crn = document.getElementById('assignCrn'), message = document.getElementById('assignMessage'), found = document.getElementById('assignMemberFound'), details = document.getElementById('assignMemberDetails'), form = document.getElementById('assignPositionForm'), confirmed = document.getElementById('assignConfirmedCrn'), position = document.getElementById('assignPosition'), other = document.getElementById('assignOther'), otherGroup = document.getElementById('assignOtherGroup'), find = document.getElementById('assignFind'), submit = document.getElementById('assignSubmit');
 var churchId = '', lookupSequence = 0, pending = false;
 function clearMatch() { lookupSequence++; found.hidden = true; form.hidden = true; confirmed.value = ''; message.textContent = ''; }
 $('#assignChurchModal').on('show.bs.modal', function (event) { var trigger = event.relatedTarget; churchId = trigger.getAttribute('data-church-id'); document.getElementById('assignChurchName').textContent = trigger.getAttribute('data-church-name'); crn.value = ''; form.reset(); otherGroup.hidden = true; other.required = false; clearMatch(); });
 $('#assignChurchModal').on('hide.bs.modal', function (event) { if (pending) event.preventDefault(); });
 $('#assignChurchModal').on('hidden.bs.modal', function () { clearMatch(); });
 crn.addEventListener('input', clearMatch);
 position.addEventListener('change', function () { otherGroup.hidden = position.value !== '__other__'; other.required = !otherGroup.hidden; });
 find.addEventListener('click', function () {
  clearMatch(); var value = crn.value.trim(), request = lookupSequence;
  if (!value) { message.textContent = 'Enter a member CRN.'; return; }
  message.textContent = 'Searching...';
  fetch('church_edit.php?id=' + encodeURIComponent(churchId) + '&lookup_crn=' + encodeURIComponent(value), {headers: {'Accept': 'application/json'}})
   .then(function (r) { if (!r.ok) throw new Error(); return r.json(); })
   .then(function (data) { if (request !== lookupSequence) return; if (!data.found) { message.textContent = data.message; return; } message.textContent = ''; details.textContent = data.name + ' ? CRN: ' + data.crn; found.hidden = false; confirmed.value = value; form.hidden = false; })
   .catch(function () { if (request === lookupSequence) message.textContent = 'Unable to search for the member. Please try again.'; });
 });
 form.addEventListener('submit', function (event) {
  event.preventDefault(); if (pending || !confirmed.value || confirmed.value !== crn.value.trim()) return;
  pending = true; submit.disabled = true; find.disabled = true; crn.disabled = true; message.textContent = 'Saving assignment...';
  fetch('church_edit.php?id=' + encodeURIComponent(churchId), {method: 'POST', body: new FormData(form), headers: {'Accept': 'application/json'}})
   .then(function (r) { return r.json().then(function (data) { if (!r.ok || !data.success) throw new Error(data.message || 'Unable to save assignment.'); return data; }); })
   .then(function () { clearMatch(); message.textContent = 'Position assigned successfully.'; crn.value = ''; form.reset(); otherGroup.hidden = true; other.required = false; })
   .catch(function (error) { message.textContent = error.message || 'Unable to save assignment. Please try again.'; })
   .finally(function () { pending = false; submit.disabled = false; find.disabled = false; crn.disabled = false; });
 });
})();
</script>
<?php endif; ?>
<!-- DataTables JS -->
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/datatables/dataTables.bootstrap4.min.css">
<script src="<?= BASE_URL ?>/assets/vendor/datatables/jquery.dataTables.min.js"></script>
<script src="<?= BASE_URL ?>/assets/vendor/datatables/dataTables.bootstrap4.min.js"></script>
<script>
$(document).ready(function() {
    var churchTable = $('#churchTable').DataTable({
        "pageLength": 10,
        "lengthMenu": [ [10, 25, 50, -1], [10, 25, 50, "All"] ],
        "order": [[<?= 4 + count($profileColumns) ?>, "desc"]],
        stateSave: true,
        stateDuration: -1,
        dom: 'Bfrtip',
        buttons: [
            { extend: 'colvis', text: '<i class="fas fa-columns mr-1"></i> Show / Hide Columns' },
            'copy', 'csv', 'excel', 'pdf', 'print'
        ]
    });
    function updateChurchActionOffset() {
        var table = document.getElementById('churchTable');
        var assignHeader = table.querySelector('thead .assign-column');
        table.style.setProperty('--church-assign-width', (assignHeader ? assignHeader.getBoundingClientRect().width : 0) + 'px');
    }
    churchTable.on('column-visibility.dt draw.dt', function () { requestAnimationFrame(updateChurchActionOffset); });
    window.addEventListener('resize', updateChurchActionOffset);
    updateChurchActionOffset();
});
</script>
<!-- DataTables Buttons -->
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.1/css/buttons.bootstrap4.min.css">
<script src="https://cdn.datatables.net/buttons/2.4.1/js/dataTables.buttons.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.bootstrap4.min.js"></script>
<script src="<?= BASE_URL ?>/AdminLTE/plugins/datatables-buttons/js/buttons.colVis.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.1.3/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.1.53/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.1/js/buttons.print.min.js"></script>
<script src="<?= BASE_URL ?>/assets/js/report-export-branding.js"></script>

<?php
$page_content = ob_get_clean();
include '../includes/layout.php';
