<?php
$organizationScope = UnifiedAttendanceReportService::fromSession($conn)->getAllowedChurches();
$organizationChurchIds = array_map('intval', array_column($organizationScope, 'id'));
$directoryOrganizations = [];
if ($organizationChurchIds) {
    $placeholders = implode(',', array_fill(0, count($organizationChurchIds), '?'));
    $organizationStmt = $conn->prepare("SELECT id, name FROM organizations WHERE church_id IN ({$placeholders}) ORDER BY name, id");
    $organizationTypes = str_repeat('i', count($organizationChurchIds)); $organizationStmt->bind_param($organizationTypes, ...$organizationChurchIds);
    $organizationStmt->execute(); $directoryOrganizations = $organizationStmt->get_result()->fetch_all(MYSQLI_ASSOC); $organizationStmt->close();
}
?>
<div class="row">
<div class="col-md-2 mb-3"><label for="directory_age_from" class="font-weight-bold">Age from</label><input type="number" min="0" max="130" name="age_from" id="directory_age_from" class="form-control" value="<?= htmlspecialchars($directoryFilters['age_from'], ENT_QUOTES, 'UTF-8') ?>"></div>
<div class="col-md-2 mb-3"><label for="directory_age_to" class="font-weight-bold">Age to</label><input type="number" min="0" max="130" name="age_to" id="directory_age_to" class="form-control" value="<?= htmlspecialchars($directoryFilters['age_to'], ENT_QUOTES, 'UTF-8') ?>"></div>
<div class="col-md-3 mb-3"><label for="directory_baptized" class="font-weight-bold">Baptism status</label><select name="baptized" id="directory_baptized" class="form-control"><option value="">All</option><option value="yes" <?= $directoryFilters['baptized'] === 'yes' ? 'selected' : '' ?>>Baptized</option><option value="no" <?= $directoryFilters['baptized'] === 'no' ? 'selected' : '' ?>>Not baptized</option></select></div>
<div class="col-md-5 mb-3"><label for="directory_organization" class="font-weight-bold">Organization</label><select name="organization_id" id="directory_organization" class="form-control"><option value="">All organizations</option><?php foreach ($directoryOrganizations as $organization): ?><option value="<?= (int)$organization['id'] ?>" <?= $directoryFilters['organization_id'] === (string)$organization['id'] ? 'selected' : '' ?>><?= htmlspecialchars($organization['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
<?php if ($directoryStudentFilters): ?>
<div class="col-md-3 mb-3"><label for="directory_education" class="font-weight-bold">Education level</label><select name="education_level" id="directory_education" class="form-control"><option value="">All levels</option><?php foreach (['basic'=>'Basic','senior_high'=>'Senior High','tertiary'=>'Tertiary'] as $value=>$label): ?><option value="<?= $value ?>" <?= $directoryFilters['education_level'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
<div class="col-md-4 mb-3"><label for="directory_school" class="font-weight-bold">School location</label><input name="school_location" id="directory_school" maxlength="150" class="form-control" placeholder="Contains text" value="<?= htmlspecialchars($directoryFilters['school_location'], ENT_QUOTES, 'UTF-8') ?>"></div>
<div class="col-md-5 mb-3"><label for="directory_parent" class="font-weight-bold">Parent membership</label><select name="parent_member" id="directory_parent" class="form-control"><option value="">All children</option><?php foreach (['both'=>'Both parents are members','either'=>'At least one parent is a member','father'=>'Father is a member','mother'=>'Mother is a member','none'=>'Neither parent is a member'] as $value=>$label): ?><option value="<?= $value ?>" <?= $directoryFilters['parent_member'] === $value ? 'selected' : '' ?>><?= $label ?></option><?php endforeach; ?></select></div>
<?php endif; ?>
</div>
