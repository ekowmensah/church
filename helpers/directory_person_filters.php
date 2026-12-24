<?php
/** Filters shared by the member and Sunday School directories. */
function directory_person_filters(array $input, bool $students): array {
    $f = []; foreach (['age_from','age_to','baptized','organization_id','education_level','school_location','parent_member'] as $key) $f[$key] = is_string($input[$key] ?? '') ? trim($input[$key] ?? '') : '';
    if (!$students) foreach (['education_level','school_location','parent_member'] as $key) $f[$key] = '';
    $error = '';
    foreach (['age_from','age_to'] as $key) if ($f[$key] !== '' && (!ctype_digit($f[$key]) || (int)$f[$key] > 130)) $error = 'Enter an age from 0 to 130.';
    if ($f['age_from'] !== '' && $f['age_to'] !== '' && (int)$f['age_from'] > (int)$f['age_to']) $error = 'The minimum age must not exceed the maximum age.';
    if ($f['baptized'] !== '' && !in_array($f['baptized'], ['yes','no'], true)) $error = 'Choose a valid baptism status.';
    if ($f['organization_id'] !== '' && (!ctype_digit($f['organization_id']) || (int)$f['organization_id'] < 1)) $error = 'Choose a valid organization.';
    if ($students && $f['education_level'] !== '' && !in_array($f['education_level'], ['basic','senior_high','tertiary'], true)) $error = 'Choose a valid education level.';
    if ($students && $f['parent_member'] !== '' && !in_array($f['parent_member'], ['both','either','father','mother','none'], true)) $error = 'Choose a valid parent membership option.';
    if ($students && mb_strlen($f['school_location']) > 150) $error = 'School location must not exceed 150 characters.';
    return [$f, $error];
}
function directory_person_apply(array $f, string $alias, bool $student, array &$conditions, array &$params, string &$types): void {
    if (!in_array($alias, ['m','s','ss'], true)) throw new InvalidArgumentException('Invalid directory alias.');
    foreach (['age_from'=>'>=', 'age_to'=>'<='] as $key=>$operator) if ($f[$key] !== '') { $conditions[] = "TIMESTAMPDIFF(YEAR, {$alias}.dob, CURDATE()) {$operator} ?"; $params[] = (int)$f[$key]; $types .= 'i'; }
    if ($f['baptized'] !== '') { $conditions[] = "LOWER(TRIM({$alias}.baptized)) = ?"; $params[] = $f['baptized']; $types .= 's'; }
    if ($f['organization_id'] !== '') { $conditions[] = $student ? "FIND_IN_SET(?, REPLACE({$alias}.organization, ' ', '')) > 0" : "EXISTS (SELECT 1 FROM member_organizations directory_org WHERE directory_org.member_id = {$alias}.id AND directory_org.organization_id = ?)"; $params[] = (int)$f['organization_id']; $types .= 'i'; }
    if (!$student) return;
    if ($f['education_level'] !== '') { $conditions[] = "LOWER(TRIM({$alias}.education_level)) = ?"; $params[] = $f['education_level']; $types .= 's'; }
    if ($f['school_location'] !== '') { $conditions[] = "{$alias}.school_location LIKE CONCAT('%', ?, '%')"; $params[] = $f['school_location']; $types .= 's'; }
    $parentRules = ['both'=>"({$alias}.father_is_member = 'yes' AND {$alias}.mother_is_member = 'yes')", 'either'=>"({$alias}.father_is_member = 'yes' OR {$alias}.mother_is_member = 'yes')", 'father'=>"{$alias}.father_is_member = 'yes'", 'mother'=>"{$alias}.mother_is_member = 'yes'", 'none'=>"({$alias}.father_is_member = 'no' AND {$alias}.mother_is_member = 'no')"];
    if (isset($parentRules[$f['parent_member']])) $conditions[] = $parentRules[$f['parent_member']];
}
