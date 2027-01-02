<?php
$root = dirname(__DIR__);

$assert = static function ($condition, $message) {
    if (!$condition) {
        fwrite(STDERR, "[FAIL] {$message}\n");
        exit(1);
    }
};

$layoutViews = [
    'visitor_list.php', 'sundayschool_list.php', 'health_form.php',
    'member_view.php', 'member_profile_edit.php', 'member_list.php',
    'memberfeedback_thread.php', 'organization_list.php',
    'payment_bulk_upload.php', 'payment_bulk.php',
];
foreach ($layoutViews as $view) {
    $source = file_get_contents($root . '/views/' . $view);
    // Include/require variants and harmless whitespace have the same behavior.
    preg_match_all('~\b(?:include|require)(?:_once)?\s*(?:\(\s*)?(?:__DIR__\s*\.\s*)?[\'"]/?\.\./includes/layout\.php[\'"]~', $source, $layoutMatches, PREG_OFFSET_CAPTURE);
    $layoutPosition = $layoutMatches[0] ? end($layoutMatches[0])[1] : false;
    $assert($layoutPosition !== false, "{$view} does not render through the shared layout.");
    $tail = substr($source, $layoutPosition);
    $assert(!preg_match('/<(?:script|style|div|link|form|table)\b/i', $tail), "{$view} emits page markup after the shared layout.");
}

// Every active layout-backed view must keep page markup inside its output
// buffer. This prevents headers-already-sent failures and content appearing
// before/after the shared document shell.
$iterator = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($root . '/views', FilesystemIterator::SKIP_DOTS)
);
foreach ($iterator as $file) {
    if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') continue;
    if (preg_match('/(?:copy|bak|back)/i', $file->getFilename())) continue;
    $source = file_get_contents($file->getPathname());
    $layoutPosition = strrpos($source, 'includes/layout.php');
    if ($layoutPosition === false) continue;
    $bufferPosition = strpos($source, 'ob_start');
    $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
    $assert($bufferPosition !== false && $bufferPosition < $layoutPosition, "{$relative} does not buffer content before rendering the shared layout.");
    $head = substr($source, 0, $bufferPosition);
    $tail = substr($source, $layoutPosition);
    $assert(!preg_match('/\?>\s*<(?:script|style|div|link|form|table)\b/i', $head), "{$relative} emits markup before output buffering starts.");
    $assert(!preg_match('/<(?:script|style|div|link|form|table)\b/i', $tail), "{$relative} emits page markup after the shared layout.");
    $assert(!preg_match('/\?>\s*(?:<!doctype\s+html\s*>)?\s*<html\b/i', $source),
        "{$relative} nests a complete HTML document inside the shared layout.");
}

$health = file_get_contents($root . '/views/health_form.php');
$healthBuffer = strpos($health, 'ob_start();');
preg_match_all('/<script\b/i', $health, $healthScripts, PREG_OFFSET_CAPTURE);
foreach ($healthScripts[0] as $script) {
    $assert($healthBuffer !== false && $healthBuffer < $script[1], 'Health form emits scripts before output buffering starts.');
}
$memberView = file_get_contents($root . '/views/member_view.php');
$assert(strpos(ltrim($memberView, "\xEF\xBB\xBF \t\r\n"), '<?php') === 0, 'Member view contains output before its PHP bootstrap.');

foreach (['payment_list.php', 'payment_export.php', 'unmatched_payments_list.php', 'ajax_process_bulk_upload.php'] as $view) {
    $source = file_get_contents($root . '/views/' . $view);
    $assert(!preg_match("/ini_set\(\s*['\"]display_errors['\"]\s*,\s*(?:1|['\"]1['\"])\s*\)/", $source), "{$view} discloses PHP errors to the browser.");
}

$sensitiveSources = [
    'ajax_members_search.php', 'ajax_process_bulk_upload.php',
    'complete_registration.php', 'complete_registration_admin.php',
    'hubtel_status_check.php', 'member_form.php',
];
foreach ($sensitiveSources as $view) {
    $source = file_get_contents($root . '/views/' . $view);
    $assert(strpos($source, "error_log('DEBUG:") === false, "{$view} retains debug logging of operational or personal data.");
    $assert(strpos($source, 'Row $row_num data:') === false, "{$view} logs imported personal/payment rows.");
    $assert(strpos($source, 'Params: ') === false, "{$view} logs search parameters.");
}

$htaccess = file_get_contents($root . '/.htaccess');
$assert(strpos($htaccess, '(?i)') !== false && strpos($htaccess, 'copy') !== false && strpos($htaccess, 'error_log') !== false, 'Backup/copy view artifacts are not denied by Apache.');
$assert(strpos($htaccess, '^test_') !== false && strpos($htaccess, '^ajax_test_') !== false, 'Browser-accessible gateway test routes are not denied by Apache.');
$manifest = file_get_contents($root . '/migrations/2026_upgrade/migration_manifest.php');
$assert(strpos($manifest, '2026_10_04_0078_view_output_integrity_and_diagnostics.sql') !== false, 'Phase 0078 is missing from the migration chain.');

echo "View output-integrity smoke test passed.\n";
