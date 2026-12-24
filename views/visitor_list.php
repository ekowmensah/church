<?php
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../services/UnifiedAttendanceReportService.php';

// Only allow logged-in users
if (!is_logged_in()) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// Robust super admin bypass and permission check
$is_super_admin = is_super_admin();

if (!$is_super_admin && !has_permission('view_visitor_list')) {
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
$can_add = $is_super_admin || has_permission('create_visitor');
$can_edit = $is_super_admin || has_permission('edit_visitor');
$can_delete = $is_super_admin || has_permission('delete_visitor');
$can_convert = $is_super_admin || has_permission('convert_visitor') || has_permission('convert_visitor_to_member');
$can_follow_up = $is_super_admin || has_permission('manage_visitor_follow_up');
$can_view = true; // Already validated above

// Filter by visit date, with inclusive and independently optional bounds.
$visitDateFrom = is_string($_GET['from_date'] ?? '') ? trim($_GET['from_date'] ?? '') : '';
$visitDateTo = is_string($_GET['to_date'] ?? '') ? trim($_GET['to_date'] ?? '') : '';
$dateFilterError = '';
$validVisitDate = static function ($value) {
    if ($value === '') return true;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date && $date->format('Y-m-d') === $value;
};
if (!$validVisitDate($visitDateFrom) || !$validVisitDate($visitDateTo)) {
    $dateFilterError = 'Enter valid visit dates.';
} elseif ($visitDateFrom !== '' && $visitDateTo !== '' && $visitDateFrom > $visitDateTo) {
    $dateFilterError = 'The start date must be on or before the end date.';
}

// Add church-scoped invitation and retained conversion details.
$visitor_sql = "SELECT v.*, invited.crn AS invited_crn,
                       CONCAT(invited.last_name, ' ', invited.first_name, ' ', invited.middle_name) AS invited_name,
                       converted.crn AS converted_crn,
                       CONCAT(converted.first_name, ' ', converted.middle_name, ' ', converted.last_name) AS converted_name,
                       follow_up_user.name AS follow_up_assigned_name
                  FROM visitors v
                  LEFT JOIN members invited ON v.invited_by = invited.id
                  LEFT JOIN members converted ON v.converted_to_member_id = converted.id
                  LEFT JOIN users follow_up_user ON follow_up_user.id = v.follow_up_assigned_to_user_id
                 WHERE v.is_duplicate_archived = 0";
$visitor_types = '';
$visitor_params = [];
if (!$is_super_admin) {
    $visitorScope = UnifiedAttendanceReportService::fromSession($conn);
    $visitorChurchIds = array_map('intval', array_column($visitorScope->getAllowedChurches(), 'id'));
    if ($visitorChurchIds) {
        $visitor_sql .= ' AND v.church_id IN (' . implode(',', array_fill(0, count($visitorChurchIds), '?')) . ')';
        $visitor_types = str_repeat('i', count($visitorChurchIds));
        $visitor_params = $visitorChurchIds;
    } else {
        $visitor_sql .= ' AND 1 = 0';
    }
}
// Populate choices from the same church-scoped visitor set, including former inviters.
$scopeSql = 'v.is_duplicate_archived = 0';
$scopeTypes = $visitor_types; $scopeParams = $visitor_params;
if (!$is_super_admin) {
    $scopeSql .= !empty($visitorChurchIds) ? ' AND v.church_id IN (' . implode(',', array_fill(0, count($visitorChurchIds), '?')) . ')' : ' AND 1 = 0';
}
$optionStmt = $conn->prepare("SELECT DISTINCT invited.id, invited.crn, TRIM(CONCAT_WS(' ', invited.first_name, invited.middle_name, invited.last_name)) AS name FROM visitors v JOIN members invited ON invited.id = v.invited_by WHERE {$scopeSql} ORDER BY name, invited.crn");
if ($scopeTypes !== '') $optionStmt->bind_param($scopeTypes, ...$scopeParams);
$optionStmt->execute(); $inviterOptions = $optionStmt->get_result()->fetch_all(MYSQLI_ASSOC); $optionStmt->close();
$optionStmt = $conn->prepare("SELECT DISTINCT church.id, church.name FROM visitors v JOIN churches church ON church.id = v.church_id WHERE {$scopeSql} ORDER BY church.name, church.id");
if ($scopeTypes !== '') $optionStmt->bind_param($scopeTypes, ...$scopeParams);
$optionStmt->execute(); $churchOptions = $optionStmt->get_result()->fetch_all(MYSQLI_ASSOC); $optionStmt->close();
$readFilter = static function (string $key): string { return is_string($_GET[$key] ?? '') ? trim($_GET[$key] ?? '') : ''; };
$filters = [];
foreach (['church_id', 'invited_by', 'gender', 'marital_status', 'want_member', 'conversion_status', 'follow_up_status', 'region', 'home_town', 'occupation', 'purpose'] as $key) $filters[$key] = $readFilter($key);
$allowedFilters = [
    'gender' => ['Male', 'Female'], 'marital_status' => ['Single', 'Married', 'Divorced', 'Widowed'],
    'want_member' => ['Yes', 'No'], 'conversion_status' => ['visitor', 'registered'],
    'follow_up_status' => ['not_started', 'contacted', 'in_progress', 'completed', 'unreachable', 'declined'],
];
foreach ($allowedFilters as $key => $options) if ($filters[$key] !== '' && !in_array($filters[$key], $options, true)) $dateFilterError = 'Choose a valid filter option.';
if ($filters['church_id'] !== '' && (!ctype_digit($filters['church_id']) || (int)$filters['church_id'] < 1)) $dateFilterError = 'Choose a valid church.';
if ($filters['invited_by'] !== '' && $filters['invited_by'] !== 'none' && (!ctype_digit($filters['invited_by']) || (int)$filters['invited_by'] < 1)) $dateFilterError = 'Choose a valid inviting member.';
foreach (['region', 'home_town', 'occupation', 'purpose'] as $key) if (mb_strlen($filters[$key]) > 150) $dateFilterError = 'Filter text must be 150 characters or fewer.';
if ($dateFilterError !== '') {
    $visitor_sql .= ' AND 1 = 0';
} else {
    if ($visitDateFrom !== '') { $visitor_sql .= ' AND v.visit_date >= ?'; $visitor_types .= 's'; $visitor_params[] = $visitDateFrom; }
    if ($visitDateTo !== '') { $visitor_sql .= ' AND v.visit_date <= ?'; $visitor_types .= 's'; $visitor_params[] = $visitDateTo; }
    if ($filters['church_id'] !== '') { $visitor_sql .= ' AND v.church_id = ?'; $visitor_types .= 'i'; $visitor_params[] = (int)$filters['church_id']; }
    if ($filters['invited_by'] === 'none') $visitor_sql .= ' AND v.invited_by IS NULL';
    elseif ($filters['invited_by'] !== '') { $visitor_sql .= ' AND v.invited_by = ?'; $visitor_types .= 'i'; $visitor_params[] = (int)$filters['invited_by']; }
    foreach (array_keys($allowedFilters) as $key) if ($filters[$key] !== '') { $visitor_sql .= ' AND v.' . $key . ' = ?'; $visitor_types .= 's'; $visitor_params[] = $filters[$key]; }
    foreach (['region', 'home_town', 'occupation', 'purpose'] as $key) if ($filters[$key] !== '') { $visitor_sql .= " AND v.$key LIKE CONCAT('%', ?, '%')"; $visitor_types .= 's'; $visitor_params[] = $filters[$key]; }

}
$visitor_sql .= ' ORDER BY v.visit_date DESC, v.id DESC';
$visitor_stmt = $conn->prepare($visitor_sql);
if ($visitor_types !== '') $visitor_stmt->bind_param($visitor_types, ...$visitor_params);
$visitor_stmt->execute();
$visitors = $visitor_stmt->get_result();
ob_start();
?>

<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/visitor_list_custom.css?v=2">
<style>
  .dataTables_filter input { border-radius: 20px; border: 1px solid #ced4da; }
</style>

<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/dataTables.bootstrap4.min.js"></script>
<script>
$(function(){
  $('#visitorTable').DataTable({
    responsive: false, // Disable responsive to prevent column collapse
    pageLength: 10,
    order: [[6, 'desc']],
    language: { search: "<i class='fas fa-search mr-1'></i> Search:" }
  });
  if ($.fn.select2) $('#filter_invited_by').select2({width: '100%', placeholder: 'All inviting members'});
  $('[data-toggle="tooltip"]').tooltip();
});
</script>
<div class="container-fluid mt-4">
  <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center mb-2 mb-md-0">
      <h2 class="mb-0 mr-2"><i class="fas fa-user-friends mr-2"></i>Visitors</h2>
      <span class="badge badge-pill badge-info ml-2" style="font-size:1rem;"><i class="fas fa-users mr-1"></i> <?= $visitors ? $visitors->num_rows : 0 ?> Total</span>
    </div>
    <a href="visitor_form.php" class="btn btn-primary shadow-sm <?= !$can_add ? 'disabled' : '' ?>"><i class="fas fa-plus mr-1"></i> Add Visitor</a>
    <button type="button" class="btn btn-success ml-2" id="bulkSmsBtn"><i class="fas fa-sms mr-1"></i> Bulk SMS</button>
  </div>
  <div class="card shadow-sm mb-3"><div class="card-body">
    <form method="get" class="form-row align-items-end" aria-label="Filter visitors">
      <div class="form-group col-sm-4 col-lg-3"><label for="from_date">Visit date from</label><input type="date" class="form-control" id="from_date" name="from_date" value="<?= htmlspecialchars($visitDateFrom, ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="form-group col-sm-4 col-lg-3"><label for="to_date">Visit date to</label><input type="date" class="form-control" id="to_date" name="to_date" value="<?= htmlspecialchars($visitDateTo, ENT_QUOTES, 'UTF-8') ?>"></div>
      <div class="form-group col-sm-4 col-lg-3"><label for="filter_church">Church</label><select class="form-control" id="filter_church" name="church_id"><option value="">All authorized churches</option><?php foreach ($churchOptions as $church): ?><option value="<?= (int)$church['id'] ?>" <?= $filters['church_id'] === (string)$church['id'] ? 'selected' : '' ?>><?= htmlspecialchars($church['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
      <div class="form-group col-sm-4 col-lg-3"><label for="filter_invited_by">Invited by</label><select class="form-control" id="filter_invited_by" name="invited_by"><option value="">All inviting members</option><option value="none" <?= $filters['invited_by'] === 'none' ? 'selected' : '' ?>>No inviting member recorded</option><?php foreach ($inviterOptions as $inviter): ?><option value="<?= (int)$inviter['id'] ?>" <?= $filters['invited_by'] === (string)$inviter['id'] ? 'selected' : '' ?>><?= htmlspecialchars($inviter['name'].' ('.($inviter['crn'] ?: 'No CRN').')', ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
      <?php $filterLabels = ['gender'=>'Gender', 'marital_status'=>'Marital status', 'want_member'=>'Wants to be a member', 'conversion_status'=>'Visitor status', 'follow_up_status'=>'Follow-up status']; foreach ($allowedFilters as $key => $options): ?>
      <div class="form-group col-sm-6 col-lg-3"><label for="filter_<?= $key ?>"><?= htmlspecialchars($filterLabels[$key]) ?></label><select class="form-control" id="filter_<?= $key ?>" name="<?= $key ?>"><option value="">All</option><?php foreach ($options as $option): ?><option value="<?= htmlspecialchars($option, ENT_QUOTES, 'UTF-8') ?>" <?= $filters[$key] === $option ? 'selected' : '' ?>><?= htmlspecialchars(ucwords(str_replace('_', ' ', $option)), ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
      <?php endforeach; foreach (['region'=>'Region', 'home_town'=>'Home town', 'occupation'=>'Occupation', 'purpose'=>'Purpose'] as $key => $label): ?>
      <div class="form-group col-sm-6 col-lg-3"><label for="filter_<?= $key ?>"><?= htmlspecialchars($label) ?></label><input class="form-control" id="filter_<?= $key ?>" name="<?= $key ?>" maxlength="150" value="<?= htmlspecialchars($filters[$key], ENT_QUOTES, 'UTF-8') ?>" placeholder="Contains text"></div>
      <?php endforeach; ?>
      <div class="form-group col-12"><button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1" aria-hidden="true"></i>Filter</button> <a href="visitor_list.php" class="btn btn-outline-secondary">Clear</a></div>
    </form>
    <?php if ($dateFilterError !== ''): ?><div class="alert alert-danger mb-0" role="alert"><?= htmlspecialchars($dateFilterError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
  </div></div>
  <div class="card shadow-sm">
    <div class="card-body">
      <div class="table-responsive">
        <table id="visitorTable" class="table table-hover table-striped table-bordered visitor-table" style="width:100%">
          <thead class="thead-light">
            <tr>
              <th><input type="checkbox" id="selectAllVisitors"></th>
              <th>Name</th>
              <th>Status</th>
              <th>Follow-up</th>
              <th>Gender</th>
              <th>Phone</th>
              <th>Visit Date</th>
              <th>Invited By</th>
              <th>Purpose</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($visitors && $visitors->num_rows > 0): $i=1; while($v = $visitors->fetch_assoc()): ?>
              <tr class="visitor-table-row">
                <td class="text-center"><input type="checkbox" class="visitor-checkbox" value="<?= $v['id'] ?>" data-name="<?= htmlspecialchars($v['name']) ?>" data-phone="<?= htmlspecialchars($v['phone']) ?>" data-email="<?= htmlspecialchars($v['email']) ?>"></td>
                <td>
                  <span class="font-weight-bold"><?= htmlspecialchars($v['name']) ?></span><br>
                  <span class="text-muted small"> <?= htmlspecialchars($v['email']) ?> </span>
                </td>
                <td><?php if (($v['conversion_status'] ?? 'visitor') === 'registered'): ?>
                    <span class="badge badge-success">Registered</span><br>
                    <small><?= htmlspecialchars($v['converted_crn'] ?? '') ?></small>
                <?php else: ?><span class="badge badge-info">Visitor</span><?php endif; ?></td>
                <td><span class="badge badge-<?= in_array($v['follow_up_status'] ?? '', ['completed'], true) ? 'success' : (in_array($v['follow_up_status'] ?? '', ['unreachable','declined'], true) ? 'secondary' : 'warning') ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $v['follow_up_status'] ?? 'not_started'))) ?></span><?php if (!empty($v['next_follow_up_date'])): ?><br><small class="<?= $v['next_follow_up_date'] < date('Y-m-d') ? 'text-danger font-weight-bold' : 'text-muted' ?>">Next: <?= htmlspecialchars($v['next_follow_up_date']) ?></small><?php endif; ?><?php if (!empty($v['follow_up_assigned_name'])): ?><br><small class="text-muted"><?= htmlspecialchars($v['follow_up_assigned_name']) ?></small><?php endif; ?></td>
                <td><?= $v['gender'] ? htmlspecialchars(ucfirst($v['gender'])) : '-' ?></td>
                <td><a href="tel:<?= htmlspecialchars($v['phone']) ?>" class="text-dark" data-toggle="tooltip" title="Call"><?= htmlspecialchars($v['phone']) ?></a></td>

                <td><?= htmlspecialchars($v['visit_date']) ?></td>
                <td><?php
                  if ($v['invited_name'] && $v['invited_crn']) {
                    echo htmlspecialchars($v['invited_name']) . '<br><span class="text-muted small">' . htmlspecialchars($v['invited_crn']) . '</span>';
                  } elseif ($v['invited_name']) {
                    echo htmlspecialchars($v['invited_name']);
                  } else {
                    echo '-';
                  }
                ?></td>
                <td class="purpose"><?= htmlspecialchars($v['purpose']) ?></td>

                <td class="visitor-action-btns text-nowrap">
                  <button type="button" class="btn btn-sm btn-outline-primary visitor-sms-btn" data-toggle="tooltip" title="Send SMS" data-id="<?= $v['id'] ?>" data-name="<?= htmlspecialchars($v['name']) ?>" data-phone="<?= htmlspecialchars($v['phone']) ?>" data-email="<?= htmlspecialchars($v['email']) ?>"><i class="fas fa-sms"></i></button>
                  <?php if ($can_follow_up): ?><a href="visitor_follow_up.php?id=<?= (int) $v['id'] ?>" class="btn btn-sm btn-outline-success" data-toggle="tooltip" title="Visitor follow-up"><i class="fas fa-people-arrows"></i></a><?php endif; ?>
                  <?php if (($v['conversion_status'] ?? 'visitor') === 'registered' && !empty($v['converted_to_member_id'])): ?>
                    <a href="member_view.php?id=<?= (int) $v['converted_to_member_id'] ?>" class="btn btn-sm btn-success" data-toggle="tooltip" title="View registered member"><i class="fas fa-user-check"></i></a>
                  <?php elseif ($can_convert): ?><!--
                    <a href="convert_visitor.php?visitor_id=<?= $v['id'] ?>" class="btn btn-sm btn-outline-info" data-toggle="tooltip" title="Convert to Member"><i class="fas fa-user-plus"></i></a> -->
                  <?php endif; ?>
                  <a href="visitor_form.php?id=<?= $v['id'] ?>" class="btn btn-sm btn-outline-warning <?= !$can_edit ? 'disabled' : '' ?>" data-toggle="tooltip" title="Edit"><i class="fas fa-edit"></i></a>
                  <?php if (($v['conversion_status'] ?? 'visitor') === 'registered'): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled data-toggle="tooltip" title="Registered visitor history is retained"><i class="fas fa-lock"></i></button>
                  <?php elseif ($can_delete): ?>
                    <form action="visitor_delete.php" method="post" class="d-inline" onsubmit="return confirm('Delete this unregistered visitor?');">
                      <?= csrf_input() ?>
                      <input type="hidden" name="id" value="<?= (int) $v['id'] ?>">
                      <button type="submit" class="btn btn-sm btn-outline-danger" data-toggle="tooltip" title="Delete"><i class="fas fa-trash"></i></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endwhile; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>
<?php
ob_start();
include 'visitor_sms_modal.php';
$modal_html = ob_get_clean();
?>
<script>
$(function() {
  // Select all checkboxes
  $('#selectAllVisitors').on('change', function() {
    $('.visitor-checkbox').prop('checked', $(this).prop('checked'));
  });

  // Open SMS modal for single visitor
  $('.visitor-sms-btn').on('click', function() {
    var name = $(this).data('name');
    var phone = $(this).data('phone');
    var email = $(this).data('email');
    var id = $(this).data('id');
    $('#visitorSmsRecipients').val(name + ' (' + phone + ')');
    $('#visitorSmsRecipientIds').val(id);
    $('#visitorSmsFeedback').removeClass('alert-success alert-danger').addClass('d-none').text('');
    $('#visitorSmsModal').modal('show');
  });

  // Bulk SMS button
  $('#bulkSmsBtn').on('click', function() {
    var checked = $('.visitor-checkbox:checked');
    if (checked.length === 0) {
      alert('Please select at least one visitor.');
      return;
    }
    var names = [];
    var ids = [];
    checked.each(function() {
      names.push($(this).data('name') + ' (' + $(this).data('phone') + ')');
      ids.push($(this).val());
    });
    $('#visitorSmsRecipients').val(names.join(', '));
    $('#visitorSmsRecipientIds').val(ids.join(','));
    $('#visitorSmsFeedback').removeClass('alert-success alert-danger').addClass('d-none').text('');
    $('#visitorSmsModal').modal('show');
  });

  // AJAX send SMS
  $('#visitorSmsForm').on('submit', function(e) {
    e.preventDefault();
    var ids = $('#visitorSmsRecipientIds').val();
    var message = $('#visitorSmsMessage').val();
    $.post('visitor_send_sms.php', { recipient_ids: ids, message: message }, function(resp) {
      var feedback = $('#visitorSmsFeedback');
      if (resp.success) {
        feedback.removeClass('d-none alert-danger').addClass('alert-success').text('SMS sent successfully!');
        setTimeout(function() { $('#visitorSmsModal').modal('hide'); }, 1500);
      } else {
        feedback.removeClass('d-none alert-success').addClass('alert-danger').text(resp.error || 'Failed to send SMS.');
      }
    }, 'json').fail(function() {
      $('#visitorSmsFeedback').removeClass('d-none alert-success').addClass('alert-danger').text('Failed to send SMS.');
    });
  });
});
</script>
<?php
$page_content = ob_get_clean();
include '../includes/layout.php';
?>
