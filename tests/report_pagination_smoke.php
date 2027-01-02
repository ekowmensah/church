<?php

$root = dirname(__DIR__);
$failures = [];

$assertContains = static function ($path, $needle, $label) use (&$failures): void {
    $contents = file_get_contents($path);
    if ($contents === false || strpos($contents, $needle) === false) {
        $failures[] = $label;
    }
};

$paginationScript = $root . '/assets/js/report-pagination.js';
$assertContains($paginationScript, 'pageLength: 25', 'Shared report pagination does not default to 25 rows.');
$assertContains($paginationScript, '[[25, 50, 100], [25, 50, 100]]', 'Shared report page sizes are incomplete.');
$assertContains($paginationScript, "paginationMode === 'server'", 'Shared pagination does not protect server-paginated tables.');
$assertContains($root . '/includes/layout.php', '/assets/js/report-pagination.js', 'The shared layout does not load report pagination.');

$serverReports = [
    'views/reports/audit_report.php',
    'views/reports/event_report.php',
    'views/reports/feedback_report.php',
    'views/reports/health_report.php',
    'views/reports/membership_report.php',
    'views/reports/payment_report.php',
    'views/reports/visitor_report.php',
    'views/reports/details/accumulated_payment_type_report.php',
    'views/reports/details/age_bracket_payment_report.php',
    'views/reports/details/age_bracket_report.php',
    'views/reports/details/baptism_report.php',
    'views/reports/details/bibleclass_members_report.php',
    'views/reports/details/bibleclass_payment_report.php',
    'views/reports/details/class_health_report.php',
    'views/reports/details/confirmation_report.php',
    'views/reports/details/date_of_birth_report.php',
    'views/reports/details/day_born_payment_report.php',
    'views/reports/details/employment_status_report.php',
    'views/reports/details/gender_report.php',
    'views/reports/details/health_type_report.php',
    'views/reports/details/individual_health_report.php',
    'views/reports/details/individual_payment_report.php',
    'views/reports/details/marital_status_report.php',
    'views/reports/details/membership_status_report.php',
    'views/reports/details/organisational_health_report.php',
    'views/reports/details/organisational_member_report.php',
    'views/reports/details/organisation_payment_report.php',
    'views/reports/details/payments_by_user_report.php',
    'views/reports/details/payment_made_report.php',
    'views/reports/details/profession_report.php',
    'views/reports/details/registered_by_date_report.php',
    'views/reports/details/role_of_service_report.php',
    'views/reports/details/zero_payment_type_report.php',
];
foreach ($serverReports as $relativePath) {
    $path = $root . '/' . $relativePath;
    $renderingSource = file_get_contents($path);
    // A dimension entry point can delegate its table to a shared local renderer.
    // Read static includes without executing a report or connecting to MySQL.
    preg_match_all('~\b(?:include|require)(?:_once)?\s+__DIR__\s*\.\s*[\'"](/[^/\'"]+\.php)[\'"]~', $renderingSource, $localIncludes);
    foreach ($localIncludes[1] as $include) {
        $includedPath = dirname($path) . $include;
        if (is_file($includedPath)) $renderingSource .= "\n" . file_get_contents($includedPath);
    }
    if (strpos($renderingSource, 'data-report-pagination="server"') === false) {
        $failures[] = $relativePath . ' is not marked as server-paginated.';
    }
}

$reportFiles = array_merge(
    glob($root . '/views/reports/*.php') ?: [],
    glob($root . '/views/reports/details/*.php') ?: []
);
foreach ($reportFiles as $path) {
    $contents = file_get_contents($path);
    if ($contents === false) {
        $failures[] = 'Could not read ' . $path;
        continue;
    }
    if (preg_match('/pageLength\s*:\s*10\b/', $contents)) {
        $failures[] = basename($path) . ' still forces a 10-row page.';
    }
    if (strpos($contents, "data-per-page=\"all\"") !== false || strpos($contents, '>Show All<') !== false) {
        $failures[] = basename($path) . ' still exposes an unbounded pagination path.';
    }
}

foreach ($reportFiles as $path) {
    $contents = file_get_contents($path);
    if ($contents !== false && preg_match('/paging\s*:\s*false/', $contents)
        && strpos($contents, 'data-report-pagination="server"') === false) {
        $failures[] = basename($path) . ' disables pagination without using the approved server-paginated path.';
    }
}

$assertContains($root . '/helpers/report_pagination.php', 'LIMIT ? OFFSET ?', 'The report query helper does not enforce SQL LIMIT/OFFSET.');
$assertContains($root . '/helpers/report_pagination.php', 'SELECT COUNT(*) AS total_rows FROM (', 'The report query helper does not calculate filtered totals.');

if ($failures) {
    fwrite(STDERR, "Report pagination smoke test failed:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "Report pagination smoke test passed.\n";
