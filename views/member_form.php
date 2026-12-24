<?php
//if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__.'/../helpers/member_extended_details.php';
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/bible_class_capacity.php';
require_once __DIR__.'/../helpers/csrf.php';
require_once __DIR__.'/../helpers/member_transfer_origin.php';
require_once __DIR__.'/../helpers/role_of_serving_registration.php';
require_once __DIR__.'/../services/RegistrationDuplicateService.php';
require_once __DIR__.'/../services/RoleOfServingAccessService.php';

// Only allow logged-in users
if (!is_logged_in()) {
    header('Location: ' . BASE_URL . '/login.php');
    exit;
}

// Robust super admin bypass and permission check
$is_super_admin = is_super_admin();

// Check if editing or creating
$editing = isset($_GET['id']) && is_numeric($_GET['id']);
$required_permission = $editing ? 'edit_member' : 'create_member';

if (!$is_super_admin && !has_permission($required_permission)) {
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
$can_add = $is_super_admin || has_permission('create_member');
$can_edit = $is_super_admin || has_permission('edit_member');
$can_view = true; // Already validated above

$error = '';
$success = '';
$duplicate_matches = [];
$duplicateService = RegistrationDuplicateService::fromSession($conn);
$member = [
    'first_name'=>'','middle_name'=>'','last_name'=>'','crn'=>'','phone'=>'','email'=>'','class_id'=>'','church_id'=>'',
    'transfer_from_other_chapel'=>0,'transfer_diocese'=>'','transfer_circuit'=>'','transfer_society'=>'',
    'removal_note_provided'=>0,'superintendent_name'=>''
];

if ($editing) {
    $id = intval($_GET['id']);
    $stmt = $conn->prepare('SELECT * FROM members WHERE id = ? LIMIT 1');
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();
    $member = $result->fetch_assoc();
    if (!$member) {
        $error = 'Member not found.';
        $editing = false;
        $member = [
            'first_name'=>'','middle_name'=>'','last_name'=>'','crn'=>'','phone'=>'','email'=>'','class_id'=>'','church_id'=>'',
            'transfer_from_other_chapel'=>0,'transfer_diocese'=>'','transfer_circuit'=>'','transfer_society'=>'',
            'removal_note_provided'=>0,'superintendent_name'=>''
        ];
    }
}

// Fetch dropdowns
$churches = $conn->query("SELECT id, name FROM churches ORDER BY name ASC");
// Classes loaded dynamically by church selection
$users = $conn->query("SELECT id, name FROM users ORDER BY name ASC");
$roleOptionsResult = $conn->query("SELECT id, name FROM roles_of_serving ORDER BY name ASC");
$roleOptions = $roleOptionsResult ? $roleOptionsResult->fetch_all(MYSQLI_ASSOC) : [];
$selectedRoleIds = [];
if ($editing && !empty($id)) {
    $selectedRoleIds = array_map(
        'intval',
        array_column(role_of_serving_member_assignments($conn, (int) $id), 'id')
    );
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session token expired. Refresh the page and try again.';
    }
    $first_name = trim($_POST['first_name'] ?? '');
    $middle_name = trim($_POST['middle_name'] ?? '');
    $last_name = trim($_POST['last_name'] ?? '');
    $crn = trim($_POST['crn'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $class_id = intval($_POST['class_id'] ?? 0);
    $church_id = intval($_POST['church_id'] ?? 0);
    $selectedRoleIds = role_of_serving_normalize_ids((array) ($_POST['roles_of_serving'] ?? []));
    $transferOrigin = member_transfer_origin_from_input($_POST);
    member_transfer_origin_apply($member, $transferOrigin);
    $transfer_from_other_chapel = $transferOrigin['transfer_from_other_chapel'];
    $transfer_diocese = $transferOrigin['transfer_diocese'];
    $transfer_circuit = $transferOrigin['transfer_circuit'];
    $transfer_society = $transferOrigin['transfer_society'];
    $removal_note_provided = $transferOrigin['removal_note_provided'];
    $superintendent_name = $transferOrigin['superintendent_name'];
    foreach (['first_name', 'middle_name', 'last_name', 'crn', 'phone', 'email', 'class_id', 'church_id'] as $postedField) {
        $member[$postedField] = ${$postedField};
    }
    if (!$error) { try { member_extended_input($_POST); } catch (RuntimeException $e) { $error = $e->getMessage(); } }
    $transferError = member_transfer_origin_validation_error($transferOrigin);
    // Validate required fields
    if ($error) {
        // Preserve the CSRF error.
    } elseif (!$first_name || !$last_name || !$crn || !$phone || !$class_id || !$church_id) {
        $error = 'Please fill in all required fields.';
    } elseif ($transferError !== '') {
        $error = $transferError;
    } elseif (($roleError = role_of_serving_registration_validation_error($conn, $selectedRoleIds)) !== '') {
        $error = $roleError;
    } else {
        $registration_token = bin2hex(random_bytes(16));
        $current_member_id = $editing ? (int) $id : 0;
        $crn_stmt = $conn->prepare('SELECT id FROM members WHERE crn = ? AND (? = 0 OR id <> ?) LIMIT 1');
        $crn_stmt->bind_param('sii', $crn, $current_member_id, $current_member_id);
        $crn_stmt->execute();
        if ($crn_stmt->get_result()->fetch_assoc()) {
            $error = 'That CRN is already assigned to another member.';
        }
        $crn_stmt->close();

        if ($error) {
            // Exact registration numbers are never eligible for duplicate override.
        } elseif ($editing) {
            $member_status = (string) ($member['status'] ?? '');
            $current_class_id = (int) ($member['class_id'] ?? 0);
            $is_moving_active_member = ($member_status === 'active' && $current_class_id !== $class_id);

            if ($is_moving_active_member) {
                $capacity = bible_class_validate_capacity($conn, $class_id, $id);
                if (!$capacity['allowed']) {
                    $error = 'Member update blocked: ' . bible_class_capacity_error_message();
                }
            }

            if (!$error) {
                try {
                    $newPhotoPath = null;
                    $photo = member_photo_prepare($_FILES['photo'] ?? null, '', (string)($member['photo'] ?? ''), $newPhotoPath);
                    $conn->begin_transaction();
                    $stmt = $conn->prepare('UPDATE members SET first_name=?, middle_name=?, last_name=?, crn=?, phone=?, email=?, class_id=?, church_id=?, transfer_from_other_chapel=?, transfer_diocese=?, transfer_circuit=?, transfer_society=?, removal_note_provided=?, superintendent_name=? WHERE id=?');
                    $stmt->bind_param('ssssssiiisssisi', $first_name, $middle_name, $last_name, $crn, $phone, $email, $class_id, $church_id, $transfer_from_other_chapel, $transfer_diocese, $transfer_circuit, $transfer_society, $removal_note_provided, $superintendent_name, $id);
                    if (!$stmt->execute()) {
                        throw new RuntimeException($stmt->error ?: 'Unable to update the member.');
                    }
                    $stmt->close();
                    $photoStmt = $conn->prepare('UPDATE members SET photo=? WHERE id=?'); $photoStmt->bind_param('si', $photo, $id); $photoStmt->execute(); $photoStmt->close();
                    member_extended_save($conn, (int) $id, member_extended_input($_POST));
                    role_of_serving_replace_member_assignments($conn, (int) $id, $selectedRoleIds);
                    $roleAccessService = new RoleOfServingAccessService($conn);
                    $roleAccessService->syncMember((int) $id, (int) ($_SESSION['user_id'] ?? 0), 'Authorized registration form updated Roles of Serving.');
                    $conn->commit();
                    $success = 'Member updated. (Notification would be sent here)';
                } catch (Throwable $e) {
                    $conn->rollback();
                    if (!empty($newPhotoPath)) @unlink($newPhotoPath);
                    $error = is_bible_class_capacity_error($e->getMessage())
                        ? ('Member update blocked: ' . bible_class_capacity_error_message())
                        : $e->getMessage();
                }
            }
        } else {
            $capacity = bible_class_validate_capacity($conn, $class_id);
            if (!$capacity['allowed']) {
                $error = 'Member creation blocked: ' . bible_class_capacity_error_message();
            } else {
                try {
                    $duplicate_matches = $duplicateService->findMatches([
                        'first_name' => $first_name, 'middle_name' => $middle_name,
                        'last_name' => $last_name, 'phone' => $phone, 'email' => $email,
                    ], 'member', null, $church_id);
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
                $duplicateReason = trim((string) ($_POST['duplicate_reason'] ?? ''));
                if ($duplicate_matches && (!isset($_POST['continue_duplicate']) || $duplicateReason === '')) {
                    $error = 'Possible duplicate found. Review the matches below. To create a separate member, confirm and enter a reason.';
                }
                if (!$error) {
                $newMemberId = 0;
                try {
                    $conn->begin_transaction();
                    $stmt = $conn->prepare("INSERT INTO members (first_name, middle_name, last_name, crn, phone, email, class_id, church_id, registration_token, transfer_from_other_chapel, transfer_diocese, transfer_circuit, transfer_society, removal_note_provided, superintendent_name, status, deactivated_at, password_hash) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', '', '')");
                    $stmt->bind_param('ssssssiisisssis', $first_name, $middle_name, $last_name, $crn, $phone, $email, $class_id, $church_id, $registration_token, $transfer_from_other_chapel, $transfer_diocese, $transfer_circuit, $transfer_society, $removal_note_provided, $superintendent_name);
                    if (!$stmt->execute() || $stmt->affected_rows < 1) {
                        throw new RuntimeException($stmt->error ?: 'Unable to create the member.');
                    }
                    $newMemberId = (int) $stmt->insert_id;
                    $stmt->close();
                    member_extended_save($conn, $newMemberId, member_extended_input($_POST));
                    role_of_serving_replace_member_assignments($conn, $newMemberId, $selectedRoleIds);
                    if ($duplicate_matches) {
                        $duplicateService->recordMatches(
                            'member', $newMemberId, $church_id, $duplicate_matches,
                            'registration', $duplicateReason
                        );
                    }
                    $conn->commit();
                } catch (Throwable $e) {
                    $conn->rollback();
                    if (!empty($newPhotoPath)) @unlink($newPhotoPath);
                    $error = is_bible_class_capacity_error($e->getMessage())
                        ? ('Member creation blocked: ' . bible_class_capacity_error_message())
                        : $e->getMessage();
                }
                if (!$error && $newMemberId > 0) {
                    $registration_link = rtrim(BASE_URL, '/') . '/views/complete_registration.php?token=' . urlencode($registration_token);
                    $success = 'Member added successfully!<br>Registration link: <a href="' . $registration_link . '" target="_blank">' . htmlspecialchars($registration_link) . '</a>';
                    // Send registration SMS if phone is provided
                    if (!empty($phone)) {
                        require_once __DIR__.'/../includes/sms.php';
                        require_once __DIR__.'/../includes/sms_templates.php';
                        try {
                            // Hardcoded SMS message (no template lookup)
                            $msg = "Hi $first_name, click on the link to complete your registration: $registration_link"; // BASE_URL is now always used above
                            error_log("Attempting to send SMS to $phone (member add, hardcoded)");
                            $smsResult = send_sms($phone, $msg);
                            $logResult = log_sms($phone, $msg, null, 'registration', null, [
                                'member_name' => $first_name,
                                'link' => $registration_link,
                                'phone' => $phone,
                                'template' => 'registration_link (hardcoded)'
                            ]);
                            $smsSent = isset($smsResult['status']) && $smsResult['status'] === 'success';
                            $smsError = $smsResult['message'] ?? 'Unknown error';
                            error_log('SMS Send Status (member add, hardcoded): ' . ($smsSent ? 'Success' : 'Failed - ' . $smsError));
                            if ($smsSent) {
                                $success = 'Member added successfully! Registration link has been sent via SMS.<br>Registration link: <a href="' . $registration_link . '" target="_blank">' . htmlspecialchars($registration_link) . '</a>';
                            } else {
                                $success = 'Member added, but failed to send SMS: ' . $smsError . '<br>Please send this registration link manually: <a href="' . $registration_link . '" target="_blank">' . htmlspecialchars($registration_link) . '</a>';
                            }
                        } catch (Exception $e) {
                            $errorMsg = 'SMS sending exception (member add, hardcoded): ' . $e->getMessage();
                            error_log($errorMsg);
                            $success = 'Member added, but an error occurred while sending SMS: ' . $e->getMessage() . '<br>Please send the registration link manually: <a href="' . $registration_link . '" target="_blank">' . htmlspecialchars($registration_link) . '</a>';
                        }
                    }
                }
                }
            }
        }
    }
    $member = compact('first_name','middle_name','last_name','crn','phone','email','class_id','church_id');
}

ob_start();
?>
<div class="d-sm-flex align-items-center justify-content-between mb-4">
    <h1 class="h3 mb-0 text-gray-800"><?= $editing ? 'Edit Member' : 'Add Member' ?></h1>
    <a href="member_upload.php" class="btn btn-success btn-sm mr-2"><i class="fas fa-upload"></i> Bulk Member Upload</a>
    <a href="member_list.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to List</a>
</div>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card shadow mb-4">
            <div class="card-header py-3">
                <h6 class="m-0 font-weight-bold text-primary">Member Details</h6>
            </div>
            <div class="card-body">
                <?php if ($error): ?><div class="alert alert-danger"><?= htmlspecialchars($error) ?></div><?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"> <?= $success ?> </div>
                    <script>
                    $(function(){
                        $('form :input').prop('disabled', true);
                        $('button[type=submit]').prop('disabled', true);
                    });
                    </script>
                <?php endif; ?>
                <?php if (!$success): ?>
                <form method="post" enctype="multipart/form-data" autocomplete="off" data-existing-member-photo="<?= member_photo_exists((string)($member['photo'] ?? '')) ? '1' : '0' ?>">
                    <?= csrf_input() ?>
                    <?php if ($editing): ?>
                    <div class="form-group"><label for="photo">Picture <span class="text-danger">*</span></label><?php if (member_photo_exists((string)($member['photo'] ?? ''))): ?><div><img src="<?= htmlspecialchars(BASE_URL.'/uploads/members/'.rawurlencode($member['photo']), ENT_QUOTES, 'UTF-8') ?>" alt="Current member picture" style="max-height:70px;max-width:100%"></div><?php endif; ?><input type="file" class="form-control-file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp"><small class="form-text text-muted">JPEG, PNG or WebP, up to 5 MB.</small></div>
                    <?php endif; ?>

                    <?php $extendedMemberId = ($editing ? (int) $id : 0); $extendedSection = 'titles'; require __DIR__.'/partials/member_extended_fields.php'; ?>
                    <div class="form-row">
                        <div class="form-group col-md-4">
                            <label for="first_name">First Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="first_name" id="first_name" value="<?=htmlspecialchars($member['first_name'])?>" required>
                        </div>
                        <div class="form-group col-md-4">
                            <label for="middle_name">Middle Name</label>
                            <input type="text" class="form-control" name="middle_name" id="middle_name" value="<?=htmlspecialchars($member['middle_name'])?>">
                        </div>
                        <div class="form-group col-md-4">
                            <label for="last_name">Last Name <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="last_name" id="last_name" value="<?=htmlspecialchars($member['last_name'])?>" required>
                        </div>
                    </div>
                    <?php $extendedSection = 'nationality'; require __DIR__.'/partials/member_extended_fields.php'; ?>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="phone">Phone <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" name="phone" id="phone" value="<?=htmlspecialchars($member['phone'])?>" required>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="email">Email</label>
                            <input type="email" class="form-control" name="email" id="email" value="<?=htmlspecialchars($member['email'])?>">
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group col-md-6">
                            <label for="church_id">Church <span class="text-danger">*</span></label>
                            <select class="form-control" name="church_id" id="church_id" required <?= $editing ? 'disabled' : '' ?>>
    <option value="">-- Select Church --</option>
    <?php if ($churches && $churches->num_rows > 0): while($ch = $churches->fetch_assoc()): ?>
        <option value="<?=$ch['id']?>" <?=($member['church_id']==$ch['id']?'selected':'')?>><?=htmlspecialchars($ch['name'])?></option>
    <?php endwhile; endif; ?>
</select>
<?php if ($editing): ?>
    <input type="hidden" name="church_id" value="<?=htmlspecialchars($member['church_id'])?>">
<?php endif; ?>
                        </div>
                        <div class="form-group col-md-6">
                            <label for="class_id">Bible Class <span class="text-danger">*</span></label>
                            <select class="form-control" id="class_id" name="class_id" required style="width:100%" <?= $editing ? 'disabled' : '' ?>>
    <option value="">-- Select Class --</option>
</select>
<?php if ($editing): ?>
    <input type="hidden" name="class_id" value="<?=htmlspecialchars($member['class_id'])?>">
<?php endif; ?>
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="roles_of_serving">Roles of Serving <span class="text-danger">*</span></label>
                        <select class="form-control" name="roles_of_serving[]" id="roles_of_serving" multiple required style="width:100%" aria-describedby="roles-of-serving-help">
                            <?php foreach ($roleOptions as $roleOption): ?>
                                <option value="<?= (int) $roleOption['id'] ?>" <?= in_array((int) $roleOption['id'], $selectedRoleIds, true) ? 'selected' : '' ?>><?= htmlspecialchars($roleOption['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <small class="form-text text-muted" id="roles-of-serving-help">Select every current role. Choose <strong>NONE</strong> when the member has no assigned office.</small>
                    </div>
                    <div class="form-group">
                        <label for="crn">CRN <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="crn" placeholder="CRN will appear here" value="<?=htmlspecialchars($member['crn'])?>" readonly required tabindex="-1" autocomplete="off" style="background:#f9f9f9;">
                        <input type="hidden" name="crn" id="crn_hidden" value="<?=htmlspecialchars($member['crn'])?>">
                    </div>
                    <div class="card border-secondary mb-3">
                        <div class="card-header py-2"><strong>Transfer from another chapel</strong></div>
                        <div class="card-body py-3">
                            <div class="custom-control custom-checkbox mb-3">
                                <input type="checkbox" class="custom-control-input" id="transfer_from_other_chapel" name="transfer_from_other_chapel" value="1" <?= !empty($member['transfer_from_other_chapel']) ? 'checked' : '' ?>>
                                <label class="custom-control-label" for="transfer_from_other_chapel">This member transferred from another chapel</label>
                            </div>
                            <div id="transfer-origin-fields">
                                <div class="form-row">
                                    <div class="form-group col-md-4"><label for="transfer_diocese">Diocese <span class="text-danger">*</span></label><input type="text" class="form-control transfer-required" id="transfer_diocese" name="transfer_diocese" maxlength="150" value="<?= htmlspecialchars($member['transfer_diocese'] ?? '') ?>"></div>
                                    <div class="form-group col-md-4"><label for="transfer_circuit">Circuit <span class="text-danger">*</span></label><input type="text" class="form-control transfer-required" id="transfer_circuit" name="transfer_circuit" maxlength="150" value="<?= htmlspecialchars($member['transfer_circuit'] ?? '') ?>"></div>
                                    <div class="form-group col-md-4"><label for="transfer_society">Society/Chapel <span class="text-danger">*</span></label><input type="text" class="form-control transfer-required" id="transfer_society" name="transfer_society" maxlength="150" value="<?= htmlspecialchars($member['transfer_society'] ?? '') ?>"></div>
                                </div>
                                <div class="form-row">
                                    <div class="form-group col-md-6"><label for="superintendent_name">Superintendent Minister <span class="text-danger">*</span></label><input type="text" class="form-control transfer-required" id="superintendent_name" name="superintendent_name" maxlength="150" value="<?= htmlspecialchars($member['superintendent_name'] ?? '') ?>"></div>
                                    <div class="form-group col-md-6"><label for="removal_note_provided">Removal note provided? <span class="text-danger">*</span></label><select class="form-control transfer-required" id="removal_note_provided" name="removal_note_provided"><option value="0" <?= empty($member['removal_note_provided']) ? 'selected' : '' ?>>No</option><option value="1" <?= !empty($member['removal_note_provided']) ? 'selected' : '' ?>>Yes</option></select></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php $extendedSection = 'education'; require __DIR__.'/partials/member_extended_fields.php'; ?>
                    <?php if ($duplicate_matches): ?>
                    <div class="alert alert-warning"><strong>Possible duplicate found:</strong><ul class="mb-0">
                    <?php foreach ($duplicate_matches as $match): ?><li><?= htmlspecialchars($match['display_name']) ?> — <?= htmlspecialchars($match['identifier']) ?> (<?= htmlspecialchars(implode(', ', $match['match_rules'])) ?>)</li><?php endforeach; ?>
                    </ul></div>
                    <div class="card border-warning mb-3"><div class="card-body py-3">
                        <div class="custom-control custom-checkbox"><input type="checkbox" class="custom-control-input" id="continue_duplicate" name="continue_duplicate" value="1" <?= isset($_POST['continue_duplicate']) ? 'checked' : '' ?>><label class="custom-control-label" for="continue_duplicate">Continue and create a separate member</label></div>
                        <label for="duplicate_reason" class="mt-2">Reason <span class="text-danger">*</span></label><textarea class="form-control" id="duplicate_reason" name="duplicate_reason" maxlength="500"><?= htmlspecialchars($_POST['duplicate_reason'] ?? '') ?></textarea>
                    </div></div>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary"><?php echo $editing ? 'Update' : 'Save & Send Registration Link'; ?></button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<!-- Ensure jQuery is loaded -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<!-- Select2 for searchable dropdowns -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script>
$(document).ready(function() {
    function toggleTransferOrigin() {
        var enabled = $('#transfer_from_other_chapel').is(':checked');
        $('#transfer-origin-fields').toggle(enabled);
        $('#transfer-origin-fields .transfer-required').prop('required', enabled);
    }
    $('#transfer_from_other_chapel').on('change', toggleTransferOrigin);
    toggleTransferOrigin();

    function loadClasses(churchId, selectedClassId) {
        if (!churchId) {
            $('#class_id').html('<option value="">-- Select Class --</option>');
            $('#class_id').val('').trigger('change');
            return;
        }
        $.get('ajax_get_classes_by_church.php', {church_id: churchId}, function(options) {
            $('#class_id').html(options);
            if (selectedClassId) {
                $('#class_id').val(selectedClassId).trigger('change');
            } else {
                $('#class_id').val('').trigger('change');
            }
        });
    }
    // On church change
    $('#church_id').on('change', function() {
        loadClasses($(this).val(), ''); // Only populate, don't auto-select
        $('#class_id').val(''); // Clear selection
        updateCRN();
    });
    // On page load, pre-select class if editing
    var initialChurch = $('#church_id').val();
    var initialClass = "<?=isset($member['class_id']) ? htmlspecialchars($member['class_id']) : ''?>";
    if (initialChurch && initialClass) {
        loadClasses(initialChurch, initialClass); // Only pre-select if editing
    } else if (initialChurch) {
        loadClasses(initialChurch, ''); // Populate but do not select
    }

    // Initialize Select2 for class dropdown
    $('#class_id').select2({
        placeholder: '-- Select Class --',
        allowClear: true,
        width: '100%'
    });
    $('#roles_of_serving').select2({
        placeholder: '-- Select at least one role --',
        width: '100%'
    });

    function updateCRN() {
        var classId = $('#class_id').val();
        var churchId = $('#church_id').val();
        if(classId && churchId) {
            $.get('get_next_crn.php', {class_id: classId, church_id: churchId}, function(data) {
                $('#crn').val(data);
                $('#crn_hidden').val(data);
            });
        } else {
            $('#crn').val('');
            $('#crn_hidden').val('');
        }
    }
    $('#class_id, #church_id').change(updateCRN);
    updateCRN();

    // Real-time validation for phone and email
    function validateField(type, value, id, input) {
        if (!value) {
            $(input).removeClass('is-valid is-invalid');
            $(input).siblings('.invalid-feedback, .valid-feedback').remove();
            return;
        }
        $.get('ajax_validate_member.php', {type: type, value: value, id: id}, function(resp) {
            $(input).siblings('.invalid-feedback, .valid-feedback').remove();
            if (resp.valid) {
                $(input).removeClass('is-invalid').addClass('is-valid');
                $(input).after('<div class="valid-feedback">Looks good!</div>');
            } else {
                $(input).removeClass('is-valid').addClass('is-invalid');
                $(input).after('<div class="invalid-feedback">'+resp.msg+'</div>');
            }
        }, 'json');
    }
    var memberId = <?=($editing ? $id : 0)?>;
    function checkSubmitAllowed() {
        var phoneInvalid = $('#phone').hasClass('is-invalid');
        var emailInvalid = $('#email').hasClass('is-invalid');
        var phoneVal = $('#phone').val();
        var emailVal = $('#email').val();
        if ((phoneInvalid && phoneVal) || (emailInvalid && emailVal)) {
            $('button[type=submit]').prop('disabled', true);
        } else {
            $('button[type=submit]').prop('disabled', false);
        }
    }
    $('#phone, #email').on('blur change', function() {
        var type = $(this).attr('id');
        var value = $(this).val();
        validateField(type, value, memberId, this);
        setTimeout(checkSubmitAllowed, 200); // wait for AJAX
    });
    // Also check before submit
    $('form').on('submit', function(e) {
        checkSubmitAllowed();
        if ($('button[type=submit]').prop('disabled')) {
            e.preventDefault();
            if ($('.is-invalid').length) {
                $('.is-invalid').first().focus();
            }
        }
    });
});
</script>

<?php
$page_content = ob_get_clean();
include '../includes/layout.php';
