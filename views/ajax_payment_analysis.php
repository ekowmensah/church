<?php
/**
 * AJAX endpoint for payment analysis management
 * Handles saving, retrieving, and managing payment analyses
 */

session_start();
require_once __DIR__.'/../config/config.php';
require_once __DIR__.'/../helpers/auth.php';
require_once __DIR__.'/../helpers/permissions_v2.php';
require_once __DIR__.'/../helpers/csrf.php';

// Set JSON header
header('Content-Type: application/json');

// Authentication check
if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

// Permission check
if (!is_super_admin() && !has_permission('payment_statistics')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Forbidden']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';
$current_user_id = $_SESSION['user_id'] ?? 0;
$is_super_admin = is_super_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_is_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(419);
    echo json_encode(['success' => false, 'error' => 'Invalid or expired session token. Refresh the page and try again.']);
    exit;
}
if (in_array($action, ['save', 'delete'], true) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Use the protected POST action.']);
    exit;
}
if ($action === 'get' && $_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Use GET to retrieve analyses.']);
    exit;
}

try {
    switch ($action) {
        case 'save':
            saveAnalysis($conn, $current_user_id);
            break;
        case 'get':
            getAnalyses($conn, $current_user_id, $is_super_admin);
            break;
        case 'delete':
            deleteAnalysis($conn, $current_user_id, $is_super_admin);
            break;
        default:
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid action']);
    }
} catch (InvalidArgumentException $e) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Payment analysis request failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'The payment analysis request could not be completed.']);
}

/**
 * Save payment analysis
 */
function saveAnalysis($conn, $user_id) {
    $date = $_POST['date'] ?? date('Y-m-d');
    $payment_mode = $_POST['payment_mode'] ?? 'cash';
    
    // Validate date
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $date);
    if (!$parsedDate || $parsedDate->format('Y-m-d') !== $date) throw new InvalidArgumentException('Enter a valid date.');
    
    // Validate payment mode
    if (!in_array($payment_mode, ['cash', 'cheque'])) {
        throw new Exception('Invalid payment mode');
    }
    
    if ($payment_mode === 'cash') {
        $denominations = $_POST['denom'] ?? [];
        $token = (string) ($_POST['submission_token'] ?? '');
        if (!is_array($denominations) || !preg_match('/^[a-f0-9]{32}$/', $token)) throw new InvalidArgumentException('Invalid cash submission. Refresh the page and try again.');
        $values = ['200 Note'=>20000, '100 Note'=>10000, '50 Note'=>5000, '20 Note'=>2000, '10 Note'=>1000, '5 Note'=>500, '2 Note'=>200, '1 Note'=>100, '2 Coin'=>200, '1 Coin'=>100, '0.50p'=>50, '0.20p'=>20, '0.10p'=>10];
        $normalized = []; $notesCents = 0; $coinsCents = 0;
        foreach ($denominations as $label => $quantity) {
            if (!isset($values[$label]) || !is_scalar($quantity) || !preg_match('/^\d{1,7}$/', (string)$quantity)) throw new InvalidArgumentException('Enter non-negative whole-number quantities for valid denominations.');
            $quantity = (int)$quantity; $normalized[$label] = $quantity;
            if (str_ends_with($label, 'Note')) $notesCents += $quantity * $values[$label]; else $coinsCents += $quantity * $values[$label];
        }
        $totalCents = $notesCents + $coinsCents;
        if ($totalCents <= 0 || $totalCents > 9999999999) throw new InvalidArgumentException('Enter a cash amount between 0.01 and 99,999,999.99.');
        $denomJson = json_encode($normalized, JSON_THROW_ON_ERROR); $total = $totalCents / 100; $notes = $notesCents / 100; $coins = $coinsCents / 100;
        try {
            $stmt = $conn->prepare("INSERT INTO payment_analyses (analysis_date,payment_mode,created_by,denomination_data,denomination_total,notes_total,coins_total,status,submission_token) VALUES (?,'cash',?,?,?,?,?,'submitted',?)");
            $stmt->bind_param('sisddds', $date, $user_id, $denomJson, $total, $notes, $coins, $token); $stmt->execute(); $stmt->close();
        } catch (mysqli_sql_exception $e) {
            if ($e->getCode() !== 1062) throw $e;
            $stmt = $conn->prepare("SELECT analysis_date, denomination_data FROM payment_analyses WHERE submission_token=? AND created_by=? AND payment_mode='cash'");
            $stmt->bind_param('si', $token, $user_id); $stmt->execute(); $previous = $stmt->get_result()->fetch_assoc(); $stmt->close();
            if (!$previous || $previous['analysis_date'] !== $date || json_decode($previous['denomination_data'], true) !== $normalized) throw new InvalidArgumentException('This submission was already used. Refresh the page before submitting again.');
        }
        echo json_encode(['success'=>true, 'message'=>'Cash submission saved successfully', 'total'=>$total, 'notes_total'=>$notes, 'coins_total'=>$coins]);

    } else if ($payment_mode === 'cheque') {
        // Cheque analysis
        $cheque_count = intval($_POST['cheque_count'] ?? 0);
        $cheque_total = floatval($_POST['cheque_total'] ?? 0);
        $cheque_details = trim($_POST['cheque_details'] ?? '');
        
        // Save to database
        $stmt = $conn->prepare("
            INSERT INTO payment_analyses 
            (analysis_date, payment_mode, created_by, cheque_count, cheque_total, cheque_details, status)
            VALUES (?, ?, ?, ?, ?, ?, 'submitted')
            ON DUPLICATE KEY UPDATE
            cheque_count = VALUES(cheque_count),
            cheque_total = VALUES(cheque_total),
            cheque_details = VALUES(cheque_details),
            updated_at = CURRENT_TIMESTAMP
        ");
        
        $stmt->bind_param('ssiids', $date, $payment_mode, $user_id, $cheque_count, $cheque_total, $cheque_details);
        $stmt->execute();
        $stmt->close();
        
        echo json_encode([
            'success' => true,
            'message' => 'Cheque analysis saved successfully',
            'count' => $cheque_count,
            'total' => $cheque_total
        ]);
    }
}

/**
 * Get payment analyses
 */
function getAnalyses($conn, $user_id, $is_super_admin) {
    $date = $_GET['date'] ?? date('Y-m-d');
    
    // Validate date
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        throw new Exception('Invalid date format');
    }
    
    // Build query based on user role
    if ($is_super_admin) {
        // Super admin sees all analyses
        $sql = "
            SELECT pa.*, u.name, u.email
            FROM payment_analyses pa
            LEFT JOIN users u ON pa.created_by = u.id
            WHERE pa.analysis_date = ?
            ORDER BY pa.payment_mode, pa.created_at DESC
        ";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('s', $date);
    } else {
        // Regular users see only their own
        $sql = "
            SELECT pa.*, u.name, u.email
            FROM payment_analyses pa
            LEFT JOIN users u ON pa.created_by = u.id
            WHERE pa.analysis_date = ? AND pa.created_by = ?
            ORDER BY pa.payment_mode, pa.created_at DESC
        ";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param('si', $date, $user_id);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    $analyses = [];
    
    while ($row = $result->fetch_assoc()) {
        // Decode JSON denomination data
        if ($row['denomination_data']) {
            $row['denomination_data'] = json_decode($row['denomination_data'], true);
        }
        $analyses[] = $row;
    }
    
    $stmt->close();
    
    echo json_encode([
        'success' => true,
        'analyses' => $analyses,
        'count' => count($analyses)
    ]);
}

/**
 * Delete payment analysis
 */
function deleteAnalysis($conn, $user_id, $is_super_admin) {
    $analysis_id = intval($_POST['id'] ?? 0);
    
    if (!$analysis_id) {
        throw new Exception('Invalid analysis ID');
    }
    
    // Check ownership or admin status
    if ($is_super_admin) {
        $stmt = $conn->prepare("DELETE FROM payment_analyses WHERE id = ?");
        $stmt->bind_param('i', $analysis_id);
    } else {
        $stmt = $conn->prepare("DELETE FROM payment_analyses WHERE id = ? AND created_by = ?");
        $stmt->bind_param('ii', $analysis_id, $user_id);
    }
    
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();
    
    if ($affected > 0) {
        echo json_encode(['success' => true, 'message' => 'Analysis deleted successfully']);
    } else {
        throw new Exception('Analysis not found or you do not have permission to delete it');
    }
}
