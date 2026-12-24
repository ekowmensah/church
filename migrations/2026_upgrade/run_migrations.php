<?php
/**
 * 2026 Upgrade Migration Runner
 *
 * Usage:
 *   php run_migrations.php status
 *   php run_migrations.php run [--dry-run]
 *   php run_migrations.php acknowledge-checksum <migration_key> --expected-old=HASH --expected-new=HASH --confirm-checksum
 *   php run_migrations.php rollback-last
 *   php run_migrations.php rollback <migration_key>
 */

require_once __DIR__ . '/../../config/config.php';

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    echo "This runner is CLI-only.\n";
    exit;
}

class UpgradeMigrationRunner {
    private $conn;
    private $migrationsDir;
    private $rollbackDir;
    private $executedBy;

    public function __construct($conn) {
        $this->conn = $conn;
        $this->migrationsDir = __DIR__;
        $this->rollbackDir = __DIR__ . '/rollbacks';
        $this->executedBy = get_current_user() ?: 'cli_user';
    }

    public function status() {
        $this->ensureMigrationTracker();

        $currentDb = $this->fetchCurrentDatabase();
        $this->log("Database: {$currentDb}\n");
        $this->log("Directory: {$this->migrationsDir}\n\n");

        $executed = $this->getExecutedMigrations();
        $files = $this->getMigrationFiles();

        $this->log(str_pad('Migration Key', 66) . str_pad('Status', 22) . str_pad('Checksum', 14) . "Executed At\n");
        $this->log(str_repeat('-', 110) . "\n");

        foreach ($files as $file) {
            $key = $this->migrationKey($file);
            $row = $executed[$key] ?? null;
            $status = $row['status'] ?? 'pending';
            $executedAt = $row['executed_at'] ?? '-';
            $checksumStatus = '-';

            if ($row && $status === 'completed') {
                $storedChecksum = (string) ($row['checksum_sha256'] ?? '');
                if ($storedChecksum === '') {
                    $checksumStatus = 'unverified';
                } else {
                    $checksumStatus = hash_equals($storedChecksum, $this->migrationChecksum($file))
                        ? 'verified'
                        : 'DRIFTED';
                }
            }

            $this->log(str_pad($key, 66) . str_pad($status, 22) . str_pad($checksumStatus, 14) . $executedAt . "\n");
        }
    }

    public function runAll($dryRun = false) {
        $this->ensureMigrationTracker();

        $files = $this->getMigrationFiles();
        $executed = $this->getExecutedMigrations();

        $this->log("=== 2026 Upgrade Migration Runner ===\n");
        $this->log("Mode: " . ($dryRun ? 'DRY RUN' : 'EXECUTE') . "\n");
        $this->log("Database: " . $this->fetchCurrentDatabase() . "\n");
        $this->log("Migrations found: " . count($files) . "\n\n");

        $pendingCount = 0;

        foreach ($files as $file) {
            $key = $this->migrationKey($file);
            $name = $this->migrationName($file);
            $existing = $executed[$key] ?? null;

            if ($existing && $existing['status'] === 'completed') {
                $storedChecksum = (string) ($existing['checksum_sha256'] ?? '');
                if ($storedChecksum !== '' && !hash_equals($storedChecksum, $this->migrationChecksum($file))) {
                    $this->log("[STOP] {$key} checksum differs from the completed migration record.\n");
                    return false;
                }
                $this->log("[SKIP] {$key} (already completed)\n");
                continue;
            }

            $pendingCount++;

            if ($dryRun) {
                $this->log("[DRY ] {$key} ({$name})\n");
                continue;
            }

            $this->log("[RUN ] {$key} ({$name}) ... ");
            $result = $this->executeMigration($file, $key, $name);

            if ($result['success']) {
                $this->log("OK ({$result['time_ms']} ms)\n");
            } else {
                $this->log("FAILED\n");
                $this->log("Error: {$result['error']}\n");
                return false;
            }
        }

        if ($pendingCount === 0) {
            $this->log("\nNo pending migrations.\n");
        } else {
            $this->log("\nDone. Processed {$pendingCount} pending migration(s).\n");
        }

        return true;
    }

    public function baselineThrough($throughKey, $confirmed = false) {
        if (!$confirmed) {
            $this->log("Baseline refused. Re-run with --confirm-baseline after reconciling the target schema.\n");
            return false;
        }

        $this->ensureMigrationTracker();
        $files = $this->getMigrationFiles();
        $targetFile = $throughKey . '.sql';

        if (!in_array($targetFile, $files, true)) {
            $this->log("Unknown baseline target: {$throughKey}\n");
            return false;
        }

        $executed = $this->getExecutedMigrations();
        foreach ($files as $file) {
            $key = $this->migrationKey($file);
            $existing = $executed[$key] ?? null;

            if ($existing && in_array($existing['status'], ['failed', 'running'], true)) {
                $this->log("Baseline stopped: {$key} is currently {$existing['status']}.\n");
                return false;
            }

            if (!$existing || $existing['status'] !== 'completed') {
                $this->upsertTracker(
                    $key,
                    $this->migrationName($file),
                    'completed',
                    0,
                    'Baselined against a pre-existing schema; SQL was not executed by the runner.',
                    $this->migrationChecksum($file)
                );
                $this->log("[BASE] {$key}\n");
            } elseif ((string) ($existing['checksum_sha256'] ?? '') === '') {
                $this->adoptMigrationChecksum($key, $this->migrationChecksum($file));
                $this->log("[HASH] {$key} (checksum adopted during confirmed baseline)\n");
            }

            if ($key === $throughKey) {
                $this->log("Baseline completed through {$throughKey}.\n");
                return true;
            }
        }

        return false;
    }

    public function acknowledgeChecksumDrift($migrationKey, $expectedOld, $expectedNew, $confirmed = false) {
        $this->ensureMigrationTracker();

        if (!preg_match('/^[a-f0-9]{64}$/i', $expectedOld)
            || !preg_match('/^[a-f0-9]{64}$/i', $expectedNew)) {
            $this->log("Checksum acknowledgement requires exact 64-character --expected-old and --expected-new SHA-256 values.\n");
            return false;
        }

        $targetFile = $migrationKey . '.sql';
        if (!in_array($targetFile, $this->getMigrationFiles(), true)) {
            $this->log("Unknown migration: {$migrationKey}\n");
            return false;
        }

        $executed = $this->getExecutedMigrations();
        $existing = $executed[$migrationKey] ?? null;
        if (!$existing || (string) ($existing['status'] ?? '') !== 'completed') {
            $this->log("Checksum acknowledgement is limited to completed migrations.\n");
            return false;
        }

        $storedChecksum = strtolower((string) ($existing['checksum_sha256'] ?? ''));
        $currentChecksum = strtolower($this->migrationChecksum($targetFile));
        $expectedOld = strtolower($expectedOld);
        $expectedNew = strtolower($expectedNew);

        if ($storedChecksum === '') {
            $this->log("The migration has no stored checksum; use a confirmed baseline instead.\n");
            return false;
        }
        if (hash_equals($storedChecksum, $currentChecksum)) {
            $this->log("No checksum drift exists for {$migrationKey}.\n");
            return true;
        }
        if (!hash_equals($storedChecksum, $expectedOld)
            || !hash_equals($currentChecksum, $expectedNew)) {
            $this->log("Checksum acknowledgement refused: supplied hashes do not match current evidence.\n");
            $this->log("Stored:  {$storedChecksum}\nCurrent: {$currentChecksum}\n");
            return false;
        }
        if (!$confirmed) {
            $this->log("Checksum acknowledgement refused. Review the migration and verifier, then re-run with --confirm-checksum.\n");
            $this->log("Stored:  {$storedChecksum}\nCurrent: {$currentChecksum}\n");
            return false;
        }

        $note = "\nChecksum drift explicitly acknowledged by {$this->executedBy} at " . date('c')
            . "; previous={$storedChecksum}; current={$currentChecksum}. SQL was not re-executed.";
        $stmt = $this->conn->prepare(
            "UPDATE schema_migrations
                SET checksum_sha256 = ?, notes = CONCAT(IFNULL(notes, ''), ?)
              WHERE migration_key = ? AND status = 'completed' AND checksum_sha256 = ?"
        );
        $stmt->bind_param('ssss', $currentChecksum, $note, $migrationKey, $storedChecksum);
        $stmt->execute();
        $updated = $stmt->affected_rows;
        $stmt->close();

        if ($updated !== 1) {
            $this->log("Checksum acknowledgement failed because the migration record changed concurrently.\n");
            return false;
        }

        $this->log("[ACK ] {$migrationKey} checksum updated; migration SQL was not re-executed.\n");
        return true;
    }

    public function rollbackLast() {
        $this->ensureMigrationTracker();

        $sql = "
            SELECT migration_key
            FROM schema_migrations
            WHERE status = 'completed'
            ORDER BY executed_at DESC, id DESC
            LIMIT 1
        ";

        $result = $this->conn->query($sql);
        if (!$result || $result->num_rows === 0) {
            $this->log("No completed migration to roll back.\n");
            return true;
        }

        $row = $result->fetch_assoc();
        return $this->rollbackByKey($row['migration_key']);
    }

    public function rollbackByKey($migrationKey) {
        $this->ensureMigrationTracker();

        $rollbackFile = $this->rollbackDir . '/' . $migrationKey . '.rollback.sql';
        if (!file_exists($rollbackFile)) {
            $this->log("Rollback file not found: {$rollbackFile}\n");
            return false;
        }

        $this->log("[ROLLBACK] {$migrationKey} ... ");

        $start = microtime(true);

        try {
            $sql = file_get_contents($rollbackFile);
            if ($sql === false) {
                throw new RuntimeException("Unable to read rollback file.");
            }

            $this->executeSqlMulti($sql);

            $timeMs = (int) round((microtime(true) - $start) * 1000);

            $stmt = $this->conn->prepare(
                "UPDATE schema_migrations
                 SET status = 'rolled_back',
                     notes = CONCAT(IFNULL(notes,''), '\\nRollback applied by ', ?, ' at ', NOW())
                 WHERE migration_key = ?"
            );
            $stmt->bind_param('ss', $this->executedBy, $migrationKey);
            $stmt->execute();

            $this->log("OK ({$timeMs} ms)\n");
            return true;
        } catch (Throwable $e) {
            $this->log("FAILED\n");
            $this->log("Error: {$e->getMessage()}\n");
            return false;
        }
    }

    private function executeMigration($fileName, $key, $name) {
        $start = microtime(true);
        $checksum = $this->migrationChecksum($fileName);

        try {
            $this->upsertTracker($key, $name, 'running', null, null, $checksum);

            $sql = file_get_contents($this->migrationsDir . '/' . $fileName);
            if ($sql === false) {
                throw new RuntimeException("Unable to read migration file.");
            }

            $this->executeSqlMulti($sql);

            $timeMs = (int) round((microtime(true) - $start) * 1000);
            $this->upsertTracker($key, $name, 'completed', $timeMs, null, $checksum);

            return ['success' => true, 'time_ms' => $timeMs];
        } catch (Throwable $e) {
            $this->upsertTracker($key, $name, 'failed', null, $e->getMessage(), $checksum);
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function executeSqlMulti($sql) {
        $sql = $this->normalizeSql($sql);

        if (!$this->conn->multi_query($sql)) {
            throw new RuntimeException($this->conn->error ?: 'SQL execution failed.');
        }

        do {
            if ($result = $this->conn->store_result()) {
                $result->free();
            }
        } while ($this->conn->more_results() && $this->conn->next_result());

        if ($this->conn->errno) {
            throw new RuntimeException($this->conn->error);
        }
    }

    private function normalizeSql($sql) {
        // Strip UTF-8 BOM (common in editor-saved .sql files on Windows)
        $sql = preg_replace('/^\xEF\xBB\xBF/', '', $sql ?? '');

        // Remove mysql-client-only DELIMITER directives
        $sql = preg_replace('/^\s*DELIMITER\s+.+$/mi', '', $sql);

        // Convert custom delimiter terminators used in files (e.g. END$$) back to semicolons
        $sql = str_replace('$$', ';', $sql);

        return trim($sql);
    }

    private function ensureMigrationTracker() {
        $this->conn->query("CREATE TABLE IF NOT EXISTS schema_migrations (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            migration_key VARCHAR(191) NOT NULL,
            migration_name VARCHAR(255) NOT NULL,
            checksum_sha256 CHAR(64) NULL,
            executed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            executed_by VARCHAR(120) NULL,
            execution_time_ms INT NULL,
            status ENUM('completed', 'rolled_back', 'failed', 'running') NOT NULL DEFAULT 'completed',
            rollback_script VARCHAR(255) NULL,
            notes TEXT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_schema_migrations_key (migration_key),
            KEY idx_schema_migrations_status (status),
            KEY idx_schema_migrations_executed_at (executed_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private function upsertTracker($key, $name, $status, $timeMs = null, $notes = null, $checksum = null) {
        $rollbackScript = $key . '.rollback.sql';

        $stmt = $this->conn->prepare(
            "INSERT INTO schema_migrations
                (migration_key, migration_name, checksum_sha256, executed_by, execution_time_ms, status, rollback_script, notes)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                migration_name = VALUES(migration_name),
                checksum_sha256 = VALUES(checksum_sha256),
                executed_at = CURRENT_TIMESTAMP,
                executed_by = VALUES(executed_by),
                execution_time_ms = VALUES(execution_time_ms),
                status = VALUES(status),
                rollback_script = VALUES(rollback_script),
                notes = VALUES(notes)"
        );

        $stmt->bind_param('ssssisss', $key, $name, $checksum, $this->executedBy, $timeMs, $status, $rollbackScript, $notes);
        $stmt->execute();
    }

    private function getExecutedMigrations() {
        $rows = [];
        $result = $this->conn->query("SELECT migration_key, status, checksum_sha256, executed_at FROM schema_migrations");

        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $rows[$row['migration_key']] = $row;
            }
        }

        return $rows;
    }

    private function adoptMigrationChecksum($key, $checksum) {
        $note = "\nChecksum adopted by {$this->executedBy} during a confirmed baseline at " . date('c');
        $stmt = $this->conn->prepare(
            "UPDATE schema_migrations
             SET checksum_sha256 = ?,
                 notes = CONCAT(IFNULL(notes, ''), ?)
             WHERE migration_key = ?
               AND status = 'completed'
               AND (checksum_sha256 IS NULL OR checksum_sha256 = '')"
        );
        $stmt->bind_param('sss', $checksum, $note, $key);
        $stmt->execute();
    }

    private function getMigrationFiles() {
        $manifestPath = $this->migrationsDir . '/migration_manifest.php';
        if (!is_file($manifestPath)) {
            throw new RuntimeException('Migration manifest is missing.');
        }

        $files = require $manifestPath;
        if (!is_array($files) || $files === []) {
            throw new RuntimeException('Migration manifest must return a non-empty array.');
        }

        $seen = [];
        foreach ($files as $file) {
            if (!is_string($file) || basename($file) !== $file || !preg_match('/^\d{4}_\d{2}_\d{2}_\d{4}_[a-z0-9_]+\.sql$/i', $file)) {
                throw new RuntimeException('Invalid migration manifest entry: ' . var_export($file, true));
            }
            if (isset($seen[$file])) {
                throw new RuntimeException("Duplicate migration manifest entry: {$file}");
            }
            if (!is_file($this->migrationsDir . '/' . $file)) {
                throw new RuntimeException("Manifest migration file is missing: {$file}");
            }
            $seen[$file] = true;
        }

        return array_values($files);
    }

    private function migrationChecksum($file) {
        $checksum = hash_file('sha256', $this->migrationsDir . '/' . $file);
        if ($checksum === false) {
            throw new RuntimeException("Unable to checksum migration: {$file}");
        }
        return $checksum;
    }

    private function migrationKey($file) {
        return preg_replace('/\.sql$/', '', $file) ?? $file;
    }

    private function migrationName($file) {
        $key = $this->migrationKey($file);
        $parts = explode('_', $key, 4);
        return $parts[3] ?? $key;
    }

    private function fetchCurrentDatabase() {
        $result = $this->conn->query('SELECT DATABASE() AS db_name');
        if (!$result) {
            return '(unknown)';
        }
        $row = $result->fetch_assoc();
        return $row['db_name'] ?? '(unknown)';
    }

    private function log($message) {
        echo $message;
    }
}

function printHelp() {
    echo "2026 Upgrade Migration Runner\n\n";
    echo "Usage:\n";
    echo "  php run_migrations.php status [--db=DB_NAME]\n";
    echo "  php run_migrations.php run [--dry-run] [--db=DB_NAME]\n";
    echo "  php run_migrations.php acknowledge-checksum <migration_key> --expected-old=HASH --expected-new=HASH --confirm-checksum [--db=DB_NAME]\n";
    echo "  php run_migrations.php baseline --through=MIGRATION_KEY --confirm-baseline [--db=DB_NAME]\n";
    echo "  php run_migrations.php rollback-last [--db=DB_NAME]\n";
    echo "  php run_migrations.php rollback <migration_key> [--db=DB_NAME]\n";
}

$dbOption = null;
$throughOption = null;
$expectedOldOption = null;
$expectedNewOption = null;
foreach ($argv as $arg) {
    if (strpos($arg, '--db=') === 0) {
        $dbOption = substr($arg, 5);
    }
    if (strpos($arg, '--through=') === 0) {
        $throughOption = substr($arg, 10);
    }
    if (strpos($arg, '--expected-old=') === 0) {
        $expectedOldOption = substr($arg, 15);
    }
    if (strpos($arg, '--expected-new=') === 0) {
        $expectedNewOption = substr($arg, 15);
    }
}

if ($dbOption) {
    try {
        $ok = $conn->select_db($dbOption);
    } catch (Throwable $e) {
        $ok = false;
        $selectDbError = $e->getMessage();
    }

    if (!$ok) {
        $err = isset($selectDbError) ? $selectDbError : $conn->error;
        fwrite(STDERR, "Unable to select database '{$dbOption}': {$err}\n");
        exit(1);
    }
}

$command = $argv[1] ?? 'help';
$runner = new UpgradeMigrationRunner($conn);

switch ($command) {
    case 'status':
        $runner->status();
        break;

    case 'run':
        $dryRun = in_array('--dry-run', $argv, true);
        $ok = $runner->runAll($dryRun);
        exit($ok ? 0 : 1);

    case 'baseline':
        if (!$throughOption) {
            echo "Missing --through=MIGRATION_KEY.\n";
            exit(1);
        }
        $confirmed = in_array('--confirm-baseline', $argv, true);
        $ok = $runner->baselineThrough($throughOption, $confirmed);
        exit($ok ? 0 : 1);

    case 'acknowledge-checksum':
        $migrationKey = $argv[2] ?? '';
        if ($migrationKey === '' || $expectedOldOption === null || $expectedNewOption === null) {
            echo "Missing migration key, --expected-old, or --expected-new.\n";
            printHelp();
            exit(1);
        }
        $confirmed = in_array('--confirm-checksum', $argv, true);
        $ok = $runner->acknowledgeChecksumDrift(
            $migrationKey,
            $expectedOldOption,
            $expectedNewOption,
            $confirmed
        );
        exit($ok ? 0 : 1);

    case 'rollback-last':
        $ok = $runner->rollbackLast();
        exit($ok ? 0 : 1);

    case 'rollback':
        $migrationKey = $argv[2] ?? '';
        if ($migrationKey === '') {
            echo "Missing migration key.\n";
            printHelp();
            exit(1);
        }
        $ok = $runner->rollbackByKey($migrationKey);
        exit($ok ? 0 : 1);

    case 'help':
    default:
        printHelp();
        break;
}
