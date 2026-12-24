<?php
require_once __DIR__.'/../includes/member_auth.php';
$memberId = (int) ($_SESSION['member_id'] ?? 0);
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!$memberId || !$id) { http_response_code(404); exit; }
$stmt = $conn->prepare("SELECT c.attachment_name, c.attachment_type, c.attachment_data FROM church_communications c JOIN members m ON m.church_id = c.church_id WHERE c.id = ? AND m.id = ? AND m.status = 'active' AND m.is_archived = 0 AND c.archived = 0 AND c.starts_at <= NOW() AND (c.expires_at IS NULL OR c.expires_at > NOW()) AND c.attachment_data IS NOT NULL");
$stmt->bind_param('ii', $id, $memberId); $stmt->execute(); $file = $stmt->get_result()->fetch_assoc(); $stmt->close();
if (!$file) { http_response_code(404); exit; }
header('Content-Type: application/octet-stream');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header("Content-Disposition: attachment; filename=\"download\"; filename*=UTF-8''".rawurlencode($file['attachment_name']));
echo $file['attachment_data'];
